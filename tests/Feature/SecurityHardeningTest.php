<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\User;
use App\Services\StoreStaffAreaService;
use App\Services\SupervisorAuthService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function getTestUser(): ?User
    {
        return User::first();
    }

    public function test_idor_harian_field_update_rejected_for_other_store(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // Buat laporan untuk toko B (bukan toko user ini)
        $laporanTokoLain = LaporanHarian::create([
            'tanggal' => '2026-10-10',
            'kode_toko' => '99/99',
            'saldo_awal' => 100000,
            'pinjam_modal_kasir' => 0,
            'tambahan_modal' => 0,
            'status' => 'open',
        ]);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $laporanTokoLain->id,
                'pinjam_modal_kasir' => 500000,
            ]);

        $response->assertStatus(403);
        $this->assertStringContainsString('Akses ditolak', $response->json('message'));

        // Cleanup
        $laporanTokoLain->delete();
    }

    public function test_idor_pembelian_store_destroy_and_attachment_rejected_for_other_store(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $laporanTokoLain = LaporanHarian::create([
            'tanggal' => '2026-10-11',
            'kode_toko' => '99/99',
            'saldo_awal' => 100000,
            'status' => 'open',
        ]);

        $file = UploadedFile::fake()->create('struk.pdf', 100, 'application/pdf');

        // 1. Coba store pembelian pada toko lain -> harus 403
        $storeResponse = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('pembelian.store'), [
                'laporan_harian_id' => $laporanTokoLain->id,
                'nama_supplier' => 'Toko Cat Asing',
                'harga_total' => 250000,
                'attachment' => $file,
            ]);

        $storeResponse->assertStatus(403);

        // Buat pembelian langsung untuk menguji destroy dan attachment
        $pembelianTokoLain = Pembelian::create([
            'laporan_harian_id' => $laporanTokoLain->id,
            'nama_supplier' => 'Supplier Toko Lain',
            'harga_total' => 100000,
            'attachment_path' => 'pembelian/fake.pdf',
        ]);

        // 2. Coba destroy pembelian toko lain -> harus 403
        $deleteResponse = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->deleteJson(route('pembelian.destroy', $pembelianTokoLain->id));

        $deleteResponse->assertStatus(403);

        // 3. Coba akses file attachment pembelian toko lain -> harus 403
        $attachResponse = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('pembelian.attachment', $pembelianTokoLain->id));

        $attachResponse->assertStatus(403);

        // Cleanup
        $pembelianTokoLain->delete();
        $laporanTokoLain->delete();
    }

    public function test_pembelian_attachment_stored_in_private_local_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $today = now()->format('Y-m-d');
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $today)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $today, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 100000, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        $file = UploadedFile::fake()->create('nota_bukti.pdf', 100, 'application/pdf');

        try {
            $response = $this->actingAs($user, 'makelaran')
                ->withSession(['kode_toko' => $user->kode_toko])
                ->postJson(route('pembelian.store'), [
                    'laporan_harian_id' => $laporan->id,
                    'nama_supplier' => 'CV Sumber Rejeki',
                    'harga_total' => 150000,
                    'attachment' => $file,
                ]);

            $response->assertStatus(200);

            $pembelian = Pembelian::where('laporan_harian_id', $laporan->id)->latest()->first();
            $this->assertNotNull($pembelian);
            $this->assertNotNull($pembelian->attachment_path);

            // Pastikan file disimpan di disk 'local' (private), BUKAN di disk 'public'
            Storage::disk('local')->assertExists($pembelian->attachment_path);
            Storage::disk('public')->assertMissing($pembelian->attachment_path);
        } finally {
            Pembelian::where('laporan_harian_id', $laporan->id)->delete();
        }
    }

    public function test_idor_nota_creation_and_view_rejected_for_other_store(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $laporanTokoLain = LaporanHarian::create([
            'tanggal' => '2026-10-13',
            'kode_toko' => '88/88',
            'saldo_awal' => 100000,
            'status' => 'open',
        ]);

        $staffData = app(StoreStaffAreaService::class)->getStaffForStore($user->kode_toko, $user->nip_kpltoko);
        if (empty($staffData['kasir_names']) || empty($staffData['sales_names'])) {
            $this->markTestSkipped('Data petugas area kecil tidak tersedia di db_wamb.');
        }

        // Coba create nota pada laporan toko lain -> harus 403 (lolos validasi petugas, ditolak IDOR controller)
        $createResponse = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko, 'kode_toko_str' => 'TST'])
            ->postJson(route('nota.store'), [
                'laporan_harian_id' => $laporanTokoLain->id,
                'kasir' => $staffData['kasir_names'][0],
                'sales' => $staffData['sales_names'][0],
                'items' => [
                    ['nama_barang' => 'Cat Tembok 5Kg', 'qty' => 1, 'harga_satuan' => 100000],
                ],
            ]);

        $createResponse->assertStatus(403);

        // Buat nota manual di toko lain
        $notaTokoLain = NotaPenjualan::create([
            'laporan_harian_id' => $laporanTokoLain->id,
            'kode_nota' => 'TST26999',
            'status' => 'pending',
            'sales' => 'Sales Lain',
        ]);

        // Coba view detail nota toko lain -> harus 403
        $showResponse = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->getJson(route('nota.show', $notaTokoLain->id));

        $showResponse->assertStatus(403);

        // Coba approve nota toko lain -> harus 403
        $approveResponse = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('nota.approve', $notaTokoLain->id), [
                'nip' => '12345',
                'password' => 'secret',
            ]);

        $approveResponse->assertStatus(403);

        // Cleanup
        $notaTokoLain->delete();
        $laporanTokoLain->delete();
    }

    public function test_nota_recalculates_kembalian_server_side(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $today = now()->format('Y-m-d');
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $today)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $today, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 100000, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        $staffData = app(StoreStaffAreaService::class)->getStaffForStore($user->kode_toko, $user->nip_kpltoko);
        if (empty($staffData['kasir_names']) || empty($staffData['sales_names'])) {
            $this->markTestSkipped('Data petugas area kecil tidak tersedia di db_wamb.');
        }

        // Client sengaja mengirimkan kembalian salah / manipulasi
        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko, 'kode_toko_str' => 'TST'])
            ->postJson(route('nota.store'), [
                'laporan_harian_id' => $laporan->id,
                'kasir' => $staffData['kasir_names'][0],
                'sales' => $staffData['sales_names'][0],
                'bayar_nominal' => 200000,
                'kembalian' => 999999, // Manipulasi nilai kembalian
                'items' => [
                    ['nama_barang' => 'Kuas 2 inch', 'qty' => 2, 'harga_satuan' => 25000], // Total = 50.000
                ],
            ]);

        $response->assertStatus(200);
        $notaId = $response->json('nota_id');

        $nota = NotaPenjualan::find($notaId);
        $this->assertNotNull($nota);
        // Kembalian yang benar harus 200.000 - 50.000 = 150.000 (bukan 999.999)
        $this->assertEquals(150000, $nota->kembalian);

        // Cleanup
        $nota->items()->delete();
        $nota->delete();
    }

    public function test_supervisor_auth_service_rejects_raw_hash_string(): void
    {
        $service = app(SupervisorAuthService::class);

        // Ambil salah satu user supervisor di db_wamb
        $supervisor = DB::connection('db_wamb')->table('user')
            ->whereIn('id_jabatan', [11, 13, 7, 3])
            ->whereNotNull('password')
            ->where('password', '!=', '')
            ->first();

        if (! $supervisor) {
            $this->markTestSkipped('No supervisor user in db_wamb.');
        }

        // 1. Coba input hash mentah (raw hash bypass exploit) -> harus gagal
        $rawHashAttempt = $service->verify(
            $supervisor->nip,
            $supervisor->password, // Memasukkan string MD5 hash mentah
            $supervisor->tkkd ?: '25/21'
        );

        $this->assertFalse($rawHashAttempt['success']);

        // 2. Coba toko yang tidak sesuai yurisdiksi supervisor
        $wrongStoreAttempt = $service->verify(
            $supervisor->nip,
            'wrong_password',
            '99/99' // Toko asing
        );

        $this->assertFalse($wrongStoreAttempt['success']);
    }

    public function test_laporan_harian_model_centralized_calculation(): void
    {
        $laporan = new LaporanHarian([
            'saldo_awal' => 1000000,
            'pinjam_modal_kasir' => 200000,
            'tambahan_modal' => 300000,
            'setor_laba_mkl' => 50000,
            'setor_modal_mkl' => 100000,
            'pembulatan' => 100,
        ]);

        // Saldo awal + tambahan modal + pinjam kasir = 1.500.000
        // - setor laba (50.000) - setor modal (100.000) + pembulatan (100) = 1.350.100
        $saldoAkhir = $laporan->hitungSaldoAkhir();
        $this->assertEquals(1350100, $saldoAkhir);
    }

    public function test_ngrok_https_assets_render_with_https_scheme(): void
    {
        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'makelaran.ngrok-free.app',
        ])->get('/login');

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('https://makelaran.ngrok-free.app/build/assets/', $content);
        $this->assertStringNotContainsString('http://makelaran.ngrok-free.app/build/assets/', $content);
    }
}
