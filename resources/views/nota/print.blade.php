<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nota Penjualan - {{ $nota->kode_nota }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <style>
        :root {
            --receipt-width: 80mm;
            --receipt-content-width: 72mm;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            color: #000;
            background-color: #fff;
            width: var(--receipt-width);
            max-width: 100%;
            margin: 0 auto;
            padding: 12px 8px;
            line-height: 1.5;
        }

        @page {
            size: 80mm auto;
            margin: 2mm;
        }

        @media print {
            body {
                width: var(--receipt-content-width);
                max-width: var(--receipt-content-width);
                margin: 0 auto;
                padding: 2mm;
                font-size: 11px;
                line-height: 1.45;
                color: #000;
                background: #fff;
            }

            .no-print {
                display: none !important;
            }
        }

        .toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 8px 10px;
            margin-bottom: 14px;
            background-color: #f4f4f5;
            border: 1px solid #d4d4d8;
            border-radius: 6px;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            font-size: 12px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 6px 12px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid transparent;
            text-decoration: none;
        }

        .btn-primary {
            background-color: #0F6E56;
            color: #fff;
        }

        .btn-secondary {
            background-color: #fff;
            border-color: #d4d4d8;
            color: #27272a;
        }

        .header {
            text-align: center;
            margin-bottom: 14px;
        }

        .store-name {
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin-bottom: 3px;
        }

        .store-line {
            font-size: 11px;
            margin-top: 2px;
        }

        .doc-title {
            text-align: center;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin-top: 4px;
            margin-bottom: 4px;
        }

        .reprint-line {
            text-align: center;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 0.8px;
            margin-top: 2px;
            margin-bottom: 8px;
        }

        .divider {
            border-top: 1px dashed #000;
            margin: 10px 0;
        }

        .kv-row {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 8px;
            font-size: 11.5px;
            margin-bottom: 3px;
        }

        .kv-row:last-child {
            margin-bottom: 0;
        }

        .kv-label {
            white-space: nowrap;
        }

        .kv-value {
            text-align: right;
            word-break: break-word;
        }

        .item-block {
            margin-bottom: 8px;
        }

        .item-block:last-child {
            margin-bottom: 0;
        }

        .item-name {
            font-size: 11.5px;
            font-weight: bold;
            word-break: break-word;
            margin-bottom: 2px;
        }

        .item-detail {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            font-size: 11.5px;
        }

        .item-diskon {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            font-size: 11px;
            margin-top: 1px;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            font-size: 12px;
            margin-bottom: 3px;
        }

        .total-row:last-child {
            margin-bottom: 0;
        }

        .total-row.grand {
            font-weight: bold;
        }

        .signature-space {
            height: 15mm;
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button type="button" onclick="window.close()" class="btn btn-secondary">Tutup</button>
        <button type="button" onclick="window.print()" class="btn btn-primary">Cetak Nota</button>
    </div>

    <div class="header">
        <div class="store-name">{{ $storeHeader['nama_toko'] }}</div>
        @if(!empty($storeHeader['alamat_line1']))
            <div class="store-line">{{ $storeHeader['alamat_line1'] }}</div>
        @endif
        @if(!empty($storeHeader['alamat_line2']))
            <div class="store-line">{{ $storeHeader['alamat_line2'] }}</div>
        @endif
        @if(!empty($storeHeader['phone']))
            <div class="store-line">Phone: {{ $storeHeader['phone'] }}</div>
        @endif
        @if(!empty($storeHeader['wa']))
            <div class="store-line">WA: {{ $storeHeader['wa'] }}</div>
        @endif
    </div>

    <div class="doc-title">NOTA PENJUALAN</div>
    @if($isReprint)
        <div class="reprint-line">** REPRINT **</div>
    @endif

    <div class="divider"></div>

    <div class="meta-section">
        <div class="kv-row">
            <span class="kv-label">No Nota</span>
            <span class="kv-value">{{ $nota->kode_nota }}</span>
        </div>
        <div class="kv-row">
            <span class="kv-label">Tanggal</span>
            <span class="kv-value">{{ $tanggalFormatted }}</span>
        </div>
        <div class="kv-row">
            <span class="kv-label">Jam</span>
            <span class="kv-value">{{ $jamFormatted }}</span>
        </div>
        <div class="kv-row">
            <span class="kv-label">Kasir</span>
            <span class="kv-value">{{ $nota->kasir ?: '-' }}</span>
        </div>
        <div class="kv-row">
            <span class="kv-label">Sales</span>
            <span class="kv-value">{{ $nota->sales ?: '-' }}</span>
        </div>
    </div>

    <div class="divider"></div>

    <div class="items-section">
        @foreach($nota->items as $item)
            @php
                $kode = trim((string) ($item->kode_barang ?? ''));
                $itemTitle = $kode !== '' ? "{$kode} {$item->nama_barang}" : (string) $item->nama_barang;
                $qtyStr = rtrim(rtrim(number_format((float) $item->qty, 2, ',', '.'), '0'), ',');
                $hargaStr = number_format((float) $item->harga_satuan, 0, ',', '.');
                $subtotalStr = number_format((float) $item->total, 0, ',', '.');
                $diskonVal = (float) ($item->diskon ?? 0);
            @endphp
            <div class="item-block">
                <div class="item-name">{{ $itemTitle }}</div>
                <div class="item-detail">
                    <span>{{ $qtyStr }} x {{ $hargaStr }}</span>
                    <span>{{ $subtotalStr }}</span>
                </div>
                @if($diskonVal > 0)
                    <div class="item-diskon">
                        <span>Diskon</span>
                        <span>-{{ number_format($diskonVal, 0, ',', '.') }}</span>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="divider"></div>

    <div class="totals-section">
        <div class="total-row grand">
            <span>Total</span>
            <span>{{ number_format($totalNota, 0, ',', '.') }}</span>
        </div>
        <div class="total-row">
            <span>Dibayar</span>
            <span>{{ number_format((float) $nota->bayar_nominal, 0, ',', '.') }}</span>
        </div>
        <div class="total-row">
            <span>Kembalian</span>
            <span>{{ number_format((float) $nota->kembalian, 0, ',', '.') }}</span>
        </div>
    </div>

    <div class="signature-space"></div>
    <div class="divider"></div>

    <script>
        window.addEventListener('DOMContentLoaded', function() {
            setTimeout(function() {
                window.print();
            }, 300);
        });
    </script>
</body>
</html>
