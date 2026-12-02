<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Laporan Makelaran' }} - Warna Abadi</title>
    {{-- logo di tab (background kuning) --}}
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <!-- Script Dark Mode Persistence -->
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
    <!-- Google Fonts: Plus Jakarta Sans for uniform professional typography -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Local Vendor: jQuery & Select2 -->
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

        /* Modern Select2 Styling for Tailwind & Warna Abadi Theme */
        .select2-container--default .select2-selection--single {
            height: 38px !important;
            padding: 5px 10px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 0.5rem !important;
            background-color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            transition: all 0.15s ease-in-out;
        }
        .dark .select2-container--default .select2-selection--single {
            background-color: #070b12 !important;
            border-color: #334155 !important;
        }
        .select2-container--default.select2-container--open .select2-selection--single,
        .select2-container--default .select2-selection--single:focus {
            border-color: #0F6E56 !important;
            box-shadow: 0 0 0 2px rgba(15, 110, 86, 0.2) !important;
        }
        .dark .select2-container--default.select2-container--open .select2-selection--single,
        .dark .select2-container--default .select2-selection--single:focus {
            border-color: #10B981 !important;
            box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.25) !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            font-size: 0.75rem !important; /* 12px / text-xs */
            font-weight: 600 !important;
            color: #1e293b !important;
            line-height: normal !important;
            padding-left: 2px !important;
            padding-right: 20px !important;
        }
        .dark .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #f8fafc !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 36px !important;
            right: 8px !important;
        }
        .select2-dropdown {
            border: 1px solid #e2e8f0 !important;
            border-radius: 0.75rem !important;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1) !important;
            overflow: hidden !important;
            z-index: 99999 !important;
            background-color: #ffffff !important;
        }
        .dark .select2-dropdown {
            background-color: #0f172a !important;
            border-color: #1e293b !important;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.6) !important;
        }
        .select2-search--dropdown {
            padding: 8px !important;
        }
        .select2-search--dropdown .select2-search__field {
            border: 1px solid #cbd5e1 !important;
            border-radius: 0.5rem !important;
            padding: 6px 10px !important;
            font-size: 0.75rem !important;
            outline: none !important;
            width: 100% !important;
        }
        .dark .select2-search--dropdown .select2-search__field {
            background-color: #070b12 !important;
            border-color: #334155 !important;
            color: #f8fafc !important;
        }
        .select2-search--dropdown .select2-search__field:focus {
            border-color: #0F6E56 !important;
            box-shadow: 0 0 0 2px rgba(15, 110, 86, 0.2) !important;
        }
        .dark .select2-search--dropdown .select2-search__field:focus {
            border-color: #10B981 !important;
            box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.25) !important;
        }
        .select2-results__option {
            font-size: 0.75rem !important;
            padding: 7px 12px !important;
            font-weight: 500 !important;
            color: #334155 !important;
        }
        .dark .select2-results__option {
            color: #cbd5e1 !important;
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
            background-color: #E1F5EE !important;
            color: #0F6E56 !important;
            font-weight: 700 !important;
        }
        .dark .select2-container--default .select2-results__option[aria-selected=true] {
            background-color: rgba(5, 150, 105, 0.25) !important;
            color: #34d399 !important;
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
<body class="bg-[#f8fafc] dark:bg-[#070b12] min-h-screen flex flex-col font-sans antialiased text-slate-800 dark:text-slate-100 transition-colors duration-150">

    <!-- Top Bar: Logo Warna Abadi & User Icons -->
    <header class="bg-white dark:bg-[#0c1322] border-b border-slate-200 dark:border-slate-800/80 no-print sticky top-0 z-40 transition-colors duration-150">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <!-- Sisi Kiri: Logo Warna Abadi -->
                <div class="flex items-center space-x-3">
                    <a href="{{ route('harian.index') }}" class="flex items-center space-x-2.5 group">
                        <!-- Yellow Rounded Icon with Official Warna Abadi Logo -->
                        <div class="w-10 h-10 rounded-xl bg-[#Fee600] p-1.5 flex items-center justify-center shadow-xs overflow-hidden flex-shrink-0 border border-amber-300">
                            <img src="{{ asset('images/logowawawa.png') }}" alt="Warna Abadi" class="w-full h-full object-contain">
                        </div>
                        <div class="flex flex-col">
                            <span class="text-xl font-black text-slate-900 dark:text-white tracking-tight leading-tight">Warna Abadi</span>
                            <span class="text-[11px] font-semibold text-slate-400 dark:text-slate-400 tracking-wide uppercase">Sistem Makelaran Web</span>
                        </div>
                    </a>
                </div>

                <!-- Sisi Kanan: Theme Toggle, Bell Icon, User Badge with Dropdown -->
                <div class="flex items-center space-x-3">
                    <!-- Dark / Light Mode Toggle Button -->
                    <button type="button" id="themeToggleBtn" onclick="toggleTheme()"
                            class="p-2 text-slate-500 hover:text-slate-700 dark:text-slate-300 dark:hover:text-amber-400 transition rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
                            title="Beralih Tema Terang / Gelap">
                        <!-- Sun Icon (matching Warna Abadi UI) -->
                        <svg id="themeIconSun" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <circle cx="12" cy="12" r="4" stroke-width="2" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32l1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
                        </svg>
                        <!-- Moon Icon (shown in dark mode) -->
                        <svg id="themeIconMoon" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                        </svg>
                    </button>

                    <div class="h-6 w-px bg-slate-200 dark:bg-slate-800"></div>

                    <!-- User Badge with Dropdown Menu -->
                    @auth('makelaran')
                        @php
                            $user = Auth::guard('makelaran')->user();
                            $storeCode = session('kode_toko') ?? $user->kode_toko ?? '-';
                            $storeName = session('store_call') ?? $user->nama_toko ?? $user->username;
                        @endphp
                        <div class="relative pl-1">
                            <!-- Dropdown Trigger Button -->
                            <button type="button" id="userDropdownBtn" onclick="toggleUserDropdown()"
                                    class="flex items-center space-x-2.5 p-1 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800/80 transition cursor-pointer focus:outline-none">
                                <div class="relative">
                                    <div class="w-10 h-10 rounded-full bg-[#0F6E56] dark:bg-emerald-600 text-white flex items-center justify-center shadow-xs">
                                        <svg class="w-5 h-5 text-white" viewBox="0 0 24 24" fill="currentColor">
                                            <path d="M4 4h16v2.5H4V4zm1 4h14l-1.5 11.5a1.5 1.5 0 01-1.5 1.3H7a1.5 1.5 0 01-1.5-1.3L4 8zm3 2v8h2v-8H7zm4 0v8h2v-8h-2zm4 0v8h2v-8h-2z"/>
                                        </svg>
                                    </div>
                                    <span class="absolute bottom-0 right-0 w-3 h-3 bg-[#10b981] border-2 border-white dark:border-[#0c1322] rounded-full"></span>
                                </div>
                                <div class="hidden sm:flex flex-col text-left">
                                    <span class="text-xs font-bold text-slate-800 dark:text-white leading-tight">{{ $user->username }}</span>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 font-medium">{{ $storeCode }}</span>
                                </div>
                                <svg class="w-4 h-4 text-slate-400 dark:text-slate-400 transition-transform duration-200" id="userDropdownChevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <!-- Dropdown Menu Box -->
                            <div id="userDropdownMenu"
                                 class="hidden absolute right-0 mt-2 w-56 bg-white dark:bg-[#0f172a] border border-gray-200 dark:border-slate-800 rounded-2xl shadow-xl py-2 z-50 animate-in fade-in zoom-in duration-100">
                                <div class="px-4 py-2.5 border-b border-gray-100 dark:border-slate-800">
                                    <p class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $storeName }}</p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Kode Toko: <span class="font-bold text-[#0F6E56] dark:text-emerald-400">{{ $storeCode }}</span></p>
                                </div>

                                <div class="py-1">
                                    <a href="{{ route('profil.index') }}"
                                       class="flex items-center gap-2.5 px-4 py-2 text-xs font-semibold text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-800/70 transition">
                                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                        </svg>
                                        Profil Akun Toko
                                    </a>
                                </div>

                                <div class="border-t border-gray-100 dark:border-slate-800 my-1"></div>

                                <div class="px-2">
                                    <form id="logoutForm" action="{{ route('logout') }}" method="POST">
                                        @csrf
                                        <button type="button" onclick="confirmLogout()"
                                                class="w-full flex items-center gap-2 px-3 py-2 text-xs font-bold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 rounded-xl transition text-left cursor-pointer">
                                            <svg class="w-4 h-4 text-red-500 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                            </svg>
                                            Keluar (Logout)
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endauth
                </div>
            </div>
        </div>

        <!-- Sub-header: Navigation Bar Pill-style -->
        <div class="bg-white dark:bg-[#0c1322] border-t border-slate-100 dark:border-slate-800/80 transition-colors duration-150">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between py-1">
                    <nav class="flex items-center space-x-1 sm:space-x-2" aria-label="Tabs">
                        <!-- Tab Harian -->
                        <a href="{{ route('harian.index') }}"
                           class="px-3.5 py-2 text-sm inline-flex items-center gap-2 transition {{ request()->routeIs('harian.*') ? 'border-b-2 border-[#0F6E56] text-[#0F6E56] dark:border-emerald-400 dark:text-emerald-400 font-semibold' : 'text-gray-500 hover:text-gray-700 dark:text-slate-400 dark:hover:text-slate-200 border-b-2 border-transparent font-medium' }}">
                            <svg class="w-4 h-4 {{ request()->routeIs('harian.*') ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-gray-400 dark:text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Dashboards (Harian)
                        </a>

                        <!-- Tab Rekap & Riwayat (Disatukan) -->
                        <a href="{{ route('riwayat.index') }}"
                           class="px-3.5 py-2 text-sm inline-flex items-center gap-2 transition {{ request()->routeIs('riwayat.*') ? 'border-b-2 border-[#0F6E56] text-[#0F6E56] dark:border-emerald-400 dark:text-emerald-400 font-semibold' : 'text-gray-500 hover:text-gray-700 dark:text-slate-400 dark:hover:text-slate-200 border-b-2 border-transparent font-medium' }}">
                            <svg class="w-4 h-4 {{ request()->routeIs('riwayat.*') ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-gray-400 dark:text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            Rekap &amp; Riwayat
                        </a>

                        <!-- Tab Profil -->
                        <a href="{{ route('profil.index') }}"
                           class="px-3.5 py-2 text-sm inline-flex items-center gap-2 transition {{ request()->routeIs('profil.*') ? 'border-b-2 border-[#0F6E56] text-[#0F6E56] dark:border-emerald-400 dark:text-emerald-400 font-semibold' : 'text-gray-500 hover:text-gray-700 dark:text-slate-400 dark:hover:text-slate-200 border-b-2 border-transparent font-medium' }}">
                            <svg class="w-4 h-4 {{ request()->routeIs('profil.*') ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-gray-400 dark:text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            Profil
                        </a>
                    </nav>

                    <!-- Right Side: Buku Panduan (Tanpa tombol keluar terpisah) -->
                    <div class="flex items-center space-x-3 text-xs">
                        <span class="text-slate-500 dark:text-slate-400 flex items-center gap-1.5 hidden sm:inline-flex">
                            <svg class="w-4 h-4 text-slate-400 dark:text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                            </svg>
                            Buku Panduan
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </header>
                        <span class="text-slate-500 dark:text-slate-400 flex items-center gap-1.5 hidden sm:inline-flex">
                            <svg class="w-4 h-4 text-slate-400 dark:text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                            </svg>
                            Buku Panduan
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Konten Utama Halaman -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <!-- Flash Alert Messages (SweetAlert + Toast Handler) -->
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

    <footer class="bg-white dark:bg-[#0c1322] border-t border-slate-200 dark:border-slate-800/80 py-4 text-center text-xs text-slate-500 dark:text-slate-400 no-print transition-colors duration-150">
        &copy; {{ date('Y') }} PT Cat Warna Abadi &bull; Sistem Makelaran Web
    </footer>

    <!-- Theme Toggle & Dropdown Scripts -->
    <script>
        // Update Theme Icon based on current mode
        function updateThemeIcons() {
            const isDark = document.documentElement.classList.contains('dark');
            const sunIcon = document.getElementById('themeIconSun');
            const moonIcon = document.getElementById('themeIconMoon');
            if (isDark) {
                sunIcon?.classList.add('hidden');
                moonIcon?.classList.remove('hidden');
            } else {
                sunIcon?.classList.remove('hidden');
                moonIcon?.classList.add('hidden');
            }
        }

        // Toggle Dark / Light Theme
        function toggleTheme() {
            const isDark = document.documentElement.classList.toggle('dark');
            localStorage.theme = isDark ? 'dark' : 'light';
            updateThemeIcons();
        }

        // Initialize icons on DOM load
        document.addEventListener('DOMContentLoaded', updateThemeIcons);

        // Toggle User Dropdown Menu
        function toggleUserDropdown() {
            const menu = document.getElementById('userDropdownMenu');
            const chevron = document.getElementById('userDropdownChevron');
            menu?.classList.toggle('hidden');
            chevron?.classList.toggle('rotate-180');
        }

        // Close dropdown when clicked outside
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

        // SweetAlert Confirm Logout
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
