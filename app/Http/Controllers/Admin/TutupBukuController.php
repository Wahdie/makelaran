<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminTutupBukuFilterRequest;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\StoreAreaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class TutupBukuController extends Controller
{
    public function __construct(
        protected StoreAreaService $storeAreaService,
        protected AdminReportQueryService $queryService
    ) {}

    /**
     * Halaman khusus Monitoring Tutup Buku per Toko (/admin/tutup-buku)
     * dengan filter tanggal pantau independen (default hari ini).
     */
    public function index(AdminTutupBukuFilterRequest $request): View
    {
        $filters = $request->resolvedFilters();
        $monitoring = $this->queryService->getClosingMonitoring($filters);

        return view('admin.tutup-buku.index', [
            'title' => 'Monitoring Tutup Laporan',
            'filters' => $filters,
            'areas' => $this->storeAreaService->getActiveAreas(),
            'allStores' => $this->storeAreaService->getActiveRetailStores(),
            'counts' => $monitoring['counts'],
        ]);
    }

    /**
     * Endpoint JSON DataTables server-side untuk Monitoring Tutup Buku (/admin/tutup-buku/data).
     */
    public function data(AdminTutupBukuFilterRequest $request): JsonResponse
    {
        $filters = $request->resolvedFilters();
        $monitoring = $this->queryService->getClosingMonitoring($filters);

        $draw = max(1, (int) $request->query('draw', 1));
        $start = max(0, (int) $request->query('start', 0));
        $length = (int) $request->query('length', 25);
        $length = $length <= 0 ? 25 : min(100, $length);

        $search = trim((string) data_get($request->query('search'), 'value', ''));
        $orderColIdx = (int) data_get($request->query('order'), '0.column', 2);
        $orderDir = strtolower((string) data_get($request->query('order'), '0.dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $allRows = $monitoring['rows'];
        $recordsTotal = count($allRows);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $allRows = array_values(array_filter($allRows, function (array $row) use ($needle): bool {
                $haystack = mb_strtolower(implode(' ', [
                    $row['kode_toko'],
                    $row['kode_toko_str'],
                    $row['store_call'],
                    $row['nama_toko'],
                    $row['nama_area'],
                    $row['status_label'],
                    (string) ($row['closed_by_name'] ?? ''),
                ]));

                return str_contains($haystack, $needle);
            }));
        }

        $recordsFiltered = count($allRows);

        // Sorting berdasarkan kolom DataTables
        $sortMap = [
            0 => 'nama_area',
            1 => 'store_call',
            2 => 'status',
            3 => 'tanggal_belum_tutup',
            4 => 'total_penjualan',
            5 => 'total_pembelian',
            6 => 'saldo_akhir',
            7 => 'closed_by_name',
        ];
        $sortKey = $sortMap[$orderColIdx] ?? 'status';
        $statusPriority = ['open' => 0, 'belum_ada_laporan' => 1, 'closed' => 2];

        usort($allRows, function (array $a, array $b) use ($sortKey, $orderDir, $statusPriority): int {
            if ($sortKey === 'status') {
                $cmp = ($statusPriority[$a['status']] ?? 9) <=> ($statusPriority[$b['status']] ?? 9);
                if ($cmp === 0) {
                    $cmp = ((int) ($a['is_before_system_start'] ?? false)) <=> ((int) ($b['is_before_system_start'] ?? false));
                }
            } elseif ($sortKey === 'tanggal_belum_tutup') {
                $va = $a['tanggal_belum_tutup'] ?? '9999-12-31';
                $vb = $b['tanggal_belum_tutup'] ?? '9999-12-31';
                $cmp = strcmp($va, $vb);
            } elseif (in_array($sortKey, ['total_penjualan', 'total_pembelian', 'saldo_akhir'], true)) {
                $va = $a[$sortKey] ?? -INF;
                $vb = $b[$sortKey] ?? -INF;
                $cmp = $va <=> $vb;
            } else {
                $cmp = strcasecmp((string) ($a[$sortKey] ?? ''), (string) ($b[$sortKey] ?? ''));
            }

            if ($cmp === 0) {
                $cmp = strcasecmp($a['nama_area'], $b['nama_area']) ?: strcasecmp($a['store_call'], $b['store_call']);
            }

            return $orderDir === 'desc' ? -$cmp : $cmp;
        });

        $slice = array_slice($allRows, $start, $length);

        $data = array_map(function (array $row): array {
            return [
                'kode_toko' => $row['kode_toko'],
                'store_call' => $row['store_call'],
                'nama_area' => $row['nama_area'],
                'status' => $row['status'],
                'status_label' => $row['status_label'],
                'is_before_system_start' => (bool) ($row['is_before_system_start'] ?? false),
                'first_report_date_formatted' => $row['first_report_date_formatted'] ?? null,
                'tanggal_belum_tutup' => $row['tanggal_belum_tutup'] ?? null,
                'tanggal_belum_tutup_formatted' => $row['tanggal_belum_tutup_formatted'] ?? '-',
                'unclosed_days_count' => (int) ($row['unclosed_days_count'] ?? 0),
                'unclosed_dates' => $row['unclosed_dates'] ?? [],
                'toko_url' => $row['toko_url'] ?? null,
                'total_penjualan' => $row['total_penjualan'],
                'total_pembelian' => $row['total_pembelian'],
                'saldo_akhir' => $row['saldo_akhir'],
                'closed_by_name' => $row['closed_by_name'] ?? '',
                'closed_at_wib' => $row['closed_at']
                    ? $row['closed_at']->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB'
                    : '',
                'laporan_id' => $row['laporan_id'],
            ];
        }, $slice);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'counts' => $monitoring['counts'],
            'data' => $data,
        ]);
    }
}
