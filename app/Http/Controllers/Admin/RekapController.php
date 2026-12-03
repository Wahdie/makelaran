<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminReportFilterRequest;
use App\Services\Admin\AdminReportQueryService;
use App\Services\Admin\StoreAreaService;
use Illuminate\Contracts\View\View;

class RekapController extends Controller
{
    public function __construct(
        protected StoreAreaService $storeAreaService,
        protected AdminReportQueryService $queryService
    ) {}

    /**
     * Halaman Rekap Pivot per Toko dikelompokkan per Area (/admin/rekap).
     */
    public function index(AdminReportFilterRequest $request): View
    {
        $filters = $request->resolvedFilters();
        $rekap = $this->queryService->getRekapPerArea($filters);

        return view('admin.rekap.index', [
            'title' => 'Rekap Bulanan',
            'filters' => $filters,
            'areas' => $this->storeAreaService->getActiveAreas(),
            'allStores' => $this->storeAreaService->getActiveRetailStores(),
            'rekap' => $rekap,
        ]);
    }
}
