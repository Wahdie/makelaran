<?php

namespace App\Services\Admin;

use App\Models\LaporanHarian;
use App\Models\Pembelian;
use App\Models\SetoranLabaApproval;
use App\Services\RiwayatBulananService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Layanan laporan admin bertingkat bulanan (B1):
 * - Level 1: /admin/laporan                    -> Daftar Area (tanpa angka keuangan)
 * - Level 2: /admin/laporan/area/{areaId}      -> Daftar Toko per Area (dengan penjualan, pembelian, laba/rugi, progres, status)
 * - Level 3: /admin/laporan/toko/{storeId}     -> Semua hari dalam bulan via RiwayatBulananService (read-only)
 * - Level 4: /admin/laporan/{id}               -> Detail baca-saja (AdminReportQueryService::getLaporanDetail)
 *
 * Seluruh level berjalan dengan jumlah query konstan (tanpa N+1, tanpa join lintas database).
 */
class AdminLaporanHierarchyService
{
    public function __construct(
        protected StoreAreaService $storeAreaService,
        protected RiwayatBulananService $riwayatBulananService
    ) {}

    /**
     * Parse parameter query ?bulan=YYYY-MM (default bulan berjalan, menolak bulan masa depan).
     *
     * @return array{
     *     bulan_param: string,
     *     tahun: int,
     *     bulan: int,
     *     nama_bulan: string,
     *     label: string,
     *     start_date: string,
     *     end_date: string,
     *     max_date: string,
     *     nama_bulan_list: array<int, string>,
     *     available_years: array<int, int>
     * }
     */
    public function resolveMonth(?string $bulanParam): array
    {
        $now = Carbon::today();
        $tahun = (int) $now->year;
        $bulan = (int) $now->month;

        $raw = trim((string) ($bulanParam ?? ''));
        if (preg_match('/^(\d{4})-(\d{2})$/', $raw, $m)) {
            $parsedYear = (int) $m[1];
            $parsedMonth = (int) $m[2];
            if ($parsedYear >= 2020 && $parsedYear <= (int) $now->year && $parsedMonth >= 1 && $parsedMonth <= 12) {
                if (! ($parsedYear === (int) $now->year && $parsedMonth > (int) $now->month)) {
                    $tahun = $parsedYear;
                    $bulan = $parsedMonth;
                }
            }
        }

        $start = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $max = ($tahun === (int) $now->year && $bulan === (int) $now->month) ? $now->copy() : $end->copy();

        $namaBulanList = RiwayatBulananService::NAMA_BULAN;
        $namaBulan = $namaBulanList[$bulan] ?? ('Bulan '.$bulan);

        $minYear = min(2024, (int) $now->year);
        $availableYears = range((int) $now->year, $minYear);

        return [
            'bulan_param' => sprintf('%04d-%02d', $tahun, $bulan),
            'tahun' => $tahun,
            'bulan' => $bulan,
            'nama_bulan' => $namaBulan,
            'label' => "{$namaBulan} {$tahun}",
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'max_date' => $max->format('Y-m-d'),
            'nama_bulan_list' => $namaBulanList,
            'available_years' => $availableYears,
        ];
    }

    /**
     * Level 1: Ringkasan per Area dalam bulan terpilih (tanpa angka keuangan).
     * Jumlah query konstan terhadap jumlah area & toko (maks. 3 query ke db_makelaran).
     *
     * @param  array<string, mixed>  $month
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     summary: array{total_areas: int, total_stores: int, completed_areas: int, pending_areas: int}
     * }
     */
    public function getAreaSummary(array $month): array
    {
        $areas = $this->storeAreaService->getActiveAreas();
        $stores = $this->storeAreaService->getActiveRetailStores();
        $allStoreCodes = $stores->pluck('kode_toko')->all();

        $storeToAreaCode = [];
        foreach ($stores as $store) {
            $storeToAreaCode[$store['kode_toko']] = $store['kode_area'];
        }

        $perAreaStats = [];
        foreach ($areas as $area) {
            $perAreaStats[$area['kode_area']] = [
                'active_reports' => 0,
                'completed_reports' => 0,
            ];
        }

        if (! empty($allStoreCodes)) {
            $agg = $this->fetchMonthlyActivityStats($allStoreCodes, $month['start_date'], $month['max_date'], false);

            foreach ($agg['laporans'] as $lap) {
                $areaCode = $storeToAreaCode[$lap->kode_toko] ?? null;
                if ($areaCode === null || ! isset($perAreaStats[$areaCode])) {
                    continue;
                }

                $isClosed = $lap->status === 'closed';

                // Semua record laporan harian (termasuk hari open nihil) dihitung dalam progres penyelesaian
                $perAreaStats[$areaCode]['active_reports']++;
                if ($isClosed && $lap->hq_approved_at !== null) {
                    $perAreaStats[$areaCode]['completed_reports']++;
                }
            }
        }

        $rows = [];
        $completedAreas = 0;
        $pendingAreas = 0;

        foreach ($areas as $area) {
            $stats = $perAreaStats[$area['kode_area']] ?? ['active_reports' => 0, 'completed_reports' => 0];
            $active = $stats['active_reports'];
            $completed = $stats['completed_reports'];

            $statusMeta = $this->resolveAggregateStatus($active, $completed);
            if ($statusMeta['key'] === 'completed') {
                $completedAreas++;
            } elseif ($statusMeta['key'] === 'pending') {
                $pendingAreas++;
            }

            $rows[] = [
                'area_id' => $area['id'],
                'kode_area' => $area['kode_area'],
                'nama_area' => $area['nama_area'],
                'wilayah' => $area['wilayah'],
                'store_count' => $area['store_count'],
                'active_reports' => $active,
                'completed_reports' => $completed,
                'progress_label' => $active > 0
                    ? "{$completed} dari {$active} laporan selesai"
                    : 'Belum ada laporan',
                'status_key' => $statusMeta['key'],
                'status_label' => $statusMeta['label'],
                'detail_url' => route('admin.laporan.area', [
                    'areaId' => $area['id'],
                    'bulan' => $month['bulan_param'],
                ]),
            ];
        }

        return [
            'rows' => $rows,
            'summary' => [
                'total_areas' => count($rows),
                'total_stores' => $stores->count(),
                'completed_areas' => $completedAreas,
                'pending_areas' => $pendingAreas,
            ],
        ];
    }

    /**
     * Level 2: Ringkasan per Toko di dalam 1 Area pada bulan terpilih.
     * Jumlah query konstan terhadap jumlah toko dalam area (maks. 3 query ke db_makelaran).
     *
     * @param  array<string, mixed>  $month
     * @return array<string, mixed>|null
     */
    public function getAreaStoresSummary(int $areaId, array $month): ?array
    {
        $area = $this->storeAreaService->getAreaById($areaId);
        if (! $area) {
            return null;
        }

        $stores = $this->storeAreaService->getStoresByAreaId($areaId);
        $storeCodes = $stores->pluck('kode_toko')->all();

        $perStore = [];
        foreach ($stores as $store) {
            $perStore[$store['kode_toko']] = [
                'penjualan' => 0.0,
                'pembelian' => 0.0,
                'active_reports' => 0,
                'completed_reports' => 0,
            ];
        }

        if (! empty($storeCodes)) {
            $agg = $this->fetchMonthlyActivityStats($storeCodes, $month['start_date'], $month['max_date'], true);

            foreach ($agg['laporans'] as $lap) {
                $kode = (string) $lap->kode_toko;
                if (! isset($perStore[$kode])) {
                    continue;
                }

                $lapId = (int) $lap->id;
                $beli = (float) ($agg['beli_totals'][$lapId] ?? 0.0);
                $jual = (float) ($agg['jual_totals'][$lapId] ?? 0.0);

                $perStore[$kode]['pembelian'] += $beli;
                $perStore[$kode]['penjualan'] += $jual;

                $isClosed = $lap->status === 'closed';

                // Semua record laporan harian (termasuk hari open nihil) dihitung dalam progres penyelesaian
                $perStore[$kode]['active_reports']++;
                if ($isClosed && $lap->hq_approved_at !== null) {
                    $perStore[$kode]['completed_reports']++;
                }
            }
        }

        $rows = [];
        $totals = [
            'penjualan' => 0.0,
            'pembelian' => 0.0,
            'laba_rugi' => 0.0,
            'active_reports' => 0,
            'completed_reports' => 0,
        ];

        foreach ($stores as $store) {
            $kode = $store['kode_toko'];
            $st = $perStore[$kode];
            $labaRugi = $st['penjualan'] - $st['pembelian'];
            $statusMeta = $this->resolveAggregateStatus($st['active_reports'], $st['completed_reports']);

            $totals['penjualan'] += $st['penjualan'];
            $totals['pembelian'] += $st['pembelian'];
            $totals['laba_rugi'] += $labaRugi;
            $totals['active_reports'] += $st['active_reports'];
            $totals['completed_reports'] += $st['completed_reports'];

            $rows[] = [
                'store_id' => $store['id'],
                'kode_toko' => $kode,
                'store_call' => $store['store_call'],
                'nama_toko' => $store['nama_toko'],
                'total_penjualan' => $st['penjualan'],
                'total_pembelian' => $st['pembelian'],
                'laba_rugi' => $labaRugi,
                'active_reports' => $st['active_reports'],
                'completed_reports' => $st['completed_reports'],
                'progress_label' => $st['active_reports'] > 0
                    ? "{$st['completed_reports']} dari {$st['active_reports']} laporan selesai"
                    : 'Belum ada laporan',
                'status_key' => $statusMeta['key'],
                'status_label' => $statusMeta['label'],
                'detail_url' => route('admin.laporan.toko', [
                    'storeId' => $store['id'],
                    'bulan' => $month['bulan_param'],
                ]),
            ];
        }

        return [
            'area' => $area,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Level 3: Seluruh hari dalam bulan untuk 1 toko memakai service bersama RiwayatBulananService (read-only).
     * Menjamin angka identik 100% dengan halaman Riwayat toko.
     *
     * @param  array<string, mixed>  $month
     * @return array<string, mixed>|null
     */
    public function getStoreDailySummary(int $storeId, array $month): ?array
    {
        $store = $this->storeAreaService->getStoreById($storeId);
        if (! $store) {
            return null;
        }

        $area = $store['area_id'] > 0
            ? $this->storeAreaService->getAreaById((int) $store['area_id'])
            : null;

        $monthly = $this->riwayatBulananService->getMonthlyData(
            $month['tahun'],
            $month['bulan'],
            $store['kode_toko'],
            $store['nama_toko'],
            null,
            false // Strictly read-only untuk Admin
        );

        $tz = config('app.timezone', 'Asia/Jakarta');
        $firstReportDateRaw = $monthly['firstReportDateRaw'] ?? null;
        $days = [];
        $setorLabaEntries = [];
        $setorModalDates = [];
        foreach ($monthly['dailySummaries'] as $day) {
            $statusMeta = $this->resolveDailyStatus($day, $firstReportDateRaw);
            $hqApprovedAt = $day['hq_approved_at'] ?? null;
            $tanggalFormatted = $day['tanggal']->format('d/m/Y');
            $tanggalRaw = $day['tanggal']->format('Y-m-d');
            $detailUrl = $day['id'] !== null
                ? route('admin.laporan.show', $day['id'])
                : null;

            $setorLabaVal = (float) ($day['setor_laba'] ?? 0.0);
            $hasSetorLaba = abs($setorLabaVal) > 0.0001;
            $setorApprovalStatus = $hasSetorLaba ? (string) ($day['setor_laba_approval_status'] ?? 'pending') : null;
            $setorDecidedName = $day['setor_laba_decided_name'] ?? null;
            $setorDecidedAt = $day['setor_laba_decided_at'] ?? null;
            $setorDecidedAtFormatted = $setorDecidedAt
                ? Carbon::parse($setorDecidedAt)->timezone($tz)->format('d/m/Y H:i').' WIB'
                : null;

            if ($hasSetorLaba) {
                $approvalLabel = match ($setorApprovalStatus) {
                    SetoranLabaApproval::STATUS_APPROVED => 'Disetujui',
                    SetoranLabaApproval::STATUS_REJECTED => 'Ditolak',
                    default => 'Menunggu',
                };
                $setorLabaEntries[] = [
                    'id' => $day['id'],
                    'tanggal_formatted' => $tanggalFormatted,
                    'tanggal_raw' => $tanggalRaw,
                    'nominal' => $setorLabaVal,
                    'status' => $setorApprovalStatus,
                    'status_label' => $approvalLabel,
                    'decided_name' => $setorDecidedName,
                    'decided_at_formatted' => $setorDecidedAtFormatted,
                    'detail_url' => $detailUrl,
                ];
            }

            if (abs((float) ($day['setor_modal'] ?? 0.0)) > 0.0001) {
                $setorModalDates[] = $tanggalFormatted;
            }

            $days[] = [
                'id' => $day['id'],
                'kode' => $day['kode'] ?? null,
                'tanggal' => $day['tanggal'],
                'tanggal_formatted' => $tanggalFormatted,
                'tanggal_raw' => $tanggalRaw,
                'saldo_awal' => $day['saldo_awal'],
                'total_beli' => $day['total_beli'],
                'total_jual' => $day['total_jual'],
                'laba_rugi' => $day['laba_rugi'],
                'saldo_akhir' => $day['saldo_akhir'],
                'status_key' => $statusMeta['key'],
                'status_label' => $statusMeta['label'],
                'kasir_verified_name' => $day['kasir_verified_name'] ?? null,
                'closed_by_name' => $day['closed_by_name'] ?? null,
                'has_setor_laba' => $hasSetorLaba,
                'setor_laba_approval_status' => $setorApprovalStatus,
                'setor_laba_decided_name' => $setorDecidedName,
                'hq_approved_name' => $day['hq_approved_name'] ?? null,
                'hq_approved_at_formatted' => $hqApprovedAt
                    ? Carbon::parse($hqApprovedAt)->timezone($tz)->format('d/m/Y H:i').' WIB'
                    : null,
                'detail_url' => $detailUrl,
            ];
        }

        return [
            'store' => $store,
            'area' => $area,
            'days' => $days,
            'totals' => [
                'total_pembelian' => $monthly['totalPembelianBulan'],
                'total_penjualan' => $monthly['totalPenjualanBulan'],
                'total_laba_rugi' => $monthly['totalLabaRugiBulan'],
                'total_setor_laba' => $monthly['totalSetorLabaBulan'],
                'total_setor_modal' => $monthly['totalSetorModalBulan'],
                'total_pembulatan' => $monthly['totalPembulatanBulan'],
                'saldo_akhir' => $monthly['saldoAkhirBulan'],
                'setor_laba_entries' => $setorLabaEntries,
                'setor_modal_dates' => $setorModalDates,
            ],
        ];
    }

    /**
     * Tentukan status harian pada Level 3.
     *
     * Nilai yang mungkin:
     * - Sistem Belum Digunakan (tidak ada record di DB dan tanggal berada sebelum laporan pertama toko)
     * - Tanpa Transaksi (tidak ada record di DB setelah toko mulai menggunakan sistem)
     * - Belum Tutup Laporan (record open, baik ada transaksi maupun nihil sesuai SOP wajib tutup buku)
     * - Menunggu Admin Area (closed + Setor Laba belum disetujui)
     * - Menunggu Scan HO (closed, hq_approved_at kosong)
     * - Laporan Selesai (closed, hq_approved_at terisi)
     *
     * @param  array<string, mixed>  $day
     * @return array{key: string, label: string}
     */
    public function resolveDailyStatus(array $day, ?string $firstReportDateRaw = null): array
    {
        if (empty($day['id'])) {
            $tanggalRaw = $day['tanggal'] instanceof Carbon
                ? $day['tanggal']->format('Y-m-d')
                : Carbon::parse((string) $day['tanggal'])->format('Y-m-d');

            if ($firstReportDateRaw === null || $tanggalRaw < $firstReportDateRaw) {
                return ['key' => 'before_system', 'label' => 'Sistem Belum Digunakan'];
            }

            return ['key' => 'no_tx', 'label' => 'Tanpa Transaksi'];
        }

        if (($day['status'] ?? 'open') !== 'closed') {
            return ['key' => 'open', 'label' => 'Belum Tutup Laporan'];
        }

        if (! empty($day['hq_approved_at'])) {
            return ['key' => 'completed', 'label' => 'Laporan Selesai'];
        }

        // Status "Menunggu Admin Area"
        if ($this->isWaitingAdminArea($day)) {
            return ['key' => 'waiting_area', 'label' => 'Menunggu Admin Area'];
        }

        return ['key' => 'waiting_ho', 'label' => 'Menunggu Scan HO'];
    }

    /**
     * Laporan yang sudah closed masih menunggu persetujuan Admin Area
     * apabila nominal Setor Laba != 0 dan belum berstatus `approved`.
     *
     * @param  array<string, mixed>  $day
     */
    public function isWaitingAdminArea(array $day): bool
    {
        $setorLaba = (float) ($day['setor_laba'] ?? 0.0);
        if (abs($setorLaba) <= 0.0001) {
            return false;
        }

        return ($day['setor_laba_approval_status'] ?? 'pending') !== SetoranLabaApproval::STATUS_APPROVED;
    }

    /**
     * Status agregat untuk Level 1 (Area) dan Level 2 (Toko).
     *
     * @return array{key: string, label: string}
     */
    protected function resolveAggregateStatus(int $activeReports, int $completedReports): array
    {
        if ($activeReports <= 0) {
            return ['key' => 'empty', 'label' => '-'];
        }

        if ($completedReports >= $activeReports) {
            return ['key' => 'completed', 'label' => 'Laporan Selesai'];
        }

        return ['key' => 'pending', 'label' => 'Pending'];
    }

    /**
     * Tentukan apakah sebuah record laporan_harian memiliki aktivitas transaksi.
     */
    protected function hasReportActivity(object $lap, int $beliCount, int $notaCount): bool
    {
        return $beliCount > 0
            || $notaCount > 0
            || (float) ($lap->pinjam_modal_kasir ?? 0) > 0
            || (float) ($lap->tambahan_modal ?? 0) > 0
            || abs((float) ($lap->setor_laba_mkl ?? 0)) > 0.0001
            || (float) ($lap->setor_modal_mkl ?? 0) > 0;
    }

    /**
     * Ambil seluruh laporan & agregasi pembelian/penjualan dalam 3 query konstan pada db_makelaran.
     *
     * @param  array<int, string>  $storeCodes
     * @return array{
     *     laporans: Collection<int, object>,
     *     beli_counts: array<int, int>,
     *     nota_counts: array<int, int>,
     *     beli_totals: array<int, float>,
     *     jual_totals: array<int, float>
     * }
     */
    protected function fetchMonthlyActivityStats(array $storeCodes, string $startDate, string $maxDate, bool $withFinancialTotals): array
    {
        $laporans = LaporanHarian::query()
            ->whereIn('kode_toko', $storeCodes)
            ->whereBetween('tanggal', [$startDate, $maxDate])
            ->get([
                'id',
                'kode_toko',
                'status',
                'hq_approved_at',
                'pinjam_modal_kasir',
                'tambahan_modal',
                'setor_laba_mkl',
                'setor_modal_mkl',
            ]);

        $laporanIds = $laporans->pluck('id')->all();

        $beliCounts = [];
        $notaCounts = [];
        $beliTotals = [];
        $jualTotals = [];

        if (! empty($laporanIds)) {
            $beliSelect = $withFinancialTotals
                ? 'laporan_harian_id, COUNT(id) as cnt, COALESCE(SUM(harga_total), 0) as total'
                : 'laporan_harian_id, COUNT(id) as cnt';

            $beliRows = Pembelian::whereIn('laporan_harian_id', $laporanIds)
                ->groupBy('laporan_harian_id')
                ->selectRaw($beliSelect)
                ->get();

            foreach ($beliRows as $row) {
                $id = (int) $row->laporan_harian_id;
                $beliCounts[$id] = (int) $row->cnt;
                if ($withFinancialTotals) {
                    $beliTotals[$id] = (float) $row->total;
                }
            }

            if ($withFinancialTotals) {
                $jualRows = DB::connection('db_makelaran')
                    ->table('nota_penjualan')
                    ->leftJoin('nota_item', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
                    ->whereIn('nota_penjualan.laporan_harian_id', $laporanIds)
                    ->groupBy('nota_penjualan.laporan_harian_id')
                    ->selectRaw('nota_penjualan.laporan_harian_id, COUNT(DISTINCT nota_penjualan.id) as cnt, COALESCE(SUM(nota_item.total), 0) as total')
                    ->get();

                foreach ($jualRows as $row) {
                    $id = (int) $row->laporan_harian_id;
                    $notaCounts[$id] = (int) $row->cnt;
                    $jualTotals[$id] = (float) $row->total;
                }
            } else {
                $notaRows = DB::connection('db_makelaran')
                    ->table('nota_penjualan')
                    ->whereIn('laporan_harian_id', $laporanIds)
                    ->groupBy('laporan_harian_id')
                    ->selectRaw('laporan_harian_id, COUNT(id) as cnt')
                    ->get();

                foreach ($notaRows as $row) {
                    $notaCounts[(int) $row->laporan_harian_id] = (int) $row->cnt;
                }
            }
        }

        return [
            'laporans' => $laporans,
            'beli_counts' => $beliCounts,
            'nota_counts' => $notaCounts,
            'beli_totals' => $beliTotals,
            'jual_totals' => $jualTotals,
        ];
    }
}
