<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\User;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\StoreAreaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @var array<int, string>
     */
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

    public function test_admin_can_view_dashboard_laporan_detail_print_export_harian_and_rekap(): void
    {
        $admin = $this->actingAsAuthorizedAdmin();
        if (! $admin) {
            $this->markTestSkipped('Tidak ada user aktif di db_wamb.user.');
        }

        $storeArea = app(StoreAreaService::class);
        $stores = $storeArea->getActiveRetailStores()->take(2)->values();
        if ($stores->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 toko ritel aktif di db_wamb.');
        }

        $toko1 = $stores[0];
        $toko2 = $stores[1];
        $tgl = '2024-04-15';

        $laporan = LaporanHarian::create([
            'tanggal' => $tgl,
            'kode_toko' => $toko1['kode_toko'],
            'saldo_awal' => 500_000,
            'pinjam_modal_kasir' => 100_000,
            'tambahan_modal' => 0,
            'setor_laba_mkl' => 0,
            'setor_modal_mkl' => 0,
            'pembulatan' => 0,
            'status' => 'closed',
            'kasir_verified_at' => now(),
            'kasir_verified_nip' => '10999',
            'kasir_verified_name' => 'Kasir Pengujian',
            'closed_at' => now(),
            'closed_by_nip' => '10888',
            'closed_by_name' => 'Kepala Pengujian',
        ]);

        Pembelian::create([
            'laporan_harian_id' => $laporan->id,
            'nama_supplier' => 'Supplier Cat Uji',
            'harga_total' => 200_000,
            'keterangan' => 'Pembelian uji',
        ]);

        $nota = NotaPenjualan::create([
            'laporan_harian_id' => $laporan->id,
            'kode_nota' => 'NT-P5-'.$laporan->id,
            'status' => 'approved',
            'kasir' => 'Kasir Pengujian',
        ]);

        NotaItem::create([
            'nota_penjualan_id' => $nota->id,
            'nama_barang' => 'Cat Dulux Uji',
            'qty' => 2,
            'harga_satuan' => 175_000,
            'total' => 350_000,
        ]);

        // 1. /admin Ringkasan (logo resmi, tanpa badge Mode Baca-Saja, tombol fullscreen sidebar)
        $dashRes = $this->get(route('admin.dashboard', [
            'periode' => 'harian',
            'tanggal' => $tgl,
            'stores' => [$toko1['kode_toko'], $toko2['kode_toko']],
        ]));
        $dashRes->assertStatus(200);
        $dashRes->assertSee('Ringkasan');
        $dashRes->assertSee('logowawawa.png');
        $dashRes->assertSee('btnToggleDesktopSidebar');
        $dashRes->assertDontSee('Mode Baca-Saja');
        $dashRes->assertSee('adminTrendChart');
        $dashRes->assertSee($toko1['store_call']);
        $dashRes->assertSee('Belum ada laporan');
        $this->assertStringContainsString('no-store', (string) $dashRes->headers->get('Cache-Control'));

        // 2. /admin/laporan (B1: hierarki bulanan 4 level menggantikan tabel flat DataTables)
        $this->assertFalse(Route::has('admin.laporan.data'));
        $bulanParam = '2024-04';

        $defaultLapRes = $this->get(route('admin.laporan.index'));
        $defaultLapRes->assertStatus(200);
        $defaultLapRes->assertSee('Daftar Area');
        $defaultLapRes->assertDontSee('laporanDataTable');

        // Level 1 (Daftar Area) -> Level 2 (Daftar Toko) -> Level 3 (Daftar Hari)
        $lapRes = $this->get(route('admin.laporan.index', ['bulan' => $bulanParam]));
        $lapRes->assertStatus(200);
        $lapRes->assertSee($toko1['nama_area']);
        $lapRes->assertSee('April 2024');

        $areaRes = $this->get(route('admin.laporan.area', ['areaId' => $toko1['area_id'], 'bulan' => $bulanParam]));
        $areaRes->assertStatus(200);
        $areaRes->assertSee($toko1['store_call']);
        $areaRes->assertSee('350.000');

        $tokoRes = $this->get(route('admin.laporan.toko', ['storeId' => $toko1['id'], 'bulan' => $bulanParam]));
        $tokoRes->assertStatus(200);
        $tokoRes->assertSee('15/04/2024');
        $tokoRes->assertSee(route('admin.laporan.show', $laporan->id));

        // 3. /admin/tutup-buku & /admin/tutup-buku/data (filter tanggal independen)
        $tbRes = $this->get(route('admin.tutup-buku.index', [
            'tanggal_pantau' => $tgl,
            'stores' => [$toko1['kode_toko'], $toko2['kode_toko']],
        ]));
        $tbRes->assertStatus(200);
        $tbRes->assertSee('Monitoring tutup laporan');
        $tbRes->assertSee('tutupBukuDataTable');

        $tbDataRes = $this->getJson(route('admin.tutup-buku.data', [
            'tanggal_pantau' => $tgl,
            'stores' => [$toko1['kode_toko'], $toko2['kode_toko']],
            'draw' => 1,
            'start' => 0,
            'length' => 25,
        ]));
        $tbDataRes->assertStatus(200);
        $tbDataRes->assertJsonPath('recordsTotal', 2);
        $tbDataRes->assertJsonPath('counts.closed', 1);
        $tbDataRes->assertJsonPath('counts.belum_ada_laporan', 1);
        $tbDailyRows = collect($tbDataRes->json('data'))->keyBy('kode_toko');
        $this->assertTrue($tbDailyRows[$toko2['kode_toko']]['is_before_system_start']);
        $this->assertSame('Sistem belum digunakan', $tbDailyRows[$toko2['kode_toko']]['status_label']);
        $this->assertNull($tbDailyRows[$toko2['kode_toko']]['tanggal_belum_tutup']);
        $this->assertSame(0, $tbDailyRows[$toko2['kode_toko']]['unclosed_days_count']);

        // 3b. /admin/tutup-buku mode bulanan:
        // - Toko 1 mulai memakai sistem 15/04/2024 (closed), sehingga 01-14/04 TIDAK dihitung belum tutup; tgl awal belum tutup = 16/04/2024
        // - Toko 2 belum memakai sistem di 04/2024 -> "Sistem belum digunakan" (tanpa tanggal awal belum tutup)
        $tbMonthlyRes = $this->getJson(route('admin.tutup-buku.data', [
            'mode_pantau' => 'bulanan',
            'bulan_pantau' => '2024-04',
            'stores' => [$toko1['kode_toko'], $toko2['kode_toko']],
            'draw' => 1,
            'start' => 0,
            'length' => 25,
        ]));
        $tbMonthlyRes->assertStatus(200);
        $tbMonthlyRes->assertJsonPath('recordsTotal', 2);
        $tbMonthlyRows = collect($tbMonthlyRes->json('data'))->keyBy('kode_toko');
        $this->assertFalse($tbMonthlyRows[$toko1['kode_toko']]['is_before_system_start']);
        $this->assertSame('2024-04-16', $tbMonthlyRows[$toko1['kode_toko']]['tanggal_belum_tutup']);
        $this->assertSame('16/04/2024', $tbMonthlyRows[$toko1['kode_toko']]['tanggal_belum_tutup_formatted']);
        $this->assertNotEmpty($tbMonthlyRows[$toko1['kode_toko']]['unclosed_dates']);
        $this->assertSame('2024-04-16', $tbMonthlyRows[$toko1['kode_toko']]['unclosed_dates'][0]['tanggal']);

        $this->assertTrue($tbMonthlyRows[$toko2['kode_toko']]['is_before_system_start']);
        $this->assertSame('Sistem belum digunakan', $tbMonthlyRows[$toko2['kode_toko']]['status_label']);
        $this->assertNull($tbMonthlyRows[$toko2['kode_toko']]['tanggal_belum_tutup']);
        $this->assertSame('Sistem belum digunakan', $tbMonthlyRows[$toko2['kode_toko']]['tanggal_belum_tutup_formatted']);
        $this->assertSame(0, $tbMonthlyRows[$toko2['kode_toko']]['unclosed_days_count']);
        $this->assertSame([], $tbMonthlyRows[$toko2['kode_toko']]['unclosed_dates']);

        // 3c. Bulan sebelum Toko 1 mulai memakai sistem (2024-03) -> Toko 1 juga "Sistem belum digunakan"
        $tbPrevMonthRes = $this->getJson(route('admin.tutup-buku.data', [
            'mode_pantau' => 'bulanan',
            'bulan_pantau' => '2024-03',
            'stores' => [$toko1['kode_toko']],
            'draw' => 1,
            'start' => 0,
            'length' => 25,
        ]));
        $tbPrevMonthRes->assertStatus(200);
        $tbPrevMonthRes->assertJsonPath('data.0.is_before_system_start', true);
        $tbPrevMonthRes->assertJsonPath('data.0.status_label', 'Sistem belum digunakan');
        $tbPrevMonthRes->assertJsonPath('data.0.tanggal_belum_tutup', null);
        $tbPrevMonthRes->assertJsonPath('data.0.unclosed_days_count', 0);

        // 4. /admin/laporan/{id} (Detail baca-saja + NIP tersamar)
        $detailRes = $this->get(route('admin.laporan.show', $laporan->id));
        $detailRes->assertStatus(200);
        $detailRes->assertSee('Supplier Cat Uji');
        $detailRes->assertSee('Cat Dulux Uji');
        $detailRes->assertSee('10***99');
        $detailRes->assertSee('10***88');
        $detailRes->assertDontSee('10999');
        $detailRes->assertDontSee('10888');

        // 5. /admin/laporan/{id}/print telah dihapus (A5/B3) -> harus 404
        $this->assertFalse(Route::has('admin.laporan.print'));
        $printRes = $this->get("/admin/laporan/{$laporan->id}/print");
        $printRes->assertStatus(404);

        // 6. /admin/laporan/{id}/export-harian
        $exportHarianRes = $this->get(route('admin.laporan.exportHarian', $laporan->id));
        $exportHarianRes->assertStatus(200);
        $this->assertStringContainsString('.xlsx', (string) $exportHarianRes->headers->get('Content-Disposition'));

        // 7. /admin/rekap (Rekap bulanan: hanya Bulanan & Rentang tanggal, tanpa Tanggal tunggal)
        $rekapRes = $this->get(route('admin.rekap.index', [
            'periode' => 'harian',
            'tanggal' => $tgl,
            'stores' => [$toko1['kode_toko'], $toko2['kode_toko']],
        ]));
        $rekapRes->assertStatus(200);
        $rekapRes->assertSee('Rekap bulanan');
        $rekapRes->assertDontSee('Tanggal tunggal');
        $rekapRes->assertSee('Rentang tanggal');
        $rekapRes->assertSee('rekapDataTable');
        $rekapRes->assertSee('Saldo awal');
        $rekapRes->assertSee('Saldo akhir');
        $rekapRes->assertSee('data-has-transaction');
        $rekapRes->assertSee($toko1['nama_area']);
        $rekapRes->assertSee('Grand Total');
    }

    public function test_detail_shows_odoo_prev_next_navigation_and_keeps_empty_kasir_blank(): void
    {
        if (! $this->actingAsAuthorizedAdmin()) {
            $this->markTestSkipped('Tidak ada user aktif di db_wamb.user.');
        }

        $toko = app(StoreAreaService::class)->getActiveRetailStores()->first();
        if (! $toko) {
            $this->markTestSkipped('Tidak ada toko aktif di db_wamb.');
        }

        $lap1 = LaporanHarian::create([
            'tanggal' => '2024-06-01',
            'kode_toko' => $toko['kode_toko'],
            'saldo_awal' => 100_000,
            'status' => 'closed',
        ]);
        $lap2 = LaporanHarian::create([
            'tanggal' => '2024-06-02',
            'kode_toko' => $toko['kode_toko'],
            'saldo_awal' => 100_000,
            'status' => 'open',
        ]);
        $lap3 = LaporanHarian::create([
            'tanggal' => '2024-06-03',
            'kode_toko' => $toko['kode_toko'],
            'saldo_awal' => 100_000,
            'status' => 'open',
        ]);

        NotaPenjualan::create([
            'laporan_harian_id' => $lap2->id,
            'kode_nota' => 'NT-BLK-'.$lap2->id,
            'status' => 'pending',
            'kasir' => null,
            'sales' => null,
            'kepala_toko' => null,
        ]);

        $res = $this->get(route('admin.laporan.show', $lap2->id));
        $res->assertStatus(200);
        $res->assertSee(route('admin.laporan.show', $lap1->id));
        $res->assertSee(route('admin.laporan.show', $lap3->id));
        $res->assertSee('01/06/2024');
        $res->assertSee('03/06/2024');
        // Pastikan field kasir kosong tidak diberi teks default
        $res->assertDontSee('Kasir Cibinong');
        $res->assertSee('Tidak ada rincian item pada nota ini');
    }

    public function test_dashboard_store_ranking_is_limited_to_top_10_and_tutup_buku_rejects_future_date(): void
    {
        if (! $this->actingAsAuthorizedAdmin()) {
            $this->markTestSkipped('Tidak ada user aktif di db_wamb.user.');
        }

        $stores = app(StoreAreaService::class)->getActiveRetailStores()->take(12)->values();
        if ($stores->count() < 12) {
            $this->markTestSkipped('Butuh minimal 12 toko aktif di db_wamb.');
        }

        $tgl = '2024-06-10';
        foreach ($stores as $idx => $s) {
            $lap = LaporanHarian::create([
                'tanggal' => $tgl,
                'kode_toko' => $s['kode_toko'],
                'saldo_awal' => 0,
                'status' => 'closed',
            ]);
            $nota = NotaPenjualan::create([
                'laporan_harian_id' => $lap->id,
                'kode_nota' => 'NT-T10-'.$lap->id,
                'status' => 'approved',
            ]);
            NotaItem::create([
                'nota_penjualan_id' => $nota->id,
                'nama_barang' => 'Cat Top10',
                'qty' => 1,
                'harga_satuan' => ($idx + 1) * 100_000,
                'total' => ($idx + 1) * 100_000,
            ]);
        }

        $summary = app(AdminReportQueryService::class)->getDashboardSummary([
            'periode' => 'harian',
            'start_date' => $tgl,
            'end_date' => $tgl,
            'monitoring_date' => $tgl,
            'area' => null,
            'stores' => $stores->pluck('kode_toko')->all(),
            'status' => 'all',
        ]);

        $this->assertCount(10, $summary['store_ranking']);
        $this->assertSame(12, $summary['total_store_ranking_count']);

        // Tanggal pantau masa depan di Monitoring Tutup Buku ditolak
        $this->get(route('admin.tutup-buku.index', [
            'tanggal_pantau' => Carbon::tomorrow()->format('Y-m-d'),
        ]))->assertSessionHasErrors('tanggal_pantau');
    }

    public function test_admin_filter_rejects_future_date_on_http_request(): void
    {
        if (! $this->actingAsAuthorizedAdmin()) {
            $this->markTestSkipped('Tidak ada user aktif di db_wamb.user.');
        }

        // Ringkasan tetap memakai AdminFilterRequest (menolak tanggal masa depan)
        $res = $this->get(route('admin.dashboard', [
            'periode' => 'harian',
            'tanggal' => Carbon::tomorrow()->format('Y-m-d'),
        ]));

        $res->assertSessionHasErrors('tanggal');
    }

    public function test_admin_pembelian_attachment_only_accessible_by_authorized_admin(): void
    {
        $storeArea = app(StoreAreaService::class);
        $toko = $storeArea->getActiveRetailStores()->first();
        if (! $toko) {
            $this->markTestSkipped('Tidak ada toko aktif di db_wamb.');
        }

        Storage::fake('local');
        config(['filesystems.attachment_disk' => 'local']);
        $path = 'pembelian/test/nota_uji.jpg';
        Storage::disk('local')->put($path, 'fake-image-bytes');

        $laporan = LaporanHarian::create([
            'tanggal' => '2024-04-16',
            'kode_toko' => $toko['kode_toko'],
            'saldo_awal' => 0,
            'status' => 'open',
        ]);

        $pembelian = Pembelian::create([
            'laporan_harian_id' => $laporan->id,
            'nama_supplier' => 'Supplier Bukti Uji',
            'harga_total' => 50_000,
            'attachment_path' => $path,
        ]);

        // 1. Guest ditolak
        $this->get(route('admin.pembelian.attachment', $pembelian->id))
            ->assertRedirect(route('login'));

        // 2. Akun toko ditolak
        $storeUser = User::first();
        if ($storeUser) {
            $this->actingAs($storeUser, 'makelaran')
                ->withSession(['kode_toko' => $storeUser->kode_toko])
                ->get(route('admin.pembelian.attachment', $pembelian->id))
                ->assertRedirect(route('login'));
        }

        // 3. Admin berizin berhasil membuka lampiran
        if (! $this->actingAsAuthorizedAdmin()) {
            $this->markTestSkipped('Tidak ada user aktif di db_wamb.user.');
        }

        $okRes = $this->get(route('admin.pembelian.attachment', $pembelian->id));
        $okRes->assertStatus(200);
    }

    public function test_rekap_and_dashboard_store_detail_links_point_to_level3_toko_route(): void
    {
        if (! $this->actingAsAuthorizedAdmin()) {
            $this->markTestSkipped('Tidak ada user aktif di db_wamb.user.');
        }

        $toko = app(StoreAreaService::class)->getActiveRetailStores()->first();
        if (! $toko) {
            $this->markTestSkipped('Tidak ada toko aktif di db_wamb.');
        }

        $lap = LaporanHarian::create([
            'tanggal' => '2024-05-15',
            'kode_toko' => $toko['kode_toko'],
            'saldo_awal' => 100_000,
            'status' => 'closed',
        ]);
        $nota = NotaPenjualan::create([
            'laporan_harian_id' => $lap->id,
            'kode_nota' => 'NT-RKP-'.$lap->id,
            'status' => 'approved',
        ]);
        NotaItem::create([
            'nota_penjualan_id' => $nota->id,
            'nama_barang' => 'Cat Link Uji',
            'qty' => 1,
            'harga_satuan' => 150_000,
            'total' => 150_000,
        ]);

        $expectedTokoUrl = route('admin.laporan.toko', [
            'storeId' => $toko['id'],
            'bulan' => '2024-05',
        ]);

        $rekapRes = $this->get(route('admin.rekap.index', [
            'periode' => 'bulanan',
            'bulan' => 5,
            'tahun' => 2024,
            'stores' => [$toko['kode_toko']],
        ]));
        $rekapRes->assertStatus(200);
        $rekapRes->assertSee($expectedTokoUrl, false);

        $dashRes = $this->get(route('admin.dashboard', [
            'periode' => 'bulanan',
            'bulan' => 5,
            'tahun' => 2024,
            'stores' => [$toko['kode_toko']],
        ]));
        $dashRes->assertStatus(200);
        $dashRes->assertSee($expectedTokoUrl, false);
        $dashRes->assertSee(route('admin.laporan.index', ['bulan' => '2024-05']), false);
    }
}
