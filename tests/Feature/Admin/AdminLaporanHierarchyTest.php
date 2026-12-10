<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\User;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\AdminLaporanHierarchyService;
use App\Services\Admin\StoreAreaService;
use App\Services\RiwayatBulananService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class AdminLaporanHierarchyTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function actingAsAuthorizedAdmin(): ?AdminUser
    {
        $admin = AdminUser::where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->whereNotNull('nip')
            ->first();

        if (! $admin) {
            return null;
        }

        $mock = Mockery::mock(AdminAccessService::class);
        $mock->shouldReceive('hasAccess')->andReturn(true);
        $mock->shouldReceive('isSuperAdmin')->andReturn(true);
        $mock->shouldReceive('isAdminArea')->andReturn(false);
        $mock->shouldReceive('clearCache')->andReturnNull();
        $this->app->instance(AdminAccessService::class, $mock);

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    public function test_admin_hierarchy_routes_require_admin_permission(): void
    {
        $storeArea = app(StoreAreaService::class);
        $area = $storeArea->getActiveAreas()->first();
        $store = $storeArea->getActiveRetailStores()->first();

        if (! $area || ! $store) {
            $this->markTestSkipped('Data area/toko aktif tidak tersedia di db_wamb.');
        }

        // Guest ditolak -> redirect ke login
        $this->get(route('admin.laporan.index'))->assertRedirect(route('login'));
        $this->get(route('admin.laporan.area', $area['id']))->assertRedirect(route('login'));
        $this->get(route('admin.laporan.toko', $store['id']))->assertRedirect(route('login'));

        // User toko (guard web saja, bukan guard admin) juga ditolak
        $storeUser = User::whereNotNull('kode_toko')->first();
        if ($storeUser) {
            $this->actingAs($storeUser)
                ->get(route('admin.laporan.area', $area['id']))
                ->assertRedirect(route('login'));
        }

        // Admin tanpa hak akses RBAC -> 403
        $admin = AdminUser::where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->first();

        if ($admin) {
            $deniedMock = Mockery::mock(AdminAccessService::class);
            $deniedMock->shouldReceive('hasAccess')->andReturn(false);
            $deniedMock->shouldReceive('isSuperAdmin')->andReturn(false);
            $deniedMock->shouldReceive('isAdminArea')->andReturn(false);
            $deniedMock->shouldReceive('clearCache')->andReturnNull();
            $this->app->instance(AdminAccessService::class, $deniedMock);

            $this->actingAs($admin, 'admin')
                ->get(route('admin.laporan.index'))
                ->assertRedirect(route('login'));

            $this->actingAs($admin, 'admin')
                ->getJson(route('admin.laporan.index'))
                ->assertStatus(403);
        }
    }

    public function test_level_1_2_3_numbers_match_riwayat_service_and_aggregate_statuses_are_accurate(): void
    {
        if (! $this->actingAsAuthorizedAdmin()) {
            $this->markTestSkipped('Tidak ada user admin aktif di db_wamb.');
        }

        $storeArea = app(StoreAreaService::class);
        $areas = $storeArea->getActiveAreas()->filter(fn ($a) => $a['store_count'] >= 2)->values();

        if ($areas->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 area aktif dengan masing-masing >= 2 toko.');
        }

        $areaA = $areas[0];
        $areaB = $areas[1];
        $storesA = $storeArea->getStoresByAreaId((int) $areaA['id'])->values();
        $storesB = $storeArea->getStoresByAreaId((int) $areaB['id'])->values();

        $tokoA1 = $storesA[0];
        $tokoA2 = $storesA[1];
        $tokoB1 = $storesB[0];

        // Bulan lampau khusus uji (Februari 2024: 29 hari) agar bersih dari transaksi produksi
        $bulanParam = '2024-02';
        $tahun = 2024;
        $bulan = 2;

        // Pastikan bersih untuk toko-toko di areaA dan areaB pada 2024-02 (di dalam transaksi DB yang akan rollback)
        $allTestedCodes = $storesA->pluck('kode_toko')->merge($storesB->pluck('kode_toko'))->all();
        LaporanHarian::whereIn('kode_toko', $allTestedCodes)
            ->whereBetween('tanggal', ['2024-02-01', '2024-02-29'])
            ->delete();

        // Area A - Toko A1:
        // - 2024-02-02: closed + hq_approved_at (Laporan Selesai)
        $lapA1Done = LaporanHarian::create([
            'tanggal' => '2024-02-02',
            'kode_toko' => $tokoA1['kode_toko'],
            'saldo_awal' => 100000,
            'status' => 'closed',
            'hq_approved_at' => now(),
            'hq_approved_by' => 1,
            'hq_approved_name' => 'Audit HO',
        ]);
        Pembelian::create([
            'laporan_harian_id' => $lapA1Done->id,
            'nama_supplier' => 'Supplier A1',
            'harga_total' => 250000,
            'keterangan' => 'Beli cat A1',
        ]);
        $notaA1 = NotaPenjualan::create([
            'laporan_harian_id' => $lapA1Done->id,
            'kode_nota' => 'NT-H-A1-1',
            'status' => 'approved',
        ]);
        NotaItem::create([
            'nota_penjualan_id' => $notaA1->id,
            'nama_barang' => 'Cat A1',
            'qty' => 2,
            'harga_satuan' => 200000,
            'total' => 400000,
        ]);

        // - 2024-02-05: record OPEN tanpa transaksi -> HARUS diabaikan dari progres & tampil "Tanpa Transaksi" di Level 3
        LaporanHarian::create([
            'tanggal' => '2024-02-05',
            'kode_toko' => $tokoA1['kode_toko'],
            'saldo_awal' => 250000,
            'status' => 'open',
        ]);

        // - 2024-02-10: closed tanpa hq_approved_at -> "Menunggu Scan HO" (membuat Toko A1 & Area A berstatus Pending)
        $lapA1WaitHo = LaporanHarian::create([
            'tanggal' => '2024-02-10',
            'kode_toko' => $tokoA1['kode_toko'],
            'saldo_awal' => 250000,
            'status' => 'closed',
        ]);
        $notaA1b = NotaPenjualan::create([
            'laporan_harian_id' => $lapA1WaitHo->id,
            'kode_nota' => 'NT-H-A1-2',
            'status' => 'approved',
        ]);
        NotaItem::create([
            'nota_penjualan_id' => $notaA1b->id,
            'nama_barang' => 'Kuas A1',
            'qty' => 1,
            'harga_satuan' => 50000,
            'total' => 50000,
        ]);

        // - 2024-02-12: open DENGAN transaksi -> "Belum Tutup Buku"
        $lapA1OpenTx = LaporanHarian::create([
            'tanggal' => '2024-02-12',
            'kode_toko' => $tokoA1['kode_toko'],
            'saldo_awal' => 300000,
            'status' => 'open',
        ]);
        Pembelian::create([
            'laporan_harian_id' => $lapA1OpenTx->id,
            'nama_supplier' => 'Supplier A1 Open',
            'harga_total' => 75000,
            'keterangan' => 'Beli amplas',
        ]);

        // Area B - Toko B1: satu-satunya laporan aktif sudah hq_approved -> Area B & Toko B1 berstatus "Laporan Selesai"
        $lapB1Done = LaporanHarian::create([
            'tanggal' => '2024-02-08',
            'kode_toko' => $tokoB1['kode_toko'],
            'saldo_awal' => 0,
            'status' => 'closed',
            'hq_approved_at' => now(),
            'hq_approved_by' => 1,
            'hq_approved_name' => 'Audit HO',
        ]);
        $notaB1 = NotaPenjualan::create([
            'laporan_harian_id' => $lapB1Done->id,
            'kode_nota' => 'NT-H-B1-1',
            'status' => 'approved',
        ]);
        NotaItem::create([
            'nota_penjualan_id' => $notaB1->id,
            'nama_barang' => 'Cat B1',
            'qty' => 1,
            'harga_satuan' => 120000,
            'total' => 120000,
        ]);

        // --- Verifikasi Level 1 (/admin/laporan?bulan=2024-02) ---
        $hierarchyService = app(AdminLaporanHierarchyService::class);
        $monthMeta = $hierarchyService->resolveMonth($bulanParam);
        $level1Data = $hierarchyService->getAreaSummary($monthMeta);

        $rowA = collect($level1Data['rows'])->firstWhere('area_id', $areaA['id']);
        $rowB = collect($level1Data['rows'])->firstWhere('area_id', $areaB['id']);

        $this->assertNotNull($rowA);
        $this->assertSame(4, $rowA['active_reports']); // 02-02 (done) + 02-05 (open nihil tetap dihitung sesuai SOP) + 02-10 (closed) + 02-12 (open w/ tx)
        $this->assertSame(1, $rowA['completed_reports']);
        $this->assertSame('Pending', $rowA['status_label']);
        $this->assertSame('1 dari 4 laporan selesai', $rowA['progress_label']);

        $this->assertNotNull($rowB);
        $this->assertSame(1, $rowB['active_reports']);
        $this->assertSame(1, $rowB['completed_reports']);
        $this->assertSame('Laporan Selesai', $rowB['status_label']);

        // Render HTTP Level 1: pastikan tidak menampilkan angka keuangan Rp
        $resL1 = $this->get(route('admin.laporan.index', ['bulan' => $bulanParam]));
        $resL1->assertStatus(200);
        $resL1->assertSee('Februari 2024');
        $resL1->assertSee($areaA['nama_area']);
        $resL1->assertSee('1 dari 4 laporan selesai');
        $resL1->assertDontSee('Rp 450.000');

        // --- Verifikasi Level 2 (/admin/laporan/area/{areaId}?bulan=2024-02) ---
        $level2Data = $hierarchyService->getAreaStoresSummary((int) $areaA['id'], $monthMeta);
        $rowTokoA1 = collect($level2Data['rows'])->firstWhere('store_id', $tokoA1['id']);
        $rowTokoA2 = collect($level2Data['rows'])->firstWhere('store_id', $tokoA2['id']);

        $this->assertNotNull($rowTokoA1);
        $this->assertSame(450000.0, $rowTokoA1['total_penjualan']); // 400k + 50k
        $this->assertSame(325000.0, $rowTokoA1['total_pembelian']); // 250k + 75k
        $this->assertSame(125000.0, $rowTokoA1['laba_rugi']);
        $this->assertSame('Pending', $rowTokoA1['status_label']);

        // Toko A2 tanpa laporan aktif -> status "-"
        $this->assertNotNull($rowTokoA2);
        $this->assertSame('-', $rowTokoA2['status_label']);

        $resL2 = $this->get(route('admin.laporan.area', ['areaId' => $areaA['id'], 'bulan' => $bulanParam]));
        $resL2->assertStatus(200);
        $resL2->assertSee($tokoA1['store_call']);
        $resL2->assertSee('450.000');
        $resL2->assertSee('325.000');
        $resL2->assertSee(route('admin.laporan.toko', ['storeId' => $tokoA1['id'], 'bulan' => $bulanParam]));

        // --- Verifikasi Level 3 (/admin/laporan/toko/{storeId}?bulan=2024-02) IDENTIK 100% dengan RiwayatBulananService ---
        $riwayatService = app(RiwayatBulananService::class);
        $storeRiwayat = $riwayatService->getMonthlyData($tahun, $bulan, $tokoA1['kode_toko'], $tokoA1['nama_toko'], null, false);
        $level3Data = $hierarchyService->getStoreDailySummary((int) $tokoA1['id'], $monthMeta);

        // Semua 29 hari di Februari 2024 harus tampil (termasuk hari tanpa record DB!)
        $this->assertCount(29, $level3Data['days']);
        $this->assertCount(29, $storeRiwayat['dailySummaries']);

        // Total bulanan HARUS identik 100%
        $this->assertSame($storeRiwayat['totalPembelianBulan'], $level3Data['totals']['total_pembelian']);
        $this->assertSame($storeRiwayat['totalPenjualanBulan'], $level3Data['totals']['total_penjualan']);
        $this->assertSame($storeRiwayat['totalLabaRugiBulan'], $level3Data['totals']['total_laba_rugi']);
        $this->assertSame($storeRiwayat['totalSetorLabaBulan'], $level3Data['totals']['total_setor_laba']);
        $this->assertSame($storeRiwayat['totalSetorModalBulan'], $level3Data['totals']['total_setor_modal']);
        $this->assertSame($storeRiwayat['totalPembulatanBulan'], $level3Data['totals']['total_pembulatan']);
        $this->assertSame($storeRiwayat['saldoAkhirBulan'], $level3Data['totals']['saldo_akhir']);

        // Angka per hari HARUS identik 100%
        foreach ($level3Data['days'] as $idx => $adminDay) {
            $storeDay = $storeRiwayat['dailySummaries'][$idx];
            $this->assertSame($storeDay['saldo_awal'], $adminDay['saldo_awal']);
            $this->assertSame($storeDay['total_beli'], $adminDay['total_beli']);
            $this->assertSame($storeDay['total_jual'], $adminDay['total_jual']);
            $this->assertSame($storeDay['laba_rugi'], $adminDay['laba_rugi']);
            $this->assertSame($storeDay['saldo_akhir'], $adminDay['saldo_akhir']);
        }

        // Cek status per hari spesifik di Level 3
        $daysByDate = collect($level3Data['days'])->keyBy('tanggal_raw');
        // 01/02/2024 berada sebelum laporan pertama Toko A1 (02/02/2024) -> Sistem Belum Digunakan
        $this->assertSame('before_system', $daysByDate['2024-02-01']['status_key']);
        $this->assertSame('Sistem Belum Digunakan', $daysByDate['2024-02-01']['status_label']);
        $this->assertNull($daysByDate['2024-02-01']['detail_url']); // Tidak ada record DB -> tanpa tombol Detail

        // 03/02/2024 berada setelah laporan pertama Toko A1 namun tidak ada record DB -> Tanpa Transaksi
        $this->assertSame('no_tx', $daysByDate['2024-02-03']['status_key']);
        $this->assertSame('Tanpa Transaksi', $daysByDate['2024-02-03']['status_label']);
        $this->assertNull($daysByDate['2024-02-03']['detail_url']);

        $this->assertSame('Laporan Selesai', $daysByDate['2024-02-02']['status_label']);
        $this->assertSame(route('admin.laporan.show', $lapA1Done->id), $daysByDate['2024-02-02']['detail_url']);

        $this->assertSame('Belum Tutup Laporan', $daysByDate['2024-02-05']['status_label']); // record open nihil tetap Belum Tutup Laporan (selaras SOP & Monitoring)
        $this->assertSame(route('admin.laporan.show', $daysByDate['2024-02-05']['id']), $daysByDate['2024-02-05']['detail_url']);

        $this->assertSame('Menunggu Scan HO', $daysByDate['2024-02-10']['status_label']);
        $this->assertSame('Belum Tutup Laporan', $daysByDate['2024-02-12']['status_label']);

        $resL3 = $this->get(route('admin.laporan.toko', ['storeId' => $tokoA1['id'], 'bulan' => $bulanParam]));
        $resL3->assertStatus(200);
        $resL3->assertSee('01/02/2024');
        $resL3->assertSee('29/02/2024');
        $resL3->assertSee('Sistem Belum Digunakan');
        $resL3->assertSee('Tanpa Transaksi');
        $resL3->assertSee('Laporan Selesai');
        $resL3->assertSee('Menunggu Scan HO');
        $resL3->assertSee('Belum Tutup Laporan');
        $resL3->assertSee('Setor laba (Februari)');
        $resL3->assertSee('Setor modal (Februari)');
        $resL3->assertSee('Pembulatan (Februari)');
    }

    public function test_level_1_and_level_2_use_constant_query_count_without_n_plus_1(): void
    {
        if (! $this->actingAsAuthorizedAdmin()) {
            $this->markTestSkipped('Tidak ada user admin aktif di db_wamb.');
        }

        $storeArea = app(StoreAreaService::class);
        $areas = $storeArea->getActiveAreas()->filter(fn ($a) => $a['store_count'] >= 3)->values();
        if ($areas->isEmpty()) {
            $this->markTestSkipped('Butuh minimal 1 area dengan >= 3 toko.');
        }

        $area = $areas[0];
        $stores = $storeArea->getStoresByAreaId((int) $area['id'])->take(4)->values();

        // Warm cache db_wamb
        $storeArea->getActiveAreas();
        $storeArea->getActiveRetailStores();

        $service = app(AdminLaporanHierarchyService::class);
        $month = $service->resolveMonth('2024-03');

        // Buat laporan di 1 toko dulu
        $lap1 = LaporanHarian::create([
            'tanggal' => '2024-03-01',
            'kode_toko' => $stores[0]['kode_toko'],
            'saldo_awal' => 0,
            'status' => 'closed',
        ]);
        Pembelian::create([
            'laporan_harian_id' => $lap1->id,
            'nama_supplier' => 'Sup 1',
            'harga_total' => 10000,
            'keterangan' => 'Uji Q1',
        ]);

        DB::connection('db_makelaran')->flushQueryLog();
        DB::connection('db_makelaran')->enableQueryLog();
        $service->getAreaSummary($month);
        $qCountL1Before = count(DB::connection('db_makelaran')->getQueryLog());

        DB::connection('db_makelaran')->flushQueryLog();
        $service->getAreaStoresSummary((int) $area['id'], $month);
        $qCountL2Before = count(DB::connection('db_makelaran')->getQueryLog());

        // Tambahkan laporan di 3 toko lain (total 4 toko berbeda)
        for ($i = 1; $i < $stores->count(); $i++) {
            $lap = LaporanHarian::create([
                'tanggal' => '2024-03-0'.($i + 1),
                'kode_toko' => $stores[$i]['kode_toko'],
                'saldo_awal' => 0,
                'status' => 'closed',
            ]);
            Pembelian::create([
                'laporan_harian_id' => $lap->id,
                'nama_supplier' => 'Sup '.$i,
                'harga_total' => 20000,
                'keterangan' => 'Uji Q'.$i,
            ]);
        }

        DB::connection('db_makelaran')->flushQueryLog();
        $service->getAreaSummary($month);
        $qCountL1After = count(DB::connection('db_makelaran')->getQueryLog());

        DB::connection('db_makelaran')->flushQueryLog();
        $service->getAreaStoresSummary((int) $area['id'], $month);
        $qCountL2After = count(DB::connection('db_makelaran')->getQueryLog());
        DB::connection('db_makelaran')->disableQueryLog();

        // Jumlah query pada db_makelaran WAJIB konstan (<= 3 query, tidak bertambah saat jumlah toko bertambah)
        $this->assertLessThanOrEqual(3, $qCountL1Before);
        $this->assertSame($qCountL1Before, $qCountL1After);
        $this->assertLessThanOrEqual(3, $qCountL2Before);
        $this->assertSame($qCountL2Before, $qCountL2After);
    }

    public function test_level_1_area_list_paginates_10_areas_by_default_and_preserves_month_and_search(): void
    {
        if (! $this->actingAsAuthorizedAdmin()) {
            $this->markTestSkipped('Tidak ada user admin aktif di db_wamb.');
        }

        $storeArea = app(StoreAreaService::class);
        $areas = $storeArea->getActiveAreas()->values();
        if ($areas->count() <= 10) {
            $this->markTestSkipped('Butuh > 10 area aktif di db_wamb untuk menguji pagination.');
        }

        $bulanParam = '2024-02';

        // Halaman 1 default hanya menampilkan 10 area
        $page1 = $this->get(route('admin.laporan.index', ['bulan' => $bulanParam]));
        $page1->assertStatus(200);
        $this->assertSame(10, substr_count((string) $page1->getContent(), 'data-area-row="1"'));
        $page1->assertSee($areas[0]['nama_area']);
        $page1->assertSee('bulan=2024-02');
        $page1->assertSee('page=2');

        // Halaman 2 menampilkan sisa area (area ke-11 dst)
        $page2 = $this->get(route('admin.laporan.index', ['bulan' => $bulanParam, 'page' => 2]));
        $page2->assertStatus(200);
        $expectedPage2Count = min(10, $areas->count() - 10);
        $this->assertSame($expectedPage2Count, substr_count((string) $page2->getContent(), 'data-area-row="1"'));
        $page2->assertSee($areas[10]['nama_area']);

        // Pencarian ?q= mampu menemukan area yang berada di halaman 2
        $searchRes = $this->get(route('admin.laporan.index', [
            'bulan' => $bulanParam,
            'q' => $areas[10]['nama_area'],
        ]));
        $searchRes->assertStatus(200);
        $searchRes->assertSee($areas[10]['nama_area']);

        // Opsi per_page=25 menampilkan seluruh area bila <= 25
        $perPage25 = $this->get(route('admin.laporan.index', [
            'bulan' => $bulanParam,
            'per_page' => 25,
        ]));
        $perPage25->assertStatus(200);
        $this->assertSame(min(25, $areas->count()), substr_count((string) $perPage25->getContent(), 'data-area-row="1"'));
    }

    public function test_level_2_store_list_paginates_10_stores_by_default_while_level_3_remains_unpaginated(): void
    {
        if (! $this->actingAsAuthorizedAdmin()) {
            $this->markTestSkipped('Tidak ada user admin aktif di db_wamb.');
        }

        $storeArea = app(StoreAreaService::class);
        $bigArea = $storeArea->getActiveAreas()->first(fn ($a) => $a['store_count'] > 10);
        if (! $bigArea) {
            $this->markTestSkipped('Butuh minimal 1 area dengan > 10 toko aktif untuk menguji pagination Level 2.');
        }

        $stores = $storeArea->getStoresByAreaId((int) $bigArea['id'])->values();
        $bulanParam = '2024-02';

        // Level 2 halaman 1 default menampilkan 10 toko
        $page1 = $this->get(route('admin.laporan.area', ['areaId' => $bigArea['id'], 'bulan' => $bulanParam]));
        $page1->assertStatus(200);
        $this->assertSame(10, substr_count((string) $page1->getContent(), 'data-store-row="1"'));
        $page1->assertSee($stores[0]['store_call']);
        $page1->assertSee('bulan=2024-02');
        $page1->assertSee('page=2');

        // Level 2 halaman 2 menampilkan sisa toko (toko ke-11 dst)
        $page2 = $this->get(route('admin.laporan.area', ['areaId' => $bigArea['id'], 'bulan' => $bulanParam, 'page' => 2]));
        $page2->assertStatus(200);
        $expectedPage2Count = min(10, $stores->count() - 10);
        $this->assertSame($expectedPage2Count, substr_count((string) $page2->getContent(), 'data-store-row="1"'));
        $page2->assertSee($stores[10]['store_call']);

        // Pencarian ?q= mampu menemukan toko di halaman 2
        $searchRes = $this->get(route('admin.laporan.area', [
            'areaId' => $bigArea['id'],
            'bulan' => $bulanParam,
            'q' => $stores[10]['kode_toko'],
        ]));
        $searchRes->assertStatus(200);
        $searchRes->assertSee($stores[10]['store_call']);

        // Level 3 (daftar hari/transaksi) TIDAK dipaginasi — semua 29 hari Februari 2024 tampil sekaligus
        $level3 = $this->get(route('admin.laporan.toko', ['storeId' => $stores[0]['id'], 'bulan' => $bulanParam]));
        $level3->assertStatus(200);
        $level3->assertSee('01/02/2024');
        $level3->assertSee('15/02/2024');
        $level3->assertSee('29/02/2024');
        $level3->assertDontSee('Navigasi halaman');
    }
}
