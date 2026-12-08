<?php

namespace App\Http\Controllers\Admin;

use App\Exports\LaporanMakelaranExport;
use App\Http\Controllers\Controller;
use App\Models\Pembelian;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Admin\AdminLaporanHierarchyService;
use App\Services\Admin\AdminReportQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class LaporanController extends Controller
{
    public function __construct(
        protected AdminLaporanHierarchyService $hierarchyService,
        protected AdminReportQueryService $queryService,
        protected AdminAuditLogger $auditLogger
    ) {}

    /**
     * Level 1: Daftar Area & progres bulanan (/admin/laporan?bulan=YYYY-MM).
     * Pagination server-side default 10 area per halaman (opsi 10/25/50/100) + pencarian opsional ?q=.
     */
    public function index(Request $request): View
    {
        $month = $this->hierarchyService->resolveMonth($request->query('bulan'));
        $data = $this->hierarchyService->getAreaSummary($month);

        $statusFilter = trim((string) $request->query('status', ''));
        if (! in_array($statusFilter, ['completed', 'pending'], true)) {
            $statusFilter = '';
        }

        $rowsInput = $statusFilter !== ''
            ? array_values(array_filter($data['rows'], fn (array $r) => ($r['status_key'] ?? '') === $statusFilter))
            : $data['rows'];

        $paged = $this->paginateHierarchyRows(
            $request,
            $rowsInput,
            $month['bulan_param'],
            fn (array $row): string => ($row['nama_area'] ?? '').' '
                .($row['kode_area'] ?? '').' '
                .($row['wilayah'] ?? '').' '
                .($row['status_label'] ?? ''),
            $statusFilter
        );

        return view('admin.laporan.index', [
            'title' => 'Laporan Bulanan per Area — '.$month['label'],
            'month' => $month,
            'rows' => $paged['paginator'],
            'summary' => $data['summary'],
            'search' => $paged['search'],
            'statusFilter' => $statusFilter,
            'perPage' => $paged['perPage'],
            'allowedPerPage' => $paged['allowedPerPage'],
        ]);
    }

    /**
     * Level 2: Daftar Toko dalam 1 Area (/admin/laporan/area/{areaId}?bulan=YYYY-MM).
     * Pagination server-side default 10 toko per halaman (opsi 10/25/50/100) + pencarian opsional ?q=.
     */
    public function area(Request $request, int $areaId): View
    {
        $month = $this->hierarchyService->resolveMonth($request->query('bulan'));
        $data = $this->hierarchyService->getAreaStoresSummary($areaId, $month);

        if (! $data) {
            abort(404, 'Area tidak ditemukan.');
        }

        $statusFilter = trim((string) $request->query('status', ''));
        if (! in_array($statusFilter, ['completed', 'pending'], true)) {
            $statusFilter = '';
        }

        $rowsInput = $statusFilter !== ''
            ? array_values(array_filter($data['rows'], fn (array $r) => ($r['status_key'] ?? '') === $statusFilter))
            : $data['rows'];

        $paged = $this->paginateHierarchyRows(
            $request,
            $rowsInput,
            $month['bulan_param'],
            fn (array $row): string => ($row['store_call'] ?? '').' '
                .($row['nama_toko'] ?? '').' '
                .($row['kode_toko'] ?? '').' '
                .($row['status_label'] ?? ''),
            $statusFilter
        );

        return view('admin.laporan.area', [
            'title' => 'Laporan Area '.$data['area']['nama_area'].' — '.$month['label'],
            'month' => $month,
            'area' => $data['area'],
            'rows' => $paged['paginator'],
            'totalStores' => count($data['rows']),
            'totals' => $data['totals'],
            'search' => $paged['search'],
            'statusFilter' => $statusFilter,
            'perPage' => $paged['perPage'],
            'allowedPerPage' => $paged['allowedPerPage'],
        ]);
    }

    /**
     * Helper pagination server-side ringan untuk Level 1 (Area) dan Level 2 (Toko).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): string  $searchExtractor
     * @return array{paginator: LengthAwarePaginator, search: string, perPage: int, allowedPerPage: array<int, int>}
     */
    private function paginateHierarchyRows(
        Request $request,
        array $rows,
        string $bulanParam,
        callable $searchExtractor,
        string $statusFilter = ''
    ): array {
        $search = trim((string) $request->query('q', ''));
        $allowedPerPage = [10, 25, 50, 100];
        $perPage = (int) $request->query('per_page', 10);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 10;
        }

        $filtered = collect($rows);
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $filtered = $filtered->filter(
                fn (array $row): bool => str_contains(mb_strtolower($searchExtractor($row)), $needle)
            )->values();
        }

        $total = $filtered->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, min((int) $request->query('page', 1), $lastPage));
        $pageItems = $filtered->forPage($currentPage, $perPage)->values();

        $paginator = new LengthAwarePaginator(
            $pageItems,
            $total,
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => array_filter([
                    'bulan' => $bulanParam,
                    'status' => $statusFilter !== '' ? $statusFilter : null,
                    'per_page' => $perPage !== 10 ? $perPage : null,
                    'q' => $search !== '' ? $search : null,
                ], fn ($v) => $v !== null),
            ]
        );

        return [
            'paginator' => $paginator,
            'search' => $search,
            'perPage' => $perPage,
            'allowedPerPage' => $allowedPerPage,
        ];
    }

    /**
     * Level 3: Seluruh hari dalam bulan untuk 1 Toko (/admin/laporan/toko/{storeId}?bulan=YYYY-MM).
     */
    public function toko(Request $request, int $storeId): View
    {
        $month = $this->hierarchyService->resolveMonth($request->query('bulan'));
        $data = $this->hierarchyService->getStoreDailySummary($storeId, $month);

        if (! $data) {
            abort(404, 'Toko tidak ditemukan.');
        }

        return view('admin.laporan.toko', [
            'title' => 'Laporan Harian '.$data['store']['store_call'].' — '.$month['label'],
            'month' => $month,
            'store' => $data['store'],
            'area' => $data['area'],
            'days' => $data['days'],
            'totals' => $data['totals'],
        ]);
    }

    /**
     * Level 4: Detail baca-saja satu laporan harian (/admin/laporan/{id}).
     */
    public function show(int|string $id): View
    {
        $detail = $this->queryService->getLaporanDetail($id);

        if (! $detail) {
            abort(404, 'Laporan harian tidak ditemukan.');
        }

        return view('admin.laporan.show', [
            'title' => 'Detail Laporan '.$detail['store']['store_call'].' — '.$detail['tanggal_carbon']->format('d/m/Y'),
            'detail' => $detail,
            'bulanParam' => $detail['tanggal_carbon']->format('Y-m'),
        ]);
    }

    /**
     * Ekspor Excel harian untuk satu laporan toko memakai ulang LaporanMakelaranExport (/admin/laporan/{id}/export-harian).
     */
    public function exportHarian(Request $request, int|string $id): Response
    {
        $detail = $this->queryService->getLaporanDetail($id);

        if (! $detail) {
            abort(404, 'Laporan harian tidak ditemukan.');
        }

        $laporan = $detail['laporan'];
        $store = $detail['store'];
        $safeKode = str_replace(['/', '\\', ' '], '-', (string) $laporan->kode_toko);
        $filename = "Laporan_Makelaran_Harian_{$safeKode}_{$detail['tanggal']}.xlsx";

        $this->auditLogger->log(
            action: 'export_harian',
            request: $request,
            targetType: 'laporan_harian',
            targetId: $laporan->id,
            metadata: [
                'kode_toko' => $laporan->kode_toko,
                'tanggal' => $detail['tanggal'],
                'filename' => $filename,
            ]
        );

        return Excel::download(
            new LaporanMakelaranExport(
                $detail['tanggal'],
                null,
                $laporan->kode_toko,
                $detail['tanggal'],
                $store['store_call'],
                $store['nama_toko']
            ),
            $filename
        );
    }

    /**
     * Tampilkan lampiran bukti pembelian untuk admin (/admin/pembelian/{id}/attachment).
     */
    public function attachment(Request $request, int|string $id): Response
    {
        $pembelian = Pembelian::findOrFail($id);

        if (! $pembelian->attachment_path) {
            abort(404, 'File lampiran tidak ditemukan.');
        }

        $disk = config('filesystems.attachment_disk', 'local');
        $resolvedDisk = null;

        if (Storage::disk($disk)->exists($pembelian->attachment_path)) {
            $resolvedDisk = $disk;
        } elseif (Storage::disk('local')->exists($pembelian->attachment_path)) {
            $resolvedDisk = 'local';
        } elseif (Storage::disk('public')->exists($pembelian->attachment_path)) {
            $resolvedDisk = 'public';
        }

        if ($resolvedDisk === null) {
            abort(404, 'File lampiran tidak ditemukan pada server.');
        }

        $this->auditLogger->log(
            action: 'view_attachment',
            request: $request,
            targetType: 'pembelian',
            targetId: $pembelian->id,
            metadata: [
                'laporan_harian_id' => $pembelian->laporan_harian_id,
                'nama_supplier' => $pembelian->nama_supplier,
                'attachment_path' => $pembelian->attachment_path,
            ]
        );

        return Storage::disk($resolvedDisk)->response($pembelian->attachment_path);
    }
}
