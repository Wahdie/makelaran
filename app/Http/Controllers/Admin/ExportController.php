<?php

namespace App\Http\Controllers\Admin;

use App\Exports\Admin\AdminBulananLengkapExport;
use App\Exports\Admin\AdminLaporanExport;
use App\Exports\Admin\AdminSingleStoreBulananExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminReportFilterRequest;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\StoreAreaService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ExportController extends Controller
{
    public function __construct(
        protected StoreAreaService $storeAreaService,
        protected AdminReportQueryService $queryService,
        protected AdminAuditLogger $auditLogger
    ) {}

    /**
     * Ekspor Excel multi-sheet lintas toko sesuai filter aktif (/admin/export).
     */
    public function export(AdminReportFilterRequest $request): Response
    {
        $filters = $request->resolvedFilters();
        $rekapData = $this->queryService->getRekapPerArea($filters);
        $laporanData = $this->queryService->getExportLaporanRows($filters);

        $kodeTokos = collect($laporanData['rows'])->pluck('kode_toko')->unique()->all();
        $storesMap = $this->storeAreaService->getStoresMapForCodes($kodeTokos);

        $admin = Auth::guard('admin')->user();
        $exportedBy = $admin ? "{$admin->nama} ({$admin->nip})" : 'Admin';

        $selectedAreas = $filters['areas'] ?? (! empty($filters['area']) ? [$filters['area']] : []);
        $areaTag = empty($selectedAreas)
            ? '_ALL'
            : (count($selectedAreas) === 1 ? '_'.$selectedAreas[0] : '_'.count($selectedAreas).'AREA');
        $filename = "Makelaran_Admin_{$filters['start_date']}_sd_{$filters['end_date']}{$areaTag}.xlsx";

        $this->auditLogger->log(
            action: 'export_lintas_toko',
            request: $request,
            targetType: 'filter_report',
            targetId: null,
            metadata: [
                'filters' => $filters['query_params'],
                'periode_label' => $filters['periode_label'],
                'row_count' => $laporanData['totals']['count'],
                'filename' => $filename,
            ]
        );

        return Excel::download(
            new AdminLaporanExport($filters, $rekapData, $laporanData, $storesMap, $exportedBy),
            $filename
        );
    }

    /**
     * Ekspor Excel bulanan / periode lengkap (full tanggal kalender termasuk hari tanpa transaksi
     * + saldo berjalan per toko, 100% read-only):
     * - 1 toko terpilih -> format 4-sheet identik ekspor bulanan toko
     * - >1 toko / Area / semua toko -> 1 file Excel dengan sheet Rekap Harian Lengkap + Rekap Area + Detail
     */
    public function exportBulanan(AdminReportFilterRequest $request): Response
    {
        $filters = $request->resolvedFilters();
        $calendarData = $this->queryService->getFullCalendarMonthlyData($filters);
        $storeCount = count($calendarData['stores']);

        $storesMap = $this->storeAreaService->getStoresMap();
        $admin = Auth::guard('admin')->user();
        $exportedBy = $admin ? "{$admin->nama} ({$admin->nip})" : 'Admin';

        if ($storeCount === 1) {
            $storeBlock = $calendarData['stores'][0];
            $safeKode = str_replace(['/', '\\', ' '], '-', (string) $storeBlock['store']['kode_toko']);
            $filename = "Makelaran_Bulanan_{$safeKode}_{$filters['start_date']}_sd_{$filters['end_date']}.xlsx";

            $this->auditLogger->log(
                action: 'export_bulanan_lengkap',
                request: $request,
                targetType: 'store_monthly_report',
                targetId: $storeBlock['store']['kode_toko'],
                metadata: [
                    'mode' => 'single_store',
                    'store_count' => 1,
                    'filters' => $filters['query_params'],
                    'periode_label' => $filters['periode_label'],
                    'filename' => $filename,
                ]
            );

            return Excel::download(
                new AdminSingleStoreBulananExport(
                    $filters,
                    $storeBlock,
                    $calendarData['laporan_ids'],
                    $storesMap,
                    $exportedBy
                ),
                $filename
            );
        }

        $rekapData = $this->queryService->getRekapPerArea($filters);
        $selectedAreas = $filters['areas'] ?? (! empty($filters['area']) ? [$filters['area']] : []);
        $areaTag = empty($selectedAreas)
            ? '_ALL'
            : (count($selectedAreas) === 1 ? '_'.$selectedAreas[0] : '_'.count($selectedAreas).'AREA');
        $filename = "Makelaran_Bulanan_Lengkap_{$filters['start_date']}_sd_{$filters['end_date']}{$areaTag}.xlsx";

        $this->auditLogger->log(
            action: 'export_bulanan_lengkap',
            request: $request,
            targetType: 'filter_report',
            targetId: null,
            metadata: [
                'mode' => 'multi_store',
                'store_count' => $storeCount,
                'filters' => $filters['query_params'],
                'periode_label' => $filters['periode_label'],
                'filename' => $filename,
            ]
        );

        return Excel::download(
            new AdminBulananLengkapExport(
                $filters,
                $rekapData,
                $calendarData,
                $storesMap,
                $exportedBy
            ),
            $filename
        );
    }
}
