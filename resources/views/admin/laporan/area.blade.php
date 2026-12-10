@extends('layouts.admin')

@section('page_title', 'Laporan Area ' . $area['nama_area'])
@section('page_subtitle', 'Ringkasan laporan bulanan per toko pada area ' . $area['nama_area'] . ' · ' . $month['label'])

@section('content')
<div class="space-y-5">
    {{-- Breadcrumb: Area > Bulan --}}
    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
        <a href="{{ route('admin.laporan.index', ['bulan' => $month['bulan_param']]) }}"
           class="inline-flex items-center gap-1 font-medium text-zinc-600 transition-colors hover:text-[#0F6E56] dark:text-zinc-300 dark:hover:text-emerald-400">
            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
            </svg>
            Area
        </a>
        <span class="text-zinc-300 dark:text-zinc-700">/</span>
        <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $area['nama_area'] }}</span>
        <span class="text-zinc-300 dark:text-zinc-700">/</span>
        <span>{{ $month['label'] }}</span>
    </nav>

    {{-- Kartu Utama --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-white/8 dark:bg-[#11151f]">
        {{-- Top Colored Title Bar --}}
        <div class="flex flex-col justify-between gap-2 bg-[#0F6E56] px-5 py-3.5 text-white sm:flex-row sm:items-center">
            <div class="flex items-center gap-2.5">
                <svg class="h-4 w-4 text-emerald-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
                <h2 class="text-sm font-semibold tracking-tight">Area {{ $area['nama_area'] }} — {{ $month['label'] }}</h2>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs text-emerald-100 tabular-nums">
                <span>{{ $totalStores }} toko</span>
                <span class="opacity-50">·</span>
                <span>{{ $totals['completed_reports'] }} dari {{ $totals['active_reports'] }} laporan selesai</span>
            </div>
        </div>

        {{-- Toolbar Pemilih Bulan, Per-Halaman & Pencarian --}}
        <div class="flex flex-col justify-between gap-3 border-b border-zinc-200/80 bg-zinc-50/70 px-5 py-3.5 lg:flex-row lg:items-center dark:border-white/8 dark:bg-white/[0.02]">
            @include('admin.laporan._month-picker', [
                'action' => route('admin.laporan.area', $area['id']),
                'month' => $month,
                'formId' => 'storeMonthPicker',
            ])

            <form id="storeFilterForm" method="GET" action="{{ route('admin.laporan.area', $area['id']) }}" class="flex flex-wrap items-center gap-2.5">
                <input type="hidden" name="bulan" value="{{ $month['bulan_param'] }}">

                <div class="flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-400">
                    <label for="storeStatusSelect" class="font-medium">Status</label>
                    <select id="storeStatusSelect"
                            name="status"
                            onchange="this.form.submit()"
                            class="h-9 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                        <option value="" @selected(($statusFilter ?? '') === '')>Semua status</option>
                        <option value="completed" @selected(($statusFilter ?? '') === 'completed')>Laporan Selesai</option>
                        <option value="pending" @selected(($statusFilter ?? '') === 'pending')>Pending</option>
                    </select>
                </div>

                <div class="flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-400">
                    <label for="storePerPageSelect" class="font-medium">Tampilkan</label>
                    <select id="storePerPageSelect"
                            name="per_page"
                            onchange="this.form.submit()"
                            class="h-9 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 tabular-nums focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                        @foreach($allowedPerPage as $opt)
                            <option value="{{ $opt }}" @selected($perPage === $opt)>{{ $opt }}</option>
                        @endforeach
                    </select>
                    <span>toko</span>
                </div>

                <div class="relative w-full sm:w-56">
                    <svg class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-zinc-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="search"
                           id="searchStoreTable"
                           name="q"
                           value="{{ $search }}"
                           placeholder="Cari toko atau kode..."
                           autocomplete="off"
                           class="h-9 w-full rounded-lg border border-zinc-200 bg-white pr-3 pl-8 text-xs text-zinc-800 placeholder-zinc-400 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                </div>

                <button type="submit"
                        class="inline-flex h-9 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-200 dark:hover:border-emerald-400 dark:hover:text-emerald-400">
                    Cari
                </button>

                @if($search !== '')
                    <a href="{{ route('admin.laporan.area', array_filter(['areaId' => $area['id'], 'bulan' => $month['bulan_param'], 'per_page' => $perPage !== 10 ? $perPage : null])) }}"
                       class="inline-flex h-9 items-center rounded-lg px-2 text-xs font-medium text-zinc-500 transition-colors hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        {{-- Tabel Toko dalam Area --}}
        <div class="sticky-table-wrap">
            <table id="storeHierarchyTable" class="w-full border-collapse text-left text-xs">
                <thead class="border-b border-zinc-200/80 bg-zinc-50 text-zinc-600 dark:border-white/8 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="w-12 px-4 py-3 text-center font-semibold">No</th>
                        <th class="px-4 py-3 font-semibold">Toko</th>
                        <th class="px-4 py-3 text-right font-semibold">Penjualan</th>
                        <th class="px-4 py-3 text-right font-semibold">Pembelian</th>
                        <th class="px-4 py-3 text-right font-semibold">Laba / Rugi</th>
                        <th class="px-4 py-3 font-semibold">Progres</th>
                        <th class="px-4 py-3 text-center font-semibold">Status</th>
                        <th class="w-32 px-4 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8">
                    @forelse($rows as $idx => $row)
                        <tr class="transition-colors hover:bg-zinc-50/90 dark:hover:bg-white/[0.03]"
                            data-store-row="1">
                            <td class="px-4 py-3 text-center font-mono text-zinc-500 dark:text-zinc-400">
                                {{ ($rows->firstItem() ?? 1) + $idx }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $row['store_call'] }}</div>
                                <div class="font-mono text-[11px] text-zinc-500 dark:text-zinc-400">{{ $row['kode_toko'] }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-zinc-900 dark:text-zinc-100">
                                Rp {{ number_format($row['total_penjualan'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-zinc-700 dark:text-zinc-300">
                                Rp {{ number_format($row['total_pembelian'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold {{ $row['laba_rugi'] < 0 ? 'text-red-600 dark:text-red-400' : ($row['laba_rugi'] > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-zinc-500 dark:text-zinc-400') }}">
                                Rp {{ number_format($row['laba_rugi'], 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-zinc-700 dark:text-zinc-300">
                                {{ $row['progress_label'] }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if($row['status_key'] === 'completed')
                                    <span class="inline-flex items-center rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        {{ $row['status_label'] }}
                                    </span>
                                @elseif($row['status_key'] === 'pending')
                                    <span class="inline-flex items-center rounded-md bg-slate-500 px-2.5 py-1 text-[11px] font-semibold text-white dark:bg-slate-600">
                                        {{ $row['status_label'] }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-md bg-zinc-100 px-2.5 py-1 text-[11px] font-medium text-zinc-500 dark:bg-white/8 dark:text-zinc-400">
                                        {{ $row['status_label'] }}
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-2.5 text-center">
                                <a href="{{ $row['detail_url'] }}"
                                   class="inline-flex h-7 items-center gap-1.5 whitespace-nowrap rounded-md border border-[#0F6E56]/25 bg-[#0F6E56]/8 px-2.5 text-[11px] font-medium text-[#0F6E56] transition-colors hover:border-[#0F6E56] hover:bg-[#0F6E56] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0F6E56]/40 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:border-emerald-500 dark:hover:bg-emerald-600 dark:hover:text-white">
                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    <span>Lihat Hari</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-10 text-center text-zinc-500 dark:text-zinc-400">
                                @if($search !== '')
                                    Tidak ada toko yang cocok dengan pencarian "{{ $search }}".
                                @else
                                    Tidak ada toko aktif pada area ini.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($totalStores > 0)
                    <tfoot class="border-t border-zinc-200 bg-zinc-50 font-semibold tabular-nums dark:border-white/10 dark:bg-white/4">
                        <tr>
                            <td colspan="2" class="px-4 py-3 text-zinc-700 dark:text-zinc-200">Total Area {{ $area['nama_area'] }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-zinc-900 dark:text-zinc-100">
                                Rp {{ number_format($totals['penjualan'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-zinc-900 dark:text-zinc-100">
                                Rp {{ number_format($totals['pembelian'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right {{ $totals['laba_rugi'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
                                Rp {{ number_format($totals['laba_rugi'], 0, ',', '.') }}
                            </td>
                            <td colspan="3" class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                {{ $totals['completed_reports'] }} dari {{ $totals['active_reports'] }} laporan selesai
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        {{-- Footer Pagination --}}
        @if($rows->total() > 0)
            <div class="flex flex-col items-center justify-between gap-3 border-t border-zinc-200/80 bg-zinc-50/50 px-5 py-3 text-xs text-zinc-600 sm:flex-row dark:border-white/8 dark:bg-white/[0.02] dark:text-zinc-400">
                <div class="tabular-nums">
                    Menampilkan <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $rows->firstItem() }}</span>
                    sampai <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $rows->lastItem() }}</span>
                    dari <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $rows->total() }}</span> toko
                </div>

                @if($rows->hasPages())
                    <nav aria-label="Navigasi halaman toko" class="inline-flex items-center gap-1 tabular-nums">
                        @if($rows->onFirstPage())
                            <span class="inline-flex h-8 items-center rounded-lg border border-zinc-200/80 bg-zinc-100/70 px-3 text-xs text-zinc-400 dark:border-white/8 dark:bg-white/[0.03] dark:text-zinc-600">
                                Sebelumnya
                            </span>
                        @else
                            <a href="{{ $rows->previousPageUrl() }}"
                               class="inline-flex h-8 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-200 dark:hover:border-emerald-400 dark:hover:text-emerald-400">
                                Sebelumnya
                            </a>
                        @endif

                        @for($p = 1; $p <= $rows->lastPage(); $p++)
                            @if($p === $rows->currentPage())
                                <span aria-current="page"
                                      class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg bg-[#0F6E56] px-2.5 text-xs font-semibold text-white">
                                    {{ $p }}
                                </span>
                            @else
                                <a href="{{ $rows->url($p) }}"
                                   class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-200 dark:hover:border-emerald-400 dark:hover:text-emerald-400">
                                    {{ $p }}
                                </a>
                            @endif
                        @endfor

                        @if($rows->hasMorePages())
                            <a href="{{ $rows->nextPageUrl() }}"
                               class="inline-flex h-8 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-200 dark:hover:border-emerald-400 dark:hover:text-emerald-400">
                                Berikutnya
                            </a>
                        @else
                            <span class="inline-flex h-8 items-center rounded-lg border border-zinc-200/80 bg-zinc-100/70 px-3 text-xs text-zinc-400 dark:border-white/8 dark:bg-white/[0.03] dark:text-zinc-600">
                                Berikutnya
                            </span>
                        @endif
                    </nav>
                @endif
            </div>
        @endif
    </div>
</div>
@endsection
