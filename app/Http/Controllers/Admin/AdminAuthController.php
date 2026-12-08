<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Models\AdminUser;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\AdminAuditLogger;
use App\Support\LegacyPasswordVerifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class AdminAuthController extends Controller
{
    public function __construct(
        protected AdminAccessService $adminAccess,
        protected AdminAuditLogger $auditLogger
    ) {}

    /**
     * Arahkan ke halaman login bersama (/login) agar toko & admin memakai 1 halaman login yang sama.
     */
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            $adminUser = Auth::guard('admin')->user();
            $homeRoute = $adminUser instanceof AdminUser
                ? $this->adminAccess->defaultHomeRoute($adminUser)
                : 'admin.dashboard';

            return redirect()->route($homeRoute);
        }

        return redirect()->route('login');
    }

    /**
     * Proses login admin menggunakan akun individu `db_wamb.user` (NIP + password)
     * dengan verifikasi rantai role -> link_role -> link.
     */
    public function login(AdminLoginRequest $request): RedirectResponse
    {
        $nip = trim((string) $request->input('nip'));
        $password = (string) $request->input('password');
        $throttleKey = 'admin_login:'.strtolower($nip);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);

            Log::warning('Admin login terkunci sementara (rate limit)', [
                'nip' => $nip,
                'ip' => $request->ip(),
            ]);

            return back()
                ->withErrors(['nip' => "Terlalu banyak percobaan login gagal. Silakan coba kembali dalam {$minutes} menit."])
                ->onlyInput('nip');
        }

        try {
            $user = AdminUser::active()->where('nip', $nip)->first();
        } catch (\Throwable $e) {
            Log::error('Gagal membaca data admin dari db_wamb', [
                'nip' => $nip,
                'ip' => $request->ip(),
                'error' => $e->getMessage(),
            ]);

            return back()
                ->withErrors(['nip' => 'Terjadi kesalahan sistem saat memverifikasi akun. Silakan coba kembali.'])
                ->onlyInput('nip');
        }

        if (! $user || ! $user->isActive() || ! LegacyPasswordVerifier::verify($password, $user->getAuthPassword())) {
            RateLimiter::hit($throttleKey, 300);

            Log::warning('Admin login gagal: kredensial tidak valid atau akun nonaktif', [
                'nip' => $nip,
                'ip' => $request->ip(),
                'user_found' => (bool) $user,
                'user_active' => $user ? $user->isActive() : false,
            ]);

            return back()
                ->withErrors(['nip' => 'NIP atau password yang dimasukkan salah.'])
                ->onlyInput('nip');
        }

        // Verifikasi izin akses Super Admin / Area Manager (fresh dari DB saat login)
        if (! $this->adminAccess->hasAnyPanelAccess($user, true)) {
            RateLimiter::hit($throttleKey, 300);

            Log::warning('Admin login ditolak: user tidak memiliki role/link super admin maupun area manager', [
                'user_id' => $user->id,
                'nip' => $user->nip,
                'ip' => $request->ip(),
            ]);

            return back()
                ->withErrors(['nip' => 'Akses ditolak: akun Anda tidak memiliki izin Dashboard Admin Makelaran.'])
                ->onlyInput('nip');
        }

        RateLimiter::clear($throttleKey);

        // Pastikan sesi toko (`makelaran`) tidak aktif bersamaan dengan sesi admin
        if (Auth::guard('makelaran')->check()) {
            Auth::guard('makelaran')->logout();
            $request->session()->forget(['kode_toko', 'nama_toko', 'store_call', 'kode_toko_str', 'username']);
        }

        Auth::guard('admin')->login($user, false);
        $request->session()->regenerate();

        session([
            'admin_user_id' => $user->id,
            'admin_nip' => $user->nip,
            'admin_nama' => $user->nama,
        ]);

        $this->auditLogger->log(
            action: 'login',
            request: $request,
            admin: $user,
            targetType: 'auth',
            targetId: $user->id,
            metadata: ['via' => 'admin_login']
        );

        $homeRoute = $this->adminAccess->defaultHomeRoute($user);

        return redirect()->intended(route($homeRoute))
            ->with('success', 'Selamat datang, '.$user->nama);
    }

    /**
     * Logout dari Dashboard Admin & invalidate session.
     */
    public function logout(Request $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        if ($admin instanceof AdminUser) {
            $this->adminAccess->clearCache((int) $admin->id);
        }

        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'Anda telah keluar dari Dashboard Admin.');
    }
}
