@extends('layouts.app')

@section('content')
<div class="space-y-6">

    <!-- Top Navigation / Breadcrumb & Header -->
    <div class="no-print">
        <div class="flex items-center space-x-2 text-xs font-medium text-gray-500 mb-2">
            <a href="{{ route('riwayat.index', ['bulan' => \Carbon\Carbon::parse($tanggalParsed)->month, 'tahun' => \Carbon\Carbon::parse($tanggalParsed)->year]) }}"
               class="hover:text-[#0F6E56] transition inline-flex items-center gap-1">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali ke Rekap &amp; Riwayat
            </a>
            <span>/</span>
            <span class="text-gray-800">Detail Harian</span>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-2 border-b border-gray-200">
            <div>
                <h1 class="text-xl font-bold text-gray-900 tracking-tight">Detail Transaksi Harian</h1>
                <p class="text-xs text-gray-500 mt-0.5">
                    {{ \Carbon\Carbon::parse($tanggalParsed)->isoFormat('dddd, D MMMM Y') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <!-- Status Badge Tutup Buku -->
                @if($laporan->isClosed())
                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-medium bg-red-50 text-red-700 border border-red-200"
                          title="Ditutup oleh {{ $laporan->closed_by_name ?? $laporan->closed_by_nip }} pada {{ $laporan->closed_at ? $laporan->closed_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : '-' }}">
                        <span class="w-1.5 h-1.5 rounded-full bg-red-500 mr-1.5"></span>
                        TUTUP BUKU
                    </span>
                @else
                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-medium bg-[#E1F5EE] text-[#0F6E56] border border-[#5DCAA5]">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#0F6E56] mr-1.5"></span>
                        BUKU TERBUKA
                    </span>
                @endif

                <!-- Store Badge -->
                <div class="text-xs font-medium text-gray-800 bg-white border border-gray-300 px-3 py-1 rounded-md">
                    {{ $laporan->kode_toko ?? session('kode_toko') }} {{ session('store_call') }}
                </div>

                <!-- Buka di Mode Harian / Edit -->
                <a href="{{ route('harian.index', ['tanggal' => $tanggalParsed]) }}"
                   class="bg-[#0F6E56] hover:bg-[#085041] text-white px-3 py-1 rounded-md text-xs font-medium transition inline-flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                    Mode Edit Harian
                </a>

                <!-- Export Excel Harian -->
                <a href="{{ route('riwayat.export', $tanggalParsed) }}"
                   class="bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 px-3 py-1 rounded-md text-xs font-medium transition inline-flex items-center gap-1.5"
                   title="Download transaksi tanggal ini ke Excel">
                    <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Export Excel Harian
                </a>

                <!-- Print -->
                <button type="button" onclick="window.open('/harian/print?tanggal={{ $tanggalParsed }}', '_blank')"
                        class="bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 px-3 py-1 rounded-md text-xs font-medium transition inline-flex items-center gap-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Print
                </button>
            </div>
        </div>
    </div>

    <!-- Ringkasan Singkat (4 KPI Card) -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <!-- Saldo Awal -->
        <div class="bg-white border border-gray-200 rounded-md p-3.5 shadow-sm">
            <div class="text-[11px] font-medium text-gray-500 uppercase tracking-wider mb-1">
                Saldo Awal
            </div>
            <div class="text-lg font-semibold text-gray-900 tabular-nums">
                Rp {{ number_format($laporan->saldo_awal, 0, ',', '.') }}
            </div>
        </div>

        <!-- Total Beli -->
        <div class="bg-white border border-gray-200 rounded-md p-3.5 shadow-sm">
            <div class="text-[11px] font-medium text-gray-500 uppercase tracking-wider mb-1">
                Total Pembelian
            </div>
            <div class="text-lg font-semibold text-gray-900 tabular-nums">
                Rp {{ number_format($totalPembelian, 0, ',', '.') }}
            </div>
        </div>

        <!-- Total Jual -->
        <div class="bg-white border border-gray-200 rounded-md p-3.5 shadow-sm">
            <div class="text-[11px] font-medium text-gray-500 uppercase tracking-wider mb-1">
                Total Penjualan
            </div>
            <div class="text-lg font-semibold text-gray-900 tabular-nums">
                Rp {{ number_format($totalPenjualan, 0, ',', '.') }}
            </div>
        </div>

        <!-- Saldo Akhir -->
        <div class="bg-[#E1F5EE] border border-[#5DCAA5] rounded-md p-3.5 shadow-sm">
            <div class="text-[11px] font-medium text-[#085041] uppercase tracking-wider mb-1">
                Saldo Akhir
            </div>
            <div class="text-lg font-semibold {{ $saldoAkhir < 0 ? 'text-red-600' : 'text-[#0F6E56]' }} tabular-nums">
                Rp {{ number_format($saldoAkhir, 0, ',', '.') }}
            </div>
        </div>
    </div>

    <!-- Grid Dua Kolom: Tabel Pembelian & Tabel Penjualan -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <!-- Kolom Kiri: Tabel Pembelian -->
        <div class="bg-white border border-gray-200 rounded-md shadow-sm flex flex-col overflow-hidden">
            <div class="px-4 py-3 flex items-center justify-between border-b border-gray-200 bg-white">
                <div class="flex items-center space-x-2">
                    <span class="font-medium text-sm text-gray-900">Rincian Pembelian</span>
                    <span class="bg-gray-100 text-gray-600 text-xs px-2 py-0.5 rounded font-medium">
                        {{ $laporan->pembelian->count() }} entri
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto flex-1 max-h-[420px] overflow-y-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="bg-[#0F6E56] text-white font-medium uppercase tracking-wider sticky top-0 z-10">
                        <tr>
                            <th class="py-2.5 px-3 w-10 text-center">NO</th>
                            <th class="py-2.5 px-3">SUPPLIER</th>
                            <th class="py-2.5 px-3">KETERANGAN</th>
                            <th class="py-2.5 px-3 text-right">TOTAL</th>
                            <th class="py-2.5 px-3 text-center w-16">BUKTI</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white tabular-nums">
                        @forelse($laporan->pembelian as $index => $item)
                            <tr class="hover:bg-gray-50 border-b border-gray-100 transition">
                                <td class="py-2.5 px-3 text-center text-gray-500 font-medium">{{ $index + 1 }}</td>
                                <td class="py-2.5 px-3 font-medium text-gray-900">
                                    {{ $item->nama_supplier }}
                                </td>
                                <td class="py-2.5 px-3 text-gray-600">
                                    {{ $item->keterangan ?: '-' }}
                                </td>
                                <td class="py-2.5 px-3 text-right font-medium text-gray-900">
                                    Rp {{ number_format($item->harga_total, 0, ',', '.') }}
                                </td>
                                <td class="py-2.5 px-3 text-center no-print">
                                    @if($item->attachment_path)
                                        <button type="button"
                                                onclick="openAttachmentModal('{{ route('pembelian.attachment', $item->id) }}', '{{ strtolower(pathinfo($item->attachment_path, PATHINFO_EXTENSION)) }}', '{{ addslashes($item->nama_supplier) }}')"
                                                class="border border-gray-300 hover:bg-gray-50 text-gray-700 px-2 py-0.5 rounded text-xs font-medium transition cursor-pointer" title="Lihat Lampiran">
                                            Lihat
                                        </button>
                                    @else
                                        <span class="text-gray-300">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-gray-400 italic">
                                    Tidak ada transaksi pembelian pada tanggal ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50 border-t border-gray-200">
                        <tr>
                            <td colspan="3" class="py-2.5 px-3 font-medium text-gray-700 uppercase text-xs">
                                Total Pembelian
                            </td>
                            <td class="py-2.5 px-3 text-right font-semibold text-gray-900 text-sm tabular-nums">
                                Rp {{ number_format($totalPembelian, 0, ',', '.') }}
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Kolom Kanan: Tabel Penjualan (Nota) -->
        <div class="bg-white border border-gray-200 rounded-md shadow-sm flex flex-col overflow-hidden">
            <div class="px-4 py-3 flex items-center justify-between border-b border-gray-200 bg-white">
                <div class="flex items-center space-x-2">
                    <span class="font-medium text-sm text-gray-900">Daftar Nota Penjualan</span>
                    <span class="bg-gray-100 text-gray-600 text-xs px-2 py-0.5 rounded font-medium">
                        {{ $laporan->notaPenjualan->count() }} nota
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto flex-1 max-h-[420px] overflow-y-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="bg-[#0F6E56] text-white font-medium uppercase tracking-wider sticky top-0 z-10">
                        <tr>
                            <th class="py-2.5 px-3 w-10 text-center">NO</th>
                            <th class="py-2.5 px-3">KODE NOTA</th>
                            <th class="py-2.5 px-3 text-center">JML ITEM</th>
                            <th class="py-2.5 px-3 text-right">TOTAL</th>
                            <th class="py-2.5 px-3 text-center w-24">STATUS</th>
                            <th class="py-2.5 px-3 text-center w-16 no-print">AKSI</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white tabular-nums">
                        @forelse($laporan->notaPenjualan as $index => $nota)
                            <tr class="hover:bg-gray-50 border-b border-gray-100 transition">
                                <td class="py-2.5 px-3 text-center text-gray-500 font-medium">
                                    {{ $index + 1 }}
                                </td>
                                <td class="py-2.5 px-3 font-medium text-gray-900">
                                    {{ $nota->kode_nota }}
                                </td>
                                <td class="py-2.5 px-3 text-center text-gray-600">
                                    {{ $nota->items->count() }} item
                                </td>
                                <td class="py-2.5 px-3 text-right font-medium text-gray-900">
                                    Rp {{ number_format($nota->total, 0, ',', '.') }}
                                </td>
                                <td class="py-2.5 px-3 text-center">
                                    @if($nota->status === 'approved')
                                        <span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-[#E1F5EE] text-[#0F6E56] border border-[#5DCAA5]">
                                            Approved
                                        </span>
                                    @else
                                        <span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-[#FEF3C7] text-[#92400E] border border-[#FCD34D]">
                                            Pending
                                        </span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-center no-print">
                                    <button type="button" onclick="openDetailNota({{ $nota->id }})"
                                            class="border border-gray-300 hover:bg-gray-50 text-gray-700 px-2 py-0.5 rounded text-xs font-medium transition cursor-pointer">
                                        Detail
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-8 text-center text-gray-400 italic">
                                    Tidak ada nota penjualan pada tanggal ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50 border-t border-gray-200">
                        <tr>
                            <td colspan="3" class="py-2.5 px-3 font-medium text-gray-700 uppercase text-xs">
                                Total Penjualan
                            </td>
                            <td class="py-2.5 px-3 text-right font-semibold text-gray-900 text-sm tabular-nums">
                                Rp {{ number_format($totalPenjualan, 0, ',', '.') }}
                            </td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

    </div>

    <!-- Panel Ringkasan Keuangan Harian (1 Kolom Penuh) -->
    <div class="bg-white border border-gray-200 rounded-md shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-200 bg-white">
            <h3 class="text-xs font-medium text-gray-500 uppercase tracking-wide">
                RINGKASAN KEUANGAN
            </h3>
        </div>

        <div class="flex flex-col">
            <!-- 1. Rugi Penjualan -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Rugi Penjualan</span>
                <span class="text-sm font-medium {{ $rugiPenjualan > 0 ? 'text-red-600' : 'text-gray-400' }} tabular-nums">
                    Rp {{ number_format($rugiPenjualan, 0, ',', '.') }}
                </span>
            </div>

            <!-- 2. Laba Penjualan -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Laba Penjualan</span>
                <span class="text-sm font-medium {{ $labaPenjualan > 0 ? 'text-[#0F6E56]' : 'text-gray-400' }} tabular-nums">
                    Rp {{ number_format($labaPenjualan, 0, ',', '.') }}
                </span>
            </div>

            <!-- 3. Total Laba/Rugi Bulan Ini -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Total Laba/Rugi Bulan Ini</span>
                <span class="text-sm font-medium {{ $totalLabaRugiBulan > 0 ? 'text-[#0F6E56]' : ($totalLabaRugiBulan < 0 ? 'text-red-600' : 'text-gray-400') }} tabular-nums">
                    Rp {{ number_format($totalLabaRugiBulan, 0, ',', '.') }}
                </span>
            </div>

            <!-- 4. Pinjam Modal Kasir -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Pinjam Modal Kasir</span>
                <span class="text-sm font-medium {{ $laporan->pinjam_modal_kasir > 0 ? 'text-gray-900' : 'text-gray-400' }} tabular-nums">
                    Rp {{ number_format($laporan->pinjam_modal_kasir, 0, ',', '.') }}
                </span>
            </div>

            <!-- 5. Tambahan Modal -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Tambahan Modal</span>
                <span class="text-sm font-medium {{ $laporan->tambahan_modal > 0 ? 'text-gray-900' : 'text-gray-400' }} tabular-nums">
                    Rp {{ number_format($laporan->tambahan_modal, 0, ',', '.') }}
                </span>
            </div>

            <!-- 6. Setor Laba Makelar -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Setor Laba Makelar</span>
                <span class="text-sm font-medium {{ $laporan->setor_laba_mkl > 0 ? 'text-gray-900' : 'text-gray-400' }} tabular-nums">
                    Rp {{ number_format($laporan->setor_laba_mkl, 0, ',', '.') }}
                </span>
            </div>

            <!-- 7. Setor Modal Makelar -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Setor Modal Makelar</span>
                <span class="text-sm font-medium {{ $laporan->setor_modal_mkl > 0 ? 'text-gray-900' : 'text-gray-400' }} tabular-nums">
                    Rp {{ number_format($laporan->setor_modal_mkl, 0, ',', '.') }}
                </span>
            </div>

            <!-- 8. Pembulatan -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Pembulatan</span>
                <span class="text-sm font-medium {{ $laporan->pembulatan != 0 ? 'text-gray-900' : 'text-gray-400' }} tabular-nums">
                    Rp {{ number_format($laporan->pembulatan, 0, ',', '.') }}
                </span>
            </div>

            <!-- 9. Saldo Akhir -->
            <div class="bg-[#E1F5EE] border-t border-[#5DCAA5] p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <div class="text-sm font-medium text-[#085041]">
                        Saldo Akhir Laporan Harian
                    </div>
                    <div class="text-xs text-[#0F6E56]">
                        Kalkulasi otomatis
                    </div>
                </div>
                <div class="text-2xl font-semibold {{ $saldoAkhir < 0 ? 'text-red-600' : 'text-[#0F6E56]' }} tabular-nums">
                    Rp {{ number_format($saldoAkhir, 0, ',', '.') }}
                </div>
            </div>
        </div>
    </div>

</div>

    {{-- ================= MODALS TERPISAH ================= --}}
    @include('harian.modals.attachment')

    @include('harian.modals.detail-nota')

<script>
    // Modal Attachment & Pan / Zoom / Rotate Logic
    let currentAttachmentZoom = 1;
    let currentAttachmentPanX = 0;
    let currentAttachmentPanY = 0;
    let currentAttachmentRotation = 0;
    let isAttachmentDragging = false;
    let startAttachmentDragX = 0;
    let startAttachmentDragY = 0;
    let initialAttachmentPanX = 0;
    let initialAttachmentPanY = 0;

    function openAttachmentModal(url, ext, supplier) {
        const modal = document.getElementById('modalAttachment');
        const img = document.getElementById('attachmentImage');
        const pdf = document.getElementById('attachmentPdf');
        const fallback = document.getElementById('attachmentFallback');
        const zoomControls = document.getElementById('attachmentZoomControls');
        const openNewTab = document.getElementById('attachmentOpenNewTab');
        const title = document.getElementById('attachmentModalTitle');
        const subtitle = document.getElementById('attachmentModalSubtitle');

        title.textContent = `Lampiran: ${supplier || 'Pembelian'}`;
        subtitle.textContent = `Ekstensi berkas: ${ext ? ext.toUpperCase() : 'Gambar/Dokumen'}`;
        openNewTab.href = url;

        // Reset transform & pan
        currentAttachmentZoom = 1;
        currentAttachmentPanX = 0;
        currentAttachmentPanY = 0;
        currentAttachmentRotation = 0;
        updateAttachmentTransform(false);

        img.classList.add('hidden');
        pdf.classList.add('hidden');
        fallback.classList.add('hidden');

        const cleanExt = (ext || '').toLowerCase().replace('.', '');
        if (['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'].includes(cleanExt)) {
            img.src = url;
            img.classList.remove('hidden');
            zoomControls.classList.remove('hidden');
        } else if (cleanExt === 'pdf') {
            pdf.src = url;
            pdf.classList.remove('hidden');
            zoomControls.classList.add('hidden'); // PDF browser preview has its own native controls
        } else {
            document.getElementById('attachmentDownloadBtn').href = url;
            fallback.classList.remove('hidden');
            zoomControls.classList.add('hidden');
        }

        modal.classList.remove('hidden');
    }

    function closeAttachmentModal() {
        const modal = document.getElementById('modalAttachment');
        if (modal) modal.classList.add('hidden');
        const img = document.getElementById('attachmentImage');
        const pdf = document.getElementById('attachmentPdf');
        if (img) img.src = '';
        if (pdf) pdf.src = '';
        currentAttachmentZoom = 1;
        currentAttachmentPanX = 0;
        currentAttachmentPanY = 0;
        currentAttachmentRotation = 0;
    }

    function zoomAttachment(delta) {
        currentAttachmentZoom = Math.max(0.4, Math.min(4.0, +(currentAttachmentZoom + delta).toFixed(2)));
        if (currentAttachmentZoom <= 1) {
            currentAttachmentPanX = 0;
            currentAttachmentPanY = 0;
        }
        updateAttachmentTransform(true);
    }

    function rotateAttachment(deltaDeg = 90) {
        currentAttachmentRotation = (currentAttachmentRotation + deltaDeg) % 360;
        updateAttachmentTransform(true);
    }

    function resetZoomAttachment() {
        currentAttachmentZoom = 1;
        currentAttachmentPanX = 0;
        currentAttachmentPanY = 0;
        currentAttachmentRotation = 0;
        updateAttachmentTransform(true);
    }

    function updateAttachmentTransform(animate = false) {
        const img = document.getElementById('attachmentImage');
        const percentEl = document.getElementById('attachmentZoomPercentage');
        if (img) {
            img.style.transition = animate ? 'transform 0.18s cubic-bezier(0.16, 1, 0.3, 1)' : 'none';
            img.style.transform = `translate(${currentAttachmentPanX}px, ${currentAttachmentPanY}px) scale(${currentAttachmentZoom}) rotate(${currentAttachmentRotation}deg)`;
        }
        if (percentEl) {
            percentEl.textContent = `${Math.round(currentAttachmentZoom * 100)}%`;
        }
    }

    function initAttachmentPanControls() {
        const container = document.getElementById('attachmentContainer');
        const img = document.getElementById('attachmentImage');
        if (!container || !img) return;

        const startDrag = (clientX, clientY) => {
            if (img.classList.contains('hidden')) return;
            isAttachmentDragging = true;
            startAttachmentDragX = clientX;
            startAttachmentDragY = clientY;
            initialAttachmentPanX = currentAttachmentPanX;
            initialAttachmentPanY = currentAttachmentPanY;
            container.classList.add('cursor-grabbing');
            container.classList.remove('cursor-grab');
        };

        const moveDrag = (clientX, clientY) => {
            if (!isAttachmentDragging) return;
            const dx = clientX - startAttachmentDragX;
            const dy = clientY - startAttachmentDragY;
            currentAttachmentPanX = initialAttachmentPanX + dx;
            currentAttachmentPanY = initialAttachmentPanY + dy;
            updateAttachmentTransform(false);
        };

        const endDrag = () => {
            if (isAttachmentDragging) {
                isAttachmentDragging = false;
                container.classList.remove('cursor-grabbing');
                container.classList.add('cursor-grab');
            }
        };

        // Mouse pan drag events
        container.addEventListener('mousedown', function(e) {
            if (e.button === 0) {
                e.preventDefault();
                startDrag(e.clientX, e.clientY);
            }
        });

        window.addEventListener('mousemove', function(e) {
            if (isAttachmentDragging) {
                e.preventDefault();
                moveDrag(e.clientX, e.clientY);
            }
        });

        window.addEventListener('mouseup', endDrag);

        // Touch pan drag events
        container.addEventListener('touchstart', function(e) {
            if (e.touches.length === 1) {
                startDrag(e.touches[0].clientX, e.touches[0].clientY);
            }
        }, { passive: true });

        container.addEventListener('touchmove', function(e) {
            if (isAttachmentDragging && e.touches.length === 1) {
                moveDrag(e.touches[0].clientX, e.touches[0].clientY);
            }
        }, { passive: true });

        container.addEventListener('touchend', endDrag);
        container.addEventListener('touchcancel', endDrag);

        // Scroll wheel zoom
        container.addEventListener('wheel', function(e) {
            if (img && !img.classList.contains('hidden')) {
                e.preventDefault();
                zoomAttachment(e.deltaY < 0 ? 0.2 : -0.2);
            }
        }, { passive: false });

        // Double click toggle zoom (100% <-> 200%)
        container.addEventListener('dblclick', function(e) {
            if (img && !img.classList.contains('hidden')) {
                e.preventDefault();
                if (currentAttachmentZoom > 1.05) {
                    resetZoomAttachment();
                } else {
                    currentAttachmentZoom = 2.0;
                    currentAttachmentPanX = 0;
                    currentAttachmentPanY = 40;
                    updateAttachmentTransform(true);
                }
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        initAttachmentPanControls();
    });

    // Modal Detail Nota Logic
    function openDetailNota(notaId) {
        fetch(`/nota/${notaId}`)
            .then(res => res.json())
            .then(data => {
                document.getElementById('detail_kode_nota').innerText = 'Nota ' + data.kode_nota;
                document.getElementById('detail_tanggal').innerText = 'Tanggal: ' + data.tanggal;
                document.getElementById('detail_kasir').innerText = data.kasir || '-';
                document.getElementById('detail_sales').innerText = data.sales || '-';
                document.getElementById('detail_kepala_toko').innerText = data.kepala_toko || '-';

                const badge = document.getElementById('detail_status_badge');
                if (data.status === 'approved') {
                    badge.innerHTML = `<span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-[#E1F5EE] text-[#0F6E56] border border-[#5DCAA5]">Approved</span>`;
                } else {
                    badge.innerHTML = `<span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-[#FEF3C7] text-[#92400E] border border-[#FCD34D]">Pending</span>`;
                }

                const tbody = document.getElementById('detail_items_body');
                tbody.innerHTML = '';
                data.items.forEach(item => {
                    const tr = document.createElement('tr');
                    tr.className = 'border-b border-gray-100 hover:bg-gray-50';
                    tr.innerHTML = `
                        <td class="py-2 px-3 font-medium text-gray-900">${item.nama_barang}</td>
                        <td class="py-2 px-3 text-center text-gray-600">${parseFloat(item.qty).toLocaleString('id-ID')} ${item.satuan || ''}</td>
                        <td class="py-2 px-3 text-right text-gray-700">Rp ${parseFloat(item.harga_satuan).toLocaleString('id-ID')}</td>
                        <td class="py-2 px-3 text-right font-medium text-gray-900">Rp ${parseFloat(item.total).toLocaleString('id-ID')}</td>
                    `;
                    tbody.appendChild(tr);
                });

                document.getElementById('detail_total_amount').innerText = 'Rp ' + parseFloat(data.total).toLocaleString('id-ID');
                document.getElementById('detail_bayar_nominal').innerText = data.bayar_nominal ? ('Rp ' + parseFloat(data.bayar_nominal).toLocaleString('id-ID')) : '-';
                document.getElementById('detail_kembalian').innerText = data.kembalian ? ('Rp ' + parseFloat(data.kembalian).toLocaleString('id-ID')) : '-';

                openModalWithAnim('modalDetailNota');
            });
    }

    function openModalWithAnim(modalId) {
        const modal = typeof modalId === 'string' ? document.getElementById(modalId) : modalId;
        if (!modal) return;
        modal.classList.remove('is-closing', 'hidden');
        modal.classList.add('modal-backdrop-anim');
    }

    function closeModalWithAnim(modalId, callback) {
        const modal = typeof modalId === 'string' ? document.getElementById(modalId) : modalId;
        if (!modal) return;
        if (modal.classList.contains('hidden')) return;

        modal.classList.add('is-closing');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('is-closing');
            if (typeof callback === 'function') callback();
        }, 180);
    }

    function closeDetailNota() {
        closeModalWithAnim('modalDetailNota');
    }
</script>
@endsection
