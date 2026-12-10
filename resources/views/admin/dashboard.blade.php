@extends('layouts.admin')

@section('page_title', 'Ringkasan')
@section('page_subtitle', 'Periode '.$filters['periode_label'])

@push('head')
    @vite(['resources/js/admin-chart.js'])
@endpush

@section('content')
@php
    $kpi = $summary['kpi'];
    $todayCounts = $todayClosing['counts'];
    $todayFormatted = \Carbon\Carbon::parse($todayClosing['tanggal_pantau'])->format('d/m/Y');
    $bulanParam = \Carbon\Carbon::parse($filters['start_date'])->format('Y-m');
    $tutupBukuLinkParams = array_filter([
        'tanggal_pantau' => $todayClosing['tanggal_pantau'],
        'areas' => ! empty($filters['areas']) ? $filters['areas'] : null,
        'stores' => ! empty($filters['stores']) ? $filters['stores'] : null,
    ]);
    $totalRankedStores = $summary['total_store_ranking_count'] ?? count($summary['store_ranking']);
@endphp

<div class="space-y-6">
    {{-- Filter Bar (Semua dropdown Select2) --}}
    @include('admin.partials.filter-bar', [
        'action' => route('admin.dashboard'),
        'filters' => $filters,
        'areas' => $areas,
        'allStores' => $allStores,
    ])

    {{-- 5 Kartu KPI (angka bersih, permukaan netral tenang) --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total penjualan</div>
            <div class="mt-2 text-2xl font-medium tracking-tight text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($kpi['total_penjualan'], 0, ',', '.') }}
            </div>
            <div class="mt-2 text-xs text-zinc-500 tabular-nums dark:text-zinc-400">
                {{ number_format($kpi['toko_aktif_count'], 0, ',', '.') }} dari {{ number_format($kpi['total_toko_terfilter'], 0, ',', '.') }} toko aktif
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total pembelian</div>
            <div class="mt-2 text-2xl font-medium tracking-tight text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($kpi['total_pembelian'], 0, ',', '.') }}
            </div>
            <div class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                Entri pembelian aktif
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Laba / rugi bersih</div>
            <div class="mt-2 text-2xl font-medium tracking-tight tabular-nums {{ $kpi['laba_rugi'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
                {{ $kpi['laba_rugi'] < 0 ? '-' : '' }}Rp {{ number_format(abs($kpi['laba_rugi']), 0, ',', '.') }}
            </div>
            <div class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                Selisih penjualan dan pembelian
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Jumlah nota</div>
            <div class="mt-2 text-2xl font-medium tracking-tight text-zinc-900 tabular-nums dark:text-zinc-100">
                {{ number_format($kpi['jumlah_nota'], 0, ',', '.') }}
            </div>
            <div class="mt-2 text-xs text-zinc-500 tabular-nums dark:text-zinc-400">
                Dari {{ number_format($kpi['laporan_count'], 0, ',', '.') }} laporan harian
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Status laporan</div>
            <div class="mt-2.5 flex items-center gap-4 text-sm font-medium tabular-nums">
                <span class="inline-flex items-center gap-1.5 text-zinc-900 dark:text-zinc-100">
                    <span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                    {{ number_format($kpi['closed_count'], 0, ',', '.') }} <span class="text-xs font-normal text-zinc-500">closed</span>
                </span>
                <span class="inline-flex items-center gap-1.5 text-zinc-900 dark:text-zinc-100">
                    <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                    {{ number_format($kpi['open_count'], 0, ',', '.') }} <span class="text-xs font-normal text-zinc-500">open</span>
                </span>
            </div>
            <div class="mt-2 text-xs text-zinc-500 tabular-nums dark:text-zinc-400">
                Periode {{ $filters['periode_label'] }}
            </div>
        </div>
    </div>

    {{-- Grid Asimetris: Grafik Tren Utama (2/3) + Ringkas Status Tutup Buku Hari Ini (1/3) --}}
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
        {{-- Grafik Tren Harian Penjualan vs Pembelian --}}
        <div class="xl:col-span-8 rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                        Tren harian penjualan dan pembelian
                    </h2>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                        Akumulasi seluruh toko sesuai filter periode {{ $filters['periode_label'] }}
                    </p>
                </div>
                <a href="{{ route('admin.laporan.index', ['bulan' => $bulanParam]) }}"
                   class="text-xs font-medium text-[#0F6E56] transition-colors hover:underline dark:text-emerald-400">
                    Buka laporan harian &rarr;
                </a>
            </div>
            <div class="relative h-80 w-full">
                <canvas id="adminTrendChart"></canvas>
            </div>
        </div>

        {{-- Ringkasan Cepat Status Tutup Buku Hari Ini -> Tautan ke Halaman Khusus --}}
        <div class="xl:col-span-4 flex flex-col justify-between rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                        Status tutup laporan hari ini
                    </h2>
                    <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $todayFormatted }}</span>
                </div>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    Pantauan terpisah dari filter periode di atas untuk {{ number_format($todayCounts['total'], 0, ',', '.') }} toko terfilter
                </p>

                <div class="mt-5 divide-y divide-zinc-200/70 rounded-lg border border-zinc-200/80 dark:divide-white/8 dark:border-white/8">
                    <a href="{{ route('admin.tutup-buku.index', array_merge($tutupBukuLinkParams, ['status_pantau' => 'open'])) }}"
                       class="flex items-center justify-between px-4 py-3 transition-colors hover:bg-zinc-50 dark:hover:bg-white/4">
                        <span class="inline-flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            Belum tutup laporan
                        </span>
                        <span class="font-mono text-sm font-semibold text-amber-700 tabular-nums dark:text-amber-400">
                            {{ number_format($todayCounts['open'], 0, ',', '.') }}
                        </span>
                    </a>

                    <a href="{{ route('admin.tutup-buku.index', array_merge($tutupBukuLinkParams, ['status_pantau' => 'belum_ada_laporan'])) }}"
                       class="flex items-center justify-between px-4 py-3 transition-colors hover:bg-zinc-50 dark:hover:bg-white/4">
                        <span class="inline-flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-zinc-400"></span>
                            Belum ada laporan
                        </span>
                        <span class="font-mono text-sm font-medium text-zinc-700 tabular-nums dark:text-zinc-300">
                            {{ number_format($todayCounts['belum_ada_laporan'], 0, ',', '.') }}
                        </span>
                    </a>

                    <a href="{{ route('admin.tutup-buku.index', array_merge($tutupBukuLinkParams, ['status_pantau' => 'closed'])) }}"
                       class="flex items-center justify-between px-4 py-3 transition-colors hover:bg-zinc-50 dark:hover:bg-white/4">
                        <span class="inline-flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                            Sudah tutup laporan
                        </span>
                        <span class="font-mono text-sm font-semibold text-[#0F6E56] tabular-nums dark:text-emerald-400">
                            {{ number_format($todayCounts['closed'], 0, ',', '.') }}
                        </span>
                    </a>
                </div>
            </div>

            <div class="mt-5 pt-4 border-t border-zinc-200/70 dark:border-white/8">
                <a href="{{ route('admin.tutup-buku.index', $tutupBukuLinkParams) }}"
                   class="flex h-9 w-full items-center justify-center gap-2 rounded-lg bg-[#0F6E56] px-4 text-xs font-medium text-white transition-colors hover:bg-[#085041]">
                    Buka monitoring tutup laporan
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                    </svg>
                </a>
            </div>
        </div>
    </div>

    {{-- Tabel Top 10 Peringkat Toko --}}
    <div class="rounded-xl border border-zinc-200 bg-white dark:border-[#1e2433] dark:bg-[#11151f]">
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-t-xl border-b border-zinc-200 px-5 py-4 dark:border-[#1e2433]">
            <div>
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                    Peringkat 10 toko teratas
                </h2>
                <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                    Menampilkan maksimal 10 toko dengan penjualan tertinggi ({{ $totalRankedStores }} toko aktif pada periode ini)
                </p>
            </div>
            <a href="{{ route('admin.rekap.index', $filters['query_params']) }}"
               class="text-xs font-medium text-[#0F6E56] transition-colors hover:underline dark:text-emerald-400">
                Lihat seluruh toko di rekap bulanan &rarr;
            </a>
        </div>

        <div class="sticky-table-wrap rounded-b-xl">
            <table class="w-full border-collapse text-left text-sm">
                <thead class="border-b border-zinc-200 bg-zinc-50 text-xs font-medium text-zinc-600 dark:border-[#1e2433] dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="w-12 px-4 py-3 text-center">No</th>
                        <th class="px-4 py-3">Toko</th>
                        <th class="px-4 py-3">Area</th>
                        <th class="px-4 py-3 text-right">Penjualan</th>
                        <th class="px-4 py-3 text-right">Pembelian</th>
                        <th class="px-4 py-3 text-right">Laba / rugi</th>
                        <th class="px-4 py-3 text-center">Nota</th>
                        <th class="px-4 py-3 text-center">Hari aktif</th>
                        <th class="w-20 px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 tabular-nums dark:divide-[#1e2433]">
                    @forelse($summary['store_ranking'] as $idx => $row)
                        <tr class="hover:bg-zinc-50 dark:hover:bg-[#161b26]">
                            <td class="px-4 py-3 text-center font-mono text-xs text-zinc-500">{{ $idx + 1 }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $row['store_call'] }}</div>
                                <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $row['kode_toko'] }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-600 dark:text-zinc-400">{{ $row['nama_area'] }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-zinc-900 dark:text-zinc-100">
                                Rp {{ number_format($row['total_penjualan'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-zinc-600 dark:text-zinc-300">
                                Rp {{ number_format($row['total_pembelian'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium {{ $row['laba_rugi'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
                                {{ $row['laba_rugi'] < 0 ? '-' : '' }}Rp {{ number_format(abs($row['laba_rugi']), 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-center text-xs text-zinc-600 dark:text-zinc-300">
                                {{ number_format($row['jumlah_nota'], 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-center text-xs text-zinc-600 dark:text-zinc-300">
                                {{ $row['hari_aktif'] }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                @php
                                    $rankStoreId = (int) ($row['store_id'] ?? 0);
                                    $rankStoreUrl = $rankStoreId > 0
                                        ? route('admin.laporan.toko', ['storeId' => $rankStoreId, 'bulan' => $bulanParam])
                                        : route('admin.laporan.index', ['bulan' => $bulanParam]);
                                @endphp
                                <a href="{{ $rankStoreUrl }}"
                                   title="Lihat laporan harian toko ini"
                                   class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-zinc-200 text-zinc-600 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] dark:border-white/10 dark:text-zinc-400 dark:hover:border-emerald-500 dark:hover:text-emerald-400">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    </svg>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-10 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                Belum ada transaksi laporan pada filter yang dipilih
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
    document.addEventListener('DOMContentLoaded', function () {
        const trendData = @json($summary['daily_trend']);
        if (typeof window.renderAdminTrendChart === 'function') {
            window.renderAdminTrendChart('adminTrendChart', trendData);
        }
    });
</script>
@endpush
