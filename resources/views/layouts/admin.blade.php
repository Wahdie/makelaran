<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard Admin Makelaran' }} - Warna Abadi</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-yellow.png') }}?v=1">

    {{-- Persistensi tema & status sidebar sebelum render agar tidak berkedip --}}
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
        if (localStorage.adminSidebarCollapsed === '1') {
            document.documentElement.classList.add('admin-sidebar-collapsed');
        }
    </script>

    {{-- Local vendor assets (tanpa CDN) --}}
    <link rel="stylesheet" href="{{ asset('vendor/select2/select2.min.css') }}">
    <script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('vendor/select2/select2.min.js') }}"></script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')

    <style>
        /* Desktop sidebar collapse (mode layar penuh) */
        @media (min-width: 1024px) {
            html.admin-sidebar-collapsed #adminSidebar {
                display: none !important;
            }
        }

        /* Select2 (Single & Multi) tenang selaras grid 4px & tema terang/gelap */
        .select2-container {
            width: 100% !important;
        }
        .select2-container--default .select2-selection--single,
        .select2-container--default .select2-selection--multiple {
            min-height: 36px !important;
            border: 1px solid #d4d4d8 !important;
            border-radius: 8px !important;
            background-color: #ffffff !important;
            transition: border-color 150ms cubic-bezier(0.22, 1, 0.36, 1), box-shadow 150ms cubic-bezier(0.22, 1, 0.36, 1);
        }
        .select2-container--default .select2-selection--single {
            height: 36px !important;
            padding: 4px 10px !important;
            display: flex !important;
            align-items: center !important;
        }
        .select2-container--default .select2-selection--multiple {
            padding: 3px 26px 3px 6px !important;
        }
        .dark .select2-container--default .select2-selection--single,
        .dark .select2-container--default .select2-selection--multiple {
            background-color: #11151f !important;
            border-color: rgba(255, 255, 255, 0.12) !important;
        }
        .select2-container--default.select2-container--open .select2-selection--single,
        .select2-container--default.select2-container--focus .select2-selection--multiple,
        .select2-container--default.select2-container--open .select2-selection--multiple {
            border-color: #0F6E56 !important;
            box-shadow: 0 0 0 2px rgba(15, 110, 86, 0.16) !important;
        }
        .dark .select2-container--default.select2-container--open .select2-selection--single,
        .dark .select2-container--default.select2-container--focus .select2-selection--multiple,
        .dark .select2-container--default.select2-container--open .select2-selection--multiple {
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
        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            display: inline-flex !important;
            align-items: center !important;
            gap: 5px !important;
            background-color: #f4f4f5 !important;
            border: 1px solid #d4d4d8 !important;
            color: #18181b !important;
            border-radius: 6px !important;
            font-size: 12px !important;
            font-weight: 500 !important;
            line-height: 1.4 !important;
            padding: 2px 8px 2px 6px !important;
            margin-top: 3px !important;
            margin-right: 5px !important;
            max-width: 100%;
        }
        .dark .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #1e2433 !important;
            border-color: rgba(255, 255, 255, 0.12) !important;
            color: #e4e4e7 !important;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            position: static !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            color: #71717a !important;
            border-right: none !important;
            margin: 0 !important;
            padding: 0 2px !important;
            line-height: 1 !important;
            background: transparent !important;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
            color: #18181b !important;
            background: transparent !important;
        }
        .dark .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            color: #94a3b8 !important;
        }
        .dark .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
            color: #f4f4f5 !important;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice__display {
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        .select2-container--default .select2-search--inline .select2-search__field {
            font-size: 13px !important;
            margin-top: 4px !important;
            color: #18181b !important;
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
        }
        .dark .select2-container--default .select2-search--inline .select2-search__field {
            color: #f4f4f5 !important;
        }
        .select2-dropdown {
            border: 1px solid #e4e4e7 !important;
            border-radius: 10px !important;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08) !important;
            overflow: hidden !important;
            z-index: 9999 !important;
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
            width: 100% !important;
            outline: none !important;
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
        .select2-container--default .select2-results__option--highlighted[aria-selected],
        .select2-container--default .select2-results__option--highlighted.select2-results__option--selectable {
            background-color: #0F6E56 !important;
            color: #ffffff !important;
        }
        .select2-container--default .select2-results__option[aria-selected=true],
        .select2-container--default .select2-results__option--selected {
            background-color: #f4f4f5 !important;
            color: #0F6E56 !important;
            font-weight: 500 !important;
        }
        .dark .select2-container--default .select2-results__option[aria-selected=true],
        .dark .select2-container--default .select2-results__option--selected {
            background-color: rgba(52, 211, 153, 0.14) !important;
            color: #6ee7b7 !important;
        }

        /* DataTables clean styling (light + dark mode) */
        div.dt-container {
            font-size: 13px;
        }
        div.dt-container .dt-layout-row {
            margin: 0 !important;
            padding: 12px 16px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        div.dt-container .dt-layout-row.dt-layout-table {
            padding: 0;
            display: block;
        }
        div.dt-container .dt-search input,
        div.dt-container .dt-length select {
            height: 36px;
            border: 1px solid #d4d4d8 !important;
            border-radius: 8px !important;
            background-color: #ffffff !important;
            color: #18181b !important;
            padding: 4px 10px !important;
            font-size: 13px !important;
            outline: none;
        }
        div.dt-container .dt-search input {
            min-width: 220px;
        }
        div.dt-container .dt-search input:focus,
        div.dt-container .dt-length select:focus {
            border-color: #0F6E56 !important;
            box-shadow: 0 0 0 2px rgba(15, 110, 86, 0.16);
        }
        .dark div.dt-container .dt-search input,
        .dark div.dt-container .dt-length select {
            background-color: #0b0e14 !important;
            border-color: rgba(255, 255, 255, 0.12) !important;
            color: #f4f4f5 !important;
        }
        div.dt-container .dt-length label,
        div.dt-container .dt-info {
            font-size: 12px;
            color: #71717a;
        }
        .dark div.dt-container .dt-length label,
        .dark div.dt-container .dt-info {
            color: #94a3b8;
        }
        div.dt-container .dt-paging .dt-paging-button {
            border-radius: 6px !important;
            border: 1px solid #e4e4e7 !important;
            background: #ffffff !important;
            color: #3f3f46 !important;
            padding: 5px 10px !important;
            font-size: 12px !important;
            font-weight: 500;
            margin-left: 4px;
            transition: background-color 150ms ease, color 150ms ease, border-color 150ms ease;
        }
        div.dt-container .dt-paging .dt-paging-button:hover:not(.disabled):not(.current) {
            background: #f4f4f5 !important;
            color: #18181b !important;
            border-color: #d4d4d8 !important;
        }
        div.dt-container .dt-paging .dt-paging-button.current,
        div.dt-container .dt-paging .dt-paging-button.current:hover {
            background: #0F6E56 !important;
            color: #ffffff !important;
            border-color: #0F6E56 !important;
        }
        div.dt-container .dt-paging .dt-paging-button.disabled {
            opacity: 0.45;
        }
        .dark div.dt-container .dt-paging .dt-paging-button {
            background: #11151f !important;
            border-color: rgba(255, 255, 255, 0.1) !important;
            color: #cbd5e1 !important;
        }
        .dark div.dt-container .dt-paging .dt-paging-button:hover:not(.disabled):not(.current) {
            background: #1e2433 !important;
            color: #ffffff !important;
        }
        .dark div.dt-container .dt-paging .dt-paging-button.current {
            background: #059669 !important;
            border-color: #059669 !important;
            color: #ffffff !important;
        }
        table.dataTable {
            border-collapse: collapse !important;
            margin: 0 !important;
            width: 100% !important;
        }
        table.dataTable thead th,
        table.dataTable thead td {
            border-bottom: 1px solid #e4e4e7 !important;
        }
        .dark table.dataTable thead th,
        .dark table.dataTable thead td {
            border-bottom: 1px solid rgba(255, 255, 255, 0.08) !important;
        }
        table.dataTable.no-footer {
            border-bottom: none !important;
        }
        /* Pastikan perataan kolom DataTables 3 konsisten antara thead, tbody, subtotal, & tfoot */
        table.dataTable th.text-left,
        table.dataTable td.text-left {
            text-align: left !important;
        }
        table.dataTable th.text-center,
        table.dataTable td.text-center {
            text-align: center !important;
        }
        table.dataTable th.text-right,
        table.dataTable td.text-right {
            text-align: right !important;
        }
        table.dataTable thead th.dt-type-numeric div.dt-column-header,
        table.dataTable thead th.dt-type-date div.dt-column-header {
            flex-direction: row !important;
        }
        table.dataTable thead th.text-right div.dt-column-header {
            justify-content: flex-end !important;
        }
        table.dataTable thead th.text-center div.dt-column-header {
            justify-content: center !important;
        }
        table.dataTable thead th.text-left div.dt-column-header {
            justify-content: flex-start !important;
        }
        div.dt-container .dt-processing {
            background: rgba(255, 255, 255, 0.92) !important;
            border: 1px solid #e4e4e7 !important;
            border-radius: 8px !important;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06) !important;
            color: #18181b !important;
            font-size: 12px !important;
        }
        .dark div.dt-container .dt-processing {
            background: rgba(17, 21, 31, 0.95) !important;
            border-color: rgba(255, 255, 255, 0.1) !important;
            color: #f4f4f5 !important;
        }
    </style>
</head>
<body class="bg-[#fafafa] text-zinc-900 dark:bg-[#0b0e14] dark:text-zinc-100 min-h-screen antialiased">
    @php
        $adminUser = auth('admin')->user();
        $navQuery = $filters['query_params'] ?? [];
        $laporanNavQuery = array_filter([
            'bulan' => isset($month['bulan_param']) ? $month['bulan_param'] : request()->query('bulan'),
        ]);
        $tutupBukuNavQuery = array_filter([
            'areas' => ! empty($filters['areas']) ? $filters['areas'] : null,
            'stores' => ! empty($filters['stores']) ? $filters['stores'] : null,
        ]);
        $rekapNavQuery = $navQuery;
        if (($rekapNavQuery['periode'] ?? null) === 'harian') {
            $rekapDate = ! empty($rekapNavQuery['tanggal']) ? \Carbon\Carbon::parse($rekapNavQuery['tanggal']) : now();
            unset($rekapNavQuery['tanggal']);
            $rekapNavQuery['periode'] = 'bulanan';
            $rekapNavQuery['bulan'] = $rekapDate->month;
            $rekapNavQuery['tahun'] = $rekapDate->year;
        }
    @endphp

    {{-- Backdrop mobile sidebar --}}
    <div id="adminSidebarBackdrop"
         onclick="toggleMobileSidebar(false)"
         class="fixed inset-0 z-40 hidden bg-zinc-950/50 lg:hidden"></div>

    <div class="flex min-h-screen">
        {{-- Sidebar Navigasi (256px, menempel setinggi layar, tidak ikut scroll konten utama) --}}
        <aside id="adminSidebar"
               class="fixed inset-y-0 left-0 z-50 flex h-screen w-64 shrink-0 -translate-x-full flex-col border-r border-zinc-200 bg-white transition-transform duration-200 ease-out dark:border-[#1e2433] dark:bg-[#0f131c] lg:sticky lg:top-0 lg:z-30 lg:translate-x-0">
            {{-- Brand Header dengan logowawawa.png --}}
            @php
                $navCaps = $adminNavCaps ?? ['can_admin' => true, 'is_super_admin' => false, 'is_admin_area' => false];
                $canAdminNav = (bool) ($navCaps['can_admin'] ?? false);
                $isSuperAdminNav = (bool) ($navCaps['is_super_admin'] ?? false);
                $isAdminAreaNav = (bool) ($navCaps['is_admin_area'] ?? false);
                $brandHomeUrl = $canAdminNav ? route('admin.dashboard', $navQuery) : route('admin.setoran.index', $laporanNavQuery);
            @endphp
            <div class="flex h-16 items-center justify-between gap-2 border-b border-zinc-200/80 px-4 dark:border-white/8">
                <a href="{{ $brandHomeUrl }}" class="flex items-center gap-3 min-w-0">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-amber-300/80 bg-[#FEE600] p-1">
                        <img src="{{ asset('images/logowawawa.png') }}" alt="Warna Abadi" class="h-full w-full object-contain">
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100 leading-tight">
                            Dashboard Admin Makelaran
                        </div>
                        <div class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                            PT Cat Warna Abadi
                        </div>
                    </div>
                </a>
                <button type="button" onclick="toggleMobileSidebar(false)"
                        class="rounded-md p-1.5 text-zinc-400 transition-colors hover:bg-zinc-100 hover:text-zinc-700 lg:hidden dark:hover:bg-white/5 dark:hover:text-zinc-200"
                        aria-label="Tutup navigasi">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            {{-- Menu Navigasi --}}
            <nav class="flex-1 overflow-y-auto px-3 py-4">
                @php
                    $isDashboard = request()->routeIs('admin.dashboard');
                    $isLaporan = request()->routeIs('admin.laporan.*');
                    $isTutupBuku = request()->routeIs('admin.tutup-buku.*');
                    $isRekap = request()->routeIs('admin.rekap.*');
                    $isSetoranKa = request()->routeIs('admin.setoran.index');
                    $isSetoranMon = request()->routeIs('admin.setoran.monitoring');
                    $isScanner = request()->routeIs('admin.scanner.*');
                    $isBarkosSync = request()->routeIs('admin.barkos-sync.*');
                @endphp

                @if($canAdminNav)
                    <div class="px-2.5 pb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                        Monitoring lintas toko
                    </div>

                    <div class="space-y-1">
                        <a href="{{ route('admin.dashboard', $navQuery) }}"
                           class="flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition-colors {{ $isDashboard ? 'bg-zinc-100 text-[#0F6E56] dark:bg-white/8 dark:text-emerald-400' : 'text-zinc-700 hover:bg-zinc-100/80 dark:text-zinc-300 dark:hover:bg-white/5' }}">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                            </svg>
                            <span>Ringkasan</span>
                        </a>

                        <a href="{{ route('admin.laporan.index', $laporanNavQuery) }}"
                           class="flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition-colors {{ $isLaporan ? 'bg-zinc-100 text-[#0F6E56] dark:bg-white/8 dark:text-emerald-400' : 'text-zinc-700 hover:bg-zinc-100/80 dark:text-zinc-300 dark:hover:bg-white/5' }}">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            <span>Laporan harian</span>
                        </a>

                        <a href="{{ route('admin.rekap.index', $rekapNavQuery) }}"
                           class="flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition-colors {{ $isRekap ? 'bg-zinc-100 text-[#0F6E56] dark:bg-white/8 dark:text-emerald-400' : 'text-zinc-700 hover:bg-zinc-100/80 dark:text-zinc-300 dark:hover:bg-white/5' }}">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
                            </svg>
                            <span>Rekap bulanan</span>
                        </a>

                        <a href="{{ route('admin.tutup-buku.index', $tutupBukuNavQuery) }}"
                           class="flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition-colors {{ $isTutupBuku ? 'bg-zinc-100 text-[#0F6E56] dark:bg-white/8 dark:text-emerald-400' : 'text-zinc-700 hover:bg-zinc-100/80 dark:text-zinc-300 dark:hover:bg-white/5' }}">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span>Monitoring tutup laporan</span>
                        </a>
                    </div>
                @endif

                @if($isSuperAdminNav)
                    <div class="mt-5 px-2.5 pb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                        Super Admin (HO)
                    </div>
                    <div class="space-y-1">
                        <a href="{{ route('admin.scanner.index') }}"
                           class="flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition-colors {{ $isScanner ? 'bg-zinc-100 text-[#0F6E56] dark:bg-white/8 dark:text-emerald-400' : 'text-zinc-700 hover:bg-zinc-100/80 dark:text-zinc-300 dark:hover:bg-white/5' }}">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                            </svg>
                            <span>Scanner</span>
                        </a>

                        <a href="{{ route('admin.setoran.monitoring', $laporanNavQuery) }}"
                           class="flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition-colors {{ $isSetoranMon ? 'bg-zinc-100 text-[#0F6E56] dark:bg-white/8 dark:text-emerald-400' : 'text-zinc-700 hover:bg-zinc-100/80 dark:text-zinc-300 dark:hover:bg-white/5' }}">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span>Monitoring Setoran Laba</span>
                        </a>

                        <a href="{{ route('admin.barkos-sync.index') }}"
                           class="flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition-colors {{ $isBarkosSync ? 'bg-zinc-100 text-[#0F6E56] dark:bg-white/8 dark:text-emerald-400' : 'text-zinc-700 hover:bg-zinc-100/80 dark:text-zinc-300 dark:hover:bg-white/5' }}">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span>Sinkronisasi Barkos</span>
                        </a>
                    </div>
                @endif

                @if($isAdminAreaNav)
                    <div class="{{ $canAdminNav ? 'mt-5' : '' }} px-2.5 pb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                        Approval Admin Area
                    </div>
                    <div class="space-y-1">
                        <a href="{{ route('admin.setoran.index', $laporanNavQuery) }}"
                           class="flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition-colors {{ $isSetoranKa ? 'bg-zinc-100 text-[#0F6E56] dark:bg-white/8 dark:text-emerald-400' : 'text-zinc-700 hover:bg-zinc-100/80 dark:text-zinc-300 dark:hover:bg-white/5' }}">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            </svg>
                            <span>Setoran Laba</span>
                        </a>
                    </div>
                @endif
            </nav>

            {{-- Footer Akun Admin & Keluar --}}
            <div class="border-t border-zinc-200/80 p-3 dark:border-white/8">
                <div class="rounded-lg border border-zinc-200/80 bg-zinc-50/80 p-3 dark:border-white/8 dark:bg-white/4">
                    <div class="flex items-center gap-2.5">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-zinc-900 text-xs font-medium text-white dark:bg-zinc-200 dark:text-zinc-900">
                            {{ strtoupper(substr((string) ($adminUser?->nama ?? 'A'), 0, 1)) }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-xs font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $adminUser?->nama ?? 'Admin' }}
                            </div>
                            <div class="truncate font-mono text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $adminUser?->nip ?? '' }}
                            </div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.logout') }}" class="mt-3">
                        @csrf
                        <button type="submit"
                                class="flex h-8 w-full items-center justify-center gap-1.5 rounded-md border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-700 transition-colors hover:border-red-200 hover:bg-red-50 hover:text-red-700 cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:border-red-900/60 dark:hover:bg-red-950/30 dark:hover:text-red-300">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                            </svg>
                            Keluar
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        {{-- Area Konten Utama --}}
        <div class="flex min-w-0 flex-1 flex-col">
            {{-- Topbar (64px) --}}
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-4 border-b border-zinc-200 bg-white px-4 [transform:translateZ(0)] dark:border-[#1e2433] dark:bg-[#0f131c] sm:px-6">
                <div class="flex items-center gap-3 min-w-0">
                    {{-- Tombol buka sidebar di mobile --}}
                    <button type="button" onclick="toggleMobileSidebar(true)"
                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-zinc-600 transition-colors hover:bg-zinc-100 lg:hidden dark:border-white/10 dark:text-zinc-300 dark:hover:bg-white/5"
                            aria-label="Buka navigasi">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                    </button>

                    {{-- Tombol tutup/buka sidebar di desktop (mode layar penuh) --}}
                    <button type="button" onclick="toggleDesktopSidebar()" id="btnToggleDesktopSidebar"
                            title="Tutup / buka sidebar (mode layar penuh)"
                            class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-600 transition-colors hover:bg-zinc-100 hover:text-zinc-900 cursor-pointer lg:inline-flex dark:border-white/10 dark:bg-transparent dark:text-zinc-400 dark:hover:bg-white/5 dark:hover:text-zinc-100"
                            aria-label="Tutup atau buka sidebar">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5zM9 3v18"/>
                        </svg>
                    </button>

                    <div class="min-w-0">
                        <h1 class="truncate text-base font-semibold text-zinc-900 dark:text-zinc-100 sm:text-lg">
                            @yield('page_title', $title ?? 'Dashboard Admin')
                        </h1>
                        @hasSection('page_subtitle')
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                @yield('page_subtitle')
                            </p>
                        @endif
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    @yield('header_actions')

                    {{-- Tombol Tema Terang / Gelap --}}
                    <button type="button" onclick="toggleAdminDarkMode()"
                            title="Ganti tema terang atau gelap"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-600 transition-colors hover:bg-zinc-100 cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:bg-white/5"
                            aria-label="Ganti tema">
                        <svg class="h-4 w-4 dark:hidden" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>
                        </svg>
                        <svg class="hidden h-4 w-4 dark:block" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                        </svg>
                    </button>
                </div>
            </header>

            {{-- Konten Utama --}}
            <main class="flex-1 p-4 sm:p-6">
                @if(session('error'))
                    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-300">
                        {{ session('error') }}
                    </div>
                @endif
                @if(session('success'))
                    <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50/70 px-4 py-3 text-xs font-medium text-[#0F6E56] dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300">
                        {{ session('success') }}
                    </div>
                @endif

                @yield('content')
            </main>

            <footer class="border-t border-zinc-200/80 bg-white px-4 py-3 text-center text-xs text-zinc-500 dark:border-white/8 dark:bg-[#0f131c] dark:text-zinc-400 sm:px-6">
                PT Cat Warna Abadi &middot; Sistem Makelaran Web
            </footer>
        </div>
    </div>

    <script>
        function toggleMobileSidebar(open) {
            const sidebar = document.getElementById('adminSidebar');
            const backdrop = document.getElementById('adminSidebarBackdrop');
            if (!sidebar || !backdrop) return;

            if (open) {
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
            } else {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
            }
        }

        function toggleDesktopSidebar() {
            const root = document.documentElement;
            const collapsed = root.classList.toggle('admin-sidebar-collapsed');
            localStorage.adminSidebarCollapsed = collapsed ? '1' : '0';

            // Trigger resize agar Chart.js & DataTables langsung menyesuaikan lebar layar penuh
            setTimeout(() => {
                window.dispatchEvent(new Event('resize'));
            }, 60);
        }

        function toggleAdminDarkMode() {
            const html = document.documentElement;
            if (html.classList.contains('dark')) {
                html.classList.remove('dark');
                localStorage.theme = 'light';
            } else {
                html.classList.add('dark');
                localStorage.theme = 'dark';
            }
        }
    </script>

    @stack('scripts')
</body>
</html>
