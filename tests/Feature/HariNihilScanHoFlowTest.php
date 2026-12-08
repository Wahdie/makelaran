<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\User;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\AdminLaporanHierarchyService;
use App\Services\Admin\StoreAreaService;
use App\Services\DocumentSecurityService;
use App\Services\SupervisorAuthService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class HariNihilScanHoFlowTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    public function test_nil_day_closed_by_deputy_or_kepala_toko_prints_valid_barcode_scans_at_ho_and_progresses_level_1_to_3(): void
    {
        $storeArea = app(StoreAreaService::class);
        $storeMeta = $storeArea->getActiveRetailStores()->first();
        $this->assertNotNull($storeMeta, 'Minimal 1 toko aktif diperlukan.');

        $storeUser = User::where('kode_toko', $storeMeta['kode_toko'])->first();
        $this->assertNotNull($storeUser);

        $superAdmin = AdminUser::active()->whereNotNull('nip')->where('nip', '!=', '')->first();
        $this->assertNotNull($superAdmin);

        // Gunakan 2 hari terakhir di bulan terisolasi (29–30 Juni 2024) yang bersih dari data lain untuk toko uji ini
        $bulan = '2024-06';
        $tglDeputy = '2024-06-29';
        $tglKplToko = '2024-06-30';
        LaporanHarian::where('kode_toko', $storeMeta['kode_toko'])
            ->whereBetween('tanggal', ['2024-06-01', '2024-06-30'])
            ->delete();
        LaporanHarian::where('kode_toko', $storeMeta['kode_toko'])
            ->where('tanggal', '<', '2024-06-01')
            ->delete();

        // Buat 2 hari nihil (0 pembelian, 0 nota, 0 modal/setor/pembulatan) berstatus open
        $lapDeputy = LaporanHarian::create([
            'tanggal' => $tglDeputy,
            'kode_toko' => $storeMeta['kode_toko'],
            'saldo_awal' => 500_000,
            'pinjam_modal_kasir' => 0,
            'tambahan_modal' => 0,
            'setor_laba_mkl' => 0,
            'setor_modal_mkl' => 0,
            'pembulatan' => 0,
            'status' => 'open',
        ]);
        $lapKplToko = LaporanHarian::create([
            'tanggal' => $tglKplToko,
            'kode_toko' => $storeMeta['kode_toko'],
            'saldo_awal' => 500_000,
            'pinjam_modal_kasir' => 0,
            'tambahan_modal' => 0,
            'setor_laba_mkl' => 0,
            'setor_modal_mkl' => 0,
            'pembulatan' => 0,
            'status' => 'open',
        ]);

        $this->assertFalse($lapDeputy->hasAnyTransaction());
        $this->assertFalse($lapKplToko->hasAnyTransaction());

        $storeSession = [
            'kode_toko' => $storeUser->kode_toko,
            'nama_toko' => $storeUser->nama_toko,
            'store_call' => $storeUser->store_call ?? $storeUser->nama_toko,
            'kode_toko_str' => $storeUser->kode_toko_str ?? 'TST',
        ];

        $hierarchy = app(AdminLaporanHierarchyService::class);
        $monthMeta = $hierarchy->resolveMonth($bulan);

        // TAHAP 1: Saat masih open -> Level 3 = "Belum Tutup Laporan", Level 2 progres = 0 dari 2
        $l3Open = collect($hierarchy->getStoreDailySummary((int) $storeMeta['id'], $monthMeta)['days'])->keyBy('tanggal_raw');
        $this->assertSame('open', $l3Open[$tglDeputy]['status_key']);
        $this->assertSame('Belum Tutup Laporan', $l3Open[$tglDeputy]['status_label']);
        $this->assertSame('Belum Tutup Laporan', $l3Open[$tglKplToko]['status_label']);

        $l2Open = collect($hierarchy->getAreaStoresSummary((int) $storeMeta['area_id'], $monthMeta)['rows'])
            ->firstWhere('kode_toko', $storeMeta['kode_toko']);
        $this->assertSame(2, $l2Open['active_reports']);
        $this->assertSame(0, $l2Open['completed_reports']);
        $this->assertSame('Pending', $l2Open['status_label']);

        // Cetak barcode sebelum tutup laporan ditolak (403)
        $this->actingAs($storeUser, 'makelaran')
            ->withSession($storeSession)
            ->get(route('harian.printBarcode', ['tanggal' => $tglDeputy]))
            ->assertStatus(403);

        // Mock SupervisorAuthService: kasir valid; hari 1 ditutup Deputy (allowDeputy=true), hari 2 ditutup Kepala Toko
        $supMock = Mockery::mock(SupervisorAuthService::class);
        $supMock->shouldReceive('verifyKasir')->andReturn([
            'success' => true,
            'message' => 'OK',
            'user' => (object) ['id' => 91001, 'nip' => '91001', 'nama' => 'Kasir Nihil Uji'],
        ]);
        $supMock->shouldReceive('verify')
            ->with('91002', 'secret', $storeMeta['kode_toko'], true)
            ->once()
            ->andReturn([
                'success' => true,
                'message' => 'Verifikasi berhasil sebagai Deputy.',
                'user' => (object) ['id' => 91002, 'nip' => '91002', 'nama' => 'Deputy Nihil Uji'],
                'role' => 'Deputy',
            ]);
        $supMock->shouldReceive('verify')
            ->with('91003', 'secret', $storeMeta['kode_toko'], true)
            ->once()
            ->andReturn([
                'success' => true,
                'message' => 'Verifikasi berhasil sebagai Kepala Toko.',
                'user' => (object) ['id' => 91003, 'nip' => '91003', 'nama' => 'Kepala Toko Nihil Uji'],
                'role' => 'Kepala Toko',
            ]);
        $this->app->instance(SupervisorAuthService::class, $supMock);

        // TAHAP 2: Tutup kedua hari nihil (hari 1 via Deputy, hari 2 via Kepala Toko)
        $this->actingAs($storeUser, 'makelaran')->withSession($storeSession)
            ->postJson(route('harian.verifyKasir', $lapDeputy->id), ['nip' => '91001', 'password' => 'secret'])
            ->assertStatus(200);
        $this->actingAs($storeUser, 'makelaran')->withSession($storeSession)
            ->postJson(route('harian.tutupBuku', $lapDeputy->id), ['nip' => '91002', 'password' => 'secret'])
            ->assertStatus(200);

        $this->actingAs($storeUser, 'makelaran')->withSession($storeSession)
            ->postJson(route('harian.verifyKasir', $lapKplToko->id), ['nip' => '91001', 'password' => 'secret'])
            ->assertStatus(200);
        $this->actingAs($storeUser, 'makelaran')->withSession($storeSession)
            ->postJson(route('harian.tutupBuku', $lapKplToko->id), ['nip' => '91003', 'password' => 'secret'])
            ->assertStatus(200);

        $lapDeputy->refresh();
        $lapKplToko->refresh();
        $this->assertTrue($lapDeputy->isClosed());
        $this->assertTrue($lapKplToko->isClosed());

        // Cetak barcode kedua hari nihil -> 200 & memuat payload QR valid `MKLR1|{id}|{token}`
        $payloadDeputy = DocumentSecurityService::generateQrPayload($lapDeputy);
        $payloadKpl = DocumentSecurityService::generateQrPayload($lapKplToko);

        $this->actingAs($storeUser, 'makelaran')->withSession($storeSession)
            ->get(route('harian.printBarcode', ['tanggal' => $tglDeputy]))
            ->assertStatus(200)
            ->assertSee($payloadDeputy, false);

        $this->actingAs($storeUser, 'makelaran')->withSession($storeSession)
            ->get(route('harian.printBarcode', ['tanggal' => $tglKplToko]))
            ->assertStatus(200)
            ->assertSee($payloadKpl, false);

        // Level 3 setelah tutup laporan (sebelum scan HO) -> "Menunggu Scan HO"
        $l3Closed = collect($hierarchy->getStoreDailySummary((int) $storeMeta['id'], $monthMeta)['days'])->keyBy('tanggal_raw');
        $this->assertSame('waiting_ho', $l3Closed[$tglDeputy]['status_key']);
        $this->assertSame('Menunggu Scan HO', $l3Closed[$tglDeputy]['status_label']);
        $this->assertSame('waiting_ho', $l3Closed[$tglKplToko]['status_key']);
        $this->assertSame('Menunggu Scan HO', $l3Closed[$tglKplToko]['status_label']);

        // TAHAP 3: Scanner HO menerima kedua hari nihil (Setor Laba = 0) & mengisi hq_approved_*
        auth('makelaran')->logout();
        $accessMock = Mockery::mock(AdminAccessService::class);
        $accessMock->shouldReceive('hasAccess')->andReturn(true);
        $accessMock->shouldReceive('isSuperAdmin')->andReturn(true);
        $accessMock->shouldReceive('isAreaManager')->andReturn(false);
        $accessMock->shouldReceive('clearCache')->andReturnNull();
        $this->app->instance(AdminAccessService::class, $accessMock);

        $this->actingAs($superAdmin, 'admin')
            ->postJson(route('admin.scanner.approve'), ['payload' => $payloadDeputy, 'source' => 'usb'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->actingAs($superAdmin, 'admin')
            ->postJson(route('admin.scanner.approve'), ['payload' => $payloadKpl, 'source' => 'usb'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $lapDeputy->refresh();
        $lapKplToko->refresh();
        $this->assertNotNull($lapDeputy->hq_approved_at);
        $this->assertSame((int) $superAdmin->id, (int) $lapDeputy->hq_approved_by);
        $this->assertNotNull($lapKplToko->hq_approved_at);

        // Level 3 setelah scan HO -> "Laporan Selesai" (baik di service maupun render halaman HTTP)
        $l3Done = collect($hierarchy->getStoreDailySummary((int) $storeMeta['id'], $monthMeta)['days'])->keyBy('tanggal_raw');
        $this->assertSame('completed', $l3Done[$tglDeputy]['status_key']);
        $this->assertSame('Laporan Selesai', $l3Done[$tglDeputy]['status_label']);
        $this->assertSame('completed', $l3Done[$tglKplToko]['status_key']);
        $this->assertSame('Laporan Selesai', $l3Done[$tglKplToko]['status_label']);

        // Level 2 & Level 1 progres menghitung kedua hari nihil sebagai selesai -> "2 dari 2 laporan selesai" & "Laporan Selesai"
        $l2Done = collect($hierarchy->getAreaStoresSummary((int) $storeMeta['area_id'], $monthMeta)['rows'])
            ->firstWhere('kode_toko', $storeMeta['kode_toko']);
        $this->assertSame(2, $l2Done['active_reports']);
        $this->assertSame(2, $l2Done['completed_reports']);
        $this->assertSame('2 dari 2 laporan selesai', $l2Done['progress_label']);
        $this->assertSame('Laporan Selesai', $l2Done['status_label']);

        $l1Done = collect($hierarchy->getAreaSummary($monthMeta)['rows'])
            ->firstWhere('area_id', (int) $storeMeta['area_id']);
        $this->assertGreaterThanOrEqual(2, $l1Done['active_reports']);
        $this->assertGreaterThanOrEqual(2, $l1Done['completed_reports']);

        // Pastikan halaman HTTP Level 3 merender status "Laporan Selesai"
        $this->actingAs($superAdmin, 'admin')
            ->get(route('admin.laporan.toko', ['storeId' => $storeMeta['id'], 'bulan' => $bulan]))
            ->assertStatus(200)
            ->assertSee('Laporan Selesai');

        $this->assertTrue(DB::connection('db_makelaran')->transactionLevel() >= 1);
    }
}
