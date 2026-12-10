@extends('layouts.admin')

@section('page_title', 'Laporan Harian ' . $store['store_call'])
@section('page_subtitle', $store['nama_toko'] . ' (' . $store['kode_toko'] . ') · ' . ($area['nama_area'] ?? $store['nama_area']) . ' · ' . $month['label'])

@section('content')
<div class="space-y-5">
    {{-- Breadcrumb: Area > Toko > Bulan --}}
    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
        <a href="{{ route('admin.laporan.index', ['bulan' => $month['bulan_param']]) }}"
           class="font-medium text-zinc-600 transition-colors hover:text-[#0F6E56] dark:text-zinc-300 dark:hover:text-emerald-400">
            Area
        </a>
        <span class="text-zinc-300 dark:text-zinc-700">/</span>
        @if($area)
            <a href="{{ route('admin.laporan.area', ['areaId' => $area['id'], 'bulan' => $month['bulan_param']]) }}"
               class="font-medium text-zinc-600 transition-colors hover:text-[#0F6E56] dark:text-zinc-300 dark:hover:text-emerald-400">
                {{ $area['nama_area'] }}
            </a>
        @else
            <span>{{ $store['nama_area'] }}</span>
        @endif
        <span class="text-zinc-300 dark:text-zinc-700">/</span>
        <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $store['store_call'] }}</span>
        <span class="text-zinc-300 dark:text-zinc-700">/</span>
        <span>{{ $month['label'] }}</span>
    </nav>

    {{-- Panel Ringkasan Bulanan Terpadu (4 Metrik Utama + 3 Ringkasan Non-Harian) --}}
    @php
        $fmtRpSigned = fn (float|int $val): string => ($val < 0 ? '-Rp ' : 'Rp ').number_format(abs($val), 0, ',', '.');
        $totalSetorLaba = (float) ($totals['total_setor_laba'] ?? 0);
        $totalSetorModal = (float) ($totals['total_setor_modal'] ?? 0);
        $totalPembulatan = (float) ($totals['total_pembulatan'] ?? 0);
        $setorLabaEntries = $totals['setor_laba_entries'] ?? [];
        $setorModalDates = $totals['setor_modal_dates'] ?? [];
    @endphp
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white shadow-2xs dark:border-white/8 dark:bg-[#11151f]">
        {{-- Baris Atas: 4 Metrik Utama --}}
        <div class="grid grid-cols-2 divide-y divide-zinc-200/70 lg:grid-cols-4 lg:divide-x lg:divide-y-0 dark:divide-white/8">
            <div class="p-4 sm:px-5 sm:py-4">
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total pembelian ({{ $month['nama_bulan'] }})</div>
                <div class="mt-1.5 text-lg font-semibold tracking-tight text-zinc-900 tabular-nums sm:text-xl dark:text-zinc-100">
                    Rp {{ number_format($totals['total_pembelian'], 0, ',', '.') }}
                </div>
            </div>
            <div class="border-l border-zinc-200/70 p-4 sm:px-5 sm:py-4 lg:border-l-0 dark:border-white/8">
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total penjualan ({{ $month['nama_bulan'] }})</div>
                <div class="mt-1.5 text-lg font-semibold tracking-tight text-zinc-900 tabular-nums sm:text-xl dark:text-zinc-100">
                    Rp {{ number_format($totals['total_penjualan'], 0, ',', '.') }}
                </div>
            </div>
            <div class="p-4 sm:px-5 sm:py-4">
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Laba / rugi bulan ini</div>
                <div class="mt-1.5 text-lg font-semibold tracking-tight tabular-nums sm:text-xl {{ $totals['total_laba_rugi'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
                    {{ $fmtRpSigned($totals['total_laba_rugi']) }}
                </div>
            </div>
            <div class="border-l border-zinc-200/70 p-4 sm:px-5 sm:py-4 lg:border-l-0 dark:border-white/8">
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Saldo akhir bulan</div>
                <div class="mt-1.5 text-lg font-semibold tracking-tight tabular-nums sm:text-xl {{ $totals['saldo_akhir'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-900 dark:text-zinc-100' }}">
                    {{ $fmtRpSigned($totals['saldo_akhir']) }}
                </div>
            </div>
        </div>

        {{-- Baris Bawah: 3 Item Non-Harian (Setor Laba + Tanggal & Status, Setor Modal, Pembulatan) --}}
        <div class="grid grid-cols-1 divide-y divide-zinc-200/70 border-t border-zinc-200/70 bg-zinc-50/70 sm:grid-cols-3 sm:divide-x sm:divide-y-0 dark:divide-white/8 dark:border-white/8 dark:bg-white/[0.02]">
            {{-- Setor Laba + Tanggal & Status --}}
            <div class="px-4 py-3 sm:px-5">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Setor laba ({{ $month['nama_bulan'] }})</span>
                    <span class="text-sm font-semibold tabular-nums {{ $totalSetorLaba < 0 ? 'text-amber-700 dark:text-amber-400' : ($totalSetorLaba > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-zinc-500 dark:text-zinc-400') }}">
                        {{ $fmtRpSigned($totalSetorLaba) }}
                    </span>
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                    @forelse($setorLabaEntries as $entry)
                        @php
                            $badgeClass = match ($entry['status']) {
                                'approved' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-300',
                                'rejected' => 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/15 dark:text-rose-300',
                                default => 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/15 dark:text-sky-300',
                            };
                        @endphp
                        @if($entry['detail_url'])
                            <a href="{{ $entry['detail_url'] }}"
                               title="Lihat detail laporan tanggal {{ $entry['tanggal_formatted'] }}{{ ! empty($entry['decided_at_formatted']) ? ' · Diputuskan '.$entry['decided_at_formatted'] : '' }}"
                               class="inline-flex flex-wrap items-center gap-1.5 rounded-md border border-zinc-200/90 bg-white px-2 py-0.5 text-[11px] text-zinc-700 transition-colors hover:border-[#0F6E56]/50 hover:text-[#0F6E56] dark:border-white/10 dark:bg-[#11151f] dark:text-zinc-300 dark:hover:border-emerald-500/50 dark:hover:text-emerald-300">
                                <span class="font-mono font-medium">{{ $entry['tanggal_formatted'] }}</span>
                                @if(count($setorLabaEntries) > 1)
                                    <span class="tabular-nums text-zinc-500 dark:text-zinc-400">({{ $fmtRpSigned($entry['nominal']) }})</span>
                                @endif
                                <span class="inline-flex items-center rounded border px-1.5 py-px text-[10px] font-semibold {{ $badgeClass }}">
                                    {{ $entry['status_label'] }}
                                </span>
                                @if(! empty($entry['decided_name']))
                                    <span class="text-[10px] text-zinc-500 dark:text-zinc-400">
                                        oleh <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $entry['decided_name'] }}</span>
                                    </span>
                                @endif
                            </a>
                        @else
                            <span class="inline-flex flex-wrap items-center gap-1.5 rounded-md border border-zinc-200/90 bg-white px-2 py-0.5 text-[11px] text-zinc-700 dark:border-white/10 dark:bg-[#11151f] dark:text-zinc-300">
                                <span class="font-mono font-medium">{{ $entry['tanggal_formatted'] }}</span>
                                <span class="inline-flex items-center rounded border px-1.5 py-px text-[10px] font-semibold {{ $badgeClass }}">
                                    {{ $entry['status_label'] }}
                                </span>
                                @if(! empty($entry['decided_name']))
                                    <span class="text-[10px] text-zinc-500 dark:text-zinc-400">
                                        oleh <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $entry['decided_name'] }}</span>
                                    </span>
                                @endif
                            </span>
                        @endif
                    @empty
                        <span class="text-[11px] text-zinc-400 dark:text-zinc-500">Belum ada setoran laba</span>
                    @endforelse
                </div>
            </div>

            {{-- Setor Modal --}}
            <div class="px-4 py-3 sm:px-5">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Setor modal ({{ $month['nama_bulan'] }})</span>
                    <span class="text-sm font-semibold tabular-nums {{ $totalSetorModal > 0 ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-500 dark:text-zinc-400' }}">
                        {{ $fmtRpSigned($totalSetorModal) }}
                    </span>
                </div>
                <div class="mt-1.5 text-[11px] text-zinc-400 dark:text-zinc-500">
                    @if(! empty($setorModalDates))
                        Tgl: <span class="font-mono text-zinc-600 dark:text-zinc-300">{{ implode(', ', $setorModalDates) }}</span>
                    @else
                        Tidak ada setor modal
                    @endif
                </div>
            </div>

            {{-- Pembulatan --}}
            <div class="px-4 py-3 sm:px-5">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Pembulatan ({{ $month['nama_bulan'] }})</span>
                    <span class="text-sm font-semibold tabular-nums {{ $totalPembulatan < 0 ? 'text-red-600 dark:text-red-400' : ($totalPembulatan > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-zinc-500 dark:text-zinc-400') }}">
                        {{ $totalPembulatan > 0 ? '+' : '' }}{{ $fmtRpSigned($totalPembulatan) }}
                    </span>
                </div>
                <div class="mt-1.5 text-[11px] text-zinc-400 dark:text-zinc-500">
                    Akumulasi selisih pembulatan bulan ini
                </div>
            </div>
        </div>
    </div>

    {{-- Kartu Daftar Harian --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-white/8 dark:bg-[#11151f]">
        {{-- Top Colored Title Bar --}}
        <div class="flex flex-col justify-between gap-2 bg-[#0F6E56] px-5 py-3.5 text-white sm:flex-row sm:items-center">
            <div class="flex items-center gap-2.5">
                <svg class="h-4 w-4 text-emerald-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <h2 class="text-sm font-semibold tracking-tight">
                    {{ $store['store_call'] }} ({{ $store['kode_toko'] }}) — {{ $month['label'] }}
                </h2>
            </div>
            <div class="text-xs text-emerald-100 tabular-nums">
                {{ count($days) }} hari dalam periode
            </div>
        </div>

        {{-- Toolbar Pemilih Bulan & Pencarian --}}
        <div class="flex flex-col justify-between gap-3 border-b border-zinc-200/80 bg-zinc-50/70 px-5 py-3.5 sm:flex-row sm:items-center dark:border-white/8 dark:bg-white/[0.02]">
            @include('admin.laporan._month-picker', [
                'action' => route('admin.laporan.toko', $store['id']),
                'month' => $month,
                'formId' => 'dayMonthPicker',
            ])

            <div class="flex flex-wrap items-center gap-2">
                <select id="filterDayStatus"
                        aria-label="Filter status harian"
                        class="h-9 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                    <option value="">Semua status</option>
                    <option value="completed">Laporan Selesai</option>
                    <option value="waiting_ho">Menunggu Scan HO</option>
                    <option value="waiting_area">Menunggu Admin Area</option>
                    <option value="open">Belum Tutup Laporan</option>
                    <option value="no_tx">Tanpa Transaksi</option>
                    <option value="before_system">Sistem Belum Digunakan</option>
                </select>

                <div class="relative w-full sm:w-56">
                    <svg class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-zinc-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="search"
                           id="searchDayTable"
                           placeholder="Cari kode, tanggal, status, atau petugas..."
                           autocomplete="off"
                           class="h-9 w-full rounded-lg border border-zinc-200 bg-white pr-3 pl-8 text-xs text-zinc-800 placeholder-zinc-400 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                </div>
            </div>
        </div>

        {{-- Tabel Seluruh Hari dalam Bulan --}}
        <div class="sticky-table-wrap">
            <table id="dayHierarchyTable" class="w-full border-collapse text-left text-xs">
                <thead class="border-b border-zinc-200/80 bg-zinc-50 text-zinc-600 dark:border-white/8 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Tanggal</th>
                        <th class="px-4 py-3 font-semibold">Kode Laporan</th>
                        <th class="px-4 py-3 text-right font-semibold">Saldo Awal</th>
                        <th class="px-4 py-3 text-right font-semibold">Pembelian</th>
                        <th class="px-4 py-3 text-right font-semibold">Penjualan</th>
                        <th class="px-4 py-3 text-right font-semibold">Laba / Rugi</th>
                        <th class="px-4 py-3 text-right font-semibold">Saldo Akhir</th>
                        <th class="px-4 py-3 text-center font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold">Persetujuan</th>
                        <th class="w-24 px-4 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8">
                    @forelse($days as $day)
                        @php
                            $rowMuted = in_array($day['status_key'], ['no_tx', 'before_system'], true);
                            $searchTokens = implode(' ', array_filter([
                                $day['kode'] ?? '',
                                $day['tanggal_formatted'],
                                $day['tanggal_raw'],
                                $day['status_label'],
                                $day['kasir_verified_name'] ?? '',
                                $day['closed_by_name'] ?? '',
                                $day['setor_laba_decided_name'] ?? '',
                                $day['hq_approved_name'] ?? '',
                            ]));
                        @endphp
                        <tr class="transition-colors hover:bg-zinc-50/90 dark:hover:bg-white/[0.03] {{ $rowMuted ? 'text-zinc-400 dark:text-zinc-500' : '' }}"
                            data-status="{{ $day['status_key'] }}"
                            data-search="{{ strtolower($searchTokens) }}">
                            <td class="whitespace-nowrap px-4 py-3 font-mono {{ $rowMuted ? 'text-zinc-500 dark:text-zinc-400' : 'font-semibold text-zinc-900 dark:text-zinc-100' }}">
                                {{ $day['tanggal_formatted'] }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-[11px] {{ ! empty($day['kode']) ? 'font-medium text-zinc-700 dark:text-zinc-300' : 'text-zinc-400 dark:text-zinc-500' }}">
                                {{ $day['kode'] ?: '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                Rp {{ number_format($day['saldo_awal'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                Rp {{ number_format($day['total_beli'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right {{ $rowMuted ? '' : 'font-medium text-zinc-900 dark:text-zinc-100' }}">
                                Rp {{ number_format($day['total_jual'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium {{ $day['laba_rugi'] < 0 ? 'text-red-600 dark:text-red-400' : ($day['laba_rugi'] > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : '') }}">
                                Rp {{ number_format($day['laba_rugi'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium {{ $day['saldo_akhir'] < 0 ? 'text-red-600 dark:text-red-400' : ($rowMuted ? '' : 'text-zinc-900 dark:text-zinc-100') }}">
                                Rp {{ number_format($day['saldo_akhir'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-center">
                                @if($day['status_key'] === 'completed')
                                    <span class="inline-flex items-center rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        {{ $day['status_label'] }}
                                    </span>
                                @elseif($day['status_key'] === 'waiting_ho')
                                    <span class="inline-flex items-center rounded-md bg-amber-500 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        {{ $day['status_label'] }}
                                    </span>
                                @elseif($day['status_key'] === 'waiting_area')
                                    <span class="inline-flex items-center rounded-md bg-sky-600 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        {{ $day['status_label'] }}
                                    </span>
                                @elseif($day['status_key'] === 'open')
                                    <span class="inline-flex items-center rounded-md bg-rose-600 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        {{ $day['status_label'] }}
                                    </span>
                                @elseif($day['status_key'] === 'before_system')
                                    <span class="inline-flex items-center rounded-md border border-dashed border-zinc-300 bg-transparent px-2.5 py-1 text-[11px] font-medium text-zinc-400 dark:border-white/15 dark:text-zinc-500">
                                        {{ $day['status_label'] }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-md bg-zinc-100 px-2.5 py-1 text-[11px] font-medium text-zinc-500 dark:bg-white/8 dark:text-zinc-400">
                                        {{ $day['status_label'] }}
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-2.5">
                                @if($rowMuted)
                                    <span class="text-xs text-zinc-300 dark:text-zinc-600">—</span>
                                @else
                                    <div class="space-y-0.5 text-[11px] leading-snug">
                                        @if(! empty($day['kasir_verified_name']))
                                            <div class="flex items-center gap-1.5 text-zinc-700 dark:text-zinc-300">
                                                <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500"></span>
                                                <span class="text-zinc-400 dark:text-zinc-500">Kasir:</span>
                                                <span class="font-medium">{{ $day['kasir_verified_name'] }}</span>
                                            </div>
                                        @endif

                                        @if(! empty($day['closed_by_name']))
                                            <div class="flex items-center gap-1.5 text-zinc-700 dark:text-zinc-300">
                                                <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500"></span>
                                                <span class="text-zinc-400 dark:text-zinc-500">Kpl Toko:</span>
                                                <span class="font-medium">{{ $day['closed_by_name'] }}</span>
                                            </div>
                                        @endif

                                        @if(! empty($day['has_setor_laba']))
                                            @if(($day['setor_laba_approval_status'] ?? '') === 'approved')
                                                <div class="flex items-center gap-1.5 text-zinc-700 dark:text-zinc-300">
                                                    <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500"></span>
                                                    <span class="text-zinc-400 dark:text-zinc-500">Adm Area:</span>
                                                    <span class="font-medium">{{ $day['setor_laba_decided_name'] ?: 'Disetujui' }}</span>
                                                </div>
                                            @elseif(($day['setor_laba_approval_status'] ?? '') === 'rejected')
                                                <div class="flex items-center gap-1.5 text-rose-600 dark:text-rose-400">
                                                    <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-rose-500"></span>
                                                    <span class="text-zinc-400 dark:text-zinc-500">Adm Area:</span>
                                                    <span class="font-medium">{{ $day['setor_laba_decided_name'] ?: 'Ditolak' }} (Ditolak)</span>
                                                </div>
                                            @else
                                                <div class="flex items-center gap-1.5 text-sky-600 dark:text-sky-400">
                                                    <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-sky-500"></span>
                                                    <span class="text-zinc-400 dark:text-zinc-500">Adm Area:</span>
                                                    <span>Menunggu</span>
                                                </div>
                                            @endif
                                        @endif

                                        @if(! empty($day['hq_approved_name']))
                                            <div class="flex items-center gap-1.5 text-[#0F6E56] dark:text-emerald-400"
                                                 @if(! empty($day['hq_approved_at_formatted'])) title="Disahkan HO pada {{ $day['hq_approved_at_formatted'] }}" @endif>
                                                <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                                                <span class="text-zinc-400 dark:text-zinc-500">Akunting:</span>
                                                <span class="font-semibold">{{ $day['hq_approved_name'] }}</span>
                                            </div>
                                        @endif

                                        @if(empty($day['kasir_verified_name']) && empty($day['closed_by_name']) && empty($day['has_setor_laba']) && empty($day['hq_approved_name']))
                                            <span class="text-zinc-400 dark:text-zinc-500">Belum ada</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-2.5 text-center">
                                @if($day['detail_url'])
                                    <a href="{{ $day['detail_url'] }}"
                                       class="inline-flex h-7 items-center gap-1.5 whitespace-nowrap rounded-md border border-[#0F6E56]/25 bg-[#0F6E56]/8 px-2.5 text-[11px] font-medium text-[#0F6E56] transition-colors hover:border-[#0F6E56] hover:bg-[#0F6E56] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0F6E56]/40 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:border-emerald-500 dark:hover:bg-emerald-600 dark:hover:text-white">
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                        <span>Detail</span>
                                    </a>
                                @else
                                    <span class="text-xs text-zinc-300 dark:text-zinc-600">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-10 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada hari untuk periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const input = document.getElementById('searchDayTable');
        const statusSel = document.getElementById('filterDayStatus');
        const table = document.getElementById('dayHierarchyTable');
        if (!table) return;

        function applyFilters() {
            const q = input ? input.value.trim().toLowerCase() : '';
            const st = statusSel ? statusSel.value : '';
            const rows = table.querySelectorAll('tbody tr[data-search]');
            rows.forEach(function (tr) {
                const hay = tr.getAttribute('data-search') || '';
                const rowStatus = tr.getAttribute('data-status') || '';
                const matchSearch = (q === '' || hay.indexOf(q) !== -1);
                const matchStatus = (st === '' || rowStatus === st);
                tr.style.display = (matchSearch && matchStatus) ? '' : 'none';
            });
        }

        if (input) input.addEventListener('input', applyFilters);
        if (statusSel) statusSel.addEventListener('change', applyFilters);
    })();
</script>
@endpush
