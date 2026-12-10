@extends('layouts.admin')

@section('page_title', 'Monitoring tutup laporan')
@section('page_subtitle', 'Periode pantau '.$filters['periode_label'])

@push('head')
    @vite(['resources/js/admin-datatables.js'])
@endpush

@section('content')
@php
    $todayStr = now()->format('Y-m-d');
    $modePantau = old('mode_pantau', $filters['mode_pantau'] ?? 'bulanan');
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
    {{-- Filter Independen Monitoring Tutup Buku (Mode Bulanan & Harian) --}}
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
            <input type="hidden" name="bulan_pantau" id="tbBulanPantauHidden" value="{{ $filters['bulan_pantau'] }}">

            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-12">
                <div class="xl:col-span-2">
                    <label for="tbModePantau" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Mode pantau
                    </label>
                    <select id="tbModePantau" name="mode_pantau"
                            class="h-9 w-full rounded-lg border border-zinc-300 bg-white px-2.5 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                        <option value="bulanan" @selected($modePantau === 'bulanan')>Per bulan</option>
                        <option value="harian" @selected($modePantau === 'harian')>Per tanggal</option>
                    </select>
                </div>

                {{-- Pemilih Bulan (Mode Bulanan) --}}
                <div id="tbBulanWrap" class="xl:col-span-3 {{ $modePantau === 'bulanan' ? '' : 'hidden' }}">
                    <label class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Bulan pantau
                    </label>
                    <div class="flex items-center gap-1.5">
                        <select id="tbBulanSelect"
                                class="h-9 flex-1 rounded-lg border border-zinc-300 bg-white px-2.5 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                            @foreach($filters['nama_bulan_list'] as $mNum => $mName)
                                <option value="{{ str_pad((string) $mNum, 2, '0', STR_PAD_LEFT) }}" @selected((int) $filters['bulan_num'] === (int) $mNum)>
                                    {{ $mName }}
                                </option>
                            @endforeach
                        </select>
                        <select id="tbTahunSelect"
                                class="h-9 w-24 rounded-lg border border-zinc-300 bg-white px-2.5 text-sm font-medium text-zinc-900 tabular-nums focus:border-[#0F6E56] focus:outline-none dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                            @foreach($filters['available_years'] as $yr)
                                <option value="{{ $yr }}" @selected((int) $filters['tahun_num'] === (int) $yr)>{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Pemilih Tanggal (Mode Harian) --}}
                <div id="tbTanggalWrap" class="xl:col-span-3 {{ $modePantau === 'harian' ? '' : 'hidden' }}">
                    <label for="tbTanggalPantau" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Tanggal pantau
                    </label>
                    <input type="date" id="tbTanggalPantau" name="tanggal_pantau"
                           max="{{ $todayStr }}"
                           value="{{ old('tanggal_pantau', $filters['tanggal_pantau']) }}"
                           class="h-9 w-full rounded-lg border border-zinc-300 bg-white px-2.5 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                </div>

                <div class="xl:col-span-2">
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

                <div class="xl:col-span-2">
                    <label for="tbStatus" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Status pantau
                    </label>
                    <select id="tbStatus" name="status_pantau" class="tb-select2-single">
                        <option value="all" @selected($selectedStatus === 'all')>Semua status</option>
                        <option value="open" @selected($selectedStatus === 'open')>Belum tutup laporan</option>
                        <option value="belum_ada_laporan" @selected($selectedStatus === 'belum_ada_laporan')>Belum ada laporan</option>
                        <option value="closed" @selected($selectedStatus === 'closed')>Sudah tutup laporan</option>
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200/70 pt-3 dark:border-white/8">
                <div class="text-xs text-zinc-500 dark:text-zinc-400">
                    @if($modePantau === 'bulanan')
                        Mode bulanan menampilkan <span class="font-medium text-zinc-800 dark:text-zinc-200">tanggal paling awal yang belum ditutup laporan</span> sejak toko mulai menggunakan sistem pada {{ $filters['bulan_pantau_label'] }}.
                    @else
                        Memantau tanggal {{ $filters['tanggal_pantau_formatted'] }}. Tanggal sebelum toko mulai memakai sistem ditandai <span class="font-medium text-zinc-800 dark:text-zinc-200">Sistem belum digunakan</span>.
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.tutup-buku.index') }}"
                       class="inline-flex h-9 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:bg-white/5">
                        Reset ke bulan ini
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
                Belum tutup laporan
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
                Sudah tutup laporan
            </div>
            <div class="mt-1.5 text-2xl font-medium text-[#0F6E56] tabular-nums dark:text-emerald-400">
                {{ number_format($counts['closed'], 0, ',', '.') }}
            </div>
        </div>
    </div>

    {{-- Tabel DataTables Server-Side Monitoring Tutup Buku --}}
    <div class="rounded-xl border border-zinc-200 bg-white dark:border-[#1e2433] dark:bg-[#11151f]">
        <div class="dt-sticky-table rounded-xl">
            <table id="tutupBukuDataTable" class="w-full text-left text-sm">
                <thead class="bg-zinc-50 text-xs font-medium text-zinc-600 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Area</th>
                        <th class="px-4 py-3">Toko</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Tgl Awal Belum Tutup</th>
                        <th class="px-4 py-3 text-right">Penjualan</th>
                        <th class="px-4 py-3 text-right">Pembelian</th>
                        <th class="px-4 py-3 text-right">Saldo akhir</th>
                        <th class="px-4 py-3">Penutup buku terakhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8"></tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal Daftar Tanggal Belum Tutup Laporan (Opsi A — tanpa meninggalkan halaman Monitoring) --}}
<div id="modalUnclosedDates" class="fixed inset-0 z-50 hidden items-center justify-center bg-zinc-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="modalUnclosedTitle">
    <div class="flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-2xl dark:border-white/10 dark:bg-[#11151f]">
        <div class="flex items-start justify-between gap-3 border-b border-zinc-200/80 px-5 py-4 dark:border-white/8">
            <div class="min-w-0">
                <h3 id="modalUnclosedTitle" class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                    Daftar Tanggal Belum Tutup Laporan
                </h3>
                <p id="modalUnclosedSubtitle" class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400"></p>
            </div>
            <button type="button" id="btnCloseUnclosedModalX"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-zinc-500 transition-colors hover:bg-zinc-100 hover:text-zinc-900 cursor-pointer dark:hover:bg-white/10 dark:hover:text-zinc-100"
                    aria-label="Tutup modal">
                ✕
            </button>
        </div>

        <div class="flex-1 overflow-y-auto">
            <table class="w-full border-collapse text-left text-xs">
                <thead class="sticky top-0 border-b border-zinc-200/80 bg-zinc-50 text-zinc-600 dark:border-white/8 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="px-5 py-2.5 font-semibold">Tanggal</th>
                        <th class="px-4 py-2.5 font-semibold">Status</th>
                        <th class="px-4 py-2.5 text-right font-semibold">Pembelian</th>
                        <th class="px-4 py-2.5 text-right font-semibold">Penjualan</th>
                        <th class="px-5 py-2.5 text-center font-semibold">Detail</th>
                    </tr>
                </thead>
                <tbody id="modalUnclosedBody" class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8"></tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200/80 bg-zinc-50/70 px-5 py-3 dark:border-white/8 dark:bg-white/[0.02]">
            <a id="modalUnclosedTokoLink" href="#" target="_blank" rel="noopener"
               class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] dark:border-white/10 dark:bg-transparent dark:text-zinc-200 dark:hover:border-emerald-400 dark:hover:text-emerald-400">
                <span>Buka Laporan Bulanan Toko</span>
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                </svg>
            </a>
            <button type="button" id="btnCloseUnclosedModal"
                    class="inline-flex h-8 items-center rounded-lg bg-zinc-900 px-3.5 text-xs font-medium text-white transition-colors hover:bg-zinc-700 cursor-pointer dark:bg-zinc-200 dark:text-zinc-900 dark:hover:bg-white">
                Tutup
            </button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const allStoresCatalog = @json($allStores->values());
        const dataUrl = @json(route('admin.tutup-buku.data', $filters['query_params']));

        const modeSel = document.getElementById('tbModePantau');
        const bulanWrap = document.getElementById('tbBulanWrap');
        const tanggalWrap = document.getElementById('tbTanggalWrap');
        const bulanSel = document.getElementById('tbBulanSelect');
        const tahunSel = document.getElementById('tbTahunSelect');
        const bulanHidden = document.getElementById('tbBulanPantauHidden');
        const filterForm = document.getElementById('tutupBukuFilterForm');

        function syncBulanHidden() {
            if (bulanHidden && bulanSel && tahunSel) {
                bulanHidden.value = tahunSel.value + '-' + bulanSel.value;
            }
        }

        function syncModeUi() {
            if (!modeSel || !bulanWrap || !tanggalWrap) return;
            const isMonthly = modeSel.value === 'bulanan';
            bulanWrap.classList.toggle('hidden', !isMonthly);
            tanggalWrap.classList.toggle('hidden', isMonthly);
        }

        if (modeSel) modeSel.addEventListener('change', syncModeUi);
        if (bulanSel) bulanSel.addEventListener('change', syncBulanHidden);
        if (tahunSel) tahunSel.addEventListener('change', syncBulanHidden);
        if (filterForm) filterForm.addEventListener('submit', syncBulanHidden);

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
                return `<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#0F6E56] dark:text-emerald-400"><span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>Tutup laporan</span>`;
            }
            if (row.status === 'open') {
                return `<span class="inline-flex items-center gap-1.5 text-xs font-medium text-amber-700 dark:text-amber-400"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Belum tutup laporan</span>`;
            }
            if (row.is_before_system_start) {
                return `<span class="inline-flex items-center gap-1.5 text-xs text-zinc-400 dark:text-zinc-500"><span class="h-1.5 w-1.5 rounded-full bg-zinc-300 dark:bg-zinc-600"></span>Sistem belum digunakan</span>`;
            }
            return `<span class="inline-flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400"><span class="h-1.5 w-1.5 rounded-full bg-zinc-400"></span>Belum ada laporan</span>`;
        }

        const periodeLabel = @json($filters['periode_label']);

        function renderUnclosedDateCell(data, type, row) {
            if (row.is_before_system_start) {
                return `<span class="text-xs italic text-zinc-400 dark:text-zinc-500">Sistem belum digunakan</span>`;
            }
            if (!row.tanggal_belum_tutup) {
                return `<span class="text-xs text-zinc-400">&mdash;</span>`;
            }
            const daysBadge = row.unclosed_days_count > 1
                ? `<span class="ml-1 text-[11px] text-zinc-500 dark:text-zinc-400">(${row.unclosed_days_count} hari)</span>`
                : '';
            return `<button type="button" data-open-unclosed-modal="1"
                            class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-left transition-colors hover:bg-amber-50 hover:underline cursor-pointer dark:hover:bg-amber-950/40"
                            title="Klik untuk melihat daftar tanggal belum tutup laporan">
                        <span class="font-mono text-xs font-semibold text-amber-700 dark:text-amber-400">${window.escapeHtml(row.tanggal_belum_tutup_formatted)}</span>${daysBadge}
                    </button>`;
        }

        function openUnclosedDatesModal(row) {
            const modal = document.getElementById('modalUnclosedDates');
            const titleEl = document.getElementById('modalUnclosedTitle');
            const subEl = document.getElementById('modalUnclosedSubtitle');
            const bodyEl = document.getElementById('modalUnclosedBody');
            const tokoLinkEl = document.getElementById('modalUnclosedTokoLink');
            if (!modal || !bodyEl) return;

            const dates = Array.isArray(row.unclosed_dates) ? row.unclosed_dates : [];
            titleEl.textContent = `${row.store_call} (${row.kode_toko}) — Belum Tutup Laporan`;
            subEl.textContent = `${row.nama_area} · ${periodeLabel} · ${dates.length} hari belum tutup laporan`;

            if (tokoLinkEl) {
                if (row.toko_url) {
                    tokoLinkEl.href = row.toko_url;
                    tokoLinkEl.classList.remove('hidden');
                } else {
                    tokoLinkEl.classList.add('hidden');
                }
            }

            if (dates.length === 0) {
                bodyEl.innerHTML = `<tr><td colspan="5" class="px-5 py-8 text-center text-zinc-500 dark:text-zinc-400">Seluruh hari pada periode ini sudah tutup laporan.</td></tr>`;
            } else {
                bodyEl.innerHTML = dates.map((item) => {
                    const isOpen = item.status === 'open';
                    const badge = isOpen
                        ? `<span class="inline-flex items-center gap-1.5 text-xs font-medium text-amber-700 dark:text-amber-400"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Belum tutup laporan</span>`
                        : `<span class="inline-flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400"><span class="h-1.5 w-1.5 rounded-full bg-zinc-400"></span>Belum ada laporan</span>`;
                    const beliHtml = isOpen
                        ? (Number(item.total_pembelian) > 0 ? window.formatRp(item.total_pembelian, true) : '<span class="text-zinc-400">Rp 0</span>')
                        : '<span class="text-zinc-400">&mdash;</span>';
                    const jualHtml = isOpen
                        ? (Number(item.total_penjualan) > 0 ? window.formatRp(item.total_penjualan, true) : '<span class="text-zinc-400">Rp 0</span>')
                        : '<span class="text-zinc-400">&mdash;</span>';
                    const detailHtml = item.detail_url
                        ? `<a href="${window.escapeHtml(item.detail_url)}" target="_blank" rel="noopener" class="inline-flex h-7 items-center rounded-md border border-zinc-200 px-2.5 text-[11px] font-medium text-zinc-700 hover:border-[#0F6E56] hover:text-[#0F6E56] dark:border-white/10 dark:text-zinc-200 dark:hover:border-emerald-400 dark:hover:text-emerald-400">Detail</a>`
                        : `<span class="text-zinc-400">&mdash;</span>`;

                    return `<tr class="hover:bg-zinc-50/80 dark:hover:bg-white/[0.02]">
                        <td class="whitespace-nowrap px-5 py-2.5 font-mono font-semibold text-zinc-900 dark:text-zinc-100">${window.escapeHtml(item.tanggal_formatted)}</td>
                        <td class="whitespace-nowrap px-4 py-2.5">${badge}</td>
                        <td class="whitespace-nowrap px-4 py-2.5 text-right text-zinc-700 dark:text-zinc-300">${beliHtml}</td>
                        <td class="whitespace-nowrap px-4 py-2.5 text-right text-zinc-700 dark:text-zinc-300">${jualHtml}</td>
                        <td class="whitespace-nowrap px-5 py-2.5 text-center">${detailHtml}</td>
                    </tr>`;
                }).join('');
            }

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeUnclosedDatesModal() {
            const modal = document.getElementById('modalUnclosedDates');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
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
                const tbTable = new window.DataTable('#tutupBukuDataTable', {
                    processing: true,
                    serverSide: true,
                    pageLength: 25,
                    lengthMenu: [10, 25, 50, 100],
                    order: [[2, 'asc'], [3, 'asc']],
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
                            data: 'tanggal_belum_tutup',
                            className: 'px-4 py-3 whitespace-nowrap',
                            render: renderUnclosedDateCell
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

                const tableEl = document.getElementById('tutupBukuDataTable');
                if (tableEl) {
                    tableEl.addEventListener('click', function (e) {
                        const btn = e.target.closest('[data-open-unclosed-modal]');
                        if (!btn) return;
                        const tr = btn.closest('tr');
                        if (!tr) return;
                        const rowData = tbTable.row(tr).data();
                        if (rowData) {
                            openUnclosedDatesModal(rowData);
                        }
                    });
                }
            }

            document.getElementById('btnCloseUnclosedModal')?.addEventListener('click', closeUnclosedDatesModal);
            document.getElementById('btnCloseUnclosedModalX')?.addEventListener('click', closeUnclosedDatesModal);
            document.getElementById('modalUnclosedDates')?.addEventListener('click', function (e) {
                if (e.target === this) closeUnclosedDatesModal();
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') closeUnclosedDatesModal();
            });
        });
    })();
</script>
@endpush
