@extends('layouts.admin')

@section('page_title', 'Laporan Bulanan per Area')
@section('page_subtitle', 'Pantau progres penyelesaian laporan harian toko per area · ' . $month['label'])

@section('content')
<div class="space-y-5">
    {{-- Kartu Utama ala Bar Judul Berwarna --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-white/8 dark:bg-[#11151f]">
        {{-- Top Colored Title Bar --}}
        <div class="flex flex-col justify-between gap-2 bg-[#0F6E56] px-5 py-3.5 text-white sm:flex-row sm:items-center">
            <div class="flex items-center gap-2.5">
                <svg class="h-4 w-4 text-emerald-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <h2 class="text-sm font-semibold tracking-tight">Daftar Area — {{ $month['label'] }}</h2>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs text-emerald-100 tabular-nums">
                <span>{{ $summary['total_areas'] }} area</span>
                <span class="opacity-50">·</span>
                <span>{{ $summary['total_stores'] }} toko aktif</span>
                <span class="opacity-50">·</span>
                <span>{{ $summary['completed_areas'] }} selesai</span>
                @if($summary['pending_areas'] > 0)
                    <span class="opacity-50">·</span>
                    <span>{{ $summary['pending_areas'] }} pending</span>
                @endif
            </div>
        </div>

        {{-- Toolbar Pemilih Bulan, Per-Halaman & Pencarian --}}
        <div class="flex flex-col justify-between gap-3 border-b border-zinc-200/80 bg-zinc-50/70 px-5 py-3.5 lg:flex-row lg:items-center dark:border-white/8 dark:bg-white/[0.02]">
            @include('admin.laporan._month-picker', [
                'action' => route('admin.laporan.index'),
                'month' => $month,
                'formId' => 'areaMonthPicker',
            ])

            <form id="areaFilterForm" method="GET" action="{{ route('admin.laporan.index') }}" class="flex flex-wrap items-center gap-2.5">
                <input type="hidden" name="bulan" value="{{ $month['bulan_param'] }}">

                <div class="flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-400">
                    <label for="areaStatusSelect" class="font-medium">Status</label>
                    <select id="areaStatusSelect"
                            name="status"
                            onchange="this.form.submit()"
                            class="h-9 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                        <option value="" @selected(($statusFilter ?? '') === '')>Semua status</option>
                        <option value="completed" @selected(($statusFilter ?? '') === 'completed')>Laporan Selesai</option>
                        <option value="pending" @selected(($statusFilter ?? '') === 'pending')>Pending</option>
                    </select>
                </div>

                <div class="flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-400">
                    <label for="areaPerPageSelect" class="font-medium">Tampilkan</label>
                    <select id="areaPerPageSelect"
                            name="per_page"
                            onchange="this.form.submit()"
                            class="h-9 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 tabular-nums focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                        @foreach($allowedPerPage as $opt)
                            <option value="{{ $opt }}" @selected($perPage === $opt)>{{ $opt }}</option>
                        @endforeach
                    </select>
                    <span>area</span>
                </div>

                <div class="relative w-full sm:w-56">
                    <svg class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-zinc-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="search"
                           id="searchAreaTable"
                           name="q"
                           value="{{ $search }}"
                           placeholder="Cari area atau status..."
                           autocomplete="off"
                           class="h-9 w-full rounded-lg border border-zinc-200 bg-white pr-3 pl-8 text-xs text-zinc-800 placeholder-zinc-400 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                </div>

                <button type="submit"
                        class="inline-flex h-9 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-200 dark:hover:border-emerald-400 dark:hover:text-emerald-400">
                    Cari
                </button>

                @if($search !== '')
                    <a href="{{ route('admin.laporan.index', array_filter(['bulan' => $month['bulan_param'], 'per_page' => $perPage !== 10 ? $perPage : null])) }}"
                       class="inline-flex h-9 items-center rounded-lg px-2 text-xs font-medium text-zinc-500 transition-colors hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        {{-- Tabel Area (Tanpa Angka Keuangan) --}}
        <div class="sticky-table-wrap">
            <table id="areaHierarchyTable" class="w-full border-collapse text-left text-xs">
                <thead class="border-b border-zinc-200/80 bg-zinc-50 text-zinc-600 dark:border-white/8 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="w-12 px-4 py-3 text-center font-semibold">No</th>
                        <th class="px-4 py-3 font-semibold">Area</th>
                        <th class="px-4 py-3 text-right font-semibold">Jumlah Toko</th>
                        <th class="px-4 py-3 font-semibold">Progres</th>
                        <th class="px-4 py-3 text-center font-semibold">Status</th>
                        <th class="w-28 px-4 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8">
                    @forelse($rows as $idx => $row)
                        <tr class="transition-colors hover:bg-zinc-50/90 dark:hover:bg-white/[0.03]"
                            data-area-row="1">
                            <td class="px-4 py-3 text-center font-mono text-zinc-500 dark:text-zinc-400">
                                {{ ($rows->firstItem() ?? 1) + $idx }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $row['nama_area'] }}</div>
                                @if(! empty($row['wilayah']))
                                    <div class="text-[11px] text-zinc-500 dark:text-zinc-400">{{ $row['wilayah'] }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-medium text-zinc-800 dark:text-zinc-200">
                                {{ $row['store_count'] }} toko
                            </td>
                            <td class="px-4 py-3 text-zinc-700 dark:text-zinc-300">
                                <div>{{ $row['progress_label'] }}</div>
                                @if($row['active_reports'] > 0)
                                    @php
                                        $pct = (int) round(($row['completed_reports'] / $row['active_reports']) * 100);
                                    @endphp
                                    <div class="mt-1.5 h-1.5 w-36 overflow-hidden rounded-full bg-zinc-200 dark:bg-white/10">
                                        <div class="h-full rounded-full {{ $pct === 100 ? 'bg-emerald-600' : 'bg-[#0F6E56]/70' }}" style="width: {{ $pct }}%"></div>
                                    </div>
                                @endif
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
                                   class="group inline-flex h-7 items-center gap-1.5 whitespace-nowrap rounded-md border border-[#0F6E56]/25 bg-[#0F6E56]/8 px-2.5 text-[11px] font-medium text-[#0F6E56] transition-colors hover:border-[#0F6E56] hover:bg-[#0F6E56] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0F6E56]/40 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:border-emerald-500 dark:hover:bg-emerald-600 dark:hover:text-white">
                                    <span>Detail</span>
                                    <svg class="h-3.5 w-3.5 shrink-0 transition-transform group-hover:translate-x-0.5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                                    </svg>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-zinc-500 dark:text-zinc-400">
                                @if($search !== '')
                                    Tidak ada area yang cocok dengan pencarian "{{ $search }}".
                                @else
                                    Tidak ada data area aktif ditemukan.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Footer Pagination --}}
        @if($rows->total() > 0)
            <div class="flex flex-col items-center justify-between gap-3 border-t border-zinc-200/80 bg-zinc-50/50 px-5 py-3 text-xs text-zinc-600 sm:flex-row dark:border-white/8 dark:bg-white/[0.02] dark:text-zinc-400">
                <div class="tabular-nums">
                    Menampilkan <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $rows->firstItem() }}</span>
                    sampai <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $rows->lastItem() }}</span>
                    dari <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $rows->total() }}</span> area
                </div>

                @if($rows->hasPages())
                    <nav aria-label="Navigasi halaman area" class="inline-flex items-center gap-1 tabular-nums">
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
