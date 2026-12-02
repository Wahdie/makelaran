@extends('layouts.guest')

@section('content')
<div class="animate-fade-in-up w-full max-w-md bg-white/95 backdrop-blur-md rounded-2xl shadow-xl shadow-slate-200/60 border border-slate-200/80 overflow-hidden transition-all duration-300">
    <!-- Header Card Warna Abadi Style -->
    <div class="p-8 pb-6 text-center border-b border-slate-100 bg-gradient-to-b from-slate-50/50 to-white">
        <!-- Logo with subtle glow -->
        <div class="relative w-16 h-16 mx-auto mb-3.5 group">
            <div class="absolute -inset-1 bg-[#fee600]/40 rounded-2xl blur-xs group-hover:blur-sm transition duration-300"></div>
            <div class="relative w-16 h-16 bg-[#fee600] border border-amber-300 rounded-2xl p-2.5 flex items-center justify-center shadow-xs">
                <img src="{{ asset('images/logowawawa.png') }}" alt="Warna Abadi" class="w-full h-full object-contain">
            </div>
        </div>
        <h2 class="text-2xl font-black text-slate-900 tracking-tight leading-tight">Warna Abadi</h2>
        <div class="inline-flex items-center gap-1.5 mt-1.5 px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-slate-600">
            <span class="w-1.5 h-1.5 rounded-full bg-[#0F6E56]"></span>
            <p class="text-[11px] font-semibold uppercase tracking-wider">Sistem Makelaran Web</p>
        </div>
    </div>

    <!-- Form Login -->
    <div class="p-8 pt-6">
        @if ($errors->any())
            <div class="mb-5 bg-red-50 border border-red-200 p-3.5 rounded-xl text-xs text-red-700 flex items-start gap-2.5 shadow-xs">
                <svg class="w-4 h-4 text-red-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="formLogin" action="{{ route('login') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="username" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                    Username Toko
                </label>
                <div class="relative rounded-xl shadow-xs">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    </div>
                    <input type="text" name="username" id="username" value="{{ old('username') }}" required autofocus
                           placeholder="Masukkan Username Toko"
                           class="w-full pl-10 pr-3.5 py-2.5 bg-slate-50/50 border border-slate-300 rounded-xl text-sm font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 focus:border-[#0F6E56] focus:bg-white transition-all duration-150">
                </div>
            </div>

            <div>
                <label for="password" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                    Password
                </label>
                <div class="relative rounded-xl shadow-xs">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                    </div>
                    <input type="password" name="password" id="password" required placeholder="••••••••"
                           class="w-full pl-10 pr-11 py-2.5 bg-slate-50/50 border border-slate-300 rounded-xl text-sm font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 focus:border-[#0F6E56] focus:bg-white transition-all duration-150">
                    <button type="button" onclick="togglePasswordVisibility()"
                            class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 focus:outline-none transition cursor-pointer"
                            title="Tampilkan/Sembunyikan Password">
                        <svg id="iconEyeOpen" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                        <svg id="iconEyeClosed" class="w-4 h-4 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                        </svg>
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-between text-xs pt-1">
                <label class="flex items-center text-slate-600 font-medium cursor-pointer select-none">
                    <input type="checkbox" name="remember" class="w-4 h-4 rounded border-slate-300 text-[#0F6E56] focus:ring-[#0F6E56] cursor-pointer">
                    <span class="ml-2">Ingat akun ini</span>
                </label>
            </div>

            <div class="pt-2">
                <button type="submit" id="btnSubmitLogin"
                        class="w-full bg-[#0F6E56] hover:bg-[#085041] active:scale-[0.99] text-white font-semibold py-2.5 px-4 rounded-xl shadow-md shadow-[#0F6E56]/20 hover:shadow-lg hover:shadow-[#0F6E56]/30 transition-all duration-150 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#0F6E56] flex items-center justify-center gap-2 cursor-pointer">
                    <span id="btnSubmitText">Masuk ke Sistem</span>
                    <svg id="btnSubmitSpinner" class="w-4 h-4 animate-spin hidden text-white" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                </button>
            </div>
        </form>

        <div class="mt-8 text-center border-t border-slate-100 pt-4">
            <p class="text-[11px] text-slate-400 font-medium">
                &copy; {{ date('Y') }} PT Warna Abadi Mitra Bersama · Makelaran System
            </p>
        </div>
    </div>
</div>

<script>
    function togglePasswordVisibility() {
        const passwordInput = document.getElementById('password');
        const iconEyeOpen = document.getElementById('iconEyeOpen');
        const iconEyeClosed = document.getElementById('iconEyeClosed');

        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            iconEyeOpen.classList.add('hidden');
            iconEyeClosed.classList.remove('hidden');
        } else {
            passwordInput.type = 'password';
            iconEyeOpen.classList.remove('hidden');
            iconEyeClosed.classList.add('hidden');
        }
    }

    // Submit loading state
    document.getElementById('formLogin')?.addEventListener('submit', function() {
        const btn = document.getElementById('btnSubmitLogin');
        const text = document.getElementById('btnSubmitText');
        const spinner = document.getElementById('btnSubmitSpinner');

        if (btn) {
            btn.classList.add('opacity-80', 'pointer-events-none');
            text.textContent = 'Memproses Masuk...';
            spinner?.classList.remove('hidden');
        }
    });
</script>
@endsection
