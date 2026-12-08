<?php

namespace Tests\Feature\Admin;

use App\Exports\Admin\AdminBulananLengkapExport;
use App\Exports\Admin\AdminLaporanExport;
use App\Exports\Admin\AdminSingleStoreBulananExport;
use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\User;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\StoreAreaService;
use App\Support\LegacyPasswordVerifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class AdminExportAndAuditLogTest extends TestCase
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
        $mock->shouldReceive('isAreaManager')->andReturn(false);
        $mock->shouldReceive('clearCache')->andReturnNull();
        $this->app->instance(AdminAccessService::class, $mock);

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    public function test_guest_and_store_account_cannot_access_admin_export(): void
    {
        $this->get(route('admin.export'))
            ->assertRedirect(route('login'));

        $storeUser = User::first();
        if ($storeUser) {
            $this->actingAs($storeUser, 'makelaran')
                ->withSession(['kode_toko' => $storeUser->kode_toko])
                ->get(route('admin.export'))
                ->assertRedirect(route('login'));
        }
    }

    public function test_admin_export_multi_sheet_downloads_xlsx_excludes_soft_deleted_and_records_audit_log(): void
    {
        $admin = $this->actingAsAuthorizedAdmin();
        if (! $admin) {
            $this->markTestSkipped('Tidak ada user aktif di db_wamb.user.');
        }

        $storeArea = app(StoreAreaService::class);
        $toko = $storeArea->getActiveRetailStores()->first();
        if (! $toko) {
            $this->markTestSkipped('Tidak ada toko aktif di db_wamb.');
        }

        $tgl = '2024-05-12';
        $laporan = LaporanHarian::create([
            'tanggal' => $tgl,
            'kode_toko' => $toko['kode_toko'],
            'saldo_awal' => 250_000,
            'status' => 'closed',
            'closed_at' => now(),
            'closed_by_nip' => '10123',
            'closed_by_name' => 'Penutup Ekspor Uji',
        ]);

        Pembelian::create([
            'laporan_harian_id' => $laporan->id,
            'nama_supplier' => 'Supplier Aktif Ekspor',
            'harga_total' => 120_000,
        ]);

        $deletedPembelian = Pembelian::create([
            'laporan_harian_id' => $laporan->id,
            'nama_supplier' => 'Supplier Terhapus Ekspor',
            'harga_total' => 999_000,
        ]);
        $deletedPembelian->delete();

        $nota = NotaPenjualan::create([
            'laporan_harian_id' => $laporan->id,
            'kode_nota' => 'NT-EXP-'.$laporan->id,
            'status' => 'approved',
            'kasir' => 'Kasir Ekspor',
        ]);

        NotaItem::create([
            'nota_penjualan_id' => $nota->id,
            'nama_barang' => 'Cat Ekspor Uji',
            'qty' => 1,
            'harga_satuan' => 200_000,
            'total' => 200_000,
        ]);

        // 1. Uji HTTP endpoint GET /admin/export
        $response = $this->get(route('admin.export', [
            'periode' => 'harian',
            'tanggal' => $tgl,
            'stores' => [$toko['kode_toko']],
        ]));

        $response->assertStatus(200);
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('Content-Disposition'));

        // 2. Pastikan audit log tercatat untuk aksi export_lintas_toko
        $audit = AdminAuditLog::where('action', 'export_lintas_toko')
            ->where('admin_user_id', $admin->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($admin->nip, $audit->admin_nip);
        $this->assertSame('filter_report', $audit->target_type);
        $this->assertSame(1, $audit->metadata['row_count'] ?? null);

        // 3. Verifikasi isi 4 sheet AdminLaporanExport (tanpa soft-delete)
        $filters = [
            'periode' => 'harian',
            'start_date' => $tgl,
            'end_date' => $tgl,
            'monitoring_date' => $tgl,
            'periode_label' => '12/05/2024',
            'area' => null,
            'stores' => [$toko['kode_toko']],
            'status' => 'all',
        ];
        $queryService = app(AdminReportQueryService::class);
        $rekap = $queryService->getRekapPerArea($filters);
        $laporanData = $queryService->getExportLaporanRows($filters);
        $export = new AdminLaporanExport($filters, $rekap, $laporanData, $storeArea->getStoresMap(), $admin->nama);

        $sheets = $export->sheets();
        $this->assertCount(4, $sheets);
        $this->assertSame('Rekap per Area', $sheets[0]->title());
        $this->assertSame('Laporan Harian', $sheets[1]->title());
        $this->assertSame('Detail Pembelian', $sheets[2]->title());
        $this->assertSame('Detail Penjualan', $sheets[3]->title());

        $pembelianRows = $sheets[2]->array();
        $flatPembelian = json_encode($pembelianRows);
        $this->assertStringContainsString('Supplier Aktif Ekspor', (string) $flatPembelian);
        $this->assertStringNotContainsString('Supplier Terhapus Ekspor', (string) $flatPembelian);
    }

    public function test_viewing_attachment_and_daily_export_record_audit_logs(): void
    {
        $admin = $this->actingAsAuthorizedAdmin();
        if (! $admin) {
            $this->markTestSkipped('Tidak ada user aktif di db_wamb.user.');
        }

        $storeArea = app(StoreAreaService::class);
        $toko = $storeArea->getActiveRetailStores()->first();
        if (! $toko) {
            $this->markTestSkipped('Tidak ada toko aktif di db_wamb.');
        }

        Storage::fake('local');
        config(['filesystems.attachment_disk' => 'local']);
        $path = 'pembelian/test/audit_bukti.jpg';
        Storage::disk('local')->put($path, 'fake-jpeg-data');

        $laporan = LaporanHarian::create([
            'tanggal' => '2024-05-13',
            'kode_toko' => $toko['kode_toko'],
            'saldo_awal' => 0,
            'status' => 'open',
        ]);

        $pembelian = Pembelian::create([
            'laporan_harian_id' => $laporan->id,
            'nama_supplier' => 'Supplier Audit Bukti',
            'harga_total' => 75_000,
            'attachment_path' => $path,
        ]);

        // Buka lampiran -> audit log view_attachment
        $this->get(route('admin.pembelian.attachment', $pembelian->id))->assertStatus(200);

        $attAudit = AdminAuditLog::where('action', 'view_attachment')
            ->where('admin_user_id', $admin->id)
            ->where('target_id', (string) $pembelian->id)
            ->first();
        $this->assertNotNull($attAudit);
        $this->assertSame('pembelian', $attAudit->target_type);

        // Ekspor harian -> audit log export_harian
        $this->get(route('admin.laporan.exportHarian', $laporan->id))->assertStatus(200);

        $dailyAudit = AdminAuditLog::where('action', 'export_harian')
            ->where('admin_user_id', $admin->id)
            ->where('target_id', (string) $laporan->id)
            ->first();
        $this->assertNotNull($dailyAudit);
        $this->assertSame('laporan_harian', $dailyAudit->target_type);
    }

    public function test_admin_login_records_audit_log_entry(): void
    {
        $row = DB::connection('db_wamb')
            ->table('role_detail')
            ->join('user', 'user.id', '=', 'role_detail.user_id')
            ->join('role', 'role.id', '=', 'role_detail.role_id')
            ->join('link_role', 'link_role.role_id', '=', 'role.id')
            ->join('link', 'link.id', '=', 'link_role.link_id')
            ->where('user.status', 2)
            ->where(fn ($q) => $q->whereNull('user.hapus')->orWhere('user.hapus', 1))
            ->whereNull('user.deleted_at')
            ->whereNull('role.deleted_at')
            ->whereNull('link.deleted_at')
            ->whereNotNull('user.nip')
            ->where('user.nip', '!=', '')
            ->select('user.id', 'link.nama as link_name')
            ->first();

        if (! $row) {
            $this->markTestSkipped('Tidak ada user aktif dengan role_detail di db_wamb.');
        }

        $user = AdminUser::find($row->id);
        if (! $user || ! LegacyPasswordVerifier::verify('123456', $user->getAuthPassword())) {
            $this->markTestSkipped('User sampel lokal tidak memakai password 123456.');
        }

        RateLimiter::clear('admin_login:'.strtolower((string) $user->nip));
        config(['makelaran.super_admin_link' => $row->link_name]);

        $this->post(route('login'), [
            'username' => $user->nip,
            'password' => '123456',
        ])->assertRedirect(route('admin.dashboard'));

        $loginAudit = AdminAuditLog::where('action', 'login')
            ->where('admin_user_id', $user->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($loginAudit);
        $this->assertSame($user->nip, $loginAudit->admin_nip);
        $this->assertSame('auth', $loginAudit->target_type);
        $this->assertNotNull($loginAudit->created_at);
    }

    public function test_hybrid_full_calendar_monthly_export_supports_single_store_and_multi_store_read_only(): void
    {
        $admin = $this->actingAsAuthorizedAdmin();
        if (! $admin) {
            $this->markTestSkipped('Tidak ada user aktif di db_wamb.user.');
        }

        $storeArea = app(StoreAreaService::class);
        $stores = $storeArea->getActiveRetailStores()->take(2)->values();
        if ($stores->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 toko aktif di db_wamb.');
        }

        $toko1 = $stores[0]['kode_toko'];
        $toko2 = $stores[1]['kode_toko'];

        // Saldo akhir akhir bulan sebelumnya untuk toko1 = 400.000
        LaporanHarian::create([
            'tanggal' => '2024-06-30',
            'kode_toko' => $toko1,
            'saldo_awal' => 400_000,
            'status' => 'closed',
        ]);

        // Hanya ada transaksi pada 2024-07-02 (tgl 1 & tgl 3 kosong / tanpa transaksi)
        $lapTgl2 = LaporanHarian::create([
            'tanggal' => '2024-07-02',
            'kode_toko' => $toko1,
            'saldo_awal' => 400_000,
            'status' => 'closed',
        ]);
        Pembelian::create([
            'laporan_harian_id' => $lapTgl2->id,
            'nama_supplier' => 'Supplier Full Kalender',
            'harga_total' => 100_000,
        ]);
        $nota = NotaPenjualan::create([
            'laporan_harian_id' => $lapTgl2->id,
            'kode_nota' => 'NT-FK-'.$lapTgl2->id,
            'status' => 'approved',
        ]);
        NotaItem::create([
            'nota_penjualan_id' => $nota->id,
            'nama_barang' => 'Cat Full Kalender',
            'qty' => 2,
            'harga_satuan' => 125_000,
            'total' => 250_000,
        ]);

        $countBefore = LaporanHarian::where('kode_toko', $toko1)
            ->whereBetween('tanggal', ['2024-07-01', '2024-07-03'])
            ->count();

        // 1. Mode Single Store (1 toko -> 4 sheet identik format toko, semua tanggal muncul, 0 write DB)
        $singleRes = $this->get(route('admin.export.bulanan', [
            'periode' => 'rentang',
            'tanggal_mulai' => '2024-07-01',
            'tanggal_selesai' => '2024-07-03',
            'stores' => [$toko1],
        ]));
        $singleRes->assertStatus(200);
        $this->assertStringContainsString('.xlsx', (string) $singleRes->headers->get('Content-Disposition'));

        // Pastikan tidak ada record kosong yang ditulis ke laporan_harian (strictly read-only!)
        $countAfter = LaporanHarian::where('kode_toko', $toko1)
            ->whereBetween('tanggal', ['2024-07-01', '2024-07-03'])
            ->count();
        $this->assertSame($countBefore, $countAfter);

        $singleAudit = AdminAuditLog::where('action', 'export_bulanan_lengkap')
            ->where('admin_user_id', $admin->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($singleAudit);
        $this->assertSame('single_store', $singleAudit->metadata['mode'] ?? null);

        // Cek isi sheet & rolling balance: tgl 1 = 400.000, tgl 2 = 400.000 + (250.000 - 100.000) = 550.000, tgl 3 = 550.000
        $queryService = app(AdminReportQueryService::class);
        $filtersSingle = [
            'periode' => 'rentang',
            'start_date' => '2024-07-01',
            'end_date' => '2024-07-03',
            'monitoring_date' => '2024-07-03',
            'periode_label' => '01/07/2024 - 03/07/2024',
            'area' => null,
            'stores' => [$toko1],
            'status' => 'all',
        ];
        $calSingle = $queryService->getFullCalendarMonthlyData($filtersSingle);
        $days = $calSingle['stores'][0]['days'];
        $this->assertCount(3, $days);
        $this->assertSame(400_000.0, $days[0]['saldo_akhir']); // tgl 1 kosong
        $this->assertSame('Tidak ada transaksi', $days[0]['status']);
        $this->assertSame(550_000.0, $days[1]['saldo_akhir']); // tgl 2 aktif
        $this->assertSame(550_000.0, $days[2]['saldo_awal']);  // tgl 3 rolling balance
        $this->assertSame(550_000.0, $days[2]['saldo_akhir']);

        $singleExport = new AdminSingleStoreBulananExport(
            $filtersSingle,
            $calSingle['stores'][0],
            $calSingle['laporan_ids'],
            $storeArea->getStoresMap(),
            $admin->nama
        );
        $this->assertCount(4, $singleExport->sheets());
        $this->assertSame('Rekap Harian', $singleExport->sheets()[0]->title());
        $this->assertSame('Detail Item Penjualan', $singleExport->sheets()[3]->title());

        // 2. Mode Multi Store (2 toko -> 1 file Excel dengan Rekap Harian Lengkap + subtotal per toko)
        $multiRes = $this->get(route('admin.export.bulanan', [
            'periode' => 'rentang',
            'tanggal_mulai' => '2024-07-01',
            'tanggal_selesai' => '2024-07-03',
            'stores' => [$toko1, $toko2],
        ]));
        $multiRes->assertStatus(200);
        $this->assertStringContainsString('.xlsx', (string) $multiRes->headers->get('Content-Disposition'));

        $multiAudit = AdminAuditLog::where('action', 'export_bulanan_lengkap')
            ->where('admin_user_id', $admin->id)
            ->latest('id')
            ->first();
        $this->assertSame('multi_store', $multiAudit->metadata['mode'] ?? null);
        $this->assertSame(2, $multiAudit->metadata['store_count'] ?? null);

        $filtersMulti = array_merge($filtersSingle, ['stores' => [$toko1, $toko2]]);
        $calMulti = $queryService->getFullCalendarMonthlyData($filtersMulti);
        $rekapMulti = $queryService->getRekapPerArea($filtersMulti);
        $multiExport = new AdminBulananLengkapExport(
            $filtersMulti,
            $rekapMulti,
            $calMulti,
            $storeArea->getStoresMap(),
            $admin->nama
        );
        $this->assertCount(4, $multiExport->sheets());
        $this->assertSame('Rekap per Area', $multiExport->sheets()[0]->title());
        $this->assertSame('Rekap Harian Lengkap', $multiExport->sheets()[1]->title());
    }
}
