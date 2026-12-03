<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminReportFilterRequest;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\StoreAreaService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected StoreAreaService $storeAreaService,
        protected AdminReportQueryService $queryService
    ) {}

    /**
     * Halaman Ringkasan Dashboard Admin (/admin).
     */
    public function index(AdminReportFilterRequest $request): View
    {
        $filters = $request->resolvedFilters();
        $summary = $this->queryService->getDashboardSummary($filters);

        // Ringkasan cepat status tutup buku hari ini untuk tautan ke halaman Monitoring Tutup Buku
        $todayStr = Carbon::today()->format('Y-m-d');
        $todayClosing = $this->queryService->getClosingMonitoring([
            'tanggal_pantau' => $todayStr,
            'area' => $filters['area'],
            'areas' => $filters['areas'] ?? [],
            'stores' => $filters['stores'],
            'status_pantau' => 'all',
        ]);

        return view('admin.dashboard', [
            'title' => 'Ringkasan',
            'filters' => $filters,
            'areas' => $this->storeAreaService->getActiveAreas(),
            'allStores' => $this->storeAreaService->getActiveRetailStores(),
            'summary' => $summary,
            'todayClosing' => $todayClosing,
        ]);
    }
}
