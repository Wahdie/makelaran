<?php

namespace App\Services\Admin;

use App\Models\LaporanHarian;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Services\DocumentSecurityService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Layanan query baca-saja untuk seluruh halaman Dashboard Admin (Fase 1).
 *
 * Prinsip arsitektur:
 * - Tidak pernah melakukan JOIN lintas database (db_wamb vs db_makelaran).
 * - Seluruh agregasi pembelian (non-soft-delete) & penjualan (SUM nota_item.total)
 *   menggunakan GROUP BY di SQL sehingga jumlah query konstan terhadap jumlah toko (bebas N+1).
 * - Seluruh kalkulasi Laba/Rugi & Saldo Akhir mengacu pada single source of truth
 *   LaporanHarian::hitungRingkasanDenganTotal() / hitungRingkasanDariKomponen().
 */
class AdminReportQueryService
{
    public function __construct(
        protected StoreAreaService $storeAreaService
    ) {}

    /**
     * Data lengkap untuk halaman /admin (Ringkasan):
     * - Kartu KPI (Penjualan, Pembelian, Laba/Rugi, Jumlah Nota, Open vs Closed)
     * - Tren harian penjualan vs pembelian
     * - Peringkat toko
     * - Status tutup buku per toko pada monitoring_date (sparse store -> "Belum ada laporan")
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getDashboardSummary(array $filters): array
    {
        $filteredStores = $this->storeAreaService->resolveFilteredStores(
            $filters['areas'] ?? ($filters['area'] ?? null),
            $filters['stores'] ?? []
        );
        $storeCodes = $filteredStores->pluck('kode_toko')->all();
        $storesMap = $filteredStores->keyBy('kode_toko')->all();
        $monitoringDate = (string) $filters['monitoring_date'];

        if (empty($storeCodes)) {
            return [
                'kpi' => [
                    'total_penjualan' => 0.0,
                    'total_pembelian' => 0.0,
                    'laba_rugi' => 0.0,
                    'jumlah_nota' => 0,
                    'laporan_count' => 0,
                    'open_count' => 0,
                    'closed_count' => 0,
                    'toko_aktif_count' => 0,
                    'total_toko_terfilter' => 0,
                ],
                'daily_trend' => $this->buildEmptyDailyTrend($filters['start_date'], $filters['end_date']),
                'store_ranking' => [],
                'monitoring_date' => $monitoringDate,
                'closing_status' => [],
                'closing_counts' => [
                    'closed' => 0,
                    'open' => 0,
                    'belum_ada_laporan' => 0,
                    'total' => 0,
                ],
            ];
        }

        // 1. Ambil seluruh laporan harian pada periode + toko + status terpilih
        $laporans = $this->baseLaporanQuery($filters, $storeCodes)
            ->orderBy('tanggal')
            ->orderBy('kode_toko')
            ->get([
                'id',
                'tanggal',
                'kode_toko',
                'saldo_awal',
                'pinjam_modal_kasir',
                'tambahan_modal',
                'setor_laba_mkl',
                'setor_modal_mkl',
                'pembulatan',
                'status',
                'closed_at',
                'closed_by_name',
            ]);

        // 2 & 3. Agregasi pembelian (deleted_at IS NULL) dan penjualan+nota dalam 2 query SQL GROUP BY
        $aggregates = $this->fetchAggregatesForPeriod($filters['start_date'], $filters['end_date'], $storeCodes);

        // Siapkan kerangka tren harian (setiap tanggal dalam rentang muncul agar grafik rapi)
        $trendByDate = [];
        foreach ($this->buildEmptyDailyTrend($filters['start_date'], $filters['end_date']) as $dayRow) {
            $trendByDate[$dayRow['tanggal']] = $dayRow;
        }

        $totalPenjualan = 0.0;
        $totalPembelian = 0.0;
        $totalLabaRugi = 0.0;
        $totalNota = 0;
        $openCount = 0;
        $closedCount = 0;
        $perStore = [];

        foreach ($laporans as $lap) {
            $lapId = (int) $lap->id;
            $beli = (float) ($aggregates['pembelian'][$lapId] ?? 0.0);
            $jual = (float) ($aggregates['penjualan'][$lapId] ?? 0.0);
            $notaCount = (int) ($aggregates['nota_count'][$lapId] ?? 0);
            $ringkasan = $lap->hitungRingkasanDenganTotal($beli, $jual);

            $totalPembelian += $ringkasan['total_pembelian'];
            $totalPenjualan += $ringkasan['total_penjualan'];
            $totalLabaRugi += $ringkasan['laba_rugi'];
            $totalNota += $notaCount;

            if ($lap->isClosed()) {
                $closedCount++;
            } else {
                $openCount++;
            }

            $tglStr = $this->formatDateString($lap->tanggal);
            if (isset($trendByDate[$tglStr])) {
                $trendByDate[$tglStr]['total_pembelian'] += $ringkasan['total_pembelian'];
                $trendByDate[$tglStr]['total_penjualan'] += $ringkasan['total_penjualan'];
                $trendByDate[$tglStr]['laba_rugi'] += $ringkasan['laba_rugi'];
            }

            $kodeToko = (string) $lap->kode_toko;
            if (! isset($perStore[$kodeToko])) {
                $storeMeta = $storesMap[$kodeToko] ?? $this->storeAreaService->getStoreInfo($kodeToko);
                $perStore[$kodeToko] = [
                    'store_id' => (int) ($storeMeta['id'] ?? 0),
                    'kode_toko' => $kodeToko,
                    'kode_toko_str' => $storeMeta['kode_toko_str'],
                    'store_call' => $storeMeta['store_call'],
                    'nama_toko' => $storeMeta['nama_toko'],
                    'kode_area' => $storeMeta['kode_area'],
                    'nama_area' => $storeMeta['nama_area'],
                    'total_pembelian' => 0.0,
                    'total_penjualan' => 0.0,
                    'laba_rugi' => 0.0,
                    'jumlah_nota' => 0,
                    'hari_aktif' => 0,
                    'hari_belum_tutup_buku' => 0,
                ];
            }

            $perStore[$kodeToko]['total_pembelian'] += $ringkasan['total_pembelian'];
            $perStore[$kodeToko]['total_penjualan'] += $ringkasan['total_penjualan'];
            $perStore[$kodeToko]['laba_rugi'] += $ringkasan['laba_rugi'];
            $perStore[$kodeToko]['jumlah_nota'] += $notaCount;
            $perStore[$kodeToko]['hari_aktif']++;
            if (! $lap->isClosed()) {
                $perStore[$kodeToko]['hari_belum_tutup_buku']++;
            }
        }

        // Peringkat toko: urutkan total penjualan tertinggi -> laba tertinggi -> nama toko (Top 10)
        $storeRankingAll = array_values($perStore);
        usort($storeRankingAll, function (array $a, array $b): int {
            return ($b['total_penjualan'] <=> $a['total_penjualan'])
                ?: ($b['laba_rugi'] <=> $a['laba_rugi'])
                ?: strcmp($a['store_call'], $b['store_call']);
        });
        $totalStoreRankingCount = count($storeRankingAll);
        $storeRanking = array_slice($storeRankingAll, 0, 10);

        // 4. Status Tutup Buku per Toko pada monitoring_date (menampilkan semua toko terfilter;
        //    sparse store tanpa record tampil sebagai "Belum ada laporan")
        if (($filters['status'] ?? 'all') === 'all') {
            $monitoringLaporans = $laporans
                ->filter(fn (LaporanHarian $lap) => $this->formatDateString($lap->tanggal) === $monitoringDate)
                ->keyBy('kode_toko');
            $monitoringAggregates = $aggregates;
        } else {
            // Bila filter status != all, ambil status lengkap pada monitoring_date agar monitoring tutup buku tetap akurat
            $monitoringLaporans = LaporanHarian::query()
                ->where('tanggal', $monitoringDate)
                ->whereIn('kode_toko', $storeCodes)
                ->get([
                    'id',
                    'tanggal',
                    'kode_toko',
                    'saldo_awal',
                    'pinjam_modal_kasir',
                    'tambahan_modal',
                    'setor_laba_mkl',
                    'setor_modal_mkl',
                    'pembulatan',
                    'status',
                    'closed_at',
                    'closed_by_name',
                ])
                ->keyBy('kode_toko');
            $monitoringAggregates = $this->fetchAggregatesForPeriod($monitoringDate, $monitoringDate, $storeCodes);
        }

        $closingStatus = [];
        $closingCounts = [
            'closed' => 0,
            'open' => 0,
            'belum_ada_laporan' => 0,
            'total' => $filteredStores->count(),
        ];

        foreach ($filteredStores as $storeMeta) {
            $kodeToko = $storeMeta['kode_toko'];
            /** @var LaporanHarian|null $lap */
            $lap = $monitoringLaporans->get($kodeToko);

            if (! $lap) {
                $closingCounts['belum_ada_laporan']++;
                $closingStatus[] = [
                    'kode_toko' => $kodeToko,
                    'kode_toko_str' => $storeMeta['kode_toko_str'],
                    'store_call' => $storeMeta['store_call'],
                    'nama_toko' => $storeMeta['nama_toko'],
                    'kode_area' => $storeMeta['kode_area'],
                    'nama_area' => $storeMeta['nama_area'],
                    'status' => 'belum_ada_laporan',
                    'status_label' => 'Belum ada laporan',
                    'laporan_id' => null,
                    'total_pembelian' => 0.0,
                    'total_penjualan' => 0.0,
                    'laba_rugi' => 0.0,
                    'saldo_akhir' => null,
                    'closed_at' => null,
                    'closed_by_name' => null,
                ];

                continue;
            }

            $lapId = (int) $lap->id;
            $beli = (float) ($monitoringAggregates['pembelian'][$lapId] ?? 0.0);
            $jual = (float) ($monitoringAggregates['penjualan'][$lapId] ?? 0.0);
            $ringkasan = $lap->hitungRingkasanDenganTotal($beli, $jual);

            $isClosed = $lap->isClosed();
            if ($isClosed) {
                $closingCounts['closed']++;
            } else {
                $closingCounts['open']++;
            }

            $closingStatus[] = [
                'kode_toko' => $kodeToko,
                'kode_toko_str' => $storeMeta['kode_toko_str'],
                'store_call' => $storeMeta['store_call'],
                'nama_toko' => $storeMeta['nama_toko'],
                'kode_area' => $storeMeta['kode_area'],
                'nama_area' => $storeMeta['nama_area'],
                'status' => $isClosed ? 'closed' : 'open',
                'status_label' => $isClosed ? 'Tutup Laporan' : 'Belum Tutup Laporan',
                'laporan_id' => $lapId,
                'total_pembelian' => $ringkasan['total_pembelian'],
                'total_penjualan' => $ringkasan['total_penjualan'],
                'laba_rugi' => $ringkasan['laba_rugi'],
                'saldo_akhir' => $ringkasan['saldo_akhir'],
                'closed_at' => $lap->closed_at,
                'closed_by_name' => $lap->closed_by_name,
            ];
        }

        // Prioritaskan toko yang belum tutup buku (open) di paling atas, lalu belum ada laporan, lalu sudah tutup buku
        $statusPriority = ['open' => 0, 'belum_ada_laporan' => 1, 'closed' => 2];
        usort($closingStatus, function (array $a, array $b) use ($statusPriority): int {
            return ($statusPriority[$a['status']] <=> $statusPriority[$b['status']])
                ?: strcmp($a['nama_area'], $b['nama_area'])
                ?: strcmp($a['store_call'], $b['store_call']);
        });

        return [
            'kpi' => [
                'total_penjualan' => $totalPenjualan,
                'total_pembelian' => $totalPembelian,
                'laba_rugi' => $totalLabaRugi,
                'jumlah_nota' => $totalNota,
                'laporan_count' => $laporans->count(),
                'open_count' => $openCount,
                'closed_count' => $closedCount,
                'toko_aktif_count' => count($perStore),
                'total_toko_terfilter' => $filteredStores->count(),
            ],
            'daily_trend' => array_values($trendByDate),
            'store_ranking' => $storeRanking,
            'total_store_ranking_count' => $totalStoreRankingCount,
            'monitoring_date' => $monitoringDate,
            'closing_status' => $closingStatus,
            'closing_counts' => $closingCounts,
        ];
    }

    /**
     * Data monitoring status tutup buku per toko untuk halaman /admin/tutup-buku
     * dengan filter tanggal pantau independen (default hari ini).
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     tanggal_pantau: string,
     *     counts: array{closed: int, open: int, belum_ada_laporan: int, total: int},
     *     rows: array<int, array<string, mixed>>
     * }
     */
    public function getClosingMonitoring(array $filters): array
    {
        $modePantau = (string) ($filters['mode_pantau'] ?? 'harian');
        if ($modePantau === 'bulanan') {
            return $this->getMonthlyClosingMonitoring($filters);
        }

        $tanggalPantau = (string) ($filters['tanggal_pantau'] ?? Carbon::today()->format('Y-m-d'));
        $tanggalPantauFormatted = Carbon::parse($tanggalPantau)->format('d/m/Y');
        $bulanParam = Carbon::parse($tanggalPantau)->format('Y-m');
        $statusFilter = (string) ($filters['status_pantau'] ?? 'all');

        $filteredStores = $this->storeAreaService->resolveFilteredStores(
            $filters['areas'] ?? ($filters['area'] ?? null),
            $filters['stores'] ?? []
        );
        $storeCodes = $filteredStores->pluck('kode_toko')->all();

        $counts = [
            'closed' => 0,
            'open' => 0,
            'belum_ada_laporan' => 0,
            'total' => $filteredStores->count(),
        ];

        if (empty($storeCodes)) {
            return [
                'tanggal_pantau' => $tanggalPantau,
                'counts' => $counts,
                'rows' => [],
            ];
        }

        $laporans = LaporanHarian::query()
            ->where('tanggal', $tanggalPantau)
            ->whereIn('kode_toko', $storeCodes)
            ->get([
                'id',
                'tanggal',
                'kode_toko',
                'saldo_awal',
                'pinjam_modal_kasir',
                'tambahan_modal',
                'setor_laba_mkl',
                'setor_modal_mkl',
                'pembulatan',
                'status',
                'closed_at',
                'closed_by_name',
            ])
            ->keyBy('kode_toko');

        $earliestDatesByStore = $this->fetchEarliestReportDatesByStore($storeCodes);
        $aggregates = $this->fetchAggregatesForPeriod($tanggalPantau, $tanggalPantau, $storeCodes);

        $rows = [];
        foreach ($filteredStores as $storeMeta) {
            $kodeToko = $storeMeta['kode_toko'];
            $tokoUrl = ($storeMeta['id'] ?? 0) > 0
                ? route('admin.laporan.toko', ['storeId' => $storeMeta['id'], 'bulan' => $bulanParam])
                : null;
            $earliestDate = $earliestDatesByStore[$kodeToko] ?? null;
            $firstReportDateFormatted = $earliestDate ? Carbon::parse($earliestDate)->format('d/m/Y') : null;
            /** @var LaporanHarian|null $lap */
            $lap = $laporans->get($kodeToko);

            if (! $lap) {
                $isBeforeSystemStart = $earliestDate === null || $tanggalPantau < $earliestDate;
                $counts['belum_ada_laporan']++;
                $row = [
                    'kode_toko' => $kodeToko,
                    'kode_toko_str' => $storeMeta['kode_toko_str'],
                    'store_call' => $storeMeta['store_call'],
                    'nama_toko' => $storeMeta['nama_toko'],
                    'kode_area' => $storeMeta['kode_area'],
                    'nama_area' => $storeMeta['nama_area'],
                    'status' => 'belum_ada_laporan',
                    'status_label' => $isBeforeSystemStart ? 'Sistem belum digunakan' : 'Belum ada laporan',
                    'is_before_system_start' => $isBeforeSystemStart,
                    'first_report_date' => $earliestDate,
                    'first_report_date_formatted' => $firstReportDateFormatted,
                    'laporan_id' => null,
                    'total_pembelian' => 0.0,
                    'total_penjualan' => 0.0,
                    'laba_rugi' => 0.0,
                    'saldo_akhir' => null,
                    'closed_at' => null,
                    'closed_by_name' => null,
                    'tanggal_belum_tutup' => $isBeforeSystemStart ? null : $tanggalPantau,
                    'tanggal_belum_tutup_formatted' => $isBeforeSystemStart ? 'Sistem belum digunakan' : $tanggalPantauFormatted,
                    'unclosed_days_count' => $isBeforeSystemStart ? 0 : 1,
                    'unclosed_dates' => $isBeforeSystemStart ? [] : [[
                        'tanggal' => $tanggalPantau,
                        'tanggal_formatted' => $tanggalPantauFormatted,
                        'status' => 'belum_ada_laporan',
                        'status_label' => 'Belum ada laporan',
                        'laporan_id' => null,
                        'detail_url' => null,
                        'total_pembelian' => 0.0,
                        'total_penjualan' => 0.0,
                    ]],
                    'toko_url' => $tokoUrl,
                ];
            } else {
                $lapId = (int) $lap->id;
                $beli = (float) ($aggregates['pembelian'][$lapId] ?? 0.0);
                $jual = (float) ($aggregates['penjualan'][$lapId] ?? 0.0);
                $ringkasan = $lap->hitungRingkasanDenganTotal($beli, $jual);

                $isClosed = $lap->isClosed();
                if ($isClosed) {
                    $counts['closed']++;
                } else {
                    $counts['open']++;
                }

                $row = [
                    'kode_toko' => $kodeToko,
                    'kode_toko_str' => $storeMeta['kode_toko_str'],
                    'store_call' => $storeMeta['store_call'],
                    'nama_toko' => $storeMeta['nama_toko'],
                    'kode_area' => $storeMeta['kode_area'],
                    'nama_area' => $storeMeta['nama_area'],
                    'status' => $isClosed ? 'closed' : 'open',
                    'status_label' => $isClosed ? 'Tutup laporan' : 'Belum tutup laporan',
                    'is_before_system_start' => false,
                    'first_report_date' => $earliestDate,
                    'first_report_date_formatted' => $firstReportDateFormatted,
                    'laporan_id' => $lapId,
                    'total_pembelian' => $ringkasan['total_pembelian'],
                    'total_penjualan' => $ringkasan['total_penjualan'],
                    'laba_rugi' => $ringkasan['laba_rugi'],
                    'saldo_akhir' => $ringkasan['saldo_akhir'],
                    'closed_at' => $lap->closed_at,
                    'closed_by_name' => $lap->closed_by_name,
                    'tanggal_belum_tutup' => $isClosed ? null : $tanggalPantau,
                    'tanggal_belum_tutup_formatted' => $isClosed ? '-' : $tanggalPantauFormatted,
                    'unclosed_days_count' => $isClosed ? 0 : 1,
                    'unclosed_dates' => $isClosed ? [] : [[
                        'tanggal' => $tanggalPantau,
                        'tanggal_formatted' => $tanggalPantauFormatted,
                        'status' => 'open',
                        'status_label' => 'Belum tutup laporan',
                        'laporan_id' => $lapId,
                        'detail_url' => route('admin.laporan.show', $lapId),
                        'total_pembelian' => $ringkasan['total_pembelian'],
                        'total_penjualan' => $ringkasan['total_penjualan'],
                    ]],
                    'toko_url' => $tokoUrl,
                ];
            }

            if ($statusFilter === 'all' || $row['status'] === $statusFilter) {
                $rows[] = $row;
            }
        }

        $statusPriority = ['open' => 0, 'belum_ada_laporan' => 1, 'closed' => 2];
        usort($rows, function (array $a, array $b) use ($statusPriority): int {
            return ($statusPriority[$a['status']] <=> $statusPriority[$b['status']])
                ?: ((int) ($a['is_before_system_start'] ?? false) <=> (int) ($b['is_before_system_start'] ?? false))
                ?: strcmp($a['nama_area'], $b['nama_area'])
                ?: strcmp($a['store_call'], $b['store_call']);
        });

        return [
            'tanggal_pantau' => $tanggalPantau,
            'counts' => $counts,
            'rows' => $rows,
        ];
    }

    /**
     * Monitoring Tutup Buku per Bulan: untuk setiap toko menampilkan tanggal paling awal
     * dalam bulan tersebut yang belum ditutup buku (jumlah query konstan: 3 query ke db_makelaran).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function getMonthlyClosingMonitoring(array $filters): array
    {
        $today = Carbon::today();
        $bulanPantau = (string) ($filters['bulan_pantau'] ?? $today->format('Y-m'));
        $monthStart = Carbon::createFromFormat('Y-m-d', $bulanPantau.'-01')->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $maxDate = $monthEnd->gt($today) ? $today->copy() : $monthEnd->copy();

        $startStr = $monthStart->format('Y-m-d');
        $maxStr = $maxDate->format('Y-m-d');
        $statusFilter = (string) ($filters['status_pantau'] ?? 'all');

        $filteredStores = $this->storeAreaService->resolveFilteredStores(
            $filters['areas'] ?? ($filters['area'] ?? null),
            $filters['stores'] ?? []
        );
        $storeCodes = $filteredStores->pluck('kode_toko')->all();

        $counts = [
            'closed' => 0,
            'open' => 0,
            'belum_ada_laporan' => 0,
            'total' => $filteredStores->count(),
        ];

        if (empty($storeCodes)) {
            return [
                'bulan_pantau' => $bulanPantau,
                'counts' => $counts,
                'rows' => [],
            ];
        }

        $allDates = [];
        $cursor = $monthStart->copy();
        while ($cursor->lte($maxDate)) {
            $allDates[] = $cursor->format('Y-m-d');
            $cursor->addDay();
        }

        $laporans = LaporanHarian::query()
            ->whereBetween('tanggal', [$startStr, $maxStr])
            ->whereIn('kode_toko', $storeCodes)
            ->orderBy('tanggal', 'asc')
            ->get([
                'id',
                'tanggal',
                'kode_toko',
                'saldo_awal',
                'pinjam_modal_kasir',
                'tambahan_modal',
                'setor_laba_mkl',
                'setor_modal_mkl',
                'pembulatan',
                'status',
                'closed_at',
                'closed_by_name',
            ]);

        $laporansByStore = [];
        foreach ($laporans as $lap) {
            $tglKey = $lap->tanggal instanceof Carbon
                ? $lap->tanggal->format('Y-m-d')
                : Carbon::parse((string) $lap->tanggal)->format('Y-m-d');
            $laporansByStore[(string) $lap->kode_toko][$tglKey] = $lap;
        }

        $earliestDatesByStore = $this->fetchEarliestReportDatesByStore($storeCodes);
        $aggregates = $this->fetchAggregatesForPeriod($startStr, $maxStr, $storeCodes);

        $rows = [];
        foreach ($filteredStores as $storeMeta) {
            $kodeToko = $storeMeta['kode_toko'];
            $storeMap = $laporansByStore[$kodeToko] ?? [];
            $earliestDate = $earliestDatesByStore[$kodeToko] ?? null;
            $firstReportDateFormatted = $earliestDate ? Carbon::parse($earliestDate)->format('d/m/Y') : null;
            $isBeforeSystemStart = $earliestDate === null || $maxStr < $earliestDate;
            $tokoUrl = ($storeMeta['id'] ?? 0) > 0
                ? route('admin.laporan.toko', ['storeId' => $storeMeta['id'], 'bulan' => $bulanPantau])
                : null;

            if ($isBeforeSystemStart) {
                $counts['belum_ada_laporan']++;
                $row = [
                    'kode_toko' => $kodeToko,
                    'kode_toko_str' => $storeMeta['kode_toko_str'],
                    'store_call' => $storeMeta['store_call'],
                    'nama_toko' => $storeMeta['nama_toko'],
                    'kode_area' => $storeMeta['kode_area'],
                    'nama_area' => $storeMeta['nama_area'],
                    'status' => 'belum_ada_laporan',
                    'status_label' => 'Sistem belum digunakan',
                    'is_before_system_start' => true,
                    'first_report_date' => $earliestDate,
                    'first_report_date_formatted' => $firstReportDateFormatted,
                    'laporan_id' => null,
                    'total_pembelian' => 0.0,
                    'total_penjualan' => 0.0,
                    'laba_rugi' => 0.0,
                    'saldo_akhir' => null,
                    'closed_at' => null,
                    'closed_by_name' => null,
                    'tanggal_belum_tutup' => null,
                    'tanggal_belum_tutup_formatted' => 'Sistem belum digunakan',
                    'unclosed_days_count' => 0,
                    'unclosed_dates' => [],
                    'toko_url' => $tokoUrl,
                ];
            } elseif (empty($storeMap)) {
                $effectiveDates = array_values(array_filter($allDates, fn (string $dStr): bool => $dStr >= $earliestDate));
                $firstEffective = $effectiveDates[0] ?? $startStr;
                $counts['belum_ada_laporan']++;
                $unclosedDates = array_map(fn (string $dStr): array => [
                    'tanggal' => $dStr,
                    'tanggal_formatted' => Carbon::parse($dStr)->format('d/m/Y'),
                    'status' => 'belum_ada_laporan',
                    'status_label' => 'Belum ada laporan',
                    'laporan_id' => null,
                    'detail_url' => null,
                    'total_pembelian' => 0.0,
                    'total_penjualan' => 0.0,
                ], $effectiveDates);

                $row = [
                    'kode_toko' => $kodeToko,
                    'kode_toko_str' => $storeMeta['kode_toko_str'],
                    'store_call' => $storeMeta['store_call'],
                    'nama_toko' => $storeMeta['nama_toko'],
                    'kode_area' => $storeMeta['kode_area'],
                    'nama_area' => $storeMeta['nama_area'],
                    'status' => 'belum_ada_laporan',
                    'status_label' => 'Belum ada laporan',
                    'is_before_system_start' => false,
                    'first_report_date' => $earliestDate,
                    'first_report_date_formatted' => $firstReportDateFormatted,
                    'laporan_id' => null,
                    'total_pembelian' => 0.0,
                    'total_penjualan' => 0.0,
                    'laba_rugi' => 0.0,
                    'saldo_akhir' => null,
                    'closed_at' => null,
                    'closed_by_name' => null,
                    'tanggal_belum_tutup' => $firstEffective,
                    'tanggal_belum_tutup_formatted' => Carbon::parse($firstEffective)->format('d/m/Y'),
                    'unclosed_days_count' => count($effectiveDates),
                    'unclosed_dates' => $unclosedDates,
                    'toko_url' => $tokoUrl,
                ];
            } else {
                $totalBeli = 0.0;
                $totalJual = 0.0;
                $lastSaldoAkhir = null;
                $lastClosedAt = null;
                $lastClosedBy = null;
                $lastLapId = null;

                $earliestUnclosedDate = null;
                $unclosedDaysCount = 0;
                $unclosedDates = [];

                foreach ($allDates as $dStr) {
                    // Jangan hitung hari-hari sebelum toko mulai menggunakan sistem sebagai belum tutup buku
                    if ($dStr < $earliestDate) {
                        continue;
                    }

                    /** @var LaporanHarian|null $lap */
                    $lap = $storeMap[$dStr] ?? null;

                    if (! $lap) {
                        $unclosedDaysCount++;
                        if ($earliestUnclosedDate === null) {
                            $earliestUnclosedDate = $dStr;
                        }
                        $unclosedDates[] = [
                            'tanggal' => $dStr,
                            'tanggal_formatted' => Carbon::parse($dStr)->format('d/m/Y'),
                            'status' => 'belum_ada_laporan',
                            'status_label' => 'Belum ada laporan',
                            'laporan_id' => null,
                            'detail_url' => null,
                            'total_pembelian' => 0.0,
                            'total_penjualan' => 0.0,
                        ];

                        continue;
                    }

                    $lapId = (int) $lap->id;
                    $lastLapId = $lapId;
                    $beli = (float) ($aggregates['pembelian'][$lapId] ?? 0.0);
                    $jual = (float) ($aggregates['penjualan'][$lapId] ?? 0.0);
                    $ringkasan = $lap->hitungRingkasanDenganTotal($beli, $jual);

                    $totalBeli += $beli;
                    $totalJual += $jual;
                    $lastSaldoAkhir = $ringkasan['saldo_akhir'];

                    if ($lap->isClosed()) {
                        $lastClosedAt = $lap->closed_at;
                        $lastClosedBy = $lap->closed_by_name;
                    } else {
                        $unclosedDaysCount++;
                        if ($earliestUnclosedDate === null) {
                            $earliestUnclosedDate = $dStr;
                        }
                        $unclosedDates[] = [
                            'tanggal' => $dStr,
                            'tanggal_formatted' => Carbon::parse($dStr)->format('d/m/Y'),
                            'status' => 'open',
                            'status_label' => 'Belum tutup laporan',
                            'laporan_id' => $lapId,
                            'detail_url' => route('admin.laporan.show', $lapId),
                            'total_pembelian' => $beli,
                            'total_penjualan' => $jual,
                        ];
                    }
                }

                $allClosed = $earliestUnclosedDate === null;
                if ($allClosed) {
                    $counts['closed']++;
                } else {
                    $counts['open']++;
                }

                $row = [
                    'kode_toko' => $kodeToko,
                    'kode_toko_str' => $storeMeta['kode_toko_str'],
                    'store_call' => $storeMeta['store_call'],
                    'nama_toko' => $storeMeta['nama_toko'],
                    'kode_area' => $storeMeta['kode_area'],
                    'nama_area' => $storeMeta['nama_area'],
                    'status' => $allClosed ? 'closed' : 'open',
                    'status_label' => $allClosed ? 'Tutup laporan' : 'Belum tutup laporan',
                    'is_before_system_start' => false,
                    'first_report_date' => $earliestDate,
                    'first_report_date_formatted' => $firstReportDateFormatted,
                    'laporan_id' => $lastLapId,
                    'total_pembelian' => $totalBeli,
                    'total_penjualan' => $totalJual,
                    'laba_rugi' => $totalJual - $totalBeli,
                    'saldo_akhir' => $lastSaldoAkhir,
                    'closed_at' => $lastClosedAt,
                    'closed_by_name' => $lastClosedBy,
                    'tanggal_belum_tutup' => $earliestUnclosedDate,
                    'tanggal_belum_tutup_formatted' => $earliestUnclosedDate
                        ? Carbon::parse($earliestUnclosedDate)->format('d/m/Y')
                        : '-',
                    'unclosed_days_count' => $unclosedDaysCount,
                    'unclosed_dates' => $unclosedDates,
                    'toko_url' => $tokoUrl,
                ];
            }

            if ($statusFilter === 'all' || $row['status'] === $statusFilter) {
                $rows[] = $row;
            }
        }

        $statusPriority = ['open' => 0, 'belum_ada_laporan' => 1, 'closed' => 2];
        usort($rows, function (array $a, array $b) use ($statusPriority): int {
            return ($statusPriority[$a['status']] <=> $statusPriority[$b['status']])
                ?: ((int) ($a['is_before_system_start'] ?? false) <=> (int) ($b['is_before_system_start'] ?? false))
                ?: strcmp($a['tanggal_belum_tutup'] ?? '9999-12-31', $b['tanggal_belum_tutup'] ?? '9999-12-31')
                ?: strcmp($a['nama_area'], $b['nama_area'])
                ?: strcmp($a['store_call'], $b['store_call']);
        });

        return [
            'bulan_pantau' => $bulanPantau,
            'counts' => $counts,
            'rows' => $rows,
        ];
    }

    /**
     * Ambil tanggal laporan paling awal per kode_toko dalam 1 query GROUP BY (bebas N+1).
     *
     * @param  array<int, string>  $storeCodes
     * @return array<string, string>
     */
    protected function fetchEarliestReportDatesByStore(array $storeCodes): array
    {
        if (empty($storeCodes)) {
            return [];
        }

        return LaporanHarian::query()
            ->whereIn('kode_toko', $storeCodes)
            ->groupBy('kode_toko')
            ->selectRaw('kode_toko, MIN(tanggal) as earliest_tanggal')
            ->pluck('earliest_tanggal', 'kode_toko')
            ->map(fn ($date): string => Carbon::parse((string) $date)->format('Y-m-d'))
            ->all();
    }

    /**
     * Data tabel laporan harian lintas toko untuk /admin/laporan:
     * - Server-side pagination + sorting seluruh kolom (termasuk kolom terhitung)
     * - Footer total halaman aktif + total seluruh hasil filter
     * - Jumlah query konstan (tanpa N+1)
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     paginator: LengthAwarePaginator,
     *     page_totals: array<string, float|int>,
     *     overall_totals: array<string, float|int>
     * }
     */
    public function getPaginatedLaporan(array $filters): array
    {
        $storeCodes = $this->storeAreaService->resolveFilteredStoreCodes(
            $filters['areas'] ?? ($filters['area'] ?? null),
            $filters['stores'] ?? []
        );

        $emptyTotals = $this->zeroTotals();

        if (empty($storeCodes)) {
            return [
                'paginator' => new LengthAwarePaginator([], 0, (int) ($filters['per_page'] ?? 25)),
                'page_totals' => $emptyTotals,
                'overall_totals' => $emptyTotals,
            ];
        }

        $query = $this->buildJoinedLaporanQuery($filters, $storeCodes);
        $this->applyLaporanSorting($query, (string) ($filters['sort'] ?? 'tanggal'), (string) ($filters['dir'] ?? 'desc'));

        $perPage = (int) ($filters['per_page'] ?? 25);
        $paginator = $query->paginate($perPage)->withQueryString();

        // Lookup metadata toko secara batch (0 query tambahan untuk toko aktif di cache)
        $pageStoreCodes = collect($paginator->items())->pluck('kode_toko')->all();
        $storesMap = $this->storeAreaService->getStoresMapForCodes($pageStoreCodes);

        $pageTotals = $this->zeroTotals();

        $transformed = collect($paginator->items())->map(function (LaporanHarian $lap) use ($storesMap, &$pageTotals): array {
            $row = $this->formatLaporanRow(
                $lap,
                (float) ($lap->agg_total_pembelian ?? 0.0),
                (float) ($lap->agg_total_penjualan ?? 0.0),
                (int) ($lap->agg_jumlah_nota ?? 0),
                $storesMap
            );

            $pageTotals['count']++;
            $pageTotals['saldo_awal'] += $row['saldo_awal'];
            $pageTotals['pinjam_modal_kasir'] += $row['pinjam_modal_kasir'];
            $pageTotals['tambahan_modal'] += $row['tambahan_modal'];
            $pageTotals['total_pembelian'] += $row['total_pembelian'];
            $pageTotals['total_penjualan'] += $row['total_penjualan'];
            $pageTotals['laba_rugi'] += $row['laba_rugi'];
            $pageTotals['setor_laba_mkl'] += $row['setor_laba_mkl'];
            $pageTotals['setor_modal_mkl'] += $row['setor_modal_mkl'];
            $pageTotals['pembulatan'] += $row['pembulatan'];
            $pageTotals['saldo_akhir'] += $row['saldo_akhir'];
            $pageTotals['jumlah_nota'] += $row['jumlah_nota'];

            return $row;
        });

        $paginator->setCollection($transformed);

        // Hitung total keseluruhan seluruh filter dalam 1 query agregat SQL + rumus tunggal model
        $overallTotals = $this->calculateOverallTotals($filters, $storeCodes);

        return [
            'paginator' => $paginator,
            'page_totals' => $pageTotals,
            'overall_totals' => $overallTotals,
        ];
    }

    /**
     * Data server-side DataTables JSON untuk /admin/laporan/data (tanpa N+1, mendukung search, sort, & paging).
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     draw: int,
     *     recordsTotal: int,
     *     recordsFiltered: int,
     *     data: array<int, array<string, mixed>>,
     *     page_totals: array<string, float|int>,
     *     overall_totals: array<string, float|int>
     * }
     */
    public function getLaporanDataTable(array $filters, int $start, int $length, string $search, int $draw): array
    {
        $storeCodes = $this->storeAreaService->resolveFilteredStoreCodes(
            $filters['areas'] ?? ($filters['area'] ?? null),
            $filters['stores'] ?? []
        );

        $emptyTotals = $this->zeroTotals();

        if (empty($storeCodes)) {
            return [
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'page_totals' => $emptyTotals,
                'overall_totals' => $emptyTotals,
            ];
        }

        $recordsTotal = (int) $this->baseLaporanQuery($filters, $storeCodes)->count();

        // Terapkan pencarian cepat DataTables (cocokkan nama toko/area di katalog cache + tanggal/penutup/status di SQL)
        $matchingSearchStoreCodes = [];
        if ($search !== '') {
            $needle = mb_strtolower($search);
            foreach ($this->storeAreaService->getActiveRetailStores() as $storeMeta) {
                $haystack = mb_strtolower(
                    $storeMeta['kode_toko'].' '.$storeMeta['kode_toko_str'].' '.$storeMeta['store_call'].' '.$storeMeta['nama_toko'].' '.$storeMeta['nama_area']
                );
                if (str_contains($haystack, $needle)) {
                    $matchingSearchStoreCodes[] = $storeMeta['kode_toko'];
                }
            }
        }

        $applySearch = function ($q) use ($search, $matchingSearchStoreCodes): void {
            if ($search === '') {
                return;
            }
            $like = '%'.$search.'%';
            $q->where(function ($sub) use ($like, $matchingSearchStoreCodes) {
                $sub->where('laporan_harian.kode_toko', 'like', $like)
                    ->orWhere('laporan_harian.kode', 'like', $like)
                    ->orWhere('laporan_harian.tanggal', 'like', $like)
                    ->orWhere('laporan_harian.status', 'like', $like)
                    ->orWhere('laporan_harian.closed_by_name', 'like', $like);
                if (! empty($matchingSearchStoreCodes)) {
                    $sub->orWhereIn('laporan_harian.kode_toko', $matchingSearchStoreCodes);
                }
            });
        };

        $filteredCountQuery = $this->baseLaporanQuery($filters, $storeCodes);
        $applySearch($filteredCountQuery);
        $recordsFiltered = $search === '' ? $recordsTotal : (int) $filteredCountQuery->count();

        $query = $this->buildJoinedLaporanQuery($filters, $storeCodes);
        $applySearch($query);
        $this->applyLaporanSorting($query, (string) ($filters['sort'] ?? 'tanggal'), (string) ($filters['dir'] ?? 'desc'));

        $items = $query->offset($start)->limit($length)->get();
        $storesMap = $this->storeAreaService->getStoresMapForCodes($items->pluck('kode_toko')->all());

        $pageTotals = $this->zeroTotals();
        $data = [];

        foreach ($items as $lap) {
            $row = $this->formatLaporanRow(
                $lap,
                (float) ($lap->agg_total_pembelian ?? 0.0),
                (float) ($lap->agg_total_penjualan ?? 0.0),
                (int) ($lap->agg_jumlah_nota ?? 0),
                $storesMap
            );

            $row['detail_url'] = route('admin.laporan.show', $row['id']);
            $row['export_url'] = route('admin.laporan.exportHarian', $row['id']);

            $data[] = $row;

            $pageTotals['count']++;
            $pageTotals['saldo_awal'] += $row['saldo_awal'];
            $pageTotals['pinjam_modal_kasir'] += $row['pinjam_modal_kasir'];
            $pageTotals['tambahan_modal'] += $row['tambahan_modal'];
            $pageTotals['total_pembelian'] += $row['total_pembelian'];
            $pageTotals['total_penjualan'] += $row['total_penjualan'];
            $pageTotals['laba_rugi'] += $row['laba_rugi'];
            $pageTotals['setor_laba_mkl'] += $row['setor_laba_mkl'];
            $pageTotals['setor_modal_mkl'] += $row['setor_modal_mkl'];
            $pageTotals['pembulatan'] += $row['pembulatan'];
            $pageTotals['saldo_akhir'] += $row['saldo_akhir'];
            $pageTotals['jumlah_nota'] += $row['jumlah_nota'];
        }

        $overallTotals = $this->calculateOverallTotals($filters, $storeCodes, $search, $matchingSearchStoreCodes);

        return [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'page_totals' => $pageTotals,
            'overall_totals' => $overallTotals,
        ];
    }

    /**
     * Terapkan sorting whitelist pada query laporan_harian.
     */
    protected function applyLaporanSorting(Builder $query, string $sort, string $dir): void
    {
        $cleanDir = strtolower($dir) === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'kode_toko' => $query->orderBy('laporan_harian.kode_toko', $cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'saldo_awal' => $query->orderBy('laporan_harian.saldo_awal', $cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'pinjam_modal_kasir' => $query->orderBy('laporan_harian.pinjam_modal_kasir', $cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'tambahan_modal' => $query->orderBy('laporan_harian.tambahan_modal', $cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'total_pembelian' => $query->orderByRaw('COALESCE(beli_agg.total_pembelian, 0) '.$cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'total_penjualan' => $query->orderByRaw('COALESCE(jual_agg.total_penjualan, 0) '.$cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'laba_rugi' => $query->orderByRaw('(COALESCE(jual_agg.total_penjualan, 0) - COALESCE(beli_agg.total_pembelian, 0)) '.$cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'setor_laba_mkl' => $query->orderBy('laporan_harian.setor_laba_mkl', $cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'setor_modal_mkl' => $query->orderBy('laporan_harian.setor_modal_mkl', $cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'pembulatan' => $query->orderBy('laporan_harian.pembulatan', $cleanDir)->orderByDesc('laporan_harian.tanggal'),
            'saldo_akhir' => $query->orderByRaw(
                '(laporan_harian.saldo_awal + laporan_harian.tambahan_modal + laporan_harian.pinjam_modal_kasir '
                .'+ COALESCE(jual_agg.total_penjualan, 0) - COALESCE(beli_agg.total_pembelian, 0) '
                .'- laporan_harian.setor_laba_mkl - laporan_harian.setor_modal_mkl + laporan_harian.pembulatan) '.$cleanDir
            )->orderByDesc('laporan_harian.tanggal'),
            'status' => $query->orderBy('laporan_harian.status', $cleanDir)->orderByDesc('laporan_harian.tanggal'),
            default => $query->orderBy('laporan_harian.tanggal', $cleanDir)->orderBy('laporan_harian.kode_toko', 'asc'),
        };
    }

    /**
     * Data pivot per toko dikelompokkan per Area dengan subtotal untuk /admin/rekap.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     areas: array<int, array<string, mixed>>,
     *     grand_total: array<string, float|int>
     * }
     */
    public function getRekapPerArea(array $filters): array
    {
        $filteredStores = $this->storeAreaService->resolveFilteredStores(
            $filters['areas'] ?? ($filters['area'] ?? null),
            $filters['stores'] ?? []
        );
        $storeCodes = $filteredStores->pluck('kode_toko')->all();

        $grandTotal = [
            'saldo_awal' => 0.0,
            'total_pembelian' => 0.0,
            'total_penjualan' => 0.0,
            'laba_rugi' => 0.0,
            'saldo_akhir' => 0.0,
            'jumlah_nota' => 0,
            'hari_aktif' => 0,
            'hari_tutup_buku' => 0,
            'hari_belum_tutup_buku' => 0,
            'store_count' => 0,
            'active_store_count' => 0,
            'transaction_store_count' => 0,
        ];

        if (empty($storeCodes)) {
            return [
                'areas' => [],
                'grand_total' => $grandTotal,
            ];
        }

        // 1. Ambil laporan terfilter urut tanggal ASC agar saldo awal (paling awal) & saldo akhir (paling akhir) akurat
        $laporans = $this->baseLaporanQuery($filters, $storeCodes)
            ->orderBy('tanggal', 'asc')
            ->orderBy('id', 'asc')
            ->get([
                'id',
                'tanggal',
                'kode_toko',
                'saldo_awal',
                'pinjam_modal_kasir',
                'tambahan_modal',
                'setor_laba_mkl',
                'setor_modal_mkl',
                'pembulatan',
                'status',
            ]);

        // 2. Ambil laporan terakhir sebelum start_date per toko dalam 1 query SQL (carry-forward untuk toko tanpa laporan di periode)
        $prevMaxSub = DB::connection('db_makelaran')
            ->table('laporan_harian')
            ->where('tanggal', '<', $filters['start_date'])
            ->whereIn('kode_toko', $storeCodes)
            ->groupBy('kode_toko')
            ->selectRaw('kode_toko, MAX(tanggal) as max_tgl');

        $prevLaporans = LaporanHarian::query()
            ->joinSub($prevMaxSub, 'prev_max', function ($join) {
                $join->on('prev_max.kode_toko', '=', 'laporan_harian.kode_toko')
                    ->on('prev_max.max_tgl', '=', 'laporan_harian.tanggal');
            })
            ->get([
                'laporan_harian.id',
                'laporan_harian.kode_toko',
                'laporan_harian.saldo_awal',
                'laporan_harian.pinjam_modal_kasir',
                'laporan_harian.tambahan_modal',
                'laporan_harian.setor_laba_mkl',
                'laporan_harian.setor_modal_mkl',
                'laporan_harian.pembulatan',
            ])
            ->keyBy('kode_toko');

        $allLapIds = array_values(array_unique(array_merge(
            $laporans->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $prevLaporans->pluck('id')->map(fn ($id) => (int) $id)->all()
        )));

        // 3–5. Agregasi pembelian, penjualan, dan jumlah nota secara batch (jumlah query selalu konstan)
        $pembelianSums = [];
        $penjualanSums = [];
        $notaCounts = [];

        if (! empty($allLapIds)) {
            $pembelianSums = Pembelian::whereIn('laporan_harian_id', $allLapIds)
                ->groupBy('laporan_harian_id')
                ->selectRaw('laporan_harian_id, COALESCE(SUM(harga_total), 0) as total')
                ->pluck('total', 'laporan_harian_id')
                ->map(fn ($v) => (float) $v)
                ->all();

            $penjualanSums = DB::connection('db_makelaran')
                ->table('nota_item')
                ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
                ->whereIn('nota_penjualan.laporan_harian_id', $allLapIds)
                ->groupBy('nota_penjualan.laporan_harian_id')
                ->selectRaw('nota_penjualan.laporan_harian_id, COALESCE(SUM(nota_item.total), 0) as total')
                ->pluck('total', 'laporan_harian_id')
                ->map(fn ($v) => (float) $v)
                ->all();

            $notaCounts = NotaPenjualan::whereIn('laporan_harian_id', $allLapIds)
                ->groupBy('laporan_harian_id')
                ->selectRaw('laporan_harian_id, COUNT(*) as cnt')
                ->pluck('cnt', 'laporan_harian_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        $storeStats = [];
        foreach ($laporans as $lap) {
            $lapId = (int) $lap->id;
            $kodeToko = (string) $lap->kode_toko;
            $beli = (float) ($pembelianSums[$lapId] ?? 0.0);
            $jual = (float) ($penjualanSums[$lapId] ?? 0.0);
            $notaCount = (int) ($notaCounts[$lapId] ?? 0);
            $ringkasan = $lap->hitungRingkasanDenganTotal($beli, $jual);

            if (! isset($storeStats[$kodeToko])) {
                $storeStats[$kodeToko] = [
                    'saldo_awal' => (float) $lap->saldo_awal,
                    'saldo_akhir' => $ringkasan['saldo_akhir'],
                    'total_pembelian' => 0.0,
                    'total_penjualan' => 0.0,
                    'laba_rugi' => 0.0,
                    'jumlah_nota' => 0,
                    'hari_aktif' => 0,
                    'hari_tutup_buku' => 0,
                    'hari_belum_tutup_buku' => 0,
                ];
            }

            // Karena diurutkan tanggal ASC, saldo_akhir selalu terbarui ke laporan paling akhir periode
            $storeStats[$kodeToko]['saldo_akhir'] = $ringkasan['saldo_akhir'];
            $storeStats[$kodeToko]['total_pembelian'] += $ringkasan['total_pembelian'];
            $storeStats[$kodeToko]['total_penjualan'] += $ringkasan['total_penjualan'];
            $storeStats[$kodeToko]['laba_rugi'] += $ringkasan['laba_rugi'];
            $storeStats[$kodeToko]['jumlah_nota'] += $notaCount;
            $storeStats[$kodeToko]['hari_aktif']++;
            if ($lap->isClosed()) {
                $storeStats[$kodeToko]['hari_tutup_buku']++;
            } else {
                $storeStats[$kodeToko]['hari_belum_tutup_buku']++;
            }
        }

        $includeInactiveStores = ($filters['status'] ?? 'all') === 'all';
        $groupedByArea = [];

        foreach ($filteredStores as $storeMeta) {
            $kodeToko = $storeMeta['kode_toko'];
            $stats = $storeStats[$kodeToko] ?? null;

            if (! $includeInactiveStores && $stats === null) {
                continue;
            }

            // Tentukan saldo awal & saldo akhir periode (pakai carry-forward sebelum periode jika belum ada laporan di periode)
            if ($stats !== null) {
                $saldoAwalPeriode = (float) $stats['saldo_awal'];
                $saldoAkhirPeriode = (float) $stats['saldo_akhir'];
            } else {
                /** @var LaporanHarian|null $prevLap */
                $prevLap = $prevLaporans->get($kodeToko);
                if ($prevLap) {
                    $prevId = (int) $prevLap->id;
                    $prevSummary = $prevLap->hitungRingkasanDenganTotal(
                        (float) ($pembelianSums[$prevId] ?? 0.0),
                        (float) ($penjualanSums[$prevId] ?? 0.0)
                    );
                    $saldoAwalPeriode = (float) $prevSummary['saldo_akhir'];
                    $saldoAkhirPeriode = $saldoAwalPeriode;
                } else {
                    $saldoAwalPeriode = 0.0;
                    $saldoAkhirPeriode = 0.0;
                }
            }

            $kodeArea = $storeMeta['kode_area'] !== '' ? $storeMeta['kode_area'] : '_NONE';
            if (! isset($groupedByArea[$kodeArea])) {
                $groupedByArea[$kodeArea] = [
                    'kode_area' => $storeMeta['kode_area'],
                    'nama_area' => $storeMeta['nama_area'],
                    'wilayah' => $storeMeta['wilayah'],
                    'stores' => [],
                    'subtotal' => [
                        'saldo_awal' => 0.0,
                        'total_pembelian' => 0.0,
                        'total_penjualan' => 0.0,
                        'laba_rugi' => 0.0,
                        'saldo_akhir' => 0.0,
                        'jumlah_nota' => 0,
                        'hari_aktif' => 0,
                        'hari_tutup_buku' => 0,
                        'hari_belum_tutup_buku' => 0,
                        'store_count' => 0,
                        'active_store_count' => 0,
                        'transaction_store_count' => 0,
                    ],
                ];
            }

            $totalBeli = (float) ($stats['total_pembelian'] ?? 0.0);
            $totalJual = (float) ($stats['total_penjualan'] ?? 0.0);
            $jumlahNota = (int) ($stats['jumlah_nota'] ?? 0);
            $hasTransaction = ($totalBeli > 0.0 || $totalJual > 0.0 || $jumlahNota > 0);

            $row = [
                'store_id' => (int) ($storeMeta['id'] ?? 0),
                'kode_toko' => $kodeToko,
                'kode_toko_str' => $storeMeta['kode_toko_str'],
                'store_call' => $storeMeta['store_call'],
                'nama_toko' => $storeMeta['nama_toko'],
                'saldo_awal' => $saldoAwalPeriode,
                'total_pembelian' => $totalBeli,
                'total_penjualan' => $totalJual,
                'laba_rugi' => (float) ($stats['laba_rugi'] ?? 0.0),
                'saldo_akhir' => $saldoAkhirPeriode,
                'jumlah_nota' => $jumlahNota,
                'hari_aktif' => (int) ($stats['hari_aktif'] ?? 0),
                'hari_tutup_buku' => (int) ($stats['hari_tutup_buku'] ?? 0),
                'hari_belum_tutup_buku' => (int) ($stats['hari_belum_tutup_buku'] ?? 0),
                'has_activity' => $stats !== null,
                'has_transaction' => $hasTransaction,
            ];

            $groupedByArea[$kodeArea]['stores'][] = $row;
            $groupedByArea[$kodeArea]['subtotal']['saldo_awal'] += $row['saldo_awal'];
            $groupedByArea[$kodeArea]['subtotal']['total_pembelian'] += $row['total_pembelian'];
            $groupedByArea[$kodeArea]['subtotal']['total_penjualan'] += $row['total_penjualan'];
            $groupedByArea[$kodeArea]['subtotal']['laba_rugi'] += $row['laba_rugi'];
            $groupedByArea[$kodeArea]['subtotal']['saldo_akhir'] += $row['saldo_akhir'];
            $groupedByArea[$kodeArea]['subtotal']['jumlah_nota'] += $row['jumlah_nota'];
            $groupedByArea[$kodeArea]['subtotal']['hari_aktif'] += $row['hari_aktif'];
            $groupedByArea[$kodeArea]['subtotal']['hari_tutup_buku'] += $row['hari_tutup_buku'];
            $groupedByArea[$kodeArea]['subtotal']['hari_belum_tutup_buku'] += $row['hari_belum_tutup_buku'];
            $groupedByArea[$kodeArea]['subtotal']['store_count']++;
            if ($row['has_activity']) {
                $groupedByArea[$kodeArea]['subtotal']['active_store_count']++;
            }
            if ($row['has_transaction']) {
                $groupedByArea[$kodeArea]['subtotal']['transaction_store_count']++;
            }

            $grandTotal['saldo_awal'] += $row['saldo_awal'];
            $grandTotal['total_pembelian'] += $row['total_pembelian'];
            $grandTotal['total_penjualan'] += $row['total_penjualan'];
            $grandTotal['laba_rugi'] += $row['laba_rugi'];
            $grandTotal['saldo_akhir'] += $row['saldo_akhir'];
            $grandTotal['jumlah_nota'] += $row['jumlah_nota'];
            $grandTotal['hari_aktif'] += $row['hari_aktif'];
            $grandTotal['hari_tutup_buku'] += $row['hari_tutup_buku'];
            $grandTotal['hari_belum_tutup_buku'] += $row['hari_belum_tutup_buku'];
            $grandTotal['store_count']++;
            if ($row['has_activity']) {
                $grandTotal['active_store_count']++;
            }
            if ($row['has_transaction']) {
                $grandTotal['transaction_store_count']++;
            }
        }

        // Di dalam tiap area, tampilkan toko yang memiliki aktivitas di atas agar mudah dibaca
        foreach ($groupedByArea as &$areaGroup) {
            usort($areaGroup['stores'], function (array $a, array $b): int {
                return ($b['has_activity'] <=> $a['has_activity'])
                    ?: ($b['total_penjualan'] <=> $a['total_penjualan'])
                    ?: strcmp($a['store_call'], $b['store_call']);
            });
        }
        unset($areaGroup);

        return [
            'areas' => array_values($groupedByArea),
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * Detail lengkap baca-saja untuk satu laporan harian (/admin/laporan/{id}).
     * Angka dijamin 100% identik dengan halaman toko (HarianController::index & detail).
     *
     * @return array<string, mixed>|null
     */
    public function getLaporanDetail(int|string $id): ?array
    {
        $laporan = LaporanHarian::with([
            'pembelian' => fn ($q) => $q->orderBy('id'),
            'notaPenjualan' => fn ($q) => $q->with(['items' => fn ($iq) => $iq->orderBy('id')])->orderBy('id'),
        ])->find($id);

        if (! $laporan) {
            return null;
        }

        $laporan->ensureKode();

        $totalPembelian = (float) $laporan->pembelian->sum('harga_total');
        $totalPenjualan = (float) $laporan->notaPenjualan->sum(fn ($nota) => (float) $nota->items->sum('total'));
        $ringkasan = $laporan->hitungRingkasanDenganTotal($totalPembelian, $totalPenjualan);

        // Total laba/rugi bulan berjalan untuk toko yang sama (identik dengan HarianController::detail)
        $tanggalCarbon = $laporan->tanggal instanceof Carbon
            ? $laporan->tanggal->copy()
            : Carbon::parse($laporan->tanggal);
        $startOfMonth = $tanggalCarbon->copy()->startOfMonth()->format('Y-m-d');
        $endOfMonth = $tanggalCarbon->copy()->endOfMonth()->format('Y-m-d');

        $bulanLapIds = LaporanHarian::where('kode_toko', $laporan->kode_toko)
            ->whereBetween('tanggal', [$startOfMonth, $endOfMonth])
            ->pluck('id')
            ->all();

        $beliBulan = ! empty($bulanLapIds)
            ? (float) Pembelian::whereIn('laporan_harian_id', $bulanLapIds)->sum('harga_total')
            : 0.0;

        $jualBulan = ! empty($bulanLapIds)
            ? (float) DB::connection('db_makelaran')
                ->table('nota_item')
                ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
                ->whereIn('nota_penjualan.laporan_harian_id', $bulanLapIds)
                ->sum('nota_item.total')
            : 0.0;

        $storeInfo = $this->storeAreaService->getStoreInfo((string) $laporan->kode_toko);

        // Navigasi Odoo-style Previous / Next berdasarkan tanggal pada toko yang sama
        $currentDateStr = $tanggalCarbon->format('Y-m-d');
        $prevRecord = LaporanHarian::where('kode_toko', $laporan->kode_toko)
            ->where('tanggal', '<', $currentDateStr)
            ->orderByDesc('tanggal')
            ->first(['id', 'tanggal']);
        $nextRecord = LaporanHarian::where('kode_toko', $laporan->kode_toko)
            ->where('tanggal', '>', $currentDateStr)
            ->orderBy('tanggal')
            ->first(['id', 'tanggal']);

        return [
            'laporan' => $laporan,
            'store' => $storeInfo,
            'tanggal' => $currentDateStr,
            'tanggal_carbon' => $tanggalCarbon,
            'total_pembelian' => $ringkasan['total_pembelian'],
            'total_penjualan' => $ringkasan['total_penjualan'],
            'laba_rugi' => $ringkasan['laba_rugi'],
            'laba_penjualan' => $ringkasan['laba'],
            'rugi_penjualan' => $ringkasan['rugi'],
            'saldo_akhir' => $ringkasan['saldo_akhir'],
            'total_laba_rugi_bulan' => $jualBulan - $beliBulan,
            'kasir_verified_nip_masked' => DocumentSecurityService::maskNip($laporan->kasir_verified_nip),
            'closed_by_nip_masked' => DocumentSecurityService::maskNip($laporan->closed_by_nip),
            'prev_laporan' => $prevRecord ? [
                'id' => (int) $prevRecord->id,
                'tanggal' => $this->formatDateString($prevRecord->tanggal),
                'tanggal_formatted' => Carbon::parse($prevRecord->tanggal)->format('d/m/Y'),
            ] : null,
            'next_laporan' => $nextRecord ? [
                'id' => (int) $nextRecord->id,
                'tanggal' => $this->formatDateString($nextRecord->tanggal),
                'tanggal_formatted' => Carbon::parse($nextRecord->tanggal)->format('d/m/Y'),
            ] : null,
        ];
    }

    /**
     * Ambil seluruh baris laporan terfilter tanpa pagination untuk kebutuhan ekspor Excel lintas toko.
     * Jumlah query konstan (tidak bergantung pada jumlah toko).
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     totals: array<string, float|int>,
     *     laporan_ids: array<int, int>
     * }
     */
    public function getExportLaporanRows(array $filters): array
    {
        $storeCodes = $this->storeAreaService->resolveFilteredStoreCodes(
            $filters['areas'] ?? ($filters['area'] ?? null),
            $filters['stores'] ?? []
        );

        if (empty($storeCodes)) {
            return [
                'rows' => [],
                'totals' => $this->zeroTotals(),
                'laporan_ids' => [],
            ];
        }

        $laporans = $this->baseLaporanQuery($filters, $storeCodes)
            ->orderBy('tanggal', 'asc')
            ->orderBy('kode_toko', 'asc')
            ->get();

        $aggregates = $this->fetchAggregatesForPeriod($filters['start_date'], $filters['end_date'], $storeCodes);
        $storesMap = $this->storeAreaService->getStoresMapForCodes($laporans->pluck('kode_toko')->all());

        $rows = [];
        $totals = $this->zeroTotals();
        $laporanIds = [];

        foreach ($laporans as $lap) {
            $lapId = (int) $lap->id;
            $laporanIds[] = $lapId;

            $row = $this->formatLaporanRow(
                $lap,
                (float) ($aggregates['pembelian'][$lapId] ?? 0.0),
                (float) ($aggregates['penjualan'][$lapId] ?? 0.0),
                (int) ($aggregates['nota_count'][$lapId] ?? 0),
                $storesMap
            );

            $rows[] = $row;
            $totals['count']++;
            $totals['saldo_awal'] += $row['saldo_awal'];
            $totals['pinjam_modal_kasir'] += $row['pinjam_modal_kasir'];
            $totals['tambahan_modal'] += $row['tambahan_modal'];
            $totals['total_pembelian'] += $row['total_pembelian'];
            $totals['total_penjualan'] += $row['total_penjualan'];
            $totals['laba_rugi'] += $row['laba_rugi'];
            $totals['setor_laba_mkl'] += $row['setor_laba_mkl'];
            $totals['setor_modal_mkl'] += $row['setor_modal_mkl'];
            $totals['pembulatan'] += $row['pembulatan'];
            $totals['saldo_akhir'] += $row['saldo_akhir'];
            $totals['jumlah_nota'] += $row['jumlah_nota'];
        }

        return [
            'rows' => $rows,
            'totals' => $totals,
            'laporan_ids' => $laporanIds,
        ];
    }

    /**
     * Data ekspor bulanan / periode lengkap (full kalender semua tanggal termasuk hari tanpa transaksi)
     * dengan saldo berjalan (rolling balance) per toko, 100% read-only dan jumlah query konstan (tanpa N+1).
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     stores: array<int, array<string, mixed>>,
     *     grand_total: array<string, float|int>,
     *     laporan_ids: array<int, int>,
     *     start_date: string,
     *     end_date: string
     * }
     */
    public function getFullCalendarMonthlyData(array $filters): array
    {
        $filteredStores = $this->storeAreaService->resolveFilteredStores(
            $filters['areas'] ?? ($filters['area'] ?? null),
            $filters['stores'] ?? []
        );
        $storeCodes = $filteredStores->pluck('kode_toko')->all();
        $startDate = (string) $filters['start_date'];
        $endDate = (string) $filters['end_date'];

        $grandTotal = [
            'store_count' => 0,
            'first_saldo_awal' => 0.0,
            'pinjam_modal_kasir' => 0.0,
            'tambahan_modal' => 0.0,
            'total_pembelian' => 0.0,
            'total_penjualan' => 0.0,
            'laba_rugi' => 0.0,
            'setor_laba_mkl' => 0.0,
            'setor_modal_mkl' => 0.0,
            'pembulatan' => 0.0,
            'last_saldo_akhir' => 0.0,
            'hari_aktif' => 0,
            'hari_tanpa_transaksi' => 0,
        ];

        if (empty($storeCodes)) {
            return [
                'stores' => [],
                'grand_total' => $grandTotal,
                'laporan_ids' => [],
                'start_date' => $startDate,
                'end_date' => $endDate,
            ];
        }

        // 1. Seluruh laporan dalam periode (untuk konsistensi rolling balance, ambil semua status pada periode tsb)
        $periodLaporans = LaporanHarian::query()
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->whereIn('kode_toko', $storeCodes)
            ->orderBy('kode_toko')
            ->orderBy('tanggal')
            ->get();

        $laporanByStoreDate = [];
        $earliestByStore = [];
        $periodLapIds = [];
        foreach ($periodLaporans as $lap) {
            $kode = (string) $lap->kode_toko;
            $tglStr = $this->formatDateString($lap->tanggal);
            $laporanByStoreDate[$kode.'|'.$tglStr] = $lap;
            if (! isset($earliestByStore[$kode])) {
                $earliestByStore[$kode] = $lap;
            }
            $periodLapIds[] = (int) $lap->id;
        }

        // 2. Laporan terakhir sebelum $startDate per toko dalam 1 query SQL (menentukan saldo awal periode)
        $prevMaxSub = DB::connection('db_makelaran')
            ->table('laporan_harian')
            ->where('tanggal', '<', $startDate)
            ->whereIn('kode_toko', $storeCodes)
            ->groupBy('kode_toko')
            ->selectRaw('kode_toko, MAX(tanggal) as max_tgl');

        $prevLaporans = LaporanHarian::query()
            ->joinSub($prevMaxSub, 'prev_max', function ($join) {
                $join->on('prev_max.kode_toko', '=', 'laporan_harian.kode_toko')
                    ->on('prev_max.max_tgl', '=', 'laporan_harian.tanggal');
            })
            ->select('laporan_harian.*')
            ->get()
            ->keyBy('kode_toko');

        $allLapIds = array_values(array_unique(array_merge(
            $periodLapIds,
            $prevLaporans->pluck('id')->map(fn ($id) => (int) $id)->all()
        )));

        // 3 & 4. Agregasi pembelian (non-soft-delete) & penjualan dalam tepat 2 query GROUP BY SQL
        $pembelianSums = [];
        $penjualanSums = [];

        if (! empty($allLapIds)) {
            $pembelianSums = Pembelian::whereIn('laporan_harian_id', $allLapIds)
                ->groupBy('laporan_harian_id')
                ->selectRaw('laporan_harian_id, COALESCE(SUM(harga_total), 0) as total')
                ->pluck('total', 'laporan_harian_id')
                ->map(fn ($v) => (float) $v)
                ->all();

            $penjualanSums = DB::connection('db_makelaran')
                ->table('nota_item')
                ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
                ->whereIn('nota_penjualan.laporan_harian_id', $allLapIds)
                ->groupBy('nota_penjualan.laporan_harian_id')
                ->selectRaw('nota_penjualan.laporan_harian_id, COALESCE(SUM(nota_item.total), 0) as total')
                ->pluck('total', 'laporan_harian_id')
                ->map(fn ($v) => (float) $v)
                ->all();
        }

        // Bangun daftar tanggal kalender penuh
        $calendarDates = [];
        $cursor = Carbon::parse($startDate);
        $endCarbon = Carbon::parse($endDate);
        while ($cursor->lte($endCarbon)) {
            $calendarDates[] = [
                'raw' => $cursor->format('Y-m-d'),
                'formatted' => $cursor->format('d/m/Y'),
            ];
            $cursor->addDay();
        }

        $storesData = [];

        foreach ($filteredStores as $storeMeta) {
            $kodeToko = $storeMeta['kode_toko'];
            /** @var LaporanHarian|null $prevLap */
            $prevLap = $prevLaporans->get($kodeToko);

            if ($prevLap) {
                $prevId = (int) $prevLap->id;
                $runningSaldo = $prevLap->hitungSaldoAkhirDenganTotal(
                    $pembelianSums[$prevId] ?? 0.0,
                    $penjualanSums[$prevId] ?? 0.0
                );
            } elseif (isset($earliestByStore[$kodeToko])) {
                $runningSaldo = (float) $earliestByStore[$kodeToko]->saldo_awal;
            } else {
                $runningSaldo = 0.0;
            }

            $firstSaldoAwal = $runningSaldo;
            $storeDays = [];
            $subtotal = [
                'first_saldo_awal' => $firstSaldoAwal,
                'pinjam_modal_kasir' => 0.0,
                'tambahan_modal' => 0.0,
                'total_pembelian' => 0.0,
                'total_penjualan' => 0.0,
                'laba_rugi' => 0.0,
                'setor_laba_mkl' => 0.0,
                'setor_modal_mkl' => 0.0,
                'pembulatan' => 0.0,
                'last_saldo_akhir' => $runningSaldo,
                'hari_aktif' => 0,
                'hari_tanpa_transaksi' => 0,
            ];

            foreach ($calendarDates as $dateItem) {
                /** @var LaporanHarian|null $lap */
                $lap = $laporanByStoreDate[$kodeToko.'|'.$dateItem['raw']] ?? null;

                if ($lap) {
                    $lapId = (int) $lap->id;
                    $beli = $pembelianSums[$lapId] ?? 0.0;
                    $jual = $penjualanSums[$lapId] ?? 0.0;
                    $ringkasan = $lap->hitungRingkasanDenganTotal($beli, $jual);

                    $saldoAwal = (float) $lap->saldo_awal;
                    $pinjam = (float) $lap->pinjam_modal_kasir;
                    $tambahan = (float) $lap->tambahan_modal;
                    $setorLaba = (float) $lap->setor_laba_mkl;
                    $setorModal = (float) $lap->setor_modal_mkl;
                    $pembulatan = (float) $lap->pembulatan;
                    $saldoAkhir = $ringkasan['saldo_akhir'];

                    $runningSaldo = $saldoAkhir;

                    $subtotal['pinjam_modal_kasir'] += $pinjam;
                    $subtotal['tambahan_modal'] += $tambahan;
                    $subtotal['total_pembelian'] += $beli;
                    $subtotal['total_penjualan'] += $jual;
                    $subtotal['laba_rugi'] += $ringkasan['laba_rugi'];
                    $subtotal['setor_laba_mkl'] += $setorLaba;
                    $subtotal['setor_modal_mkl'] += $setorModal;
                    $subtotal['pembulatan'] += $pembulatan;
                    $subtotal['last_saldo_akhir'] = $saldoAkhir;
                    $subtotal['hari_aktif']++;

                    $storeDays[] = [
                        'tanggal' => $dateItem['raw'],
                        'tanggal_formatted' => $dateItem['formatted'],
                        'saldo_awal' => $saldoAwal,
                        'pinjam_modal_kasir' => $pinjam,
                        'tambahan_modal' => $tambahan,
                        'total_pembelian' => $beli,
                        'total_penjualan' => $jual,
                        'laba_rugi' => $ringkasan['laba_rugi'],
                        'setor_laba_mkl' => $setorLaba,
                        'setor_modal_mkl' => $setorModal,
                        'pembulatan' => $pembulatan,
                        'saldo_akhir' => $saldoAkhir,
                        'status' => $lap->isClosed() ? 'Closed' : 'Open',
                        'has_activity' => true,
                    ];
                } else {
                    $subtotal['hari_tanpa_transaksi']++;
                    $subtotal['last_saldo_akhir'] = $runningSaldo;

                    $storeDays[] = [
                        'tanggal' => $dateItem['raw'],
                        'tanggal_formatted' => $dateItem['formatted'],
                        'saldo_awal' => $runningSaldo,
                        'pinjam_modal_kasir' => 0.0,
                        'tambahan_modal' => 0.0,
                        'total_pembelian' => 0.0,
                        'total_penjualan' => 0.0,
                        'laba_rugi' => 0.0,
                        'setor_laba_mkl' => 0.0,
                        'setor_modal_mkl' => 0.0,
                        'pembulatan' => 0.0,
                        'saldo_akhir' => $runningSaldo,
                        'status' => 'Tidak ada transaksi',
                        'has_activity' => false,
                    ];
                }
            }

            $storesData[] = [
                'store' => $storeMeta,
                'days' => $storeDays,
                'subtotal' => $subtotal,
            ];

            $grandTotal['store_count']++;
            $grandTotal['first_saldo_awal'] += $subtotal['first_saldo_awal'];
            $grandTotal['pinjam_modal_kasir'] += $subtotal['pinjam_modal_kasir'];
            $grandTotal['tambahan_modal'] += $subtotal['tambahan_modal'];
            $grandTotal['total_pembelian'] += $subtotal['total_pembelian'];
            $grandTotal['total_penjualan'] += $subtotal['total_penjualan'];
            $grandTotal['laba_rugi'] += $subtotal['laba_rugi'];
            $grandTotal['setor_laba_mkl'] += $subtotal['setor_laba_mkl'];
            $grandTotal['setor_modal_mkl'] += $subtotal['setor_modal_mkl'];
            $grandTotal['pembulatan'] += $subtotal['pembulatan'];
            $grandTotal['last_saldo_akhir'] += $subtotal['last_saldo_akhir'];
            $grandTotal['hari_aktif'] += $subtotal['hari_aktif'];
            $grandTotal['hari_tanpa_transaksi'] += $subtotal['hari_tanpa_transaksi'];
        }

        return [
            'stores' => $storesData,
            'grand_total' => $grandTotal,
            'laporan_ids' => $periodLapIds,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    /**
     * Query dasar pada tabel db_makelaran.laporan_harian dengan filter periode, toko, dan status.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $storeCodes
     */
    protected function baseLaporanQuery(array $filters, array $storeCodes): Builder
    {
        $query = LaporanHarian::query()
            ->whereBetween('laporan_harian.tanggal', [$filters['start_date'], $filters['end_date']])
            ->whereIn('laporan_harian.kode_toko', $storeCodes);

        $status = $filters['status'] ?? 'all';
        if ($status === 'completed') {
            $query->where('laporan_harian.status', 'closed')
                ->whereNotNull('laporan_harian.hq_approved_at');
        } elseif ($status === 'closed') {
            $query->where('laporan_harian.status', 'closed');
        } elseif ($status === 'open') {
            $query->where('laporan_harian.status', '!=', 'closed');
        }

        return $query;
    }

    /**
     * Query laporan_harian yang digabung dengan subquery agregasi pembelian & penjualan pada db_makelaran
     * (satu database yang sama) agar pagination + sorting kolom terhitung berjalan di SQL tanpa N+1.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $storeCodes
     */
    protected function buildJoinedLaporanQuery(array $filters, array $storeCodes): Builder
    {
        $beliSub = $this->pembelianAggregateSubquery($filters['start_date'], $filters['end_date'], $storeCodes);
        $jualSub = $this->penjualanAggregateSubquery($filters['start_date'], $filters['end_date'], $storeCodes);

        return $this->baseLaporanQuery($filters, $storeCodes)
            ->leftJoinSub($beliSub, 'beli_agg', 'beli_agg.laporan_harian_id', '=', 'laporan_harian.id')
            ->leftJoinSub($jualSub, 'jual_agg', 'jual_agg.laporan_harian_id', '=', 'laporan_harian.id')
            ->select([
                'laporan_harian.*',
                DB::raw('COALESCE(beli_agg.total_pembelian, 0) as agg_total_pembelian'),
                DB::raw('COALESCE(jual_agg.total_penjualan, 0) as agg_total_penjualan'),
                DB::raw('COALESCE(jual_agg.jumlah_nota, 0) as agg_jumlah_nota'),
            ]);
    }

    /**
     * Hitung total keseluruhan lintas seluruh halaman filter dalam 1 query agregasi SQL,
     * lalu hitung laba_rugi & saldo_akhir lewat rumus tunggal LaporanHarian::hitungRingkasanDariKomponen().
     *
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $storeCodes
     * @param  array<int, string>  $matchingSearchStoreCodes
     * @return array<string, float|int>
     */
    protected function calculateOverallTotals(
        array $filters,
        array $storeCodes,
        string $search = '',
        array $matchingSearchStoreCodes = []
    ): array {
        $beliSub = $this->pembelianAggregateSubquery($filters['start_date'], $filters['end_date'], $storeCodes);
        $jualSub = $this->penjualanAggregateSubquery($filters['start_date'], $filters['end_date'], $storeCodes);

        $row = DB::connection('db_makelaran')
            ->table('laporan_harian')
            ->leftJoinSub($beliSub, 'beli_agg', 'beli_agg.laporan_harian_id', '=', 'laporan_harian.id')
            ->leftJoinSub($jualSub, 'jual_agg', 'jual_agg.laporan_harian_id', '=', 'laporan_harian.id')
            ->whereBetween('laporan_harian.tanggal', [$filters['start_date'], $filters['end_date']])
            ->whereIn('laporan_harian.kode_toko', $storeCodes)
            ->when(($filters['status'] ?? 'all') === 'completed', fn ($q) => $q->where('laporan_harian.status', 'closed')->whereNotNull('laporan_harian.hq_approved_at'))
            ->when(($filters['status'] ?? 'all') === 'closed', fn ($q) => $q->where('laporan_harian.status', 'closed'))
            ->when(($filters['status'] ?? 'all') === 'open', fn ($q) => $q->where('laporan_harian.status', '!=', 'closed'))
            ->when($search !== '', function ($q) use ($search, $matchingSearchStoreCodes): void {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like, $matchingSearchStoreCodes) {
                    $sub->where('laporan_harian.kode_toko', 'like', $like)
                        ->orWhere('laporan_harian.kode', 'like', $like)
                        ->orWhere('laporan_harian.tanggal', 'like', $like)
                        ->orWhere('laporan_harian.status', 'like', $like)
                        ->orWhere('laporan_harian.closed_by_name', 'like', $like);
                    if (! empty($matchingSearchStoreCodes)) {
                        $sub->orWhereIn('laporan_harian.kode_toko', $matchingSearchStoreCodes);
                    }
                });
            })
            ->selectRaw('
                COUNT(*) as row_count,
                COALESCE(SUM(laporan_harian.saldo_awal), 0) as sum_saldo_awal,
                COALESCE(SUM(laporan_harian.pinjam_modal_kasir), 0) as sum_pinjam_modal_kasir,
                COALESCE(SUM(laporan_harian.tambahan_modal), 0) as sum_tambahan_modal,
                COALESCE(SUM(COALESCE(beli_agg.total_pembelian, 0)), 0) as sum_total_pembelian,
                COALESCE(SUM(COALESCE(jual_agg.total_penjualan, 0)), 0) as sum_total_penjualan,
                COALESCE(SUM(laporan_harian.setor_laba_mkl), 0) as sum_setor_laba_mkl,
                COALESCE(SUM(laporan_harian.setor_modal_mkl), 0) as sum_setor_modal_mkl,
                COALESCE(SUM(laporan_harian.pembulatan), 0) as sum_pembulatan,
                COALESCE(SUM(COALESCE(jual_agg.jumlah_nota, 0)), 0) as sum_jumlah_nota
            ')
            ->first();

        if (! $row || (int) $row->row_count === 0) {
            return $this->zeroTotals();
        }

        $saldoAwal = (float) $row->sum_saldo_awal;
        $pinjamModal = (float) $row->sum_pinjam_modal_kasir;
        $tambahanModal = (float) $row->sum_tambahan_modal;
        $totalPembelian = (float) $row->sum_total_pembelian;
        $totalPenjualan = (float) $row->sum_total_penjualan;
        $setorLaba = (float) $row->sum_setor_laba_mkl;
        $setorModal = (float) $row->sum_setor_modal_mkl;
        $pembulatan = (float) $row->sum_pembulatan;

        $ringkasan = LaporanHarian::hitungRingkasanDariKomponen(
            $saldoAwal,
            $pinjamModal,
            $tambahanModal,
            $totalPembelian,
            $totalPenjualan,
            $setorLaba,
            $setorModal,
            $pembulatan
        );

        return [
            'count' => (int) $row->row_count,
            'saldo_awal' => $saldoAwal,
            'pinjam_modal_kasir' => $pinjamModal,
            'tambahan_modal' => $tambahanModal,
            'total_pembelian' => $ringkasan['total_pembelian'],
            'total_penjualan' => $ringkasan['total_penjualan'],
            'laba_rugi' => $ringkasan['laba_rugi'],
            'setor_laba_mkl' => $setorLaba,
            'setor_modal_mkl' => $setorModal,
            'pembulatan' => $pembulatan,
            'saldo_akhir' => $ringkasan['saldo_akhir'],
            'jumlah_nota' => (int) $row->sum_jumlah_nota,
        ];
    }

    /**
     * Ambil agregasi total pembelian (non-soft-delete), total penjualan, dan jumlah nota
     * untuk periode + daftar toko terpilih dalam tepat 2 query GROUP BY SQL.
     *
     * @param  array<int, string>  $storeCodes
     * @return array{
     *     pembelian: array<int, float>,
     *     penjualan: array<int, float>,
     *     nota_count: array<int, int>
     * }
     */
    protected function fetchAggregatesForPeriod(string $startDate, string $endDate, array $storeCodes): array
    {
        if (empty($storeCodes)) {
            return ['pembelian' => [], 'penjualan' => [], 'nota_count' => []];
        }

        $pembelianRows = $this->pembelianAggregateSubquery($startDate, $endDate, $storeCodes)->get();
        $pembelianMap = [];
        foreach ($pembelianRows as $row) {
            $pembelianMap[(int) $row->laporan_harian_id] = (float) $row->total_pembelian;
        }

        $penjualanRows = $this->penjualanAggregateSubquery($startDate, $endDate, $storeCodes)->get();
        $penjualanMap = [];
        $notaCountMap = [];
        foreach ($penjualanRows as $row) {
            $lapId = (int) $row->laporan_harian_id;
            $penjualanMap[$lapId] = (float) $row->total_penjualan;
            $notaCountMap[$lapId] = (int) $row->jumlah_nota;
        }

        return [
            'pembelian' => $pembelianMap,
            'penjualan' => $penjualanMap,
            'nota_count' => $notaCountMap,
        ];
    }

    /**
     * Subquery agregasi pembelian per laporan_harian_id (hanya baris yang belum soft-delete).
     *
     * @param  array<int, string>  $storeCodes
     */
    protected function pembelianAggregateSubquery(string $startDate, string $endDate, array $storeCodes): QueryBuilder
    {
        return DB::connection('db_makelaran')
            ->table('pembelian')
            ->join('laporan_harian as lh_beli', 'lh_beli.id', '=', 'pembelian.laporan_harian_id')
            ->whereNull('pembelian.deleted_at')
            ->whereBetween('lh_beli.tanggal', [$startDate, $endDate])
            ->whereIn('lh_beli.kode_toko', $storeCodes)
            ->groupBy('pembelian.laporan_harian_id')
            ->selectRaw('pembelian.laporan_harian_id, COALESCE(SUM(pembelian.harga_total), 0) as total_pembelian');
    }

    /**
     * Subquery agregasi penjualan (SUM nota_item.total) dan jumlah nota per laporan_harian_id.
     *
     * @param  array<int, string>  $storeCodes
     */
    protected function penjualanAggregateSubquery(string $startDate, string $endDate, array $storeCodes): QueryBuilder
    {
        return DB::connection('db_makelaran')
            ->table('nota_penjualan')
            ->join('laporan_harian as lh_jual', 'lh_jual.id', '=', 'nota_penjualan.laporan_harian_id')
            ->leftJoin('nota_item', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
            ->whereBetween('lh_jual.tanggal', [$startDate, $endDate])
            ->whereIn('lh_jual.kode_toko', $storeCodes)
            ->groupBy('nota_penjualan.laporan_harian_id')
            ->selectRaw('nota_penjualan.laporan_harian_id, COUNT(DISTINCT nota_penjualan.id) as jumlah_nota, COALESCE(SUM(nota_item.total), 0) as total_penjualan');
    }

    /**
     * Format satu baris LaporanHarian + metadata toko + hasil rumus tunggal model.
     *
     * @param  array<string, array<string, string>>  $storesMap
     * @return array<string, mixed>
     */
    protected function formatLaporanRow(
        LaporanHarian $lap,
        float $totalPembelian,
        float $totalPenjualan,
        int $jumlahNota,
        array $storesMap
    ): array {
        $ringkasan = $lap->hitungRingkasanDenganTotal($totalPembelian, $totalPenjualan);
        $kodeToko = (string) $lap->kode_toko;
        $storeMeta = $storesMap[$kodeToko] ?? [
            'kode_toko' => $kodeToko,
            'kode_toko_str' => $kodeToko,
            'store_call' => 'Toko '.$kodeToko,
            'nama_toko' => 'Toko '.$kodeToko,
            'kode_area' => '-',
            'nama_area' => 'Tanpa Area',
        ];

        $tanggalCarbon = $lap->tanggal instanceof Carbon ? $lap->tanggal : Carbon::parse($lap->tanggal);

        return [
            'id' => (int) $lap->id,
            'kode' => $lap->kode ?: null,
            'tanggal' => $tanggalCarbon->format('Y-m-d'),
            'tanggal_formatted' => $tanggalCarbon->format('d/m/Y'),
            'kode_toko' => $kodeToko,
            'kode_toko_str' => $storeMeta['kode_toko_str'],
            'store_call' => $storeMeta['store_call'],
            'nama_toko' => $storeMeta['nama_toko'],
            'kode_area' => $storeMeta['kode_area'],
            'nama_area' => $storeMeta['nama_area'],
            'saldo_awal' => (float) $lap->saldo_awal,
            'pinjam_modal_kasir' => (float) $lap->pinjam_modal_kasir,
            'tambahan_modal' => (float) $lap->tambahan_modal,
            'total_pembelian' => $ringkasan['total_pembelian'],
            'total_penjualan' => $ringkasan['total_penjualan'],
            'laba_rugi' => $ringkasan['laba_rugi'],
            'laba' => $ringkasan['laba'],
            'rugi' => $ringkasan['rugi'],
            'setor_laba_mkl' => (float) $lap->setor_laba_mkl,
            'setor_modal_mkl' => (float) $lap->setor_modal_mkl,
            'pembulatan' => (float) $lap->pembulatan,
            'saldo_akhir' => $ringkasan['saldo_akhir'],
            'jumlah_nota' => $jumlahNota,
            'status' => $lap->isClosed() ? 'closed' : 'open',
            'is_hq_approved' => $lap->isHqApproved(),
            'status_label' => $lap->isHqApproved() ? 'Laporan Selesai' : ($lap->isClosed() ? 'Tutup Laporan' : 'Open'),
            'closed_at' => $lap->closed_at,
            'closed_by_name' => $lap->closed_by_name,
            'kasir_verified_name' => $lap->kasir_verified_name,
        ];
    }

    /**
     * Kerangka tren harian bernilai 0 untuk seluruh tanggal dalam rentang.
     *
     * @return array<int, array{tanggal: string, label: string, total_pembelian: float, total_penjualan: float, laba_rugi: float}>
     */
    protected function buildEmptyDailyTrend(string $startDate, string $endDate): array
    {
        $cursor = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        $days = [];

        while ($cursor->lte($end)) {
            $days[] = [
                'tanggal' => $cursor->format('Y-m-d'),
                'label' => $cursor->format('d/m'),
                'total_pembelian' => 0.0,
                'total_penjualan' => 0.0,
                'laba_rugi' => 0.0,
            ];
            $cursor->addDay();
        }

        return $days;
    }

    /**
     * Template total bernilai nol.
     *
     * @return array<string, float|int>
     */
    protected function zeroTotals(): array
    {
        return [
            'count' => 0,
            'saldo_awal' => 0.0,
            'pinjam_modal_kasir' => 0.0,
            'tambahan_modal' => 0.0,
            'total_pembelian' => 0.0,
            'total_penjualan' => 0.0,
            'laba_rugi' => 0.0,
            'setor_laba_mkl' => 0.0,
            'setor_modal_mkl' => 0.0,
            'pembulatan' => 0.0,
            'saldo_akhir' => 0.0,
            'jumlah_nota' => 0,
        ];
    }

    protected function formatDateString(Carbon|string $date): string
    {
        return $date instanceof Carbon ? $date->format('Y-m-d') : Carbon::parse($date)->format('Y-m-d');
    }
}
