<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\SetoranLabaApproval;
use App\Models\User;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\HqApprovalScannerService;
use App\Services\Admin\StoreAreaService;
use App\Services\DocumentSecurityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\TestCase;

/**
 * Pengujian Paket 4 — Scanner Persetujuan HO, Payload QR Ringkas, Pembatalan HO,
 * dan Penghapusan Route Verifikasi Publik (menggantikan test verifikasi publik lama).
 */
class LaporanVerificationTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function setUp(): void
    {
        parent::setUp();
        // Isolasi IP uji agar tidak bertabrakan dengan kuota throttle:10,1 dari test bukaBuku sebelumnya
        $this->withServerVariables(['REMOTE_ADDR' => '10.200.4.1']);
    }

    protected function getTestStoreUser(): ?User
    {
        return User::whereNotNull('kode_toko')->where('kode_toko', '!=', '')->first();
    }

    protected function getActiveAdminUser(): ?AdminUser
    {
        return AdminUser::where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->whereNotNull('nip')
            ->first();
    }

    protected function mockAdminCapabilities(bool $isSuperAdmin, bool $isAreaManager): void
    {
        $mock = Mockery::mock(AdminAccessService::class);
        $mock->shouldReceive('hasAccess')->andReturn($isSuperAdmin);
        $mock->shouldReceive('isSuperAdmin')->andReturn($isSuperAdmin);
        $mock->shouldReceive('isAreaManager')->andReturn($isAreaManager);
        $mock->shouldReceive('hasAnyPanelAccess')->andReturn($isSuperAdmin || $isAreaManager);
        $mock->shouldReceive('clearCache')->andReturnNull();
        $this->app->instance(AdminAccessService::class, $mock);
    }

    public function test_qrcode_vendor_asset_exists_and_public_verification_route_is_removed(): void
    {
        $path = public_path('vendor/qrcode/qrcode.min.js');
        $this->assertFileExists($path);
        $this->assertGreaterThan(10000, filesize($path));

        // Route & view verifikasi publik wajib sudah dihapus
        $this->assertFalse(Route::has('harian.verifikasi'));
        $this->assertFileDoesNotExist(resource_path('views/harian/verifikasi.blade.php'));
        $this->get('/verifikasi/laporan/1?token=dummy')->assertStatus(404);
    }

    public function test_print_barcode_renders_compact_non_url_qr_payload_independent_of_app_url(): void
    {
        $user = $this->getTestStoreUser();
        if (! $user) {
            $this->markTestSkipped('No store user found.');
        }

        $tanggal = '2024-05-10';
        LaporanHarian::where('kode_toko', $user->kode_toko)->where('tanggal', $tanggal)->delete();

        $laporan = LaporanHarian::create([
            'tanggal' => $tanggal,
            'kode_toko' => $user->kode_toko,
            'saldo_awal' => 1_000_000,
            'status' => 'closed',
            'closed_at' => Carbon::parse('2024-05-10 18:00:00'),
        ]);

        config(['app.url' => 'https://domain-berubah.example.test']);
        $expectedPayload = DocumentSecurityService::generateQrPayload($laporan);
        $this->assertStringStartsWith('MKLR1|'.$laporan->id.'|', $expectedPayload);
        $this->assertStringNotContainsString('domain-berubah.example.test', $expectedPayload);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'store_call' => 'Toko Cibinong',
                'kode_toko_str' => 'CBN',
            ])
            ->get(route('harian.printBarcode', ['tanggal' => $tanggal]));

        $response->assertStatus(200);
        $response->assertSee('WARNA ABADI');
        $response->assertSee('QR PERSETUJUAN LAPORAN (HO)');
        $response->assertSee('Toko Cibinong - '.$user->kode_toko.' (CBN)');
        $response->assertSee($expectedPayload);
        $response->assertSee('vendor/qrcode/qrcode.min.js');
        $response->assertDontSee('Buka Link Scan HP');
        $response->assertDontSee('SALDO AKHIR TERCATAT RESMI');
        $response->assertDontSee('NIP:');
    }

    public function test_scanner_and_revoke_require_login_and_super_admin_capability(): void
    {
        // Guest ditolak
        $this->get(route('admin.scanner.index'))->assertRedirect(route('login'));
        $this->postJson(route('admin.scanner.approve'), ['payload' => 'MKLR1|1|abc'])->assertStatus(401);
        $this->postJson(route('admin.laporan.revokeHq', 1), ['alasan' => 'Alasan uji'])->assertStatus(401);

        $admin = $this->getActiveAdminUser();
        if (! $admin) {
            $this->markTestSkipped('Tidak ada user admin aktif di db_wamb.');
        }

        // User tanpa kapabilitas Super Admin maupun Area Manager -> 403
        $this->mockAdminCapabilities(isSuperAdmin: false, isAreaManager: false);
        $this->actingAs($admin, 'admin');
        $this->get(route('admin.scanner.index'))->assertStatus(403);
        $this->postJson(route('admin.scanner.approve'), ['payload' => 'MKLR1|1|abc'])->assertStatus(403);
        $this->postJson(route('admin.laporan.revokeHq', 1), ['alasan' => 'Alasan uji'])->assertStatus(403);

        // Area Manager -> 403
        $this->mockAdminCapabilities(isSuperAdmin: false, isAreaManager: true);
        $this->get(route('admin.scanner.index'))->assertStatus(403);
        $this->postJson(route('admin.scanner.approve'), ['payload' => 'MKLR1|1|abc'])->assertStatus(403);
        $this->postJson(route('admin.laporan.revokeHq', 1), ['alasan' => 'Alasan uji'])->assertStatus(403);
    }

    public function test_scanner_approval_flow_formats_idempotency_setoran_guard_uniform_errors_and_revoke(): void
    {
        $storeUser = $this->getTestStoreUser();
        $superAdmin = $this->getActiveAdminUser();
        if (! $storeUser || ! $superAdmin) {
            $this->markTestSkipped('Butuh user toko dan user admin aktif di db_wamb.');
        }

        $this->mockAdminCapabilities(isSuperAdmin: true, isAreaManager: false);
        $this->actingAs($superAdmin, 'admin');

        // Halaman tab Scanner tampil untuk Super Admin
        $this->get(route('admin.scanner.index'))
            ->assertStatus(200)
            ->assertSee('Pemindai QR Pengesahan Laporan Harian')
            ->assertSee('scanner 2D / QR');

        $tgl1 = '2024-05-11';
        $tgl2 = '2024-05-12';
        $tgl3 = '2024-05-13';
        $tglToday = Carbon::today()->format('Y-m-d');

        LaporanHarian::where('kode_toko', $storeUser->kode_toko)
            ->whereIn('tanggal', [$tgl1, $tgl2, $tgl3, $tglToday])
            ->delete();

        // 1. Laporan BELUM closed -> ditolak status `not_closed`
        $lapOpen = LaporanHarian::create([
            'tanggal' => $tgl1,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 500_000,
            'status' => 'open',
        ]);
        $openPayload = DocumentSecurityService::generateQrPayload($lapOpen);

        $this->postJson(route('admin.scanner.approve'), ['payload' => $openPayload, 'source' => 'usb'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'not_closed');

        // 2. Token salah, ID tidak ada, dan payload rusak -> respons `invalid` SERAGAM (anti-enumerasi)
        $wrongTokenRes = $this->postJson(route('admin.scanner.approve'), [
            'payload' => 'MKLR1|'.$lapOpen->id.'|00000000000000000000000000000000',
        ]);
        $nonExistentRes = $this->postJson(route('admin.scanner.approve'), [
            'payload' => 'MKLR1|999999999|00000000000000000000000000000000',
        ]);
        $malformedRes = $this->postJson(route('admin.scanner.approve'), [
            'payload' => 'bukan-qr-valid',
        ]);

        foreach ([$wrongTokenRes, $nonExistentRes, $malformedRes] as $res) {
            $res->assertStatus(422)
                ->assertExactJson([
                    'success' => false,
                    'status' => 'invalid',
                    'message' => HqApprovalScannerService::UNIFORM_INVALID_MESSAGE,
                    'report' => null,
                ]);
        }

        // 3. Laporan CLOSED dengan Setor Laba = 0 -> scan payload BARU (compact) -> SUKSES
        $lapNoSetor = LaporanHarian::create([
            'tanggal' => $tgl2,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 500_000,
            'setor_laba_mkl' => 0,
            'status' => 'closed',
            'closed_at' => Carbon::parse('2024-05-12 19:00:00'),
        ]);
        $compactPayload = DocumentSecurityService::generateQrPayload($lapNoSetor);

        $okRes = $this->postJson(route('admin.scanner.approve'), [
            'payload' => $compactPayload,
            'source' => 'camera',
        ]);
        $okRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('report.id', $lapNoSetor->id);

        $lapNoSetor->refresh();
        $this->assertTrue($lapNoSetor->isHqApproved());
        $this->assertSame((int) $superAdmin->id, (int) $lapNoSetor->hq_approved_by);
        $this->assertSame((string) $superAdmin->nama, (string) $lapNoSetor->hq_approved_name);
        $this->assertTrue(
            AdminAuditLog::where('action', 'hq_scan_approved')
                ->where('target_id', (string) $lapNoSetor->id)
                ->exists()
        );

        // 4. Scan ulang (IDEMPOTENT) -> 200, status `already_approved`, pesan menyebut nama penyetuju & waktu
        $rescanRes = $this->postJson(route('admin.scanner.approve'), [
            'payload' => $compactPayload,
            'source' => 'usb',
        ]);
        $rescanRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'already_approved');
        $this->assertStringContainsString('sudah disetujui oleh '.$superAdmin->nama, (string) $rescanRes->json('message'));

        // 5. Laporan CLOSED dengan Setor Laba > 0:
        //    - Menunggu Kepala Area -> DITOLAK `setoran_belum_disetujui`
        //    - Ditolak Kepala Area  -> DITOLAK `setoran_belum_disetujui`
        //    - Disetujui Kepala Area -> DITERIMA `success` (sekaligus uji format URL LAMA cetakan UAT!)
        $lapWithSetor = LaporanHarian::create([
            'tanggal' => $tgl3,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 500_000,
            'setor_laba_mkl' => 200_000,
            'status' => 'closed',
            'closed_at' => Carbon::parse('2024-05-13 19:30:00'),
        ]);
        $legacyToken = DocumentSecurityService::generateVerificationToken($lapWithSetor);
        $legacyUrlPayload = "https://makelaran.warnaabadi.co.id/verifikasi/laporan/{$lapWithSetor->id}?token={$legacyToken}";

        // Menunggu Kepala Area -> ditolak
        $this->postJson(route('admin.scanner.approve'), ['payload' => $legacyUrlPayload])
            ->assertStatus(422)
            ->assertJsonPath('status', 'setoran_belum_disetujui');

        // Ditolak Kepala Area -> tetap ditolak
        $setoranDecision = SetoranLabaApproval::create([
            'laporan_harian_id' => $lapWithSetor->id,
            'status' => SetoranLabaApproval::STATUS_REJECTED,
            'nominal' => 200_000,
            'decided_by' => (int) $superAdmin->id,
            'decided_name' => 'Kepala Area Uji',
            'decided_at' => now(),
            'alasan_tolak' => 'Kurang bukti',
        ]);
        $this->postJson(route('admin.scanner.approve'), ['payload' => $legacyUrlPayload])
            ->assertStatus(422)
            ->assertJsonPath('status', 'setoran_belum_disetujui');

        // Disetujui Kepala Area -> DITERIMA memakai format URL lama!
        $setoranDecision->update([
            'status' => SetoranLabaApproval::STATUS_APPROVED,
            'bukti_path' => 'setoran/dummy/ok.png',
            'alasan_tolak' => null,
        ]);
        $this->postJson(route('admin.scanner.approve'), ['payload' => $legacyUrlPayload, 'source' => 'manual'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
        $this->assertTrue($lapWithSetor->fresh()->isHqApproved());

        // 6. Tampilan Admin (Level 3 & Level 4) memuat badge "Laporan Selesai" + nama penyetuju & filter status
        $storeInfo = app(StoreAreaService::class)->getStoreInfo((string) $storeUser->kode_toko);
        if (($storeInfo['id'] ?? 0) > 0) {
            $this->get(route('admin.laporan.toko', ['storeId' => $storeInfo['id'], 'bulan' => '2024-05']))
                ->assertStatus(200)
                ->assertSee('Laporan Selesai')
                ->assertSee($superAdmin->nama);
        }
        $this->get(route('admin.laporan.show', $lapWithSetor->id))
            ->assertStatus(200)
            ->assertSee('Laporan Selesai')
            ->assertSee($superAdmin->nama)
            ->assertSee('Batalkan Persetujuan HO');

        // 7. Pembatalan persetujuan HO: tanpa alasan ditolak 422; dengan alasan valid sukses & tercatat di audit log
        $this->postJson(route('admin.laporan.revokeHq', $lapWithSetor->id), ['alasan' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('alasan');

        $this->postJson(route('admin.laporan.revokeHq', $lapWithSetor->id), [
            'alasan' => 'Salah scan struk tanggal berbeda',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $lapWithSetor->refresh();
        $this->assertFalse($lapWithSetor->isHqApproved());
        $this->assertNull($lapWithSetor->hq_approved_at);
        $this->assertNull($lapWithSetor->hq_approved_by);
        $this->assertNull($lapWithSetor->hq_approved_name);
        $this->assertTrue(
            AdminAuditLog::where('action', 'hq_approval_revoked')
                ->where('target_id', (string) $lapWithSetor->id)
                ->exists()
        );

        // 8. Uji Buka Buku DITOLAK setelah Laporan Selesai + QR lama INVALID setelah buka-tutup ulang
        $lapToday = LaporanHarian::create([
            'tanggal' => $tglToday,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 0,
            'setor_laba_mkl' => 0,
            'status' => 'closed',
            'closed_at' => Carbon::now()->subMinutes(5),
        ]);
        $oldQrPayload = DocumentSecurityService::generateQrPayload($lapToday);

        // Setujui via scanner -> lalu coba Buka Buku di sisi toko -> DITOLAK 422!
        $this->postJson(route('admin.scanner.approve'), ['payload' => $oldQrPayload])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->actingAs($storeUser, 'makelaran')
            ->withSession(['kode_toko' => $storeUser->kode_toko])
            ->postJson(route('harian.bukaBuku', $lapToday->id))
            ->assertStatus(422);

        // Simulasi buka-tutup ulang (setelah revoke HO) -> closed_at berubah -> QR lama OTOMATIS INVALID!
        $this->actingAs($superAdmin, 'admin')
            ->postJson(route('admin.laporan.revokeHq', $lapToday->id), [
                'alasan' => 'Perlu buka buku koreksi',
            ])->assertStatus(200);

        $this->actingAs($storeUser, 'makelaran')
            ->withSession(['kode_toko' => $storeUser->kode_toko])
            ->postJson(route('harian.bukaBuku', $lapToday->id))
            ->assertStatus(200);

        // Tutup ulang dengan timestamp baru
        $lapToday->refresh();
        $lapToday->update([
            'status' => 'closed',
            'closed_at' => Carbon::now()->addSeconds(5),
        ]);

        // Scan QR lama (dari penutupan sebelumnya) -> WAJIB ditolak `invalid`!
        $this->actingAs($superAdmin, 'admin')
            ->postJson(route('admin.scanner.approve'), ['payload' => $oldQrPayload])
            ->assertStatus(422)
            ->assertJsonPath('status', 'invalid');

        // Scan QR baru (setelah tutup ulang) -> SUKSES!
        $newQrPayload = DocumentSecurityService::generateQrPayload($lapToday->fresh());
        $this->postJson(route('admin.scanner.approve'), ['payload' => $newQrPayload])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }
}
