<?php

namespace Tests\Feature\Admin;

use App\Http\Requests\Admin\AdminReportFilterRequest;
use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\StoreAreaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class AdminReportQueryServiceTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Hanya transaksi pada db_makelaran; db_wamb bersifat strictly read-only.
     *
     * @var array<int, string>
     */
    protected array $connectionsToTransact = ['db_makelaran'];

    /**
     * Helper membuat laporan harian + pembelian (termasuk soft-delete opsional) + nota & item.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function seedLaporan(
        string $kodeToko,
        string $tanggal,
        float $pembelianAktif,
        float $penjualanAktif,
        float $pembelianSoftDeleted = 0.0,
        string $status = 'open',
        array $overrides = []
    ): LaporanHarian {
        $laporan = LaporanHarian::create(array_merge([
            'tanggal' => $tanggal,
            'kode_toko' => $kodeToko,
            'saldo_awal' => 1_000_000,
            'pinjam_modal_kasir' => 100_000,
            'tambahan_modal' => 50_000,
            'setor_laba_mkl' => 25_000,
            'setor_modal_mkl' => 10_000,
            'pembulatan' => 500,
            'status' => $status,
            'closed_at' => $status === 'closed' ? now() : null,
            'closed_by_nip' => $status === 'closed' ? '10001' : null,
            'closed_by_name' => $status === 'closed' ? 'Kepala Toko Uji' : null,
        ], $overrides));

        if ($pembelianAktif > 0) {
            Pembelian::create([
                'laporan_harian_id' => $laporan->id,
                'nama_supplier' => 'Supplier Aktif',
                'harga_total' => $pembelianAktif,
            ]);
        }

        if ($pembelianSoftDeleted > 0) {
            $deleted = Pembelian::create([
                'laporan_harian_id' => $laporan->id,
                'nama_supplier' => 'Supplier Dihapus',
                'harga_total' => $pembelianSoftDeleted,
            ]);
            $deleted->delete();
        }

        if ($penjualanAktif > 0) {
            $nota = NotaPenjualan::create([
                'laporan_harian_id' => $laporan->id,
                'kode_nota' => 'NT-T-'.$laporan->id.'-'.substr(uniqid(), -4),
                'status' => $status === 'closed' ? 'approved' : 'pending',
                'kasir' => 'Kasir Uji',
            ]);

            NotaItem::create([
                'nota_penjualan_id' => $nota->id,
                'nama_barang' => 'Cat Tembok Uji',
                'qty' => 2,
                'satuan' => 'kaleng',
                'harga_satuan' => $penjualanAktif / 2,
                'total' => $penjualanAktif,
            ]);
        }

        return $laporan;
    }

    /**
     * Validasi array input memakai AdminReportFilterRequest untuk unit/feature testing.
     *
     * @param  array<string, mixed>  $input
     * @return \Illuminate\Validation\Validator
     */
    protected function validateFilterInput(array $input)
    {
        $request = AdminReportFilterRequest::create('/admin/laporan', 'GET', $input);
        $request->setContainer($this->app);

        $method = new \ReflectionMethod($request, 'prepareForValidation');
        $method->invoke($request);

        $validator = Validator::make($request->all(), $request->rules(), $request->messages());
        $request->withValidator($validator);

        return $validator;
    }

    public function test_store_area_service_loads_only_active_retail_stores_and_caches_result(): void
    {
        Cache::flush();
        $service = app(StoreAreaService::class);

        $stores = $service->getActiveRetailStores();
        $areas = $service->getActiveAreas();

        $this->assertNotEmpty($stores);
        $this->assertNotEmpty($areas);

        // Pastikan tidak ada gudang (status_toko=2) atau kantor (status_toko=3) dalam katalog
        $nonRetailCodes = DB::connection('db_wamb')
            ->table('store')
            ->whereIn('status_toko', [2, 3])
            ->whereNotNull('kode_toko')
            ->pluck('kode_toko')
            ->all();

        $catalogCodes = $stores->pluck('kode_toko')->all();
        foreach ($nonRetailCodes as $code) {
            $this->assertNotContains($code, $catalogCodes);
        }

        // Panggilan kedua harus membaca dari cache (0 query ke db_wamb)
        DB::connection('db_wamb')->flushQueryLog();
        DB::connection('db_wamb')->enableQueryLog();
        $cachedStores = $service->getActiveRetailStores();
        $wambQueries = DB::connection('db_wamb')->getQueryLog();
        DB::connection('db_wamb')->disableQueryLog();

        $this->assertCount($stores->count(), $cachedStores);
        $this->assertCount(0, $wambQueries);
    }

    public function test_store_area_service_intersects_stores_strictly_within_selected_area(): void
    {
        $service = app(StoreAreaService::class);
        $areas = $service->getActiveAreas();

        if ($areas->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 area aktif di db_wamb.');
        }

        $areaA = $areas[0]['kode_area'];
        $areaB = $areas[1]['kode_area'];

        $storeInA = $service->getStoresByArea($areaA)->first();
        $storeInB = $service->getStoresByArea($areaB)->first();

        $resolved = $service->resolveFilteredStoreCodes($areaA, [
            $storeInA['kode_toko'],
            $storeInB['kode_toko'],
        ]);

        // Store dari areaB tidak boleh lolos saat areaA dipilih
        $this->assertSame([$storeInA['kode_toko']], $resolved);
    }

    public function test_multi_area_selection_filters_stores_and_validates_correctly(): void
    {
        $service = app(StoreAreaService::class);
        $areas = $service->getActiveAreas();

        if ($areas->count() < 3) {
            $this->markTestSkipped('Butuh minimal 3 area aktif di db_wamb.');
        }

        $areaA = $areas[0]['kode_area'];
        $areaB = $areas[1]['kode_area'];
        $areaC = $areas[2]['kode_area'];

        $storeInA = $service->getStoresByArea($areaA)->first();
        $storeInB = $service->getStoresByArea($areaB)->first();
        $storeInC = $service->getStoresByArea($areaC)->first();

        // Multi-area [A, B] menerima toko dari A dan B, tetapi menolak toko dari C
        $resolved = $service->resolveFilteredStoreCodes([$areaA, $areaB], [
            $storeInA['kode_toko'],
            $storeInB['kode_toko'],
            $storeInC['kode_toko'],
        ]);

        $this->assertSame([$storeInA['kode_toko'], $storeInB['kode_toko']], $resolved);

        // Validasi FormRequest menerima array areas[] yang valid dan menolak bila ada 1 area tak dikenal
        $today = Carbon::today()->format('Y-m-d');
        $validMulti = $this->validateFilterInput([
            'periode' => 'harian',
            'tanggal' => $today,
            'areas' => [$areaA, $areaB],
        ]);
        $this->assertFalse($validMulti->fails());

        $invalidMulti = $this->validateFilterInput([
            'periode' => 'harian',
            'tanggal' => $today,
            'areas' => [$areaA, '__AREA_INVALID_MULTI__'],
        ]);
        $this->assertTrue($invalidMulti->fails());
        $this->assertArrayHasKey('area', $invalidMulti->errors()->toArray());
    }

    public function test_filter_request_rejects_future_dates_reversed_range_and_unknown_area(): void
    {
        $tomorrow = Carbon::tomorrow()->format('Y-m-d');
        $today = Carbon::today()->format('Y-m-d');

        // 1. Tanggal harian masa depan ditolak
        $v1 = $this->validateFilterInput([
            'periode' => 'harian',
            'tanggal' => $tomorrow,
        ]);
        $this->assertTrue($v1->fails());
        $this->assertArrayHasKey('tanggal', $v1->errors()->toArray());

        // 2. Rentang tanggal terbalik ditolak
        $v2 = $this->validateFilterInput([
            'periode' => 'rentang',
            'tanggal_mulai' => $today,
            'tanggal_selesai' => Carbon::yesterday()->format('Y-m-d'),
        ]);
        $this->assertTrue($v2->fails());
        $this->assertArrayHasKey('tanggal_selesai', $v2->errors()->toArray());

        // 3. Area tidak valid ditolak
        $v3 = $this->validateFilterInput([
            'periode' => 'harian',
            'tanggal' => $today,
            'area' => '__AREA_INVALID_XYZ__',
        ]);
        $this->assertTrue($v3->fails());
        $this->assertArrayHasKey('area', $v3->errors()->toArray());

        // 4. Filter valid diterima
        $v4 = $this->validateFilterInput([
            'periode' => 'harian',
            'tanggal' => $today,
            'status' => 'closed',
        ]);
        $this->assertFalse($v4->fails());
    }

    public function test_filters_soft_delete_exclusion_footer_totals_and_parity_with_store_formula(): void
    {
        $storeArea = app(StoreAreaService::class);
        $areas = $storeArea->getActiveAreas();
        if ($areas->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 area aktif di db_wamb.');
        }

        $areaA = $areas[0]['kode_area'];
        $areaB = $areas[1]['kode_area'];

        $storesA = $storeArea->getStoresByArea($areaA);
        $storesB = $storeArea->getStoresByArea($areaB);
        if ($storesA->count() < 2 || $storesB->count() < 1) {
            $this->markTestSkipped('Area sampel membutuhkan minimal 2 toko di Area A dan 1 toko di Area B.');
        }

        $tokoA1 = $storesA[0]['kode_toko'];
        $tokoA2 = $storesA[1]['kode_toko'];
        $tokoB1 = $storesB[0]['kode_toko'];

        // Tanggal uji historis terisolasi agar tidak bertabrakan dengan data seeder 2026
        $tgl1 = '2024-02-10';
        $tgl2 = '2024-02-11';

        $lapA1 = $this->seedLaporan($tokoA1, $tgl1, 200_000, 350_000, 999_999, 'closed');
        $lapA2 = $this->seedLaporan($tokoA2, $tgl1, 150_000, 100_000, 50_000, 'open');
        $lapA1Day2 = $this->seedLaporan($tokoA1, $tgl2, 80_000, 120_000, 0, 'closed');
        $this->seedLaporan($tokoB1, $tgl1, 500_000, 900_000, 0, 'closed');

        $queryService = app(AdminReportQueryService::class);

        // 1. Uji filter Area A + rentang tanggal + status all
        $filtersAreaA = [
            'periode' => 'rentang',
            'start_date' => $tgl1,
            'end_date' => $tgl2,
            'monitoring_date' => $tgl2,
            'area' => $areaA,
            'stores' => [$tokoA1, $tokoA2],
            'status' => 'all',
            'sort' => 'tanggal',
            'dir' => 'asc',
            'per_page' => 2, // paksa 2 halaman (total 3 baris)
        ];

        $paginated = $queryService->getPaginatedLaporan($filtersAreaA);
        $this->assertSame(3, $paginated['paginator']->total());
        $this->assertCount(2, $paginated['paginator']->items());

        // Cek total halaman = penjumlahan tepat baris pada halaman 1
        $itemsPage1 = collect($paginated['paginator']->items());
        $this->assertSame($itemsPage1->sum('total_pembelian'), $paginated['page_totals']['total_pembelian']);
        $this->assertSame($itemsPage1->sum('total_penjualan'), $paginated['page_totals']['total_penjualan']);
        $this->assertSame($itemsPage1->sum('laba_rugi'), $paginated['page_totals']['laba_rugi']);
        $this->assertSame($itemsPage1->sum('saldo_akhir'), $paginated['page_totals']['saldo_akhir']);

        // Cek total keseluruhan seluruh filter (pembelian soft-deleted 999.999 & 50.000 TIDAK terhitung!)
        $expectedTotalBeli = 200_000.0 + 150_000.0 + 80_000.0; // 430.000
        $expectedTotalJual = 350_000.0 + 100_000.0 + 120_000.0; // 570.000
        $expectedSaldoAkhirSum = $lapA1->hitungSaldoAkhir()
            + $lapA2->hitungSaldoAkhir()
            + $lapA1Day2->hitungSaldoAkhir();

        $this->assertSame(3, $paginated['overall_totals']['count']);
        $this->assertSame($expectedTotalBeli, $paginated['overall_totals']['total_pembelian']);
        $this->assertSame($expectedTotalJual, $paginated['overall_totals']['total_penjualan']);
        $this->assertSame($expectedTotalJual - $expectedTotalBeli, $paginated['overall_totals']['laba_rugi']);
        $this->assertSame($expectedSaldoAkhirSum, $paginated['overall_totals']['saldo_akhir']);

        // 2. Uji paritas 100% angka admin vs model toko pada laporan yang sama (termasuk exclusion soft-delete)
        $detail = $queryService->getLaporanDetail($lapA1->id);
        $this->assertNotNull($detail);
        $this->assertSame($lapA1->hitungTotalPembelian(), $detail['total_pembelian']);
        $this->assertSame($lapA1->hitungTotalPenjualan(), $detail['total_penjualan']);
        $this->assertSame($lapA1->hitungLabaRugi(), $detail['laba_rugi']);
        $this->assertSame($lapA1->hitungSaldoAkhir(), $detail['saldo_akhir']);
        $this->assertSame('10***01', $detail['closed_by_nip_masked']);

        // 3. Uji filter status = closed (hanya lapA1 dan lapA1Day2; lapA2 yang open tidak masuk)
        $filtersClosed = array_merge($filtersAreaA, ['status' => 'closed', 'per_page' => 25]);
        $closedRes = $queryService->getPaginatedLaporan($filtersClosed);
        $this->assertSame(2, $closedRes['paginator']->total());
        $this->assertSame(280_000.0, $closedRes['overall_totals']['total_pembelian']);

        // 4. Uji Dashboard Summary + sparse monitoring pada tgl2 (tokoA1 closed, tokoA2 belum ada laporan)
        $summary = $queryService->getDashboardSummary($filtersAreaA);
        $this->assertSame($expectedTotalBeli, $summary['kpi']['total_pembelian']);
        $this->assertSame($expectedTotalJual, $summary['kpi']['total_penjualan']);
        $this->assertSame(2, $summary['kpi']['closed_count']);
        $this->assertSame(1, $summary['kpi']['open_count']);
        $this->assertSame(1, $summary['closing_counts']['closed']);
        $this->assertSame(0, $summary['closing_counts']['open']);
        $this->assertSame(1, $summary['closing_counts']['belum_ada_laporan']);

        $closingByStore = collect($summary['closing_status'])->keyBy('kode_toko');
        $this->assertSame('closed', $closingByStore[$tokoA1]['status']);
        $this->assertSame('belum_ada_laporan', $closingByStore[$tokoA2]['status']);
        $this->assertSame('Belum ada laporan', $closingByStore[$tokoA2]['status_label']);

        // 5. Uji Rekap per Area dengan subtotal & grand total
        $rekap = $queryService->getRekapPerArea([
            'periode' => 'rentang',
            'start_date' => $tgl1,
            'end_date' => $tgl2,
            'monitoring_date' => $tgl2,
            'area' => null,
            'stores' => [$tokoA1, $tokoA2, $tokoB1],
            'status' => 'all',
        ]);

        $this->assertCount(2, $rekap['areas']);
        $this->assertSame($expectedTotalBeli + 500_000.0, $rekap['grand_total']['total_pembelian']);
        $this->assertSame($expectedTotalJual + 900_000.0, $rekap['grand_total']['total_penjualan']);
        $this->assertSame(4, $rekap['grand_total']['hari_aktif']);
        $this->assertSame(1, $rekap['grand_total']['hari_belum_tutup_buku']);

        // Pastikan saldo_awal (paling awal periode) & saldo_akhir (paling akhir periode) pada tokoA1 (2 hari) tepat
        $rekapStores = collect($rekap['areas'])->flatMap(fn (array $g) => $g['stores'])->keyBy('kode_toko');
        $this->assertSame((float) $lapA1->saldo_awal, $rekapStores[$tokoA1]['saldo_awal']);
        $this->assertSame($lapA1Day2->hitungSaldoAkhir(), $rekapStores[$tokoA1]['saldo_akhir']);
        $this->assertTrue($rekapStores[$tokoA1]['has_transaction']);
    }

    public function test_query_count_remains_constant_regardless_of_store_count(): void
    {
        $storeArea = app(StoreAreaService::class);
        $stores = $storeArea->getActiveRetailStores()->take(8)->values();

        if ($stores->count() < 8) {
            $this->markTestSkipped('Butuh minimal 8 toko aktif di db_wamb untuk uji skalabilitas query.');
        }

        // Pastikan katalog sudah hangat di cache
        $storeArea->getCatalog();

        $tgl = '2024-03-15';
        foreach ($stores as $idx => $store) {
            $this->seedLaporan(
                $store['kode_toko'],
                $tgl,
                100_000 + ($idx * 10_000),
                150_000 + ($idx * 15_000),
                0,
                $idx % 2 === 0 ? 'closed' : 'open'
            );
        }

        $queryService = app(AdminReportQueryService::class);

        $makeFilter = fn (array $codes) => [
            'periode' => 'harian',
            'start_date' => $tgl,
            'end_date' => $tgl,
            'monitoring_date' => $tgl,
            'area' => null,
            'stores' => $codes,
            'status' => 'all',
            'sort' => 'saldo_akhir',
            'dir' => 'desc',
            'per_page' => 25,
        ];

        $codes2 = $stores->take(2)->pluck('kode_toko')->all();
        $codes8 = $stores->take(8)->pluck('kode_toko')->all();

        // Ukur jumlah query untuk getDashboardSummary (2 toko vs 8 toko)
        $dashCount2 = $this->countMakelaranQueries(fn () => $queryService->getDashboardSummary($makeFilter($codes2)));
        $dashCount8 = $this->countMakelaranQueries(fn () => $queryService->getDashboardSummary($makeFilter($codes8)));
        $this->assertSame($dashCount2, $dashCount8, 'Jumlah query getDashboardSummary harus konstan terhadap jumlah toko.');

        // Ukur jumlah query untuk getPaginatedLaporan (2 toko vs 8 toko)
        $lapCount2 = $this->countMakelaranQueries(fn () => $queryService->getPaginatedLaporan($makeFilter($codes2)));
        $lapCount8 = $this->countMakelaranQueries(fn () => $queryService->getPaginatedLaporan($makeFilter($codes8)));
        $this->assertSame($lapCount2, $lapCount8, 'Jumlah query getPaginatedLaporan harus konstan terhadap jumlah toko.');

        // Ukur jumlah query untuk getRekapPerArea (2 toko vs 8 toko)
        $rekapCount2 = $this->countMakelaranQueries(fn () => $queryService->getRekapPerArea($makeFilter($codes2)));
        $rekapCount8 = $this->countMakelaranQueries(fn () => $queryService->getRekapPerArea($makeFilter($codes8)));
        $this->assertSame($rekapCount2, $rekapCount8, 'Jumlah query getRekapPerArea harus konstan terhadap jumlah toko.');
    }

    protected function countMakelaranQueries(callable $callback): int
    {
        DB::connection('db_makelaran')->flushQueryLog();
        DB::connection('db_makelaran')->enableQueryLog();
        $callback();
        $count = count(DB::connection('db_makelaran')->getQueryLog());
        DB::connection('db_makelaran')->disableQueryLog();

        return $count;
    }
}
