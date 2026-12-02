<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    /**
     * Show login form.
     */
    public function showLogin()
    {
        if (Auth::guard('makelaran')->check()) {
            return redirect()->route('harian.index');
        }

        return view('auth.login');
    }

    /**
     * Handle login submission.
     */
    public function login(LoginRequest $request)
    {
        $credentials = $request->only('username', 'password');

        if (Auth::guard('makelaran')->attempt($credentials, $request->boolean('remember'))) {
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

        return back()->withErrors([
            'username' => 'Username atau password yang dimasukkan salah.',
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
