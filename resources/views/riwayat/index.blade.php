@extends('layouts.app')

@section('content')
<div class="space-y-6">

    <!-- Top Card Header & Filter -->
    <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4 no-print">
        <form action="{{ route('riwayat.index') }}" method="GET" class="flex flex-wrap items-center gap-3">
            <label class="text-xs font-medium text-gray-500 uppercase tracking-wide">
                Periode Rekap:
            </label>

            <select name="bulan" class="border border-gray-300 rounded px-3 py-1.5 text-sm font-medium text-gray-700 focus:ring-1 focus:ring-[#0F6E56] focus:border-[#0F6E56]">
                @php
                    $namaBulan = [
                        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
                    ];
                @endphp
                @foreach($namaBulan as $num => $nama)
                    <option value="{{ $num }}" {{ $bulan == $num ? 'selected' : '' }}>{{ $nama }}</option>
                @endforeach
            </select>

            <select name="tahun" class="border border-gray-300 rounded px-3 py-1.5 text-sm font-medium text-gray-700 focus:ring-1 focus:ring-[#0F6E56] focus:border-[#0F6E56]">
                @for($y = date('Y'); $y >= 2024; $y--)
                    <option value="{{ $y }}" {{ $tahun == $y ? 'selected' : '' }}>{{ $y }}</option>
                @endfor
            </select>

            <button type="submit"
                    class="inline-flex items-center gap-2 bg-[#0F6E56] hover:bg-[#085041] text-white text-sm font-medium px-4 py-2 rounded border border-[#0F6E56]">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                </svg>
                Terapkan Filter
            </button>
        </form>

        <div class="flex items-center gap-2">
            <!-- Tombol Export Excel Seluruh Transaksi Satu Bulan -->
            <a href="{{ route('riwayat.export.bulanan', ['bulan' => $bulan, 'tahun' => $tahun]) }}"
               class="inline-flex items-center gap-2 bg-[#0F6E56] hover:bg-[#085041] text-white text-sm font-medium px-4 py-2 rounded border border-[#0F6E56] transition shadow-xs"
               title="Download seluruh transaksi bulan {{ $namaBulan[$bulan] ?? '' }} {{ $tahun }} ke Excel">
                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Export Excel Bulanan
            </a>

            <!-- Tombol Print Rekap Transaksi Satu Bulan -->
            <button type="button" onclick="window.open('{{ route('riwayat.print', ['bulan' => $bulan, 'tahun' => $tahun]) }}', '_blank')"
                    class="inline-flex items-center gap-2 bg-white hover:bg-gray-50 text-gray-700 text-sm px-4 py-2 rounded border border-gray-300 transition shadow-xs"
                    title="Cetak rekapitulasi transaksi satu bulan dalam format tabel A4 Landscape rapi">
                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                Print Rekap
            </button>
        </div>
    </div>

    <!-- Ringkasan Akumulasi Bulanan (4 Cards) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Pembelian Bulan -->
        <div class="bg-white border border-gray-200 rounded-lg p-4">
            <div class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">
                Total Pembelian Bulan Ini
            </div>
            <div class="text-xl font-semibold text-gray-900">
                Rp {{ number_format($totalPembelianBulan, 0, ',', '.') }}
            </div>
        </div>

        <!-- Total Penjualan Bulan -->
        <div class="bg-white border border-gray-200 rounded-lg p-4">
            <div class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">
                Total Penjualan Bulan Ini
            </div>
            <div class="text-xl font-semibold text-gray-900">
                Rp {{ number_format($totalPenjualanBulan, 0, ',', '.') }}
            </div>
        </div>

        <!-- Total Laba/Rugi Bulan -->
        <div class="bg-white border border-gray-200 rounded-lg p-4">
            <div class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">
                Laba / Rugi Bersih Bulan Ini
            </div>
            <div class="text-xl font-semibold {{ $totalLabaRugiBulan >= 0 ? 'text-[#0F6E56]' : 'text-red-600' }}">
                Rp {{ number_format($totalLabaRugiBulan, 0, ',', '.') }}
            </div>
        </div>

        <!-- Saldo Akhir Bulan -->
        <div class="bg-[#E1F5EE] border border-[#5DCAA5] rounded-lg p-4">
            <div class="text-xs font-medium text-[#085041] uppercase tracking-wide mb-1">
                Saldo Akhir Periode
            </div>
            <div class="text-xl font-semibold text-[#0F6E56]">
                Rp {{ number_format($saldoAkhirBulan, 0, ',', '.') }}
            </div>
        </div>
    </div>

    <!-- Tabel Rekap Per Hari (Sesuai Format Rincian Per Hari) -->
    <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
        <div class="px-5 py-4 flex items-center justify-between border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800">
                Rincian Per Hari
            </h3>
            <span class="text-xs bg-gray-100 text-gray-600 font-medium px-2.5 py-0.5 rounded">
                {{ count($dailySummaries) }} hari tercatat
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-[#0F6E56] text-white text-xs font-medium uppercase tracking-wider border-b border-[#0F6E56] whitespace-nowrap">
                        <th class="py-2.5 px-3 text-white">TANGGAL</th>
                        <th class="py-2.5 px-3 text-right text-white">SALDO AWAL</th>
                        <th class="py-2.5 px-3 text-right text-white">PINJAM KASIR</th>
                        <th class="py-2.5 px-3 text-right text-white">TAMBAH MODAL</th>
                        <th class="py-2.5 px-3 text-right text-white">TOTAL BELI</th>
                        <th class="py-2.5 px-3 text-right text-white">TOTAL JUAL</th>
                        <th class="py-2.5 px-3 text-right text-white">LABA/RUGI</th>
                        <th class="py-2.5 px-3 text-right text-white">SETOR LABA</th>
                        <th class="py-2.5 px-3 text-right text-white">SETOR MODAL</th>
                        <th class="py-2.5 px-3 text-right text-white">PEMBULATAN</th>
                        <th class="py-2.5 px-3 text-right text-white">SALDO AKHIR</th>
                        <th class="py-2.5 px-3 text-center w-36 no-print text-white">AKSI</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-sans tabular-nums text-xs">
                    @forelse(array_reverse($dailySummaries) as $index => $summary)
                        <tr class="hover:bg-gray-50 transition whitespace-nowrap {{ empty($summary['has_activity']) ? 'opacity-75 bg-gray-50/40' : '' }}">
                            <td class="py-3 px-3 font-semibold text-gray-900">
                                {{ $summary['tanggal']->format('d/m/Y') }}
                                @if(empty($summary['has_activity']))
                                    <span class="ml-1.5 text-[10px] text-gray-400 font-normal italic">(Tanpa Transaksi)</span>
                                @endif
                            </td>
                            <td class="py-3 px-3 text-right text-gray-700 font-medium">
                                {{ number_format($summary['saldo_awal'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-right text-gray-700 font-medium">
                                {{ number_format($summary['pinjam_kasir'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-right text-gray-700 font-medium">
                                {{ number_format($summary['tambah_modal'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-right text-gray-700 font-medium">
                                {{ number_format($summary['total_beli'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-right text-gray-700 font-medium">
                                {{ number_format($summary['total_jual'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-right font-medium {{ $summary['laba_rugi'] > 0 ? 'text-[#0F6E56]' : ($summary['laba_rugi'] < 0 ? 'text-red-600' : 'text-gray-400') }}">
                                {{ number_format($summary['laba_rugi'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-right text-gray-700 font-medium">
                                {{ number_format($summary['setor_laba'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-right text-gray-700 font-medium">
                                {{ number_format($summary['setor_modal'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-right text-gray-700 font-medium">
                                {{ number_format($summary['pembulatan'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-right font-semibold text-gray-900">
                                {{ number_format($summary['saldo_akhir'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-3 text-center no-print font-sans">
                                <div class="inline-flex items-center space-x-1.5">
                                    <!-- Lihat Detail -->
                                    <a href="{{ route('harian.detail', ['tanggal' => $summary['tanggal']->format('Y-m-d')]) }}"
                                       class="text-gray-400 hover:text-[#0F6E56] transition-colors p-1.5" title="Lihat detail">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </a>

                                    @if(!empty($summary['has_activity']))
                                        <!-- Export Excel Harian -->
                                        <a href="{{ route('riwayat.export', $summary['tanggal']->format('Y-m-d')) }}"
                                           class="text-gray-400 hover:text-[#0F6E56] transition-colors p-1.5" title="Export Excel Harian ({{ $summary['tanggal']->format('d M Y') }})">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                        </a>

                                        <!-- Print -->
                                        <a href="{{ route('harian.print', ['tanggal' => $summary['tanggal']->format('Y-m-d')]) }}"
                                           target="_blank" class="text-gray-400 hover:text-[#0F6E56] transition-colors p-1.5" title="Print Laporan">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                        </a>
                                    @else
                                        <span class="text-gray-300 text-xs px-1 select-none">-</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="py-12 text-center text-slate-400 text-xs italic font-sans">
                                Belum ada laporan harian pada periode {{ $namaBulan[$bulan] }} {{ $tahun }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
