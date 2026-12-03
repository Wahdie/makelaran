@extends('layouts.app')

@section('content')
@php
    $namaBulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
@endphp

<div class="space-y-6">

    {{-- Header & Filter Periode --}}
    <div class="flex flex-col justify-between gap-4 rounded-xl border border-zinc-200/80 bg-white p-4 no-print dark:border-white/8 dark:bg-[#11151f] lg:flex-row lg:items-center">
        <form action="{{ route('riwayat.index') }}" method="GET" class="flex flex-wrap items-center gap-2.5">
            <label for="riwayatBulan" class="text-xs font-medium text-zinc-600 dark:text-zinc-400">
                Periode rekap
            </label>

            <select id="riwayatBulan" name="bulan"
                    class="h-9 rounded-lg border border-zinc-300 bg-white px-3 text-sm font-medium text-zinc-900 transition-colors focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                @foreach($namaBulan as $num => $nama)
                    <option value="{{ $num }}" @selected($bulan == $num)>{{ $nama }}</option>
                @endforeach
            </select>

            <select id="riwayatTahun" name="tahun"
                    class="h-9 rounded-lg border border-zinc-300 bg-white px-3 text-sm font-medium text-zinc-900 transition-colors focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                @for($y = date('Y'); $y >= 2024; $y--)
                    <option value="{{ $y }}" @selected($tahun == $y)>{{ $y }}</option>
                @endfor
            </select>

            <button type="submit"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0F6E56] px-4 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer">
                Terapkan filter
            </button>
        </form>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('riwayat.export.bulanan', ['bulan' => $bulan, 'tahun' => $tahun]) }}"
               class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3.5 text-xs font-medium text-zinc-800 transition-colors hover:bg-zinc-100 dark:border-white/10 dark:bg-transparent dark:text-zinc-200 dark:hover:bg-white/5"
               title="Download seluruh transaksi bulan {{ $namaBulan[$bulan] ?? '' }} {{ $tahun }} ke Excel">
                <svg class="h-4 w-4 text-zinc-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Export Excel bulanan
            </a>

            <button type="button" onclick="window.open('{{ route('riwayat.print', ['bulan' => $bulan, 'tahun' => $tahun]) }}', '_blank')"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3.5 text-xs font-medium text-zinc-800 transition-colors hover:bg-zinc-100 cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-200 dark:hover:bg-white/5"
                    title="Cetak rekapitulasi transaksi satu bulan dalam format tabel A4 Landscape rapi">
                <svg class="h-4 w-4 text-zinc-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                Print rekap
            </button>
        </div>
    </div>

    {{-- 4 Kartu Ringkasan Bulanan --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total pembelian bulan ini</div>
            <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($totalPembelianBulan, 0, ',', '.') }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total penjualan bulan ini</div>
            <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($totalPenjualanBulan, 0, ',', '.') }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Laba / rugi bersih bulan ini</div>
            <div class="mt-2 text-2xl font-medium tabular-nums {{ $totalLabaRugiBulan >= 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                Rp {{ number_format($totalLabaRugiBulan, 0, ',', '.') }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Saldo akhir periode</div>
            <div class="mt-2 text-2xl font-medium tabular-nums {{ $saldoAkhirBulan < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
                Rp {{ number_format($saldoAkhirBulan, 0, ',', '.') }}
            </div>
        </div>
    </div>

    {{-- Tabel Rincian Per Hari --}}
    <div class="rounded-xl border border-zinc-200 bg-white dark:border-[#1e2433] dark:bg-[#11151f]">
        <div class="flex items-center justify-between rounded-t-xl border-b border-zinc-200 px-5 py-3.5 dark:border-[#1e2433]">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                Rincian Per Hari
            </h2>
            <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                {{ count($dailySummaries) }} hari tercatat
            </span>
        </div>

        <div class="overflow-x-auto rounded-b-xl">
            <table class="w-full border-collapse text-left text-xs">
                <thead>
                    <tr class="border-b border-zinc-200 bg-zinc-50 text-[11px] font-medium text-zinc-600 whitespace-nowrap dark:border-[#1e2433] dark:bg-[#151a26] dark:text-zinc-400">
                        <th class="px-3 py-3">TANGGAL</th>
                        <th class="px-3 py-3 text-right">SALDO AWAL</th>
                        <th class="px-3 py-3 text-right">PINJAM KASIR</th>
                        <th class="px-3 py-3 text-right">TAMBAH MODAL</th>
                        <th class="px-3 py-3 text-right">TOTAL BELI</th>
                        <th class="px-3 py-3 text-right">TOTAL JUAL</th>
                        <th class="px-3 py-3 text-right">LABA/RUGI</th>
                        <th class="px-3 py-3 text-right">SETOR LABA</th>
                        <th class="px-3 py-3 text-right">SETOR MODAL</th>
                        <th class="px-3 py-3 text-right">PEMBULATAN</th>
                        <th class="px-3 py-3 text-right">SALDO AKHIR</th>
                        <th class="w-32 px-3 py-3 text-center no-print">AKSI</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 tabular-nums text-xs dark:divide-[#1e2433]">
                    @forelse(array_reverse($dailySummaries) as $summary)
                        <tr class="whitespace-nowrap hover:bg-zinc-50 dark:hover:bg-[#161b26] {{ empty($summary['has_activity']) ? 'bg-zinc-50 text-zinc-500 dark:bg-[#0e121b]' : '' }}">
                            <td class="px-3 py-2.5 font-mono font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $summary['tanggal']->format('d/m/Y') }}
                                @if(empty($summary['has_activity']))
                                    <span class="ml-1.5 font-sans text-[11px] font-normal text-zinc-400">(Tanpa Transaksi)</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300">
                                {{ number_format($summary['saldo_awal'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300">
                                {{ number_format($summary['pinjam_kasir'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300">
                                {{ number_format($summary['tambah_modal'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300">
                                {{ number_format($summary['total_beli'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-right font-medium text-zinc-900 dark:text-zinc-100">
                                {{ number_format($summary['total_jual'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-right font-medium {{ $summary['laba_rugi'] > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : ($summary['laba_rugi'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-400') }}">
                                {{ number_format($summary['laba_rugi'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-right text-zinc-600 dark:text-zinc-400">
                                {{ number_format($summary['setor_laba'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-right text-zinc-600 dark:text-zinc-400">
                                {{ number_format($summary['setor_modal'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-right text-zinc-600 dark:text-zinc-400">
                                {{ number_format($summary['pembulatan'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-right font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ number_format($summary['saldo_akhir'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2.5 text-center no-print">
                                <div class="inline-flex items-center gap-1">
                                    <a href="{{ route('harian.detail', ['tanggal' => $summary['tanggal']->format('Y-m-d')]) }}"
                                       class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-zinc-200 text-zinc-500 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] dark:border-white/10 dark:text-zinc-400 dark:hover:border-emerald-500 dark:hover:text-emerald-400"
                                       title="Lihat detail">
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </a>

                                    @if(!empty($summary['has_activity']))
                                        <a href="{{ route('riwayat.export', $summary['tanggal']->format('Y-m-d')) }}"
                                           class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-zinc-200 text-zinc-500 transition-colors hover:border-zinc-400 hover:text-zinc-900 dark:border-white/10 dark:text-zinc-400 dark:hover:border-zinc-500 dark:hover:text-zinc-100"
                                           title="Export Excel Harian ({{ $summary['tanggal']->format('d M Y') }})">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                        </a>

                                        <a href="{{ route('harian.print', ['tanggal' => $summary['tanggal']->format('Y-m-d')]) }}"
                                           target="_blank"
                                           class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-zinc-200 text-zinc-500 transition-colors hover:border-zinc-400 hover:text-zinc-900 dark:border-white/10 dark:text-zinc-400 dark:hover:border-zinc-500 dark:hover:text-zinc-100"
                                           title="Print Laporan">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                        </a>
                                    @else
                                        <span class="px-1 text-xs text-zinc-300 select-none dark:text-zinc-600">&mdash;</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="px-4 py-12 text-center text-xs text-zinc-500 dark:text-zinc-400">
                                Belum ada laporan harian pada periode {{ $namaBulan[$bulan] }} {{ $tahun }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
