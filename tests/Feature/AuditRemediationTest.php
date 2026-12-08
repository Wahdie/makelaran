<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\Pembelian;
use App\Models\User;
use App\Services\DocumentSecurityService;
use App\Services\LaporanSyncService;
use App\Services\SupervisorAuthService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuditRemediationTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function getTestUser(): ?User
    {
        return User::first();
    }

    /**
     * Item R3: Cetak barcode / QR hanya diizinkan jika status laporan sudah 'closed'.
     */
    public function test_print_barcode_is_forbidden_for_open_report(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found in store table.');
        }

        $laporan = LaporanHarian::updateOrCreate(
            ['tanggal' => '2026-11-20', 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open']);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('harian.printBarcode', ['tanggal' => '2026-11-20']));

        $response->assertStatus(403);

        // Jika status closed, cetak barcode harus diizinkan (200)
        $laporan->update(['status' => 'closed']);
        $responseClosed = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('harian.printBarcode', ['tanggal' => '2026-11-20']));

        $responseClosed->assertStatus(200);
        $responseClosed->assertSee('BUKTI PENGESAHAN DOKUMEN RESMI');
    }

    /**
     * Item S2: Soft delete pembelian, catat deleted_by, dan file bukti tidak dihapus dari disk.
     */
    public function test_pembelian_soft_delete_preserves_attachment_file_and_records_deleted_by(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $disk = config('filesystems.attachment_disk', 'local');
        Storage::fake($disk);

        $fakeFile = UploadedFile::fake()->create('nota_beli.jpg', 150, 'image/jpeg');
        $storedPath = $fakeFile->store('pembelian/test/2026/11', $disk);

        $today = now()->format('Y-m-d');
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $today)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::updateOrCreate(
            ['tanggal' => $today, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        $pembelian = Pembelian::create([
            'laporan_harian_id' => $laporan->id,
            'nama_supplier' => 'Toko Mitra Test',
            'harga_total' => 75000,
            'attachment_path' => $storedPath,
            'keterangan' => 'Beli amplas untuk tes',
        ]);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->deleteJson(route('pembelian.destroy', $pembelian->id));

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Pembelian harus berstatus soft-deleted (ada di withTrashed, tidak ada di query default)
        $this->assertNull(Pembelian::find($pembelian->id));
        $softDeleted = Pembelian::withTrashed()->find($pembelian->id);
        $this->assertNotNull($softDeleted);
        $this->assertNotNull($softDeleted->deleted_at);
        $this->assertEquals($user->id, $softDeleted->deleted_by);

        // File lampiran TIDAK boleh dihapus dari disk
        Storage::disk($disk)->assertExists($storedPath);
    }

    /**
     * Item S4: Jika insert database pembelian gagal, file yang sudah di-store dibersihkan.
     */
    public function test_pembelian_store_cleans_up_uploaded_file_on_database_failure(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $disk = config('filesystems.attachment_disk', 'local');
        Storage::fake($disk);

        $today = now()->format('Y-m-d');
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $today)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::updateOrCreate(
            ['tanggal' => $today, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        // Kita upload file tapi dengan laporan_harian_id yang valid, lalu mock event creating untuk melempar error
        Pembelian::saving(function ($model) {
            if ($model->nama_supplier === 'TRIGGER_FAIL_TEST') {
                throw new \RuntimeException('Simulated Database Error');
            }
        });

        try {
            $this->actingAs($user, 'makelaran')
                ->withSession(['kode_toko' => $user->kode_toko])
                ->postJson(route('pembelian.store'), [
                    'laporan_harian_id' => $laporan->id,
                    'nama_supplier' => 'TRIGGER_FAIL_TEST',
                    'harga_total' => 100000,
                    'attachment' => UploadedFile::fake()->create('nota_orphan.jpg', 120, 'image/jpeg'),
                ]);
        } catch (\Throwable $e) {
            $this->assertEquals('Simulated Database Error', $e->getMessage());
        }

        // Pastikan tidak ada file yang tertinggal di direktori pembelian
        $allFiles = Storage::disk($disk)->allFiles('pembelian');
        $this->assertEmpty($allFiles, 'File yatim harus dibersihkan jika insert pembelian gagal.');
    }

    /**
     * Item 5.6a: verifyKasir memeriksa password terlebih dahulu sebelum toko & menaikkan rate limiter.
     */
    public function test_verify_kasir_validates_password_before_store_assignment(): void
    {
        $authService = app(SupervisorAuthService::class);
        $throttleKey = 'kasir_auth:20324';
        RateLimiter::clear($throttleKey);

        // NIP valid milik karyawan toko 25/21, tapi dicoba di toko lain dengan password salah
        $result = $authService->verifyKasir('20324', 'password_salah_total', '99/99');

        $this->assertFalse($result['success']);
        // Pesan harus menyamarkan apakah NIP salah atau password salah (tidak membocorkan info toko)
        $this->assertEquals('NIP atau password kasir yang Anda masukkan tidak sesuai.', $result['message']);

        // Rate limiter harus tercatat
        $this->assertTrue(RateLimiter::attempts($throttleKey) >= 1);
        RateLimiter::clear($throttleKey);
    }

    /**
     * Item R6: DocumentSecurityService menggunakan DOCUMENT_SIGNING_KEY jika diset, atau fallback ke APP_KEY.
     */
    public function test_document_security_service_uses_document_signing_key_or_app_key(): void
    {
        $laporan = new LaporanHarian([
            'id' => 9999,
            'kode_toko' => '25/21',
            'tanggal' => Carbon::parse('2026-11-23'),
        ]);

        Config::set('app.key', 'base64:DummyAppKeyForTestingOnly123456789012=');
        Config::set('app.document_signing_key', null);

        $tokenDefault = DocumentSecurityService::generateVerificationToken($laporan);
        $this->assertNotEmpty($tokenDefault);
        $this->assertTrue(DocumentSecurityService::verifyToken($laporan, $tokenDefault));

        // Jika DOCUMENT_SIGNING_KEY diset, token yang dihasilkan harus menggunakan kunci dokumen khusus
        Config::set('app.document_signing_key', 'DedicatedSecretSigningKeyForMakelaranDocs2026!');
        $tokenDedicated = DocumentSecurityService::generateVerificationToken($laporan);
        $this->assertNotEquals($tokenDefault, $tokenDedicated);
        $this->assertTrue(DocumentSecurityService::verifyToken($laporan, $tokenDedicated));
        $this->assertFalse(DocumentSecurityService::verifyToken($laporan, $tokenDefault));
    }

    /**
     * Item 8d: LaporanSyncService mengandalkan rumus model ($laporan->hitungSaldoAkhir()).
     */
    public function test_laporan_sync_service_syncs_monthly_records_using_model_method(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // Pastikan sync tidak throw error
        LaporanSyncService::syncMonthlyRecords(2026, 11, $user->kode_toko, $user->id);
        $this->assertTrue(true);
    }
}
