<?php

namespace Tests\Feature\Admin;

use App\Exports\Admin\AdminLaporanExport;
use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\StoreAreaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class AdminCompletedStatusFilterTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function actingAsSuperAdmin(): AdminUser
    {
        $admin = AdminUser::active()->whereNotNull('nip')->where('nip', '!=', '')->first();
        $this->assertNotNull($admin);

        $mock = Mockery::mock(AdminAccessService::class);
        $mock->shouldReceive('hasAccess')->andReturn(true);
        $mock->shouldReceive('isSuperAdmin')->andReturn(true);
        $mock->shouldReceive('isAreaManager')->andReturn(false);
        $mock->shouldReceive('clearCache')->andReturnNull();
        $this->app->instance(AdminAccessService::class, $mock);

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    protected function seedDay(
        string $kodeToko,
        string $tanggal,
        float $beli,
        float $jual,
        string $status,
        bool $hqApproved = false
    ): LaporanHarian {
        $lap = LaporanHarian::create([
            'tanggal' => $tanggal,
            'kode_toko' => $kodeToko,
            'saldo_awal' => 100_000,
            'status' => $status,
            'closed_at' => $status === 'closed' ? now() : null,
            'closed_by_nip' => $status === 'closed' ? '90001' : null,
            'closed_by_name' => $status === 'closed' ? 'Kepala Toko Uji' : null,
            'hq_approved_at' => $hqApproved ? now() : null,
            'hq_approved_by' => $hqApproved ? 1 : null,
            'hq_approved_name' => $hqApproved ? 'Super Admin HO' : null,
        ]);

        if ($beli > 0) {
            Pembelian::create([
                'laporan_harian_id' => $lap->id,
                'nama_supplier' => 'Supplier '.$tanggal,
                'harga_total' => $beli,
            ]);
        }

        if ($jual > 0) {
            $nota = NotaPenjualan::create([
                'laporan_harian_id' => $lap->id,
                'kode_nota' => 'CMP-'.$lap->id.'-'.substr(uniqid(), -4),
                'status' => $status === 'closed' ? 'approved' : 'pending',
                'kasir' => 'Kasir Uji',
            ]);
            NotaItem::create([
                'nota_penjualan_id' => $nota->id,
                'nama_barang' => 'Barang '.$tanggal,
                'qty' => 1,
                'harga_satuan' => $jual,
                'total' => $jual,
            ]);
        }

        return $lap;
    }

    public function test_completed_status_filter_works_consistently_in_ringkasan_rekap_and_export(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $storeArea = app(StoreAreaService::class);
        $stores = $storeArea->getActiveRetailStores()->take(2)->values();
        $this->assertGreaterThanOrEqual(2, $stores->count());

        $storeA = $stores[0]['kode_toko'];
        $storeB = $stores[1]['kode_toko'];

        // Periode uji terisolasi (April 2024)
        // Store A:
        //   2024-04-01: open (jual 100k, beli 40k)
        //   2024-04-02: closed TANPA hq_approved_at (jual 200k, beli 50k)
        //   2024-04-03: closed + hq_approved_at = Laporan Selesai (jual 300k, beli 60k)
        // Store B:
        //   2024-04-03: closed + hq_approved_at = Laporan Selesai (jual 400k, beli 100k)
        $this->seedDay($storeA, '2024-04-01', 40_000, 100_000, 'open', false);
        $this->seedDay($storeA, '2024-04-02', 50_000, 200_000, 'closed', false);
        $this->seedDay($storeA, '2024-04-03', 60_000, 300_000, 'closed', true);
        $this->seedDay($storeB, '2024-04-03', 100_000, 400_000, 'closed', true);

        $baseFilter = [
            'periode' => 'bulanan',
            'bulan' => 4,
            'tahun' => 2024,
            'start_date' => '2024-04-01',
            'end_date' => '2024-04-30',
            'monitoring_date' => '2024-04-30',
            'periode_label' => 'April 2024',
            'area' => null,
            'areas' => [],
            'stores' => [$storeA, $storeB],
        ];

        $queryService = app(AdminReportQueryService::class);

        // 1. Ringkasan (getDashboardSummary) + interaksi closed vs completed
        $sumCompleted = $queryService->getDashboardSummary(array_merge($baseFilter, ['status' => 'completed']));
        $this->assertEquals(700_000.0, $sumCompleted['kpi']['total_penjualan']);
        $this->assertEquals(160_000.0, $sumCompleted['kpi']['total_pembelian']);
        $this->assertSame(2, $sumCompleted['kpi']['laporan_count']);
        $this->assertSame(2, $sumCompleted['kpi']['closed_count']);
        $this->assertSame(0, $sumCompleted['kpi']['open_count']);

        // Status `closed` mencakup seluruh laporan berstatus closed (termasuk yang sudah Laporan Selesai)
        $sumClosed = $queryService->getDashboardSummary(array_merge($baseFilter, ['status' => 'closed']));
        $this->assertEquals(900_000.0, $sumClosed['kpi']['total_penjualan']);
        $this->assertSame(3, $sumClosed['kpi']['laporan_count']);

        // HTTP /admin?status=completed merender dropdown opsi Laporan Selesai & link export membawa status=completed
        $dashRes = $this->get(route('admin.dashboard', [
            'periode' => 'bulanan',
            'bulan' => 4,
            'tahun' => 2024,
            'stores' => [$storeA, $storeB],
            'status' => 'completed',
        ]));
        $dashRes->assertStatus(200);
        $dashRes->assertSee('Laporan Selesai');
        $dashRes->assertSee('Rp 700.000');
        $dashRes->assertSee('status=completed');

        // 2. Rekap (/admin/rekap) dengan status=completed
        $rekapCompleted = $queryService->getRekapPerArea(array_merge($baseFilter, ['status' => 'completed']));
        $this->assertEquals(700_000.0, $rekapCompleted['grand_total']['total_penjualan']);
        $this->assertEquals(160_000.0, $rekapCompleted['grand_total']['total_pembelian']);
        $this->assertSame(2, $rekapCompleted['grand_total']['hari_aktif']);
        $this->assertSame(0, $rekapCompleted['grand_total']['hari_belum_tutup_buku']);

        $rekapRes = $this->get(route('admin.rekap.index', [
            'periode' => 'bulanan',
            'bulan' => 4,
            'tahun' => 2024,
            'stores' => [$storeA, $storeB],
            'status' => 'completed',
        ]));
        $rekapRes->assertStatus(200);
        $rekapRes->assertSee('Laporan Selesai');
        $rekapRes->assertSee('Rp 700.000');

        // 3. Ekspor (/admin/export) dengan status=completed hanya mengekspor baris Laporan Selesai
        $exportRows = $queryService->getExportLaporanRows(array_merge($baseFilter, ['status' => 'completed']));
        $this->assertCount(2, $exportRows['rows']);
        foreach ($exportRows['rows'] as $row) {
            $this->assertTrue($row['is_hq_approved']);
            $this->assertSame('Laporan Selesai', $row['status_label']);
        }

        $export = new AdminLaporanExport(
            array_merge($baseFilter, ['status' => 'completed']),
            $rekapCompleted,
            $exportRows,
            $storeArea->getStoresMap(),
            $admin->nama
        );
        $sheets = $export->sheets();
        $rekapSheetJson = json_encode($sheets[0]->array());
        $harianSheetJson = json_encode($sheets[1]->array());
        $this->assertStringContainsString('LAPORAN SELESAI', (string) $rekapSheetJson);
        $this->assertStringContainsString('Laporan Selesai', (string) $harianSheetJson);
        $this->assertStringNotContainsString('01/04/2024', (string) $harianSheetJson);
        $this->assertStringNotContainsString('02/04/2024', (string) $harianSheetJson);

        $httpExport = $this->get(route('admin.export', [
            'periode' => 'bulanan',
            'bulan' => 4,
            'tahun' => 2024,
            'stores' => [$storeA, $storeB],
            'status' => 'completed',
        ]));
        $httpExport->assertStatus(200);
        $this->assertStringContainsString('.xlsx', (string) $httpExport->headers->get('Content-Disposition'));

        // 4. Jumlah query SQL tetap konstan (1 toko vs 2 toko, bebas N+1)
        $storeArea->getActiveRetailStores(); // warm cache
        $countQueries = function (array $storeCodes) use ($queryService, $baseFilter): int {
            DB::connection('db_makelaran')->flushQueryLog();
            DB::connection('db_makelaran')->enableQueryLog();
            $queryService->getRekapPerArea(array_merge($baseFilter, ['stores' => $storeCodes, 'status' => 'completed']));
            $n = count(DB::connection('db_makelaran')->getQueryLog());
            DB::connection('db_makelaran')->disableQueryLog();

            return $n;
        };

        $this->assertSame($countQueries([$storeA]), $countQueries([$storeA, $storeB]));
    }
}
