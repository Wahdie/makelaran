<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\AdminUser;
use App\Services\Admin\AdminAccessService;
use App\Services\Admin\AdminAuditLogger;
use App\Support\LegacyPasswordVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class LoginController extends Controller
{
    public function __construct(
        protected AdminAccessService $adminAccess,
        protected AdminAuditLogger $auditLogger
    ) {}

    /**
     * Show unified login form (Toko & Admin Accounting).
     */
    public function showLogin()
    {
        if (Auth::guard('makelaran')->check()) {
            return redirect()->route('harian.index');
        }

        if (Auth::guard('admin')->check()) {
            $adminUser = Auth::guard('admin')->user();
            $homeRoute = $adminUser instanceof AdminUser
                ? $this->adminAccess->defaultHomeRoute($adminUser)
                : 'admin.dashboard';

            return redirect()->route($homeRoute);
        }

        return view('auth.login');
    }

    /**
     * Handle login submission for store account (username) or admin account (NIP).
     */
    public function login(LoginRequest $request)
    {
        $identifier = trim((string) $request->input('username'));
        $password = (string) $request->input('password');
        $throttleKey = 'admin_login:'.strtolower($identifier);

        // 1. Cek login akun toko (guard `makelaran` -> db_wamb.store, strictly read-only tanpa remember_token)
        if (Auth::guard('makelaran')->attempt(['username' => $identifier, 'password' => $password], false)) {
            if (Auth::guard('admin')->check()) {
                Auth::guard('admin')->logout();
                $request->session()->forget(['admin_user_id', 'admin_nip', 'admin_nama']);
            }

            $request->session()->regenerate();

            $user = Auth::guard('makelaran')->user();
            session([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'store_call' => $user->store_call,
                'kode_toko_str' => $user->kode_toko_str,
                'username' => $user->username,
            ]);

            return redirect()->intended(route('harian.index'))
                ->with('success', 'Selamat datang kembali, '.($user->store_call ?? $user->username));
        }

        // 2. Cek lockout sebelum percobaan login akun admin (db_wamb.user via NIP)
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);

            Log::warning('Login terkunci sementara (rate limit)', [
                'identifier' => $identifier,
                'ip' => $request->ip(),
            ]);

            return back()->withErrors([
                'username' => "Terlalu banyak percobaan login gagal. Silakan coba kembali dalam {$minutes} menit.",
            ])->onlyInput('username');
        }

        // 3. Cek login akun individu admin (guard `admin` -> db_wamb.user aktif + role->link_role->link)
        try {
            $adminUser = AdminUser::active()->where('nip', $identifier)->first();
        } catch (\Throwable $e) {
            Log::error('Gagal membaca data admin dari db_wamb saat login', [
                'identifier' => $identifier,
                'ip' => $request->ip(),
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'username' => 'Terjadi kesalahan sistem saat memverifikasi akun. Silakan coba kembali.',
            ])->onlyInput('username');
        }

        if (
            $adminUser
            && $adminUser->isActive()
            && LegacyPasswordVerifier::verify($password, $adminUser->getAuthPassword())
        ) {
            // Password benar & akun aktif -> cek izin akses Super Admin / Admin Area (fresh dari DB)
            if (! $this->adminAccess->hasAnyPanelAccess($adminUser, true)) {
                RateLimiter::hit($throttleKey, 300);

                Log::warning('Login admin ditolak: user tidak memiliki role/link super admin maupun admin area', [
                    'user_id' => $adminUser->id,
                    'nip' => $adminUser->nip,
                    'ip' => $request->ip(),
                ]);

                return back()->withErrors([
                    'username' => 'Akses ditolak: akun Anda tidak memiliki izin Dashboard Admin Makelaran.',
                ])->onlyInput('username');
            }

            RateLimiter::clear($throttleKey);

            if (Auth::guard('makelaran')->check()) {
                Auth::guard('makelaran')->logout();
                $request->session()->forget(['kode_toko', 'nama_toko', 'store_call', 'kode_toko_str', 'username']);
            }

            Auth::guard('admin')->login($adminUser, false);
            $request->session()->regenerate();

            session([
                'admin_user_id' => $adminUser->id,
                'admin_nip' => $adminUser->nip,
                'admin_nama' => $adminUser->nama,
            ]);

            $this->auditLogger->log(
                action: 'login',
                request: $request,
                admin: $adminUser,
                targetType: 'auth',
                targetId: $adminUser->id,
                metadata: ['via' => 'unified_login']
            );

            $homeRoute = $this->adminAccess->defaultHomeRoute($adminUser);

            return redirect()->intended(route($homeRoute))
                ->with('success', 'Selamat datang, '.$adminUser->nama);
        }

        RateLimiter::hit($throttleKey, 300);

        Log::warning('Login gagal (toko maupun admin)', [
            'identifier' => $identifier,
            'ip' => $request->ip(),
            'admin_found' => (bool) $adminUser,
            'admin_active' => $adminUser ? $adminUser->isActive() : false,
        ]);

        return back()->withErrors([
            'username' => 'Username / NIP atau password yang dimasukkan salah.',
        ])->onlyInput('username');
    }

    /**
     * Handle logout.
     */
    public function logout(Request $request)
    {
        Auth::guard('makelaran')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('info', 'Anda telah berhasil logout.');
    }
}
