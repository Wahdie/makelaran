<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Laporan Makelaran' }} - Warna Abadi</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-yellow.png') }}?v=1">

    {{-- Dark mode persistence --}}
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>

    {{-- Local Vendor: jQuery & Select2 (tanpa CDN) --}}
    <link rel="stylesheet" href="{{ asset('vendor/select2/select2.min.css') }}">
    <script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('vendor/select2/select2.min.js') }}"></script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        /* Masking input approval tanpa memicu deteksi Password Manager browser */
        .input-security-mask {
            -webkit-text-security: disc !important;
            text-security: disc !important;
        }

        /* Select2 tenang selaras grid 4px & tema terang/gelap */
        .select2-container--default .select2-selection--single {
            height: 36px !important;
            padding: 4px 10px !important;
            border: 1px solid #d4d4d8 !important;
            border-radius: 8px !important;
            background-color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            transition: border-color 150ms cubic-bezier(0.22, 1, 0.36, 1), box-shadow 150ms cubic-bezier(0.22, 1, 0.36, 1);
        }
        .dark .select2-container--default .select2-selection--single {
            background-color: #0b0e14 !important;
            border-color: rgba(255, 255, 255, 0.12) !important;
        }
        .select2-container--default.select2-container--open .select2-selection--single,
        .select2-container--default .select2-selection--single:focus {
            border-color: #0F6E56 !important;
            box-shadow: 0 0 0 2px rgba(15, 110, 86, 0.16) !important;
        }
        .dark .select2-container--default.select2-container--open .select2-selection--single,
        .dark .select2-container--default .select2-selection--single:focus {
            border-color: #34d399 !important;
            box-shadow: 0 0 0 2px rgba(52, 211, 153, 0.2) !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #18181b !important;
            line-height: 20px !important;
            padding-left: 0 !important;
            padding-right: 20px !important;
        }
        .dark .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #f4f4f5 !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 34px !important;
            right: 8px !important;
        }
        .select2-dropdown {
            border: 1px solid #e4e4e7 !important;
            border-radius: 10px !important;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08) !important;
            overflow: hidden !important;
            z-index: 99999 !important;
            background-color: #ffffff !important;
        }
        .dark .select2-dropdown {
            background-color: #11151f !important;
            border-color: rgba(255, 255, 255, 0.1) !important;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.45) !important;
        }
        .select2-search--dropdown {
            padding: 8px !important;
        }
        .select2-search--dropdown .select2-search__field {
            border: 1px solid #d4d4d8 !important;
            border-radius: 6px !important;
            padding: 6px 10px !important;
            font-size: 13px !important;
            outline: none !important;
            width: 100% !important;
        }
        .dark .select2-search--dropdown .select2-search__field {
            background-color: #0b0e14 !important;
            border-color: rgba(255, 255, 255, 0.12) !important;
            color: #f4f4f5 !important;
        }
        .select2-results__option {
            font-size: 13px !important;
            padding: 7px 12px !important;
            color: #27272a !important;
        }
        .dark .select2-results__option {
            color: #d4d4d8 !important;
        }
        .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background-color: #0F6E56 !important;
            color: #ffffff !important;
        }
        .dark .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background-color: #059669 !important;
            color: #ffffff !important;
        }
        .select2-container--default .select2-results__option[aria-selected=true] {
            background-color: #f4f4f5 !important;
            color: #0F6E56 !important;
            font-weight: 500 !important;
        }
        .dark .select2-container--default .select2-results__option[aria-selected=true] {
            background-color: rgba(52, 211, 153, 0.14) !important;
            color: #6ee7b7 !important;
        }

        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: white !important;
                color: black !important;
                padding: 0 !important;
            }
            .print-only {
                display: block !important;
            }
            .card-print {
                border: 1px solid #ddd !important;
                box-shadow: none !important;
            }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col bg-[#fafafa] text-zinc-900 font-sans antialiased dark:bg-[#0b0e14] dark:text-zinc-100">

    {{-- Top Bar & Navigasi Toko --}}
    <header class="sticky top-0 z-40 border-b border-zinc-200 bg-white no-print [transform:translateZ(0)] dark:border-[#1e2433] dark:bg-[#0f131c]">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="flex h-16 items-center justify-between gap-4">
                {{-- Brand Logo Warna Abadi --}}
                <a href="{{ route('harian.index') }}" class="flex items-center gap-3 min-w-0">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-amber-300/80 bg-[#FEE600] p-1">
                        <img src="{{ asset('images/logowawawa.png') }}" alt="Warna Abadi" class="h-full w-full object-contain">
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-base font-semibold leading-tight text-zinc-900 dark:text-zinc-100">Warna Abadi</div>
                        <div class="truncate text-xs text-zinc-500 dark:text-zinc-400">Sistem Makelaran Web</div>
                    </div>
                </a>

                {{-- Tema & Menu Akun Toko --}}
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" id="themeToggleBtn" onclick="toggleTheme()"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-600 transition-colors hover:bg-zinc-100 cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:bg-white/5"
                            title="Ganti tema terang atau gelap" aria-label="Ganti tema">
                        {{-- Opsi 1: mode terang tampil bulan (pindah ke gelap), mode gelap tampil matahari (pindah ke terang) --}}
                        <svg id="themeIconMoon" class="h-4 w-4 dark:hidden" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                        </svg>
                        <svg id="themeIconSun" class="hidden h-4 w-4 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <circle cx="12" cy="12" r="4" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32l1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
                        </svg>
                    </button>

                    @auth('makelaran')
                        @php
                            $user = Auth::guard('makelaran')->user();
                            $storeCode = session('kode_toko') ?? $user->kode_toko ?? '';
                            $storeName = session('store_call') ?? $user->nama_toko ?? $user->username;
                        @endphp
                        <div class="relative">
                            <button type="button" id="userDropdownBtn" onclick="toggleUserDropdown()"
                                    class="flex h-9 items-center gap-2 rounded-lg border border-zinc-200 bg-white px-2.5 transition-colors hover:bg-zinc-100 cursor-pointer focus:outline-none dark:border-white/10 dark:bg-transparent dark:hover:bg-white/5">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-zinc-900 text-[11px] font-medium text-white dark:bg-zinc-200 dark:text-zinc-900">
                                    {{ strtoupper(substr((string) ($user->username ?? 'T'), 0, 1)) }}
                                </span>
                                <span class="hidden sm:flex flex-col text-left leading-none">
                                    <span class="text-xs font-medium text-zinc-900 dark:text-zinc-100">{{ $user->username }}</span>
                                    <span class="mt-0.5 font-mono text-[11px] text-zinc-500 dark:text-zinc-400">{{ $storeCode }}</span>
                                </span>
                                <svg class="h-3.5 w-3.5 text-zinc-400 transition-transform duration-150" id="userDropdownChevron" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <div id="userDropdownMenu"
                                 class="hidden absolute right-0 z-50 mt-2 w-56 rounded-xl border border-zinc-200 bg-white p-1.5 shadow-lg dark:border-white/10 dark:bg-[#151a26]">
                                <div class="border-b border-zinc-200/70 px-3 py-2 dark:border-white/8">
                                    <p class="truncate text-xs font-medium text-zinc-900 dark:text-zinc-100">{{ $storeName }}</p>
                                    <p class="mt-0.5 font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $storeCode }}</p>
                                </div>

                                <div class="py-1">
                                    <a href="{{ route('profil.index') }}"
                                       class="flex items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-white/6">
                                        <svg class="h-4 w-4 text-zinc-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                        </svg>
                                        Profil akun toko
                                    </a>
                                </div>

                                <div class="border-t border-zinc-200/70 pt-1 dark:border-white/8">
                                    <form id="logoutForm" action="{{ route('logout') }}" method="POST">
                                        @csrf
                                        <button type="button" onclick="confirmLogout()"
                                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-xs font-medium text-red-600 transition-colors hover:bg-red-50 cursor-pointer dark:text-red-400 dark:hover:bg-red-950/30">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                            </svg>
                                            Keluar
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endauth
                </div>
            </div>
        </div>

        {{-- Sub-header Tab Navigasi --}}
        <div class="border-t border-zinc-200/70 bg-white dark:border-white/8 dark:bg-[#0f131c]">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <nav class="flex items-center gap-1" aria-label="Navigasi toko">
                    <a href="{{ route('harian.index') }}"
                       class="inline-flex h-10 items-center gap-2 border-b-2 px-3 text-sm font-medium transition-colors {{ request()->routeIs('harian.*') ? 'border-[#0F6E56] text-[#0F6E56] dark:border-emerald-400 dark:text-emerald-400' : 'border-transparent text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' }}">
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Harian</span>
                    </a>

                    <a href="{{ route('riwayat.index') }}"
                       class="inline-flex h-10 items-center gap-2 border-b-2 px-3 text-sm font-medium transition-colors {{ request()->routeIs('riwayat.*') ? 'border-[#0F6E56] text-[#0F6E56] dark:border-emerald-400 dark:text-emerald-400' : 'border-transparent text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' }}">
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        <span>Rekap &amp; Riwayat</span>
                    </a>

                    <a href="{{ route('profil.index') }}"
                       class="inline-flex h-10 items-center gap-2 border-b-2 px-3 text-sm font-medium transition-colors {{ request()->routeIs('profil.*') ? 'border-[#0F6E56] text-[#0F6E56] dark:border-emerald-400 dark:text-emerald-400' : 'border-transparent text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' }}">
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                        <span>Profil</span>
                    </a>
                </nav>
            </div>
        </div>
    </header>

    {{-- Konten Utama --}}
    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 lg:px-8">
        @if(session('success'))
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    if (window.Toast) {
                        Toast.fire({
                            icon: 'success',
                            title: "{{ session('success') }}"
                        });
                    }
                });
            </script>
        @endif

        @if(session('error'))
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    if (window.Swal) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Perhatian',
                            text: "{{ session('error') }}",
                            confirmButtonColor: '#ef4444'
                        });
                    }
                });
            </script>
        @endif

        @yield('content')
    </main>

    <footer class="border-t border-zinc-200 bg-white py-3 text-center text-xs text-zinc-500 no-print dark:border-[#1e2433] dark:bg-[#0f131c] dark:text-zinc-400">
        &copy; {{ date('Y') }} PT Cat Warna Abadi &middot; Sistem Makelaran Web
    </footer>

    <script>
        function updateThemeIcons() {
            const isDark = document.documentElement.classList.contains('dark');
            const sunIcon = document.getElementById('themeIconSun');
            const moonIcon = document.getElementById('themeIconMoon');
            if (isDark) {
                sunIcon?.classList.remove('hidden');
                moonIcon?.classList.add('hidden');
            } else {
                sunIcon?.classList.add('hidden');
                moonIcon?.classList.remove('hidden');
            }
        }

        function toggleTheme() {
            const isDark = document.documentElement.classList.toggle('dark');
            localStorage.theme = isDark ? 'dark' : 'light';
            updateThemeIcons();
        }

        document.addEventListener('DOMContentLoaded', updateThemeIcons);

        function toggleUserDropdown() {
            const menu = document.getElementById('userDropdownMenu');
            const chevron = document.getElementById('userDropdownChevron');
            menu?.classList.toggle('hidden');
            chevron?.classList.toggle('rotate-180');
        }

        document.addEventListener('click', function(e) {
            const btn = document.getElementById('userDropdownBtn');
            const menu = document.getElementById('userDropdownMenu');
            const chevron = document.getElementById('userDropdownChevron');
            if (menu && !menu.classList.contains('hidden')) {
                if (btn && !btn.contains(e.target) && !menu.contains(e.target)) {
                    menu.classList.add('hidden');
                    chevron?.classList.remove('rotate-180');
                }
            }
        });

        function confirmLogout() {
            if (window.Swal) {
                Swal.fire({
                    title: 'Konfirmasi Keluar',
                    text: 'Apakah Anda yakin ingin keluar dari sistem Makelaran?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#ef4444',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Keluar',
                    cancelButtonText: 'Batal',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        document.getElementById('logoutForm')?.submit();
                    }
                });
            } else {
                if (confirm('Apakah Anda yakin ingin keluar?')) {
                    document.getElementById('logoutForm')?.submit();
                }
            }
        }
    </script>

    @stack('scripts')
</body>
</html>
