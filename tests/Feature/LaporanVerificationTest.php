<?php

namespace Tests\Feature;

use App\Exports\Admin\Sheets\AdminLaporanHarianSheet;
use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\SetoranLabaApproval;
use App\Models\User;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\HqApprovalScannerService;
use App\Services\Admin\StoreAreaService;
use App\Services\LaporanSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\TestCase;

/**
 * Pengujian Kode Laporan Harian permanen (MKL-{KODE_TOKO_STR}{YYMMDD}),
 * QR polos pada cetak barcode, Scanner HO (kamera/USB/manual lookup+approve),
 * backfill command, immutability, dan pembatalan persetujuan HO.
 */
class LaporanVerificationTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['REMOTE_ADDR' => '10.200.4.1']);
        LaporanHarian::clearStorePrefixCache();
    }

    protected function getTestStoreUser(): ?User
    {
        $activeCodes = app(StoreAreaService::class)
            ->getActiveRetailStores()
            ->pluck('kode_toko')
            ->all();

        return User::whereIn('kode_toko', $activeCodes)->first()
            ?? User::whereNotNull('kode_toko')->where('kode_toko', '!=', '')->first();
    }

    protected function getActiveAdminUser(): ?AdminUser
    {
        return AdminUser::where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->whereNotNull('nip')
            ->first();
    }

    protected function mockAdminCapabilities(bool $isSuperAdmin, bool $isAdminArea): void
    {
        $mock = Mockery::mock(AdminAccessService::class);
        $mock->shouldReceive('hasAccess')->andReturn($isSuperAdmin);
        $mock->shouldReceive('isSuperAdmin')->andReturn($isSuperAdmin);
        $mock->shouldReceive('isAdminArea')->andReturn($isAdminArea);
        $mock->shouldReceive('hasAnyPanelAccess')->andReturn($isSuperAdmin || $isAdminArea);
        $mock->shouldReceive('clearCache')->andReturnNull();
        $this->app->instance(AdminAccessService::class, $mock);
    }

    public function test_qrcode_vendor_asset_exists_and_public_verification_route_is_removed(): void
    {
        $path = public_path('vendor/qrcode/qrcode.min.js');
        $this->assertFileExists($path);
        $this->assertGreaterThan(10000, filesize($path));

        $this->assertFalse(Route::has('harian.verifikasi'));
        $this->assertFileDoesNotExist(resource_path('views/harian/verifikasi.blade.php'));
    }

    public function test_kode_format_normalization_uniqueness_and_immutability(): void
    {
        $this->assertSame('BDG', LaporanHarian::normalizeStorePrefix(' bdg ', 'WA BANDUNG', '14/01'));
        $this->assertSame('WADAM', LaporanHarian::normalizeStorePrefix(null, 'wa dam', '26/42'));
        $this->assertSame('2642', LaporanHarian::normalizeStorePrefix(null, '   ', '26/42'));
        $this->assertSame('MKL-BDG261208', LaporanHarian::formatKodeFromPrefix('BDG', '2026-12-08'));
        $this->assertSame('MKL-BDG261208', LaporanHarian::normalizeInputKode('  mkl - bdg 261208  '));
        $this->assertNull(LaporanHarian::normalizeInputKode('MKL-BDG-261208'));
        $this->assertNull(LaporanHarian::normalizeInputKode('bukan-kode-valid'));

        // Pastikan toko aktif tanpa kode_toko_str di db_wamb (mis. 26/42 WA DAM) otomatis fallback ke store_call
        $this->assertSame('WADAM', LaporanHarian::resolveStorePrefixForKodeToko('26/42'));

        $storeUser = $this->getTestStoreUser();
        if (! $storeUser) {
            $this->markTestSkipped('No store user found.');
        }

        $tgl1 = '2024-05-01';
        $tgl2 = '2024-05-02';
        LaporanHarian::where('kode_toko', $storeUser->kode_toko)->whereIn('tanggal', [$tgl1, $tgl2])->delete();

        $lap1 = LaporanHarian::create([
            'tanggal' => $tgl1,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 100_000,
            'status' => 'open',
        ]);

        $expectedPrefix = LaporanHarian::resolveStorePrefixForKodeToko((string) $storeUser->kode_toko);
        $this->assertSame("MKL-{$expectedPrefix}240501", $lap1->kode);

        // Immutability: percobaan mengubah kode atau status tidak mengubah kode yang sudah terbit
        $originalKode = $lap1->kode;
        $lap1->update([
            'kode' => 'MKL-DIUBAH999999',
            'status' => 'closed',
        ]);
        $lap1->refresh();
        $this->assertSame($originalKode, $lap1->kode);

        // Collision safety: kode dengan prefix sama harus otomatis diberi suffix pembeda
        $lap2 = LaporanHarian::create([
            'tanggal' => $tgl2,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 100_000,
            'status' => 'open',
        ]);
        $this->assertNotSame($lap1->kode, $lap2->kode);

        $collisionCandidate = LaporanHarian::generateKodeFor(
            (string) $storeUser->kode_toko,
            $tgl1,
            ignoreId: null
        );
        $this->assertSame($originalKode.'-2', $collisionCandidate);
    }

    public function test_all_creation_paths_generate_kode_including_sync_and_backfill_is_idempotent(): void
    {
        $storeUser = $this->getTestStoreUser();
        if (! $storeUser) {
            $this->markTestSkipped('No store user found.');
        }

        $tglSync1 = '2024-05-03';
        $tglSync2 = '2024-05-04';
        LaporanHarian::where('kode_toko', $storeUser->kode_toko)->where('tanggal', '<', '2024-05-05')->delete();

        // Jalur 1: firstOrCreateWithKode pada tanggal awal penggunaan sistem
        $first = LaporanHarian::firstOrCreateWithKode(
            ['tanggal' => $tglSync1, 'kode_toko' => $storeUser->kode_toko],
            ['saldo_awal' => 250_000, 'status' => 'open']
        );
        $this->assertNotEmpty($first->kode);

        // Jalur 2: LaporanSyncService::syncMonthlyRecords (sama seperti makelaran:sync-days & auto-sync)
        LaporanSyncService::syncMonthlyRecords(2024, 5, (string) $storeUser->kode_toko, $storeUser->id);
        $synced = LaporanHarian::where('kode_toko', $storeUser->kode_toko)->where('tanggal', $tglSync2)->first();
        $this->assertNotNull($synced);
        $this->assertNotEmpty($synced->kode);

        // Simulasikan baris lama tanpa kode (kode = NULL) untuk menguji backfill
        $updatedAtBefore = $synced->updated_at?->toIso8601String();
        DB::connection('db_makelaran')->table('laporan_harian')
            ->where('id', $synced->id)
            ->update(['kode' => null]);

        // --dry-run TIDAK boleh menulis ke DB
        Artisan::call('makelaran:backfill-kode-laporan', ['--dry-run' => true]);
        $this->assertNull(LaporanHarian::find($synced->id)?->kode);

        // Eksekusi nyata mengisi kode tanpa mengubah kolom lain (termasuk updated_at)
        Artisan::call('makelaran:backfill-kode-laporan', ['--chunk' => 50]);
        $afterBackfill = LaporanHarian::find($synced->id);
        $this->assertNotNull($afterBackfill?->kode);
        $this->assertSame($updatedAtBefore, $afterBackfill?->updated_at?->toIso8601String());

        // Idempoten: eksekusi ulang mengembalikan 0 perubahan dan menjaga kode tetap sama
        $kodeAfterFirst = $afterBackfill->kode;
        $exitCode = Artisan::call('makelaran:backfill-kode-laporan');
        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('sudah memiliki kode', Artisan::output());
        $this->assertSame($kodeAfterFirst, $afterBackfill->fresh()->kode);
    }

    public function test_print_barcode_renders_plain_kode_qr_and_lazy_fills_missing_kode_and_headers(): void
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

        // Paksa NULL untuk menguji lazy fill saat printBarcode dipanggil
        DB::connection('db_makelaran')->table('laporan_harian')->where('id', $laporan->id)->update(['kode' => null]);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'store_call' => 'Toko Cibinong',
                'kode_toko_str' => 'CBN',
            ])
            ->get(route('harian.printBarcode', ['tanggal' => $tanggal]));

        $expectedKode = $laporan->fresh()->kode;
        $this->assertNotEmpty($expectedKode);

        $response->assertStatus(200);
        $response->assertSee('WARNA ABADI');
        $response->assertSee('QR PERSETUJUAN LAPORAN (HO)');
        $response->assertSee('Toko Cibinong - '.$user->kode_toko.' (CBN)');
        $response->assertSee('<div class="barcode-ref" id="kodeLaporanText">'.$expectedKode.'</div>', false);
        $response->assertSee('text: '.json_encode($expectedKode), false);
        $response->assertSee('vendor/qrcode/qrcode.min.js');
        $response->assertDontSee('SALDO AKHIR TERCATAT RESMI');
        $response->assertDontSee('NIP:');

        // Header detail harian toko turut menampilkan kode
        $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko, 'store_call' => 'Toko Cibinong'])
            ->get(route('harian.detail', ['tanggal' => $tanggal]))
            ->assertStatus(200)
            ->assertSee($expectedKode);
    }

    public function test_scanner_lookup_approve_and_revoke_require_login_and_super_admin_capability(): void
    {
        $this->get(route('admin.scanner.index'))->assertRedirect(route('login'));
        $this->postJson(route('admin.scanner.lookup'), ['kode' => 'MKL-TEST261208'])->assertStatus(401);
        $this->postJson(route('admin.scanner.approve'), ['kode' => 'MKL-TEST261208'])->assertStatus(401);
        $this->postJson(route('admin.laporan.revokeHq', 1), ['alasan' => 'Alasan uji'])->assertStatus(401);

        $admin = $this->getActiveAdminUser();
        if (! $admin) {
            $this->markTestSkipped('Tidak ada user admin aktif di db_wamb.');
        }

        // Non-Super Admin -> 403
        $this->mockAdminCapabilities(isSuperAdmin: false, isAdminArea: false);
        $this->actingAs($admin, 'admin');
        $this->get(route('admin.scanner.index'))->assertStatus(403);
        $this->postJson(route('admin.scanner.lookup'), ['kode' => 'MKL-TEST261208'])->assertStatus(403);
        $this->postJson(route('admin.scanner.approve'), ['kode' => 'MKL-TEST261208'])->assertStatus(403);
        $this->postJson(route('admin.laporan.revokeHq', 1), ['alasan' => 'Alasan uji'])->assertStatus(403);

        // Admin Area -> 403
        $this->mockAdminCapabilities(isSuperAdmin: false, isAdminArea: true);
        $this->get(route('admin.scanner.index'))->assertStatus(403);
        $this->postJson(route('admin.scanner.lookup'), ['kode' => 'MKL-TEST261208'])->assertStatus(403);
        $this->postJson(route('admin.scanner.approve'), ['kode' => 'MKL-TEST261208'])->assertStatus(403);
        $this->postJson(route('admin.laporan.revokeHq', 1), ['alasan' => 'Alasan uji'])->assertStatus(403);
    }

    public function test_scanner_lookup_approval_flow_guards_idempotency_uniform_errors_excel_and_revoke(): void
    {
        $storeUser = $this->getTestStoreUser();
        $superAdmin = $this->getActiveAdminUser();
        if (! $storeUser || ! $superAdmin) {
            $this->markTestSkipped('Butuh user toko dan user admin aktif di db_wamb.');
        }

        $this->mockAdminCapabilities(isSuperAdmin: true, isAdminArea: false);
        $this->actingAs($superAdmin, 'admin');

        // Halaman Scanner tampil untuk Super Admin tanpa teks ID/token lama
        $this->get(route('admin.scanner.index'))
            ->assertStatus(200)
            ->assertSee('Pemindai QR Pengesahan Laporan Harian')
            ->assertSee('Kode Laporan')
            ->assertDontSee('Token Verifikasi');

        $tgl1 = '2024-05-11';
        $tgl2 = '2024-05-12';
        $tgl3 = '2024-05-13';
        $tglToday = Carbon::today()->format('Y-m-d');

        LaporanHarian::where('kode_toko', $storeUser->kode_toko)
            ->whereIn('tanggal', [$tgl1, $tgl2, $tgl3, $tglToday])
            ->delete();

        // 1. Laporan BELUM closed -> lookup menampilkan summary tanpa mutasi; approve ditolak `not_closed`
        $lapOpen = LaporanHarian::create([
            'tanggal' => $tgl1,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 500_000,
            'status' => 'open',
        ]);

        $this->postJson(route('admin.scanner.lookup'), ['kode' => ' '.strtolower($lapOpen->kode).' '])
            ->assertStatus(200)
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('report.kode', $lapOpen->kode)
            ->assertJsonPath('report.status_tutup', 'open')
            ->assertJsonPath('report.can_approve', false)
            ->assertJsonPath('report.is_hq_approved', false);
        $this->assertFalse($lapOpen->fresh()->isHqApproved());

        $this->postJson(route('admin.scanner.approve'), ['kode' => $lapOpen->kode, 'source' => 'usb'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'not_closed');

        // 2. Kode tidak ada atau format salah -> respons `invalid` SERAGAM pada approve & lookup
        $nonExistentRes = $this->postJson(route('admin.scanner.approve'), ['kode' => 'MKL-TIDAKADA240511']);
        $malformedRes = $this->postJson(route('admin.scanner.approve'), ['kode' => 'bukan-kode-valid']);
        $lookupMissingRes = $this->postJson(route('admin.scanner.lookup'), ['kode' => 'MKL-TIDAKADA240511']);
        $lookupMalformedRes = $this->postJson(route('admin.scanner.lookup'), ['kode' => '???']);

        foreach ([$nonExistentRes, $malformedRes, $lookupMissingRes, $lookupMalformedRes] as $res) {
            $res->assertStatus(422)
                ->assertExactJson([
                    'success' => false,
                    'status' => 'invalid',
                    'message' => HqApprovalScannerService::UNIFORM_INVALID_MESSAGE,
                    'report' => null,
                ]);
        }

        // 3. Laporan CLOSED Setor Laba = 0 -> approve dari kamera -> SUKSES
        $lapNoSetor = LaporanHarian::create([
            'tanggal' => $tgl2,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 500_000,
            'setor_laba_mkl' => 0,
            'status' => 'closed',
            'closed_at' => Carbon::parse('2024-05-12 19:00:00'),
        ]);

        $okRes = $this->postJson(route('admin.scanner.approve'), [
            'kode' => $lapNoSetor->kode,
            'source' => 'camera',
        ]);
        $okRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('report.id', $lapNoSetor->id)
            ->assertJsonPath('report.kode', $lapNoSetor->kode);

        $lapNoSetor->refresh();
        $this->assertTrue($lapNoSetor->isHqApproved());
        $auditApproved = AdminAuditLog::where('action', 'hq_scan_approved')
            ->where('target_id', (string) $lapNoSetor->id)
            ->first();
        $this->assertNotNull($auditApproved);
        $this->assertSame($lapNoSetor->kode, $auditApproved->metadata['kode'] ?? null);

        // 4. Scan ulang (IDEMPOTENT) -> 200, status `already_approved`
        $rescanRes = $this->postJson(route('admin.scanner.approve'), [
            'kode' => $lapNoSetor->kode,
            'source' => 'usb',
        ]);
        $rescanRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'already_approved');
        $this->assertStringContainsString('sudah disetujui oleh '.$superAdmin->nama, (string) $rescanRes->json('message'));

        // 5. Laporan CLOSED dengan Setor Laba > 0 + uji input manual huruf kecil & spasi
        $lapWithSetor = LaporanHarian::create([
            'tanggal' => $tgl3,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 500_000,
            'setor_laba_mkl' => 200_000,
            'status' => 'closed',
            'closed_at' => Carbon::parse('2024-05-13 19:30:00'),
        ]);
        $spacedLowerKode = '  '.strtolower(str_replace('-', ' - ', $lapWithSetor->kode)).'  ';

        // Lookup sebelum setoran disetujui -> read-only can_approve = false
        $this->postJson(route('admin.scanner.lookup'), ['kode' => $spacedLowerKode])
            ->assertStatus(200)
            ->assertJsonPath('report.setor_laba_mkl', 200000)
            ->assertJsonPath('report.setor_laba_approval_status', 'pending')
            ->assertJsonPath('report.can_approve', false);

        // Approve sebelum Area Manager menyetujui -> 422 setoran_belum_disetujui
        $this->postJson(route('admin.scanner.approve'), ['kode' => $spacedLowerKode, 'source' => 'manual'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'setoran_belum_disetujui');

        $setoranDecision = SetoranLabaApproval::create([
            'laporan_harian_id' => $lapWithSetor->id,
            'status' => SetoranLabaApproval::STATUS_REJECTED,
            'nominal' => 200_000,
            'decided_by' => (int) $superAdmin->id,
            'decided_name' => 'Admin Area Uji',
            'decided_at' => now(),
            'alasan_tolak' => 'Kurang bukti',
        ]);
        $this->postJson(route('admin.scanner.approve'), ['kode' => $spacedLowerKode, 'source' => 'manual'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'setoran_belum_disetujui');

        // Setelah Admin Area approve -> lookup can_approve = true, lalu approve manual (huruf kecil + spasi) sukses
        $setoranDecision->update([
            'status' => SetoranLabaApproval::STATUS_APPROVED,
            'bukti_path' => 'setoran/dummy/ok.png',
            'alasan_tolak' => null,
        ]);
        $this->postJson(route('admin.scanner.lookup'), ['kode' => $spacedLowerKode])
            ->assertStatus(200)
            ->assertJsonPath('report.setor_laba_approval_status', 'approved')
            ->assertJsonPath('report.can_approve', true);

        $this->postJson(route('admin.scanner.approve'), ['kode' => $spacedLowerKode, 'source' => 'manual'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
        $this->assertTrue($lapWithSetor->fresh()->isHqApproved());

        // 6. Admin Level 3, Level 4, dan Sheet Excel memuat Kode Laporan tanpa merusak kolom lama
        $storeInfo = app(StoreAreaService::class)->getStoreInfo((string) $storeUser->kode_toko);
        if (($storeInfo['id'] ?? 0) > 0) {
            $this->get(route('admin.laporan.toko', ['storeId' => $storeInfo['id'], 'bulan' => '2024-05']))
                ->assertStatus(200)
                ->assertSee('Laporan Selesai')
                ->assertSee($lapWithSetor->kode)
                ->assertSee($superAdmin->nama);
        }
        $this->get(route('admin.laporan.show', $lapWithSetor->id))
            ->assertStatus(200)
            ->assertSee('Laporan Selesai')
            ->assertSee($lapWithSetor->kode)
            ->assertSee($superAdmin->nama);

        $exportData = app(AdminReportQueryService::class)->getExportLaporanRows([
            'periode' => 'bulanan',
            'start_date' => '2024-05-12',
            'end_date' => '2024-05-13',
            'periode_label' => 'Mei 2024',
            'stores' => [$storeUser->kode_toko],
            'status' => 'all',
        ]);
        $sheetRows = (new AdminLaporanHarianSheet(
            ['periode_label' => 'Mei 2024', 'stores' => [$storeUser->kode_toko]],
            $exportData,
            (string) $superAdmin->nama
        ))->array();
        $this->assertSame('Penutup', $sheetRows[4][15]);
        $this->assertSame('Kode Laporan', $sheetRows[4][16]);
        $this->assertContains($lapWithSetor->kode, array_column(array_slice($sheetRows, 5, -1), 16));

        // 7. Pembatalan persetujuan HO -> revoke mencatat kode di audit log
        $this->postJson(route('admin.laporan.revokeHq', $lapWithSetor->id), ['alasan' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('alasan');

        $this->postJson(route('admin.laporan.revokeHq', $lapWithSetor->id), [
            'alasan' => 'Salah scan struk tanggal berbeda',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $lapWithSetor->refresh();
        $this->assertFalse($lapWithSetor->isHqApproved());
        $auditRevoked = AdminAuditLog::where('action', 'hq_approval_revoked')
            ->where('target_id', (string) $lapWithSetor->id)
            ->first();
        $this->assertNotNull($auditRevoked);
        $this->assertSame($lapWithSetor->kode, $auditRevoked->metadata['kode'] ?? null);

        // 8. Buka Buku DITOLAK setelah Laporan Selesai; setelah revoke + buka + tutup ulang, KODE tetap permanen!
        $lapToday = LaporanHarian::create([
            'tanggal' => $tglToday,
            'kode_toko' => $storeUser->kode_toko,
            'saldo_awal' => 0,
            'setor_laba_mkl' => 0,
            'status' => 'closed',
            'closed_at' => Carbon::now()->subMinutes(5),
        ]);
        $kodeToday = $lapToday->kode;

        $this->postJson(route('admin.scanner.approve'), ['kode' => $kodeToday])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->actingAs($storeUser, 'makelaran')
            ->withSession(['kode_toko' => $storeUser->kode_toko])
            ->postJson(route('harian.bukaBuku', $lapToday->id))
            ->assertStatus(422);

        $this->actingAs($superAdmin, 'admin')
            ->postJson(route('admin.laporan.revokeHq', $lapToday->id), [
                'alasan' => 'Perlu buka buku koreksi',
            ])->assertStatus(200);

        $this->actingAs($storeUser, 'makelaran')
            ->withSession(['kode_toko' => $storeUser->kode_toko])
            ->postJson(route('harian.bukaBuku', $lapToday->id))
            ->assertStatus(200);

        // Selama status open -> ditolak not_closed
        $this->actingAs($superAdmin, 'admin')
            ->postJson(route('admin.scanner.approve'), ['kode' => $kodeToday])
            ->assertStatus(422)
            ->assertJsonPath('status', 'not_closed');

        // Setelah tutup ulang -> kode tetap sama (permanen) dan dapat disetujui kembali
        $lapToday->refresh();
        $this->assertSame($kodeToday, $lapToday->kode);
        $lapToday->update([
            'status' => 'closed',
            'closed_at' => Carbon::now()->addSeconds(5),
        ]);

        $this->actingAs($superAdmin, 'admin')
            ->postJson(route('admin.scanner.approve'), ['kode' => $kodeToday])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }
}
