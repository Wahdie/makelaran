<?php

namespace App\Http\Middleware;

use App\Models\AdminUser;
use App\Services\Admin\AdminAccessService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAccess
{
    public function __construct(
        protected AdminAccessService $adminAccess
    ) {}

    /**
     * Verifikasi ulang status aktif & izin role->link_role->link pada setiap request admin,
     * serta tambahkan header Cache-Control: no-store untuk keamanan data keuangan.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('admin')->user();

        if (! $admin instanceof AdminUser || ! $this->adminAccess->hasAccess($admin)) {
            if ($admin instanceof AdminUser) {
                $this->adminAccess->clearCache((int) $admin->id);
            }

            Auth::guard('admin')->logout();
            $request->session()->forget(['admin_user_id', 'admin_nip', 'admin_nama']);
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: akun Anda tidak memiliki izin Dashboard Admin.',
                ], 403);
            }

            return redirect()->route('login')
                ->withErrors(['username' => 'Akses Dashboard Admin tidak tersedia atau telah dicabut.']);
        }

        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
