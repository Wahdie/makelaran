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
 * Middleware pemeriksaan kapabilitas spesifik pada panel `/admin` (2 peran: Super Admin & Admin Area):
 * - `admin_area`: otomatis untuk Staff / Kepala Admin Departemen Area (`id_departemen=21`, `id_jabatan` IN `[6, 18]`, `sub_departemen` `ADMA-*`)
 *   dan BUKAN Super Admin (Super Admin 403 pada endpoint keputusan).
 * - `super_admin`: hanya Super Admin (`makelaran_super_admin`).
 * - `setoran_bukti`: Admin Area ATAU Super Admin (otorisasi area dicek lebih lanjut di controller/service).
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
        $isAdminArea = $this->adminAccess->isAdminArea($admin);

        $allowed = match ($capability) {
            'admin_area' => $isAdminArea && ! $isSuperAdmin,
            'super_admin' => $isSuperAdmin,
            'setoran_bukti' => $isAdminArea || $isSuperAdmin,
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
            'is_admin_area' => $isAdminArea && ! $isSuperAdmin,
        ]);

        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
