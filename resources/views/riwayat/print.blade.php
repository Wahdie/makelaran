<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Transaksi Bulanan - {{ $namaBulan }} {{ $tahun }} - {{ $namaToko }}</title>
    {{-- logo di tab --}}
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 11px;
            color: #1e293b;
            background-color: #fff;
            padding: 20px;
            line-height: 1.4;
        }

        @page {
            size: A4 landscape;
            margin: 10mm;
        }

        @media print {
            body {
                padding: 0;
                font-size: 10px;
            }
            .no-print {
                display: none !important;
            }
            .page-break {
                page-break-after: always;
            }
            table {
                page-break-inside: auto;
            }
            tr {
                page-break-inside: avoid;
                page-break-after: auto;
            }
            thead {
                display: table-header-group;
            }
            tfoot {
                display: table-footer-group;
            }
        }

        /* Screen Toolbar */
        .toolbar {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 16px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
            transition: all 0.15s ease;
        }

        .btn-primary {
            background-color: #0F6E56;
            color: #fff;
        }

        .btn-primary:hover {
            background-color: #085041;
        }

        .btn-secondary {
            background-color: #fff;
            border-color: #cbd5e1;
            color: #334155;
        }

        .btn-secondary:hover {
            background-color: #f1f5f9;
        }

        /* Header Document */
        .header {
            border-bottom: 2px solid #0F6E56;
            padding-bottom: 12px;
            margin-bottom: 16px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .header-title h1 {
            font-size: 18px;
            font-weight: 800;
            color: #0F6E56;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .header-title p {
            font-size: 12px;
            color: #334155;
            font-weight: 600;
        }

        .header-meta {
            text-align: right;
            font-size: 10.5px;
            color: #64748b;
        }

        .header-meta strong {
            color: #0F6E56;
        }

        /* Summary Cards */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            margin-bottom: 16px;
        }

        .summary-card {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 12px;
            background-color: #f8fafc;
        }

        .summary-card.highlight {
            background-color: #E1F5EE;
            border-color: #5DCAA5;
        }

        .summary-label {
            font-size: 9.5px;
            font-weight: 600;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 3px;
        }

        .summary-card.highlight .summary-label {
            color: #085041;
        }

        .summary-val {
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
        }

        .summary-card.highlight .summary-val {
            color: #0F6E56;
        }

        .text-green {
            color: #0F6E56;
        }

        .text-red {
            color: #dc2626;
        }

        /* Table */
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5px;
            margin-bottom: 20px;
        }

        th {
            background-color: #0F6E56;
            color: #ffffff;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 7px 6px;
            border: 1px solid #0b5442;
            font-size: 9px;
            text-align: right;
        }

        th:first-child, th:last-child {
            text-align: center;
        }

        th.text-left {
            text-align: left;
        }

        td {
            padding: 5px 6px;
            border: 1px solid #cbd5e1;
            text-align: right;
            font-variant-numeric: tabular-nums;
        }

        td:first-child, td:last-child {
            text-align: center;
        }

        td.text-left {
            text-align: left;
        }

        tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        tfoot tr {
            background-color: #f1f5f9;
            font-weight: 700;
            border-top: 2px solid #0F6E56;
        }

        tfoot td {
            font-size: 10px;
            padding: 7px 6px;
            border: 1px solid #cbd5e1;
        }

        .badge-status {
            display: inline-block;
            padding: 2px 5px;
            border-radius: 3px;
            font-size: 8.5px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .badge-closed {
            background-color: #e2e8f0;
            color: #334155;
            border: 1px solid #cbd5e1;
        }

        .badge-none {
            background-color: #f8fafc;
            color: #94a3b8;
            border: 1px solid #e2e8f0;
        }

        .badge-open {
            background-color: #E1F5EE;
            color: #085041;
            border: 1px solid #5DCAA5;
        }

        /* Signature Section */
        .signatures {
            margin-top: 24px;
            display: flex;
            justify-content: flex-end;
            gap: 60px;
            padding-right: 20px;
        }

        .sign-box {
            text-align: center;
            width: 170px;
            font-size: 10.5px;
        }

        .sign-space {
            height: 55px;
        }

        .sign-name {
            font-weight: 700;
            border-bottom: 1px solid #000;
            padding-bottom: 2px;
            margin-bottom: 2px;
        }

        .sign-role {
            font-size: 9.5px;
            color: #64748b;
        }
    </style>
</head>
<body>

    <!-- Screen Toolbar (Tidak Dicetak) -->
    <div class="toolbar no-print">
        <div style="font-weight: 600; font-size: 13px; color: #0F6E56;">
            Pratinjau Cetak Rekapitulasi Makelaran — {{ $namaBulan }} {{ $tahun }}
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-primary">
                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                Cetak Sekarang
            </button>
            <button onclick="window.close()" class="btn btn-secondary">
                Tutup Tab
            </button>
        </div>
    </div>

    <!-- Header Dokumen Cetak -->
    <div class="header">
        <div class="header-title">
            <h1>Laporan Rekapitulasi Transaksi Makelaran</h1>
            <p>{{ $namaToko }} &bull; Kode Toko: {{ $kodeToko }}</p>
        </div>
        <div class="header-meta">
            <div>Periode: <strong>{{ strtoupper($namaBulan) }} {{ $tahun }}</strong></div>
            <div>Dicetak: {{ now()->translatedFormat('d F Y H:i') }} WIB</div>
            <div>Oleh: {{ $userNama }}</div>
        </div>
    </div>

    <!-- 4 Card Ringkasan Finansial Periode -->
    <div class="summary-grid">
        <div class="summary-card">
            <div class="summary-label">Total Pembelian Periode</div>
            <div class="summary-val">Rp {{ number_format($totalPembelianBulan, 0, ',', '.') }}</div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Total Penjualan Periode</div>
            <div class="summary-val">Rp {{ number_format($totalPenjualanBulan, 0, ',', '.') }}</div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Laba / Rugi Bersih Periode</div>
            <div class="summary-val {{ $totalLabaRugiBulan >= 0 ? 'text-green' : 'text-red' }}">
                Rp {{ number_format($totalLabaRugiBulan, 0, ',', '.') }}
            </div>
        </div>
        <div class="summary-card highlight">
            <div class="summary-label">Saldo Akhir Periode</div>
            <div class="summary-val">Rp {{ number_format($saldoAkhirBulan, 0, ',', '.') }}</div>
        </div>
    </div>

    <!-- Tabel Rincian Transaksi Harian (Semua Tanggal Bulan Ini) -->
    <table>
        <thead>
            <tr>
                <th style="width: 32px;">No</th>
                <th class="text-left" style="width: 78px;">Tanggal</th>
                <th class="text-left" style="width: 94px;">Kode Laporan</th>
                <th>Saldo Awal</th>
                <th>Pinjam Kasir</th>
                <th>Tambah Modal</th>
                <th>Total Beli</th>
                <th>Total Jual</th>
                <th>Laba / Rugi</th>
                <th>Setor Laba</th>
                <th>Setor Modal</th>
                <th>Pembulatan</th>
                <th>Saldo Akhir</th>
                <th style="width: 65px;">Status</th>
            </tr>
        </thead>
        <tbody>
            @php
                $totPinjam = 0;
                $totTambah = 0;
                $totBeli   = 0;
                $totJual   = 0;
                $totLaba   = 0;
                $totSetorLaba  = 0;
                $totSetorModal = 0;
                $totPembulatan = 0;
            @endphp
            @forelse($dailySummaries as $index => $item)
                @php
                    $totPinjam += $item['pinjam_kasir'];
                    $totTambah += $item['tambah_modal'];
                    $totBeli   += $item['total_beli'];
                    $totJual   += $item['total_jual'];
                    $totLaba   += $item['laba_rugi'];
                    $totSetorLaba  += $item['setor_laba'];
                    $totSetorModal += $item['setor_modal'];
                    $totPembulatan += $item['pembulatan'];
                @endphp
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td class="text-left" style="font-weight: 600;">
                        {{ \Carbon\Carbon::parse($item['tanggal'])->format('d/m/Y') }}
                        @if(empty($item['has_activity']))
                            <span style="font-size: 8px; font-weight: normal; color: #94a3b8; font-style: italic;">(Tanpa Transaksi)</span>
                        @endif
                    </td>
                    <td class="text-left" style="font-family: monospace; font-size: 9px; white-space: nowrap; color: #334155;">{{ $item['kode'] ?? '-' }}</td>
                    <td>Rp {{ number_format($item['saldo_awal'], 0, ',', '.') }}</td>
                    <td>{{ $item['pinjam_kasir'] > 0 ? 'Rp ' . number_format($item['pinjam_kasir'], 0, ',', '.') : '-' }}</td>
                    <td>{{ $item['tambah_modal'] > 0 ? 'Rp ' . number_format($item['tambah_modal'], 0, ',', '.') : '-' }}</td>
                    <td>{{ $item['total_beli'] > 0 ? 'Rp ' . number_format($item['total_beli'], 0, ',', '.') : '-' }}</td>
                    <td>{{ $item['total_jual'] > 0 ? 'Rp ' . number_format($item['total_jual'], 0, ',', '.') : '-' }}</td>
                    <td style="font-weight: 600;" class="{{ $item['laba_rugi'] > 0 ? 'text-green' : ($item['laba_rugi'] < 0 ? 'text-red' : '') }}">
                        {{ $item['laba_rugi'] != 0 ? 'Rp ' . number_format($item['laba_rugi'], 0, ',', '.') : '-' }}
                    </td>
                    <td>{{ $item['setor_laba'] > 0 ? 'Rp ' . number_format($item['setor_laba'], 0, ',', '.') : '-' }}</td>
                    <td>{{ $item['setor_modal'] > 0 ? 'Rp ' . number_format($item['setor_modal'], 0, ',', '.') : '-' }}</td>
                    <td>{{ $item['pembulatan'] != 0 ? 'Rp ' . number_format($item['pembulatan'], 0, ',', '.') : '-' }}</td>
                    <td style="font-weight: 700; color: #0F6E56;">Rp {{ number_format($item['saldo_akhir'], 0, ',', '.') }}</td>
                    <td>
                        @if(($item['status'] ?? 'open') === 'closed')
                            <span class="badge-status badge-closed">Tutup</span>
                        @elseif(($item['status'] ?? '') === 'no_activity' || empty($item['has_activity']))
                            <span class="badge-status badge-none">-</span>
                        @else
                            <span class="badge-status badge-open">Open</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="14" style="text-align: center; padding: 20px; color: #64748b;">
                        Belum ada data transaksi harian untuk periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if(count($dailySummaries) > 0)
            <tfoot>
                <tr>
                    <td colspan="3" class="text-left" style="font-weight: 800;">TOTAL BULANAN</td>
                    <td>-</td>
                    <td>{{ $totPinjam > 0 ? 'Rp ' . number_format($totPinjam, 0, ',', '.') : '-' }}</td>
                    <td>{{ $totTambah > 0 ? 'Rp ' . number_format($totTambah, 0, ',', '.') : '-' }}</td>
                    <td>Rp {{ number_format($totBeli, 0, ',', '.') }}</td>
                    <td>Rp {{ number_format($totJual, 0, ',', '.') }}</td>
                    <td class="{{ $totLaba >= 0 ? 'text-green' : 'text-red' }}" style="font-weight: 800;">
                        Rp {{ number_format($totLaba, 0, ',', '.') }}
                    </td>
                    <td>{{ $totSetorLaba > 0 ? 'Rp ' . number_format($totSetorLaba, 0, ',', '.') : '-' }}</td>
                    <td>{{ $totSetorModal > 0 ? 'Rp ' . number_format($totSetorModal, 0, ',', '.') : '-' }}</td>
                    <td>{{ $totPembulatan != 0 ? 'Rp ' . number_format($totPembulatan, 0, ',', '.') : '-' }}</td>
                    <td style="font-weight: 800; color: #0F6E56;">Rp {{ number_format($saldoAkhirBulan, 0, ',', '.') }}</td>
                    <td>-</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <!-- Tanda Tangan & Pengesahan Dokumen -->
    <div class="signatures">
        <div class="sign-box">
            <div>Dibuat Oleh,</div>
            <div class="sign-space"></div>
            <div class="sign-name">( .................................... )</div>
            <div class="sign-role">Kasir / Petugas Toko</div>
        </div>
        <div class="sign-box">
            <div>Mengetahui & Menyetujui,</div>
            <div class="sign-space"></div>
            <div class="sign-name">( .................................... )</div>
            <div class="sign-role">Kepala Toko</div>
        </div>
    </div>

    <!-- Script Cetak Otomatis -->
    <script>
        window.addEventListener('load', function() {
            // Berikan jeda sejenak untuk rendering layout
            setTimeout(function() {
                window.print();
            }, 300);
        });
    </script>
</body>
</html>
