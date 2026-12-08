<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveSetoranRequest;
use App\Http\Requests\Admin\RejectSetoranRequest;
use App\Models\AdminUser;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\SetoranLabaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SetoranLabaController extends Controller
{
    public function __construct(
        protected SetoranLabaService $setoranService,
        protected AdminAccessService $adminAccess
    ) {}

    /**
     * Halaman daftar & approval setoran laba khusus Area Manager (/admin/setoran).
     */
    public function index(Request $request): View
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();

        $data = $this->setoranService->listForKepalaArea($admin, [
            'bulan' => $request->query('bulan'),
            'areas' => $request->query('areas', $request->query('area')),
            'stores' => $request->query('stores', $request->query('toko')),
            'status' => $request->query('status'),
        ]);

        return view('admin.setoran.index', [
            'title' => 'Setoran Laba — '.$data['month']['label'],
            'scope' => $data['scope'],
            'month' => $data['month'],
            'areas' => $data['areas'],
            'stores' => $data['stores'],
            'allScopeStores' => $data['all_scope_stores'],
            'selectedAreas' => $data['selected_areas'],
            'selectedStores' => $data['selected_stores'],
            'selectedStatus' => $data['selected_status'],
            'rows' => $data['rows'],
            'counts' => $data['counts'],
        ]);
    }

    /**
     * Proses APPROVE setoran laba oleh Area Manager (upload bukti wajib, keputusan final).
     */
    public function approve(ApproveSetoranRequest $request, int $laporanId): JsonResponse|RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();

        try {
            $approval = $this->setoranService->approve(
                admin: $admin,
                laporanId: $laporanId,
                confirmedNominal: (float) $request->input('confirmed_nominal'),
                bukti: $request->file('bukti'),
                catatan: $request->input('catatan'),
                adaSelisih: $request->boolean('ada_selisih'),
                request: $request
            );
        } catch (ValidationException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first() ?? 'Validasi gagal.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withErrors($e->errors())->withInput();
        } catch (HttpException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], $e->getStatusCode());
            }

            if (in_array($e->getStatusCode(), [403, 404], true)) {
                abort($e->getStatusCode(), $e->getMessage());
            }

            return back()->with('error', $e->getMessage());
        }

        $msg = 'Setoran laba sebesar Rp '.number_format((float) $approval->nominal, 0, ',', '.').' berhasil disetujui.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    /**
     * Proses TOLAK setoran laba oleh Area Manager (alasan wajib, hanya bulan berjalan).
     */
    public function reject(RejectSetoranRequest $request, int $laporanId): JsonResponse|RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();

        try {
            $this->setoranService->reject(
                admin: $admin,
                laporanId: $laporanId,
                alasanTolak: (string) $request->input('alasan_tolak'),
                request: $request
            );
        } catch (ValidationException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first() ?? 'Validasi gagal.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withErrors($e->errors())->withInput();
        } catch (HttpException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], $e->getStatusCode());
            }

            if (in_array($e->getStatusCode(), [403, 404], true)) {
                abort($e->getStatusCode(), $e->getMessage());
            }

            return back()->with('error', $e->getMessage());
        }

        $msg = 'Setoran laba berhasil ditolak. Toko dapat mengoreksi nominal Setor Laba dan mengajukan ulang.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    /**
     * Halaman Monitoring Setoran Laba lintas semua area khusus Super Admin (read-only, tanpa tombol keputusan).
     */
    public function monitoring(Request $request): View
    {
        $data = $this->setoranService->listForMonitoring([
            'bulan' => $request->query('bulan'),
            'areas' => $request->query('areas', $request->query('area')),
            'stores' => $request->query('stores', $request->query('toko')),
            'status' => $request->query('status'),
        ]);

        return view('admin.setoran.monitoring', [
            'title' => 'Monitoring Setoran Laba — '.$data['month']['label'],
            'month' => $data['month'],
            'areas' => $data['areas'],
            'stores' => $data['stores'],
            'allStores' => $data['all_stores'],
            'selectedAreas' => $data['selected_areas'],
            'selectedStores' => $data['selected_stores'],
            'selectedStatus' => $data['selected_status'],
            'rows' => $data['rows'],
            'counts' => $data['counts'],
        ]);
    }

    /**
     * Unduh / lihat file bukti setoran berotorisasi (Area Manager untuk areanya, Super Admin untuk semua area).
     */
    public function bukti(Request $request, int $laporanId): Response
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        $isSuperAdmin = $this->adminAccess->isSuperAdmin($admin);

        return $this->setoranService->streamBukti($admin, $laporanId, $isSuperAdmin, $request);
    }
}
