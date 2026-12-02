<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>Sertifikat Verifikasi Dokumen - Warna Abadi</title>
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Tailwind CSS Vite bundle -->
    @vite(['resources/css/app.css'])
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: white !important;
                padding: 0 !important;
            }
            .cert-card {
                box-shadow: none !important;
                border: 1px solid #cbd5e1 !important;
            }
        }
    </style>
</head>
<body class="min-h-screen py-8 px-4 sm:px-6 lg:px-8 flex flex-col justify-between">

    <div class="max-w-xl mx-auto w-full">
        <!-- Logo & Header Brand -->
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-[#fee600] p-2 shadow-xs border border-amber-300 mb-3">
                <img src="{{ asset('images/logowawawa.png') }}" alt="Warna Abadi" class="w-full h-full object-contain">
            </div>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">PT CAT WARNA ABADI</h1>
            <p class="text-xs text-slate-500 font-medium uppercase tracking-wider mt-0.5">Sistem Verifikasi Integritas Dokumen Keuangan</p>
        </div>

        <!-- Main Verification Card -->
        <div class="cert-card bg-white rounded-2xl border border-slate-200 shadow-md overflow-hidden">
            <!-- Status Banner -->
            @if(! $laporan || ! $isValidToken)
                <!-- TIDAK DITEMUKAN / TOKEN TIDAK VALID (Respon seragam anti-enumerasi) -->
                <div class="bg-red-50 border-b border-red-200 px-6 py-5 text-center">
                    <div class="w-12 h-12 mx-auto rounded-full bg-red-600 text-white flex items-center justify-center shadow-xs mb-2">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-red-600 text-white uppercase tracking-wider mb-1">
                        Peringatan: Tidak Terverifikasi
                    </span>
                    <h2 class="text-base font-bold text-red-900 mt-1">Dokumen Tidak Ditemukan atau Token Tidak Valid</h2>
                    <p class="text-xs text-red-700 mt-1 max-w-sm mx-auto">
                        Nomor identitas laporan tidak terdaftar atau tanda tangan digital tidak cocok. Pastikan dokumen fisik asli dan URL verifikasi tidak diubah.
                    </p>
                </div>
            @elseif($laporan->isClosed())
                <!-- VALID & RESMI -->
                <div class="bg-[#E1F5EE] border-b border-[#5DCAA5]/40 px-6 py-5 text-center">
                    <div class="w-12 h-12 mx-auto rounded-full bg-[#0F6E56] text-white flex items-center justify-center shadow-xs mb-2">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-[#0F6E56] text-white uppercase tracking-wider mb-1">
                        Dokumen Sah &amp; Terverifikasi
                    </span>
                    <h2 class="text-base font-bold text-[#085041] mt-1">Laporan Resmi Sesuai Server Pusat</h2>
                    <p class="text-xs text-[#0F6E56]/80 mt-1 max-w-sm mx-auto">
                        Tanda tangan kriptografi dokumen cocok dengan database Warna Abadi dan telah disahkan melalui prosedur Tutup Buku.
                    </p>
                </div>
            @else
                <!-- VALID TAPI BELUM TUTUP BUKU -->
                <div class="bg-amber-50 border-b border-amber-200 px-6 py-5 text-center">
                    <div class="w-12 h-12 mx-auto rounded-full bg-amber-500 text-white flex items-center justify-center shadow-xs mb-2">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-600 text-white uppercase tracking-wider mb-1">
                        Draf Laporan Terbuka
                    </span>
                    <h2 class="text-base font-bold text-amber-900 mt-1">Dokumen Asli Namun Belum Ditutup Buku</h2>
                    <p class="text-xs text-amber-800 mt-1 max-w-sm mx-auto">
                        Laporan ini tercatat di server namun statusnya masih berstatus draf (belum dilakukan penutupan buku oleh Kepala Toko).
                    </p>
                </div>
            @endif

            <!-- Body Sertifikat -->
            <div class="p-6 space-y-6 text-xs">
                @if($isValidToken && $laporan)
                    <!-- Metadata Identitas Dokumen -->
                    <div class="bg-slate-50 rounded-xl p-4 border border-slate-200 space-y-2">
                        <div class="flex items-center justify-between pb-2 border-b border-slate-200">
                            <span class="text-slate-500 font-medium">Nomor Referensi (Barcode):</span>
                            <span class="font-mono font-bold text-slate-800 tracking-wider text-xs">{{ $docRef }}</span>
                        </div>
                        <div class="flex items-center justify-between pb-2 border-b border-slate-200">
                            <span class="text-slate-500 font-medium">Kode Toko Cabang:</span>
                            <span class="font-bold text-slate-800">{{ $laporan->kode_toko }}</span>
                        </div>
                        <div class="flex items-center justify-between pb-2 border-b border-slate-200">
                            <span class="text-slate-500 font-medium">Tanggal Laporan:</span>
                            <span class="font-semibold text-slate-800">{{ $laporan->tanggal ? $laporan->tanggal->translatedFormat('l, d F Y') : '-' }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500 font-medium">Status Operasional:</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold uppercase {{ $laporan->isClosed() ? 'bg-emerald-100 text-[#0F6E56]' : 'bg-amber-100 text-amber-800' }}">
                                {{ $laporan->status }}
                            </span>
                        </div>
                    </div>

                    <!-- Angka Keuangan Resmi Server Pusat -->
                    <div>
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-[#0F6E56]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Ringkasan Keuangan Resmi di Server
                        </h3>
                        <div class="border border-slate-200 rounded-xl overflow-hidden divide-y divide-slate-100 bg-white">
                            <div class="flex justify-between px-3.5 py-2">
                                <span class="text-slate-600">Saldo Awal</span>
                                <span class="font-semibold text-slate-800">Rp {{ number_format($laporan->saldo_awal, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between px-3.5 py-2">
                                <span class="text-slate-600">Total Pembelian Barang</span>
                                <span class="font-semibold text-slate-800">Rp {{ number_format($totalPembelian, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between px-3.5 py-2">
                                <span class="text-slate-600">Total Penjualan Kasir</span>
                                <span class="font-semibold text-slate-800">Rp {{ number_format($totalPenjualan, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between px-3.5 py-2">
                                <span class="text-slate-600">Laba / (Rugi) Kotor Harian</span>
                                <span class="font-semibold {{ $labaRugi >= 0 ? 'text-[#0F6E56]' : 'text-red-600' }}">
                                    Rp {{ number_format($labaRugi, 0, ',', '.') }}
                                </span>
                            </div>
                            <div class="flex justify-between px-3.5 py-2">
                                <span class="text-slate-600">Setoran Kas (Laba &amp; Modal)</span>
                                <span class="font-semibold text-slate-800">Rp {{ number_format($laporan->setor_laba_mkl + $laporan->setor_modal_mkl, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between px-3.5 py-2.5 bg-slate-50 font-bold text-sm">
                                <span class="text-slate-900">Saldo Akhir Resmi Server</span>
                                <span class="text-[#0F6E56]">Rp {{ number_format($saldoAkhir, 0, ',', '.') }}</span>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-400 mt-1 italic">
                            * Bandingkan nominal di atas dengan angka yang tercetak pada lembar fisik laporan.
                        </p>
                    </div>

                    <!-- Jejak Otorisasi Petugas (Digital Signature Trail) -->
                    <div>
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-[#0F6E56]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            Jejak Otorisasi &amp; Validasi
                        </h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <!-- Otorisasi Kasir -->
                            <div class="p-3 rounded-xl border border-slate-200 bg-white space-y-1">
                                <div class="text-[11px] font-bold text-slate-800">Petugas Kasir</div>
                                <div class="text-xs font-semibold text-[#0F6E56]">{{ $laporan->kasir_verified_name ?: ($laporan->kasir_verified_at ? 'Terverifikasi' : 'Belum terverifikasi') }}</div>
                                <div class="text-[10px] text-slate-500">NIP: <span class="font-mono">{{ \App\Services\DocumentSecurityService::maskNip($laporan->kasir_verified_nip) }}</span></div>
                                <div class="text-[10px] text-slate-400">
                                    Waktu: {{ $laporan->kasir_verified_at ? $laporan->kasir_verified_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d/m/Y H:i') . ' WIB' : '-' }}
                                </div>
                            </div>

                            <!-- Otorisasi Kepala Toko -->
                            <div class="p-3 rounded-xl border border-slate-200 bg-white space-y-1">
                                <div class="text-[11px] font-bold text-slate-800">Pengesah (Kepala Toko / Deputy)</div>
                                <div class="text-xs font-semibold text-[#0F6E56]">{{ $laporan->closed_by_name ?: ($laporan->isClosed() ? 'Sudah Ditutup' : 'Belum ditutup') }}</div>
                                <div class="text-[10px] text-slate-500">NIP: <span class="font-mono">{{ \App\Services\DocumentSecurityService::maskNip($laporan->closed_by_nip) }}</span></div>
                                <div class="text-[10px] text-slate-400">
                                    Waktu: {{ $laporan->closed_at ? $laporan->closed_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d/m/Y H:i') . ' WIB' : '-' }}
                                </div>
                                @if($laporan->closing_notes)
                                    <div class="text-[10px] text-slate-500 italic mt-1">
                                        Catatan: "{{ $laporan->closing_notes }}"
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @else
                    <!-- Privasi Data Terlindungi Saat Token Tidak Valid -->
                    <div class="p-5 rounded-xl border border-slate-200 bg-slate-50 text-center space-y-2">
                        <div class="w-8 h-8 mx-auto rounded-full bg-slate-200 text-slate-500 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                        </div>
                        <h4 class="text-xs font-bold text-slate-700">Data Keuangan &amp; Otorisasi Dilindungi</h4>
                        <p class="text-[11px] text-slate-500 max-w-sm mx-auto leading-relaxed">
                            Rincian angka dan jejak otorisasi laporan tidak dapat ditampilkan karena tanda tangan digital tidak cocok atau URL verifikasi tidak lengkap.
                        </p>
                    </div>
                @endif

                <!-- Footer Informasi Keamanan Token -->
                <div class="pt-3 border-t border-slate-200 text-center text-[10px] text-slate-400 space-y-1">
                    <div>Security Token: <span class="font-mono text-slate-600 font-semibold">{{ $token ?: '(Kosong)' }}</span></div>
                    <div>Diverifikasi langsung oleh Server Pusat &bull; {{ now()->translatedFormat('d F Y H:i:s') }}</div>
                </div>
            </div>

            <!-- Tombol Aksi Bawah -->
            <div class="no-print bg-slate-50 border-t border-slate-200 px-6 py-4 flex flex-col sm:flex-row items-center justify-between gap-3">
                <button type="button" onclick="window.print()"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 border border-slate-300 rounded-lg text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 transition cursor-pointer">
                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Cetak Bukti Verifikasi
                </button>

                @auth('makelaran')
                    <a href="{{ route('harian.index', ['tanggal' => $laporan?->tanggal ? $laporan->tanggal->format('Y-m-d') : date('Y-m-d')]) }}"
                       class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-[#0F6E56] hover:bg-[#085041] text-white rounded-lg text-xs font-semibold transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                        Buka Dashboard Kasir
                    </a>
                @endauth
            </div>
        </div>

        <p class="text-center text-[11px] text-slate-400 mt-6 no-print">
            &copy; {{ date('Y') }} PT Cat Warna Abadi &bull; Sistem Makelaran Web
        </p>
    </div>

</body>
</html>
