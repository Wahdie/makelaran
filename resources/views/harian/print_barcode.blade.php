<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Barcode & Otorisasi - {{ $tanggal }}</title>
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
            gap: 6px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 12px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 6px 12px;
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

        .btn-verify {
            background-color: #0284c7;
            color: #fff;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .font-bold { font-weight: bold; }
        .uppercase { text-transform: uppercase; }

        .header-title {
            font-size: 15px;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }

        .header-sub {
            text-align: center;
            font-size: 10px;
            color: #222;
            margin-bottom: 4px;
        }

        .double-line {
            border-top: 2px solid #000;
            margin: 6px 0;
        }

        .dashed-line {
            border-top: 1px dashed #000;
            margin: 6px 0;
        }

        /* QR Code (Barcode Scan HP) Box Utama */
        .qr-main-box {
            text-align: center;
            padding: 8px 4px 6px;
            margin: 6px 0;
            background: #fff;
        }

        .qr-container-wrap {
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 6px auto;
        }

        #qrcode {
            display: inline-block;
            padding: 8px;
            background: #ffffff;
            border: 1px solid #eee;
        }

        #qrcode img {
            display: block !important;
            margin: 0 auto !important;
        }

        #qrcode canvas {
            display: none !important;
        }

        .qr-caption {
            font-size: 9.5px;
            font-weight: bold;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: #000;
        }

        .barcode-ref {
            font-family: 'Courier New', Courier, monospace;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 2px;
            text-align: center;
            margin-top: 3px;
        }

        .meta-grid {
            margin: 6px 0;
            font-size: 10px;
        }

        .meta-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 2px;
        }

        .meta-row .label {
            color: #444;
        }

        .meta-row .val {
            font-weight: bold;
        }

        /* Box Saldo Akhir */
        .box-saldo {
            border: 1.5px solid #000;
            padding: 6px 8px;
            margin: 6px 0;
            text-align: center;
            background: #fafafa;
        }

        .box-saldo .label {
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }

        .box-saldo .nominal {
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 0.5px;
        }

        /* Section Otorisasi */
        .section-header {
            font-weight: bold;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 6px 0 4px 0;
        }

        .audit-box {
            border: 1px solid #000;
            padding: 6px 8px;
            margin: 4px 0 6px 0;
            font-size: 9px;
            line-height: 1.35;
            background: #fff;
        }

        .audit-item {
            margin-bottom: 5px;
            padding-bottom: 4px;
            border-bottom: 1px dashed #aaa;
        }

        .audit-item:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }

        .audit-role {
            font-weight: bold;
            text-transform: uppercase;
            font-size: 9.5px;
        }

        .token-info {
            text-align: center;
            font-size: 8.5px;
            font-weight: bold;
            color: #333;
            letter-spacing: 0.5px;
            margin: 6px 0 2px;
        }

        .footer {
            text-align: center;
            font-size: 8px;
            color: #666;
            margin-top: 4px;
            line-height: 1.3;
        }
    </style>
</head>
<body>

    <!-- TOOLBAR (Hanya Tampil di Layar Browser) -->
    <div class="toolbar no-print">
        <a href="{{ route('harian.index', ['tanggal' => $tanggal]) }}" class="btn btn-secondary">
            &larr; Kembali
        </a>
        <div style="display: flex; gap: 4px;">
            <a href="{{ $verificationUrl }}" target="_blank" class="btn btn-verify" title="Uji keaslian di portal online">
                Buka Link Scan HP
            </a>
            <button onclick="window.print()" class="btn btn-primary">
                Cetak Sekarang
            </button>
        </div>
    </div>

    <!-- HEADER STRUK -->
    <div class="header-title">WARNA ABADI</div>
    <div class="header-sub">BUKTI PENGESAHAN DOKUMEN RESMI</div>
    <div class="header-sub font-bold">{{ $namaToko }} ({{ $kodeTokoStr }})</div>

    <div class="double-line"></div>

    <!-- BARCODE SCAN HP (QR CODE DARI VENDOR RESMI) -->
    <div class="qr-main-box">
        <div class="qr-caption">BARCODE SCAN HP (VERIFIKASI)</div>
        <div class="qr-container-wrap">
            <div id="qrcode"></div>
        </div>
        <div style="font-size: 8.5px; color: #444; margin-top: 3px;">
            Arahkan kamera HP ke barcode kotak di atas untuk membuka link verifikasi
        </div>
    </div>

    <div class="dashed-line"></div>

    <!-- METADATA DOKUMEN -->
    <div class="meta-grid">
        <div class="meta-row">
            <span class="label">Tanggal Laporan</span>
            <span class="val">{{ $tanggalObj->translatedFormat('d F Y') }}</span>
        </div>
        <div class="meta-row">
            <span class="label">Kode Toko</span>
            <span class="val">{{ $kodeToko }}</span>
        </div>
        <div class="meta-row">
            <span class="label">Status Tutup Buku</span>
            <span class="val uppercase font-bold">{{ $laporan->status }}</span>
        </div>
    </div>

    <!-- SALDO AKHIR LAPORAN (ANGKA VALIDASI) -->
    <div class="box-saldo">
        <div class="label">SALDO AKHIR TERCATAT RESMI</div>
        <div class="nominal">Rp {{ number_format($saldoAkhir, 0, ',', '.') }}</div>
    </div>

    <div class="dashed-line"></div>

    <!-- JEJAK OTORISASI DIGITAL -->
    <div class="section-header">&boxh;&boxh;&boxh; JEJAK OTORISASI DIGITAL &boxh;&boxh;&boxh;</div>
    <div class="audit-box">
        <!-- Kasir -->
        <div class="audit-item">
            <div class="audit-role">Petugas Kasir:</div>
            <div><strong>{{ $laporan->kasir_verified_name ?: ($laporan->kasir_verified_at ? 'Terverifikasi' : 'Belum verifikasi') }}</strong></div>
            <div>NIP: {{ \App\Services\DocumentSecurityService::maskNip($laporan->kasir_verified_nip) }}</div>
            <div>Waktu: {{ $laporan->kasir_verified_at ? $laporan->kasir_verified_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : '-' }}</div>
        </div>

        <!-- Kepala Toko / Penutup Buku -->
        <div class="audit-item">
            <div class="audit-role">Penutup Buku / Kepala Toko:</div>
            <div><strong>{{ $laporan->closed_by_name ?: ($laporan->isClosed() ? 'Sudah Ditutup' : 'Belum ditutup') }}</strong></div>
            <div>NIP: {{ \App\Services\DocumentSecurityService::maskNip($laporan->closed_by_nip) }}</div>
            <div>Waktu: {{ $laporan->closed_at ? $laporan->closed_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : '-' }}</div>
            @if($laporan->closing_notes)
                <div style="font-style: italic; color: #333; margin-top: 2px;">Catatan: "{{ $laporan->closing_notes }}"</div>
            @endif
        </div>
    </div>

    <!-- TOKEN KEAMANAN -->
    {{-- <div class="token-info">
        TOKEN: {{ $token }}
    </div> --}}

    <!-- FOOTER -->
    <div class="footer">
        <div>Dokumen sah berperekat digital &bull; PT Cat Warna Abadi</div>
        <div>Dicetak pada: {{ now()->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i:s') }} WIB</div>
    </div>

    <!-- Script Vendor QRCode.js (David Shim) Standar & Teruji -->
    <script src="{{ asset('vendor/qrcode/qrcode.min.js') }}"></script>
    <script>
        window.addEventListener('DOMContentLoaded', function() {
            var qrElem = document.getElementById("qrcode");
            if (qrElem && typeof QRCode !== 'undefined') {
                qrElem.innerHTML = '';
                new QRCode(qrElem, {
                    text: @json($verificationUrl),
                    width: 150,
                    height: 150,
                    colorDark: "#000000",
                    colorLight: "#ffffff",
                    correctLevel: QRCode.CorrectLevel.M
                });
            }

            // Beri jeda 450ms agar browser selesai merender gambar base64 sebelum dialog cetak terbuka
            setTimeout(function() {
                window.print();
            }, 450);
        });
    </script>
</body>
</html>
