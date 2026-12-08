<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RevokeHqApprovalRequest;
use App\Http\Requests\Admin\ScannerApproveRequest;
use App\Models\AdminUser;
use App\Services\Admin\HqApprovalScannerService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ScannerController extends Controller
{
    public function __construct(
        protected HqApprovalScannerService $scannerService
    ) {}

    /**
     * Halaman Tab Scanner Persetujuan HO khusus Super Admin (/admin/scanner).
     */
    public function index(): View
    {
        return view('admin.scanner.index', [
            'title' => 'Scanner Persetujuan HO',
        ]);
    }

    /**
     * Endpoint persetujuan laporan harian via scan QR (/admin/scanner/approve).
     * Mengembalikan respons JSON terstruktur: success | already_approved | invalid | not_closed | setoran_belum_disetujui.
     */
    public function approve(ScannerApproveRequest $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();

        $result = $this->scannerService->approveFromQr(
            admin: $admin,
            rawPayload: (string) $request->input('payload'),
            source: (string) $request->input('source', 'usb'),
            request: $request
        );

        return response()->json($result['body'], $result['http_status']);
    }

    /**
     * Pembatalan persetujuan HO oleh Super Admin (wajib alasan, tercatat di audit log).
     */
    public function revoke(RevokeHqApprovalRequest $request, int $id): JsonResponse|RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();

        try {
            $this->scannerService->revokeApproval(
                admin: $admin,
                laporanId: $id,
                alasan: (string) $request->input('alasan'),
                request: $request
            );
        } catch (HttpException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], $e->getStatusCode());
            }

            if ($e->getStatusCode() === 404) {
                abort(404, $e->getMessage());
            }

            return back()->with('error', $e->getMessage());
        }

        $msg = 'Persetujuan HO pada laporan ini berhasil dibatalkan dan tercatat pada audit log.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }
}
