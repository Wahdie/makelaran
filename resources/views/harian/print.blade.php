<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk Laporan Makelaran - {{ $tanggal }}</title>
    {{-- logo di tab (background kuning) --}}
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Courier New', Courier, monospace;
            font-size: 11px;
            color: #000;
            background-color: #fff;
            max-width: 270px;
            margin: 0 auto;
            padding: 10px 6px;
            line-height: 1.35;
        }

        @page {
            size: 76mm auto;
            margin: 0;
        }

        @media print {
            body {
                margin: 0 auto;
                padding: 2mm 3mm;
                font-family: 'Courier New', Courier, monospace;
                font-size: 11px;
                color: #000;
                width: 65mm;
                max-width: 65mm;
            }
            .no-print {
                display: none !important;
            }
            .page-break {
                page-break-after: always;
            }
        }

        /* Screen toolbar */
        .toolbar {
            background-color: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 8px 10px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 12px;
        }

        .btn {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
        }

        .btn-primary {
            background-color: #0F6E56;
            color: #fff;
        }

        .btn-secondary {
            background-color: #fff;
            border-color: #cbd5e1;
            color: #334155;
        }

        /* Receipt elements */
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }
        .uppercase { text-transform: uppercase; }

        .header-title {
            font-size: 16px;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            letter-spacing: 0.5px;
            margin-bottom: 3px;
        }

        .header-sub {
            text-align: center;
            font-size: 11px;
            margin-bottom: 2px;
        }

        .dashed-line {
            border-top: 1px dashed #000;
            margin: 7px 0;
            height: 0;
        }

        .meta-row {
            display: flex;
            justify-content: space-between;
            font-size: 10px;
            margin-bottom: 2px;
        }

        .section-header {
            font-weight: bold;
            margin: 6px 0 4px 0;
            font-size: 11px;
        }

        .item-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 2.5px;
        }

        .item-row .label {
            flex: 1;
            padding-right: 6px;
            word-break: break-word;
        }

        .item-row .val {
            white-space: nowrap;
            text-align: right;
        }

        .item-row.indent .label {
            padding-left: 8px;
        }

        .box-saldo {
            border: 1.5px solid #000;
            padding: 8px 6px;
            margin: 10px 0;
            text-align: center;
        }

        .box-saldo .label {
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .box-saldo .nominal {
            font-size: 18px;
            font-weight: bold;
        }

        .footer {
            text-align: center;
            font-size: 9.5px;
            color: #111;
            margin-top: 12px;
            line-height: 1.4;
        }
    </style>
</head>
<body>

    <!-- Toolbar Layar (Tidak ikut ter-print) -->
    <div class="toolbar no-print">
        <span style="color: #475569;">Struk Kasir</span>
        <div style="display: flex; gap: 6px;">
            <button type="button" onclick="window.print()" class="btn btn-primary">Cetak (Print)</button>
            <button type="button" onclick="window.close()" class="btn btn-secondary">Tutup</button>
        </div>
    </div>

    <!-- [HEADER — center] -->
    <div class="header-title">LAPORAN MAKELARAN HARIAN</div>
    <div class="header-sub font-bold">{{ $namaToko }}</div>
    <div class="header-sub">{{ $kodeTokoStr }} &middot; {{ $tanggalObj->locale('id')->translatedFormat('d F Y') }}</div>

    <div class="dashed-line"></div>

    <!-- [META] -->
    <div class="meta-row">
        <span>Dicetak: {{ now()->format('d/m/Y H:i:s') }}</span>
        <span>Hal. 1/1</span>
    </div>

    <div class="dashed-line"></div>

    <!-- [SECTION: MODAL AWAL] -->
    <div class="section-header">&boxh;&boxh;&boxh; MODAL AWAL &boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;</div>
    <div class="item-row">
        <span class="label">Saldo awal</span>
        <span class="val">Rp {{ number_format($laporan->saldo_awal, 0, ',', '.') }}</span>
    </div>
    <div class="item-row">
        <span class="label">Pinjam modal kasir</span>
        <span class="val">Rp {{ number_format($laporan->pinjam_modal_kasir, 0, ',', '.') }}</span>
    </div>
    <div class="item-row">
        <span class="label">Tambahan modal</span>
        <span class="val">Rp {{ number_format($laporan->tambahan_modal, 0, ',', '.') }}</span>
    </div>

    <div class="dashed-line"></div>

    <!-- [SECTION: PEMBELIAN] -->
    <div class="section-header">&boxh;&boxh;&boxh; PEMBELIAN ({{ count($pembelianList) }} entri) &boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;</div>
    @forelse($pembelianList as $beli)
        <div class="item-row indent">
            <span class="label">{{ $beli->nama_supplier }}{{ $beli->keterangan ? ' ('.$beli->keterangan.')' : '' }}</span>
            <span class="val">Rp {{ number_format($beli->harga_total, 0, ',', '.') }}</span>
        </div>
    @empty
        <div class="item-row indent" style="color: #555;">
            <span class="label">(Tidak ada entri pembelian)</span>
            <span class="val">Rp 0</span>
        </div>
    @endforelse
    <div class="item-row font-bold" style="margin-top: 3px;">
        <span class="label">Total pembelian</span>
        <span class="val">Rp {{ number_format($totalPembelian, 0, ',', '.') }}</span>
    </div>

    <div class="dashed-line"></div>

    <!-- [SECTION: PENJUALAN] -->
    <div class="section-header">&boxh;&boxh;&boxh; PENJUALAN ({{ count($notaList) }} nota) &boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;</div>
    @forelse($notaList as $nota)
        <div class="item-row indent">
            <span class="label">{{ $nota->kode_nota }} &middot; {{ count($nota->items) }} item [{{ ucfirst($nota->status) }}]</span>
            <span class="val">Rp {{ number_format($nota->items->sum('total'), 0, ',', '.') }}</span>
        </div>
    @empty
        <div class="item-row indent" style="color: #555;">
            <span class="label">(Tidak ada nota penjualan)</span>
            <span class="val">Rp 0</span>
        </div>
    @endforelse
    <div class="item-row font-bold" style="margin-top: 3px;">
        <span class="label">Total penjualan</span>
        <span class="val">Rp {{ number_format($totalPenjualan, 0, ',', '.') }}</span>
    </div>

    <div class="dashed-line"></div>

    <!-- [SECTION: RINGKASAN KEUANGAN] -->
    <div class="section-header">&boxh;&boxh;&boxh; RINGKASAN KEUANGAN &boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;&boxh;</div>
    <div class="item-row">
        <span class="label">Laba penjualan</span>
        <span class="val">Rp {{ number_format($labaPenjualan, 0, ',', '.') }}</span>
    </div>
    <div class="item-row">
        <span class="label">Rugi penjualan</span>
        <span class="val">Rp {{ number_format($rugiPenjualan, 0, ',', '.') }}</span>
    </div>
    <div class="item-row">
        <span class="label">Total laba/rugi bulan</span>
        <span class="val">Rp {{ number_format($totalLabaRugiBulanIni, 0, ',', '.') }}</span>
    </div>
    <div class="item-row">
        <span class="label">Setor laba makelar</span>
        <span class="val">Rp {{ number_format($laporan->setor_laba_mkl, 0, ',', '.') }}</span>
    </div>
    <div class="item-row">
        <span class="label">Setor modal makelar</span>
        <span class="val">Rp {{ number_format($laporan->setor_modal_mkl, 0, ',', '.') }}</span>
    </div>
    <div class="item-row">
        <span class="label">Pembulatan</span>
        <span class="val">Rp {{ number_format($laporan->pembulatan, 0, ',', '.') }}</span>
    </div>

    <!-- [SALDO AKHIR — box dengan border] -->
    <div class="box-saldo">
        <div class="label">SALDO AKHIR LAPORAN HARIAN</div>
        <div class="nominal">Rp {{ number_format($saldoAkhir, 0, ',', '.') }}</div>
    </div>

    <!-- [FOOTER — center, kecil] -->
    <div class="footer">
        <div>Dicetak otomatis oleh sistem.</div>
        <div>Warna Abadi &middot; Sistem Makelaran Web</div>
    </div>

    <script>
        window.addEventListener('DOMContentLoaded', () => {
            setTimeout(() => {
                window.print();
            }, 300);
        });
    </script>
</body>
</html>
