@extends('layouts.admin')

@section('page_title', 'Monitoring tutup buku')
@section('page_subtitle', 'Tanggal pantau '.$filters['tanggal_pantau_formatted'])

@push('head')
    @vite(['resources/js/admin-datatables.js'])
@endpush

@section('content')
@php
    $todayStr = now()->format('Y-m-d');
    $selectedAreas = old('areas', $filters['areas'] ?? (! empty($filters['area']) ? explode(',', (string) $filters['area']) : []));
    if (! is_array($selectedAreas)) {
        $selectedAreas = $selectedAreas === '' ? [] : explode(',', (string) $selectedAreas);
    }
    $selectedAreas = array_values(array_unique(array_filter(array_map(fn ($v) => strtoupper(trim((string) $v)), $selectedAreas))));
    $selectedStores = old('stores', $filters['stores'] ?? []);
    if (! is_array($selectedStores)) {
        $selectedStores = [];
    }
    $selectedStatus = old('status_pantau', $filters['status_pantau'] ?? 'all');
@endphp

<div class="space-y-6">
    {{-- Filter Independen Monitoring Tutup Buku (Semua Dropdown Select2) --}}
    <div class="rounded-xl border border-zinc-200/80 bg-white p-4 shadow-2xs dark:border-white/8 dark:bg-[#11151f]">
        @if($errors->any())
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-700 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-300">
                <div class="font-medium mb-1">Filter tidak valid</div>
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="GET" action="{{ route('admin.tutup-buku.index') }}" id="tutupBukuFilterForm" class="space-y-4">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-12">
                <div class="xl:col-span-3">
                    <label for="tbTanggalPantau" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Tanggal pantau
                    </label>
                    <input type="date" id="tbTanggalPantau" name="tanggal_pantau"
                           max="{{ $todayStr }}"
                           value="{{ old('tanggal_pantau', $filters['tanggal_pantau']) }}"
                           class="h-9 w-full rounded-lg border border-zinc-300 bg-white px-2.5 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                </div>

                <div class="xl:col-span-3">
                    <label for="tbArea" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Area
                    </label>
                    <select id="tbArea" name="areas[]" multiple="multiple" data-placeholder="Semua area ({{ $allStores->count() }})">
                        @foreach($areas as $areaItem)
                            <option value="{{ $areaItem['kode_area'] }}" @selected(in_array(strtoupper($areaItem['kode_area']), $selectedAreas, true))>
                                {{ $areaItem['nama_area'] }} ({{ $areaItem['store_count'] }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="xl:col-span-3">
                    <label for="tbStores" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Toko
                    </label>
                    <select id="tbStores" name="stores[]" multiple="multiple" data-placeholder="Semua toko pada area terpilih">
                        @foreach($allStores as $storeItem)
                            @if(empty($selectedAreas) || in_array(strtoupper($storeItem['kode_area']), $selectedAreas, true))
                                <option value="{{ $storeItem['kode_toko'] }}" @selected(in_array($storeItem['kode_toko'], $selectedStores, true))>
                                    {{ $storeItem['kode_toko'] }} · {{ $storeItem['store_call'] }}
                                </option>
                            @endif
                        @endforeach
                    </select>
                </div>

                <div class="xl:col-span-3">
                    <label for="tbStatus" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Status pantau
                    </label>
                    <select id="tbStatus" name="status_pantau" class="tb-select2-single">
                        <option value="all" @selected($selectedStatus === 'all')>Semua status</option>
                        <option value="open" @selected($selectedStatus === 'open')>Belum tutup buku</option>
                        <option value="belum_ada_laporan" @selected($selectedStatus === 'belum_ada_laporan')>Belum ada laporan</option>
                        <option value="closed" @selected($selectedStatus === 'closed')>Sudah tutup buku</option>
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200/70 pt-3 dark:border-white/8">
                <div class="text-xs text-zinc-500 dark:text-zinc-400">
                    Default memantau tanggal hari ini. Toko tanpa record tampil sebagai <span class="font-medium text-zinc-800 dark:text-zinc-200">Belum ada laporan</span>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.tutup-buku.index') }}"
                       class="inline-flex h-9 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:bg-white/5">
                        Reset ke hari ini
                    </a>
                    <button type="submit"
                            class="inline-flex h-9 items-center rounded-lg bg-[#0F6E56] px-4 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer">
                        Terapkan filter
                    </button>
                </div>
            </div>
        </form>
    </div>

    {{-- 4 Kartu Ringkasan Status --}}
    <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total toko terfilter</div>
            <div class="mt-1.5 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                {{ number_format($counts['total'], 0, ',', '.') }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="flex items-center gap-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                Belum tutup buku
            </div>
            <div class="mt-1.5 text-2xl font-medium text-amber-700 tabular-nums dark:text-amber-400">
                {{ number_format($counts['open'], 0, ',', '.') }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="flex items-center gap-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                <span class="h-1.5 w-1.5 rounded-full bg-zinc-400"></span>
                Belum ada laporan
            </div>
            <div class="mt-1.5 text-2xl font-medium text-zinc-700 tabular-nums dark:text-zinc-300">
                {{ number_format($counts['belum_ada_laporan'], 0, ',', '.') }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="flex items-center gap-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                <span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                Sudah tutup buku
            </div>
            <div class="mt-1.5 text-2xl font-medium text-[#0F6E56] tabular-nums dark:text-emerald-400">
                {{ number_format($counts['closed'], 0, ',', '.') }}
            </div>
        </div>
    </div>

    {{-- Tabel DataTables Server-Side Monitoring Tutup Buku --}}
    <div class="rounded-xl border border-zinc-200 bg-white dark:border-[#1e2433] dark:bg-[#11151f]">
        <div class="overflow-x-auto rounded-xl">
            <table id="tutupBukuDataTable" class="w-full text-left text-sm">
                <thead class="bg-zinc-50 text-xs font-medium text-zinc-600 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Area</th>
                        <th class="px-4 py-3">Toko</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Penjualan</th>
                        <th class="px-4 py-3 text-right">Pembelian</th>
                        <th class="px-4 py-3 text-right">Saldo akhir</th>
                        <th class="px-4 py-3">Penutup buku</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8"></tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const allStoresCatalog = @json($allStores->values());
        const dataUrl = @json(route('admin.tutup-buku.data', $filters['query_params']));

        function rebuildTbStores(areaCodes) {
            const $stores = window.jQuery('#tbStores');
            if (!$stores.length) return;
            const currentSelected = $stores.val() || [];
            const normalizedAreas = (Array.isArray(areaCodes) ? areaCodes : (areaCodes ? [areaCodes] : []))
                .map((code) => String(code || '').trim().toUpperCase())
                .filter((code) => code !== '');
            const areaSet = new Set(normalizedAreas);
            $stores.empty();

            allStoresCatalog.forEach(function (store) {
                if (areaSet.size > 0 && !areaSet.has((store.kode_area || '').toUpperCase())) return;
                const isSelected = currentSelected.includes(store.kode_toko);
                $stores.append(new Option(`${store.kode_toko} · ${store.store_call}`, store.kode_toko, isSelected, isSelected));
            });
            $stores.trigger('change');
        }

        function renderStatusCell(data, type, row) {
            if (row.status === 'closed') {
                return `<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#0F6E56] dark:text-emerald-400"><span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>Tutup buku</span>`;
            }
            if (row.status === 'open') {
                return `<span class="inline-flex items-center gap-1.5 text-xs font-medium text-amber-700 dark:text-amber-400"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Belum tutup buku</span>`;
            }
            return `<span class="inline-flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400"><span class="h-1.5 w-1.5 rounded-full bg-zinc-400"></span>Belum ada laporan</span>`;
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (window.jQuery && window.jQuery.fn.select2) {
                window.jQuery('#tutupBukuFilterForm .tb-select2-single').select2({
                    width: '100%',
                    minimumResultsForSearch: 0
                });
                window.jQuery('#tbArea').select2({
                    placeholder: window.jQuery('#tbArea').data('placeholder') || 'Semua area',
                    allowClear: true,
                    closeOnSelect: false,
                    width: '100%'
                });
                window.jQuery('#tbStores').select2({
                    placeholder: 'Semua toko pada area terpilih',
                    allowClear: true,
                    closeOnSelect: false,
                    width: '100%'
                });
                window.jQuery('#tbArea').on('change', function () {
                    rebuildTbStores(window.jQuery(this).val() || []);
                });
            }

            if (typeof window.DataTable === 'function') {
                new window.DataTable('#tutupBukuDataTable', {
                    processing: true,
                    serverSide: true,
                    pageLength: 25,
                    lengthMenu: [10, 25, 50, 100],
                    order: [[2, 'asc']],
                    language: window.ADMIN_DT_LANG,
                    ajax: {
                        url: dataUrl,
                        type: 'GET'
                    },
                    columns: [
                        {
                            data: 'nama_area',
                            className: 'px-4 py-3 text-xs text-zinc-600 dark:text-zinc-400 whitespace-nowrap',
                            render: (d) => window.escapeHtml(d)
                        },
                        {
                            data: 'store_call',
                            className: 'px-4 py-3 whitespace-nowrap',
                            render: (d, t, row) => `
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">${window.escapeHtml(row.store_call)}</div>
                                <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">${window.escapeHtml(row.kode_toko)}</div>
                            `
                        },
                        {
                            data: 'status',
                            className: 'px-4 py-3 whitespace-nowrap',
                            render: renderStatusCell
                        },
                        {
                            data: 'total_penjualan',
                            className: 'px-4 py-3 text-right whitespace-nowrap text-zinc-800 dark:text-zinc-200',
                            render: (d, t, row) => row.laporan_id ? window.formatRp(d, true) : '<span class="text-zinc-400">&mdash;</span>'
                        },
                        {
                            data: 'total_pembelian',
                            className: 'px-4 py-3 text-right whitespace-nowrap text-zinc-600 dark:text-zinc-400',
                            render: (d, t, row) => row.laporan_id ? window.formatRp(d, true) : '<span class="text-zinc-400">&mdash;</span>'
                        },
                        {
                            data: 'saldo_akhir',
                            className: 'px-4 py-3 text-right font-medium whitespace-nowrap',
                            render: (d) => {
                                if (d === null || d === undefined) return '<span class="text-zinc-400">&mdash;</span>';
                                const cls = Number(d) < 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-900 dark:text-zinc-100';
                                return `<span class="${cls}">${window.formatRp(d, true)}</span>`;
                            }
                        },
                        {
                            data: 'closed_by_name',
                            className: 'px-4 py-3 text-xs text-zinc-600 dark:text-zinc-300 whitespace-nowrap',
                            render: (d, t, row) => {
                                if (!d) return '';
                                const time = row.closed_at_wib ? `<div class="font-mono text-[11px] text-zinc-400">${window.escapeHtml(row.closed_at_wib)}</div>` : '';
                                return `<div>${window.escapeHtml(d)}</div>${time}`;
                            }
                        }
                    ]
                });
            }
        });
    })();
</script>
@endpush
