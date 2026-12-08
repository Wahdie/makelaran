<?php

namespace App\Http\Middleware;

use App\Models\AdminUser;
use App\Services\Admin\AdminAccessService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware pemeriksaan kapabilitas spesifik pada panel `/admin` (2 role: Super Admin & Area Manager):
 * - `area_manager`: hanya Area Manager (`makelaran_area_manager`) dan BUKAN Super Admin (Super Admin 403 pada endpoint keputusan).
 * - `super_admin`: hanya Super Admin (`makelaran_super_admin`).
 * - `setoran_bukti`: Area Manager ATAU Super Admin (otorisasi area dicek lebih lanjut di controller/service).
 */
class EnsureAdminCapability
{
    public function __construct(
        protected AdminAccessService $adminAccess
    ) {}

    public function handle(Request $request, Closure $next, string $capability): Response
    {
        $admin = Auth::guard('admin')->user();

        if (! $admin instanceof AdminUser || ! $admin->isActive()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sesi tidak valid. Silakan login kembali.',
                ], 401);
            }

            return redirect()->route('login');
        }

        $isSuperAdmin = $this->adminAccess->isSuperAdmin($admin);
        $isAreaManager = $this->adminAccess->isAreaManager($admin);

        $allowed = match ($capability) {
            'area_manager' => $isAreaManager && ! $isSuperAdmin,
            'super_admin' => $isSuperAdmin,
            'setoran_bukti' => $isAreaManager || $isSuperAdmin,
            default => false,
        };

        if (! $allowed) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Anda tidak memiliki izin untuk fitur ini.',
                ], 403);
            }

            abort(403, 'Akses ditolak: Anda tidak memiliki izin untuk fitur ini.');
        }

        View::share('adminNavCaps', [
            'can_admin' => $isSuperAdmin,
            'is_super_admin' => $isSuperAdmin,
            'is_area_manager' => $isAreaManager && ! $isSuperAdmin,
        ]);

        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
