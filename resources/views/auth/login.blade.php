@extends('layouts.guest')

@section('content')
<div class="animate-fade-in-up w-full max-w-sm rounded-2xl border border-zinc-200/80 bg-white shadow-xs dark:border-white/8 dark:bg-[#11151f]">
    {{-- Header Brand --}}
    <div class="border-b border-zinc-200/80 px-6 py-6 text-center dark:border-white/8">
        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center overflow-hidden rounded-xl border border-amber-300/80 bg-[#FEE600] p-2">
            <img src="{{ asset('images/logowawawa.png') }}" alt="Warna Abadi" class="h-full w-full object-contain">
        </div>
        <h1 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">Warna Abadi</h1>
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Sistem Makelaran Web</p>
    </div>

    {{-- Form Login --}}
    <div class="p-6">
        @if (session('info') || session('success'))
            <div class="mb-4 flex items-start gap-2.5 rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 text-xs text-[#0F6E56] dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300">
                <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                </svg>
                <span>{{ session('success') ?? session('info') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-4 flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-300">
                <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <ul class="space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="formLogin" action="{{ route('login') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="username" class="mb-1.5 block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                    Username Toko / NIP Admin
                </label>
                <div class="relative">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-zinc-400">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    </div>
                    <input type="text" name="username" id="username" value="{{ old('username') }}" required autofocus
                           placeholder="Username toko atau NIP"
                           class="h-10 w-full rounded-lg border border-zinc-300 bg-white pl-9 pr-3 text-sm text-zinc-900 placeholder-zinc-400 transition-colors focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                </div>
            </div>

            <div>
                <label for="password" class="mb-1.5 block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                    Password
                </label>
                <div class="relative">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-zinc-400">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                    </div>
                    <input type="password" name="password" id="password" required placeholder="Password"
                           class="h-10 w-full rounded-lg border border-zinc-300 bg-white pl-9 pr-10 text-sm text-zinc-900 placeholder-zinc-400 transition-colors focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                    <button type="button" onclick="togglePasswordVisibility()"
                            class="absolute inset-y-0 right-0 flex items-center pr-3 text-zinc-400 transition-colors hover:text-zinc-700 focus:outline-none cursor-pointer dark:hover:text-zinc-200"
                            title="Tampilkan atau sembunyikan password">
                        <svg id="iconEyeOpen" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                        <svg id="iconEyeClosed" class="hidden h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                        </svg>
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-between text-xs">
                <label class="flex cursor-pointer select-none items-center gap-2 text-zinc-600 dark:text-zinc-400">
                    <input type="checkbox" name="remember" class="h-4 w-4 rounded border-zinc-300 text-[#0F6E56] focus:ring-[#0F6E56] cursor-pointer">
                    <span>Ingat akun ini</span>
                </label>
            </div>

            <button type="submit" id="btnSubmitLogin"
                    class="flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-[#0F6E56] px-4 text-sm font-medium text-white transition-colors hover:bg-[#085041] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/30 cursor-pointer">
                <span id="btnSubmitText">Masuk</span>
                <svg id="btnSubmitSpinner" class="hidden h-4 w-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
            </button>
        </form>

        <div class="mt-6 border-t border-zinc-200/80 pt-4 text-center dark:border-white/8">
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                &copy; {{ date('Y') }} PT Cat Warna Abadi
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

    document.getElementById('formLogin')?.addEventListener('submit', function() {
        const btn = document.getElementById('btnSubmitLogin');
        const text = document.getElementById('btnSubmitText');
        const spinner = document.getElementById('btnSubmitSpinner');

        if (btn) {
            btn.classList.add('opacity-80', 'pointer-events-none');
            text.textContent = 'Memproses...';
            spinner?.classList.remove('hidden');
        }
    });
</script>
@endsection
