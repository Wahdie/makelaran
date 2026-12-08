@extends('layouts.admin')

@section('page_title', 'Monitoring Setoran Laba')
@section('page_subtitle', 'Pemantauan setoran laba seluruh area (hanya lihat · Super Admin HO) · ' . $month['label'])

@section('content')
<div class="space-y-5">
    {{-- Ringkasan 4 Kartu Status --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total setoran</div>
            <div class="mt-1.5 text-2xl font-semibold text-zinc-900 tabular-nums dark:text-zinc-100">{{ $counts['total'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-amber-700 dark:text-amber-400">Menunggu Area Manager</div>
            <div class="mt-1.5 text-2xl font-semibold text-amber-600 tabular-nums dark:text-amber-400">{{ $counts['pending'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-emerald-700 dark:text-emerald-400">Disetujui</div>
            <div class="mt-1.5 text-2xl font-semibold text-[#0F6E56] tabular-nums dark:text-emerald-400">{{ $counts['approved'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-rose-700 dark:text-rose-400">Ditolak</div>
            <div class="mt-1.5 text-2xl font-semibold text-rose-600 tabular-nums dark:text-rose-400">{{ $counts['rejected'] }}</div>
        </div>
    </div>

    {{-- Kartu Utama Monitoring (Read-Only) --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-white/8 dark:bg-[#11151f]">
        <div class="flex flex-col justify-between gap-2 bg-[#0F6E56] px-5 py-3.5 text-white sm:flex-row sm:items-center">
            <div class="flex items-center gap-2.5">
                <svg class="h-4 w-4 text-emerald-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <h2 class="text-sm font-semibold tracking-tight">Monitoring Setoran Laba Seluruh Area — {{ $month['label'] }}</h2>
            </div>
            <div class="text-xs text-emerald-100">
                Hanya monitoring (persetujuan dilakukan oleh Area Manager)
            </div>
        </div>

        {{-- Filter: Bulan, Area (Multi-Select Select2), Toko (Multi-Select Select2), Status --}}
        <form id="setoranMonFilterForm" method="GET" action="{{ route('admin.setoran.monitoring') }}"
              class="grid grid-cols-1 items-end gap-3 border-b border-zinc-200/80 bg-zinc-50/70 px-5 py-3.5 md:grid-cols-2 xl:grid-cols-12 dark:border-white/8 dark:bg-white/[0.02]">
            <input type="hidden" name="bulan" id="monBulanHidden" value="{{ $month['bulan_param'] }}">

            <div class="xl:col-span-3">
                <label class="mb-1 block text-[11px] font-medium text-zinc-600 dark:text-zinc-400">Bulan</label>
                <div class="grid grid-cols-2 gap-1.5">
                    <select id="monMonthSelect"
                            class="h-9 w-full rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 focus:border-[#0F6E56] focus:outline-none dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                        @foreach($month['nama_bulan_list'] as $mNum => $mName)
                            <option value="{{ str_pad((string) $mNum, 2, '0', STR_PAD_LEFT) }}" @selected((int) $month['bulan'] === (int) $mNum)>
                                {{ $mName }}
                            </option>
                        @endforeach
                    </select>
                    <select id="monYearSelect"
                            class="h-9 w-full rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 tabular-nums focus:border-[#0F6E56] focus:outline-none dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                        @foreach($month['available_years'] as $yr)
                            <option value="{{ $yr }}" @selected((int) $month['tahun'] === (int) $yr)>{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="xl:col-span-3">
                <label for="monAreaFilter" class="mb-1 block text-[11px] font-medium text-zinc-600 dark:text-zinc-400">Area</label>
                <select id="monAreaFilter" name="areas[]" multiple="multiple"
                        data-placeholder="Semua area ({{ $allStores->count() }})"
                        class="select2-multi w-full">
                    @foreach($areas as $ar)
                        <option value="{{ $ar['kode_area'] }}" @selected(in_array(strtoupper((string) $ar['kode_area']), $selectedAreas, true))>
                            {{ $ar['nama_area'] }} ({{ $ar['store_count'] }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="xl:col-span-3">
                <label for="monStoreFilter" class="mb-1 block text-[11px] font-medium text-zinc-600 dark:text-zinc-400">Toko</label>
                <select id="monStoreFilter" name="stores[]" multiple="multiple"
                        data-placeholder="Semua toko pada area terpilih"
                        class="select2-multi w-full">
                    @foreach($stores as $st)
                        <option value="{{ $st['kode_toko'] }}" @selected(in_array($st['kode_toko'], $selectedStores, true))>
                            {{ $st['kode_toko'] }} · {{ $st['store_call'] }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="xl:col-span-2">
                <label for="monStatusFilter" class="mb-1 block text-[11px] font-medium text-zinc-600 dark:text-zinc-400">Status</label>
                <select id="monStatusFilter" name="status"
                        class="h-9 w-full rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 focus:border-[#0F6E56] focus:outline-none dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                    <option value="">Semua status</option>
                    <option value="pending" @selected($selectedStatus === 'pending')>Menunggu</option>
                    <option value="approved" @selected($selectedStatus === 'approved')>Disetujui</option>
                    <option value="rejected" @selected($selectedStatus === 'rejected')>Ditolak</option>
                </select>
            </div>

            <div class="flex items-center gap-2 xl:col-span-1 xl:justify-end">
                <button type="submit"
                        class="inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-[#0F6E56] px-3.5 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer">
                    Terapkan
                </button>
            </div>
        </form>

        {{-- Tabel Monitoring (Tanpa tombol approve/tolak) --}}
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-xs">
                <thead class="border-b border-zinc-200/80 bg-zinc-50 text-zinc-600 dark:border-white/8 dark:bg-white/4 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Tanggal</th>
                        <th class="px-4 py-3 font-semibold">Area</th>
                        <th class="px-4 py-3 font-semibold">Toko</th>
                        <th class="px-4 py-3 text-right font-semibold">Nominal</th>
                        <th class="px-4 py-3 text-center font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold">Area Manager</th>
                        <th class="px-4 py-3 font-semibold">Waktu</th>
                        <th class="px-4 py-3 font-semibold">Alasan / Catatan</th>
                        <th class="w-24 px-4 py-3 text-center font-semibold">Bukti</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8">
                    @forelse($rows as $row)
                        <tr class="transition-colors hover:bg-zinc-50/90 dark:hover:bg-white/[0.03]">
                            <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $row['tanggal_formatted'] }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-zinc-700 dark:text-zinc-300">
                                {{ $row['nama_area'] }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $row['store_call'] }}</div>
                                <div class="font-mono text-[11px] text-zinc-500 dark:text-zinc-400">{{ $row['kode_toko'] }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold {{ $row['nominal'] < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-zinc-900 dark:text-zinc-100' }}">
                                Rp {{ number_format($row['nominal'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-center">
                                @if($row['status'] === 'approved')
                                    <span class="inline-flex items-center rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        Disetujui
                                    </span>
                                @elseif($row['status'] === 'rejected')
                                    <span class="inline-flex items-center rounded-md bg-rose-600 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        Ditolak
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-md bg-amber-500 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        Menunggu
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-zinc-800 dark:text-zinc-200">
                                {{ $row['decided_name'] ?? '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-[11px] text-zinc-500 dark:text-zinc-400">
                                {{ $row['decided_at_formatted'] ?? '—' }}
                            </td>
                            <td class="max-w-xs px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                @if($row['status'] === 'rejected' && $row['alasan_tolak'])
                                    <span class="text-rose-700 dark:text-rose-300">{{ $row['alasan_tolak'] }}</span>
                                @elseif($row['catatan'])
                                    <span>{{ $row['catatan'] }}</span>
                                @else
                                    <span class="text-zinc-400">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-center">
                                @if($row['bukti_url'])
                                    <button type="button"
                                            onclick="openMonBuktiModal('{{ $row['bukti_url'] }}', '{{ $row['bukti_ext'] }}', '{{ addslashes($row['store_call'] . ' - ' . $row['tanggal_formatted']) }}')"
                                            class="inline-flex h-7 items-center rounded-md border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-700 hover:border-[#0F6E56] hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-200">
                                        Lihat
                                    </button>
                                @else
                                    <span class="text-zinc-300 dark:text-zinc-600">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-10 text-center text-zinc-500 dark:text-zinc-400">
                                Tidak ada data setoran laba untuk filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- MODAL PREVIEW BUKTI (READ-ONLY — memakai ulang modal lampiran zoom/rotate/pan yang responsif) --}}
@include('harian.modals.attachment')
@endsection

@push('scripts')
<script>
    (function () {
        const allStoresCatalog = @json($allStores->values());
        const filterForm = document.getElementById('setoranMonFilterForm');
        const bulanHidden = document.getElementById('monBulanHidden');
        const monthSel = document.getElementById('monMonthSelect');
        const yearSel = document.getElementById('monYearSelect');

        function syncBulan() {
            if (bulanHidden && monthSel && yearSel) {
                bulanHidden.value = yearSel.value + '-' + monthSel.value;
            }
        }
        if (filterForm) filterForm.addEventListener('submit', syncBulan);
        if (monthSel) monthSel.addEventListener('change', function () { syncBulan(); filterForm.submit(); });
        if (yearSel) yearSel.addEventListener('change', function () { syncBulan(); filterForm.submit(); });

        function rebuildMonStoreOptions(areaCodes) {
            const $stores = window.jQuery('#monStoreFilter');
            if (!$stores.length) return;

            const currentSelected = $stores.val() || [];
            const areaSet = new Set(
                (Array.isArray(areaCodes) ? areaCodes : [])
                    .map((c) => String(c || '').trim().toUpperCase())
                    .filter((c) => c !== '')
            );

            $stores.empty();
            allStoresCatalog.forEach(function (store) {
                if (areaSet.size > 0 && !areaSet.has(String(store.kode_area || '').toUpperCase())) {
                    return;
                }
                const isSelected = currentSelected.includes(store.kode_toko);
                const label = `${store.kode_toko} · ${store.store_call}`;
                $stores.append(new Option(label, store.kode_toko, isSelected, isSelected));
            });

            $stores.trigger('change');
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (window.jQuery && window.jQuery.fn.select2) {
                window.jQuery('#monAreaFilter').select2({
                    placeholder: window.jQuery('#monAreaFilter').data('placeholder') || 'Semua area',
                    allowClear: true,
                    closeOnSelect: false,
                    width: '100%',
                    language: {
                        noResults: function () { return 'Area tidak ditemukan'; }
                    }
                });

                window.jQuery('#monStoreFilter').select2({
                    placeholder: window.jQuery('#monStoreFilter').data('placeholder') || 'Semua toko',
                    allowClear: true,
                    closeOnSelect: false,
                    width: '100%',
                    language: {
                        noResults: function () { return 'Toko tidak ditemukan'; }
                    }
                });

                window.jQuery('#monAreaFilter').on('change', function () {
                    rebuildMonStoreOptions(window.jQuery(this).val() || []);
                });
            }
        });

        window.openMonBuktiModal = function (url, ext, title) {
            window.openAttachmentModal(url, ext, title, 'Bukti Setoran');
        };

        window.closeMonBuktiModal = function () {
            window.closeAttachmentModal();
        };
    })();
</script>
@include('harian.modals._attachment-script')
@endpush
