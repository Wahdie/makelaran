@extends('layouts.app')

@section('content')
<div class="space-y-6">

    {{-- Navigasi, Judul & Aksi --}}
    <div class="no-print space-y-3 border-b border-zinc-200/80 pb-4 dark:border-white/8">
        <div class="flex items-center gap-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
            <a href="{{ route('riwayat.index', ['bulan' => \Carbon\Carbon::parse($tanggalParsed)->month, 'tahun' => \Carbon\Carbon::parse($tanggalParsed)->year]) }}"
               class="inline-flex items-center gap-1 transition-colors hover:text-[#0F6E56] dark:hover:text-emerald-400">
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali ke Rekap &amp; Riwayat
            </a>
            <span class="text-zinc-300 dark:text-zinc-700">/</span>
            <span class="text-zinc-800 dark:text-zinc-200">Detail harian</span>
        </div>

        <div class="flex flex-col justify-between gap-3 lg:flex-row lg:items-center">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">Detail Transaksi Harian</h1>
                    @if($laporan->isHqApproved())
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#0F6E56] dark:text-emerald-400"
                              title="Disetujui Pusat oleh {{ $laporan->hq_approved_name ?? '-' }} pada {{ $laporan->hq_approved_at ? $laporan->hq_approved_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : '-' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                            Laporan Selesai
                        </span>
                    @elseif($laporan->isClosed())
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-red-700 dark:text-red-400"
                              title="Ditutup oleh {{ $laporan->closed_by_name ?? $laporan->closed_by_nip }} pada {{ $laporan->closed_at ? $laporan->closed_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : '-' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-red-600 dark:bg-red-400"></span>
                            Tutup Laporan
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#0F6E56] dark:text-emerald-400">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                            Open
                        </span>
                    @endif
                </div>
                <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                    <span class="font-mono">{{ $laporan->kode_toko ?? session('kode_toko') }}</span>
                    {{ session('store_call') }} &middot;
                    {{ \Carbon\Carbon::parse($tanggalParsed)->locale('id')->translatedFormat('l, d F Y') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('riwayat.export', $tanggalParsed) }}"
                   class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-800 transition-colors hover:bg-zinc-100 dark:border-white/10 dark:bg-transparent dark:text-zinc-200 dark:hover:bg-white/5"
                   title="Download transaksi tanggal ini ke Excel">
                    <svg class="h-4 w-4 text-zinc-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Export Excel harian
                </a>

                <a href="{{ route('harian.index', ['tanggal' => $tanggalParsed]) }}"
                   class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0F6E56] px-3.5 text-xs font-medium text-white transition-colors hover:bg-[#085041]">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                    Mode edit harian
                </a>
            </div>
        </div>
    </div>

    {{-- 4 Kartu Ringkasan --}}
    <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Saldo awal</div>
            <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($laporan->saldo_awal, 0, ',', '.') }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total pembelian</div>
            <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($totalPembelian, 0, ',', '.') }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total penjualan</div>
            <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($totalPenjualan, 0, ',', '.') }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Saldo akhir</div>
            <div class="mt-2 text-2xl font-medium tabular-nums {{ $saldoAkhir < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
                Rp {{ number_format($saldoAkhir, 0, ',', '.') }}
            </div>
        </div>
    </div>

    {{-- Grid Dua Kolom: Pembelian & Penjualan --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">

        {{-- Kolom Kiri: Rincian Pembelian --}}
        <div class="flex flex-col rounded-xl border border-zinc-200 bg-white dark:border-[#1e2433] dark:bg-[#11151f]">
            <div class="flex items-center justify-between rounded-t-xl border-b border-zinc-200 px-4 py-3 dark:border-[#1e2433]">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Rincian Pembelian</h2>
                <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $laporan->pembelian->count() }} entri</span>
            </div>

            <div class="max-h-96 flex-1 overflow-x-auto overflow-y-auto rounded-b-xl">
                <table class="w-full border-collapse text-left text-xs">
                    <thead class="sticky top-0 z-10 border-b border-zinc-200 bg-zinc-50 text-zinc-600 dark:border-[#1e2433] dark:bg-[#161b26] dark:text-zinc-400">
                        <tr>
                            <th class="w-10 px-3 py-2.5 text-center font-medium">No</th>
                            <th class="px-3 py-2.5 font-medium">Supplier</th>
                            <th class="px-3 py-2.5 font-medium">Keterangan</th>
                            <th class="px-3 py-2.5 text-right font-medium">Total</th>
                            <th class="w-16 px-3 py-2.5 text-center font-medium">Bukti</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 tabular-nums dark:divide-[#1e2433]">
                        @forelse($laporan->pembelian as $index => $item)
                            <tr class="hover:bg-zinc-50 dark:hover:bg-[#161b26]">
                                <td class="px-3 py-2.5 text-center font-mono text-zinc-500">{{ $index + 1 }}</td>
                                <td class="px-3 py-2.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $item->nama_supplier }}</td>
                                <td class="px-3 py-2.5 text-zinc-600 dark:text-zinc-400">{{ $item->keterangan ?: '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right font-medium text-zinc-900 dark:text-zinc-100">
                                    Rp {{ number_format($item->harga_total, 0, ',', '.') }}
                                </td>
                                <td class="px-3 py-2.5 text-center no-print">
                                    @if($item->attachment_path)
                                        <button type="button"
                                                onclick="openAttachmentModal('{{ route('pembelian.attachment', $item->id) }}', '{{ strtolower(pathinfo($item->attachment_path, PATHINFO_EXTENSION)) }}', '{{ addslashes($item->nama_supplier) }}')"
                                                class="inline-flex h-7 items-center rounded-md border border-zinc-200 bg-white px-2 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:border-emerald-500 dark:hover:text-emerald-400"
                                                title="Lihat lampiran">
                                            Lihat
                                        </button>
                                    @else
                                        <span class="text-zinc-300 dark:text-zinc-600">&mdash;</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                    Tidak ada transaksi pembelian pada tanggal ini
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="border-t border-zinc-200 bg-zinc-50 font-medium dark:border-white/10 dark:bg-white/4">
                        <tr>
                            <td colspan="3" class="px-3 py-2.5 text-zinc-700 dark:text-zinc-300">Total pembelian</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold text-zinc-900 tabular-nums dark:text-zinc-100">
                                Rp {{ number_format($totalPembelian, 0, ',', '.') }}
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Kolom Kanan: Daftar Nota Penjualan --}}
        <div class="flex flex-col rounded-xl border border-zinc-200 bg-white dark:border-[#1e2433] dark:bg-[#11151f]">
            <div class="flex items-center justify-between rounded-t-xl border-b border-zinc-200 px-4 py-3 dark:border-[#1e2433]">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Daftar Nota Penjualan</h2>
                <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $laporan->notaPenjualan->count() }} nota</span>
            </div>

            <div class="max-h-96 flex-1 overflow-x-auto overflow-y-auto rounded-b-xl">
                <table class="w-full border-collapse text-left text-xs">
                    <thead class="sticky top-0 z-10 border-b border-zinc-200 bg-zinc-50 text-zinc-600 dark:border-[#1e2433] dark:bg-[#161b26] dark:text-zinc-400">
                        <tr>
                            <th class="w-10 px-3 py-2.5 text-center font-medium">No</th>
                            <th class="px-3 py-2.5 font-medium">Kode nota</th>
                            <th class="px-3 py-2.5 text-center font-medium">Item</th>
                            <th class="px-3 py-2.5 text-right font-medium">Total</th>
                            <th class="w-36 px-3 py-2.5 text-center font-medium no-print">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 tabular-nums dark:divide-[#1e2433]">
                        @forelse($laporan->notaPenjualan as $index => $nota)
                            <tr class="hover:bg-zinc-50 dark:hover:bg-[#161b26]">
                                <td class="px-3 py-2.5 text-center font-mono text-zinc-500">{{ $index + 1 }}</td>
                                <td class="px-3 py-2.5 font-mono font-medium text-zinc-900 dark:text-zinc-100">{{ $nota->kode_nota }}</td>
                                <td class="px-3 py-2.5 text-center text-zinc-600 dark:text-zinc-400">{{ $nota->items->count() }} item</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right font-medium text-zinc-900 dark:text-zinc-100">
                                    Rp {{ number_format($nota->total, 0, ',', '.') }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center no-print">
                                    <div class="inline-flex items-center gap-1.5">
                                        <form action="{{ route('nota.print', $nota->id) }}" method="POST" target="_blank" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    title="Cetak Nota {{ $nota->kode_nota }}"
                                                    class="inline-flex h-7 items-center gap-1 rounded-md border border-zinc-200 bg-white px-2 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:bg-[#0F6E56]/5 hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:border-emerald-500 dark:hover:text-emerald-400">
                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                                </svg>
                                                Cetak
                                            </button>
                                        </form>
                                        <button type="button" onclick="openDetailNota({{ $nota->id }})"
                                                class="inline-flex h-7 items-center rounded-md border border-zinc-200 bg-white px-2 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:border-emerald-500 dark:hover:text-emerald-400">
                                            Detail
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                    Tidak ada nota penjualan pada tanggal ini
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="border-t border-zinc-200 bg-zinc-50 font-medium dark:border-white/10 dark:bg-white/4">
                        <tr>
                            <td colspan="3" class="px-3 py-2.5 text-zinc-700 dark:text-zinc-300">Total penjualan</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold text-zinc-900 tabular-nums dark:text-zinc-100">
                                Rp {{ number_format($totalPenjualan, 0, ',', '.') }}
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

    </div>

    {{-- Panel Ringkasan Keuangan --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white dark:border-white/8 dark:bg-[#11151f]">
        <div class="border-b border-zinc-200/80 px-5 py-3.5 dark:border-white/8">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Ringkasan keuangan</h3>
        </div>

        <div class="divide-y divide-zinc-200/70 text-sm tabular-nums dark:divide-white/8">
            <div class="flex items-center justify-between px-5 py-3">
                <span class="text-zinc-600 dark:text-zinc-400">Rugi penjualan</span>
                <span class="font-medium {{ $rugiPenjualan > 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-400' }}">
                    Rp {{ number_format($rugiPenjualan, 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-3">
                <span class="text-zinc-600 dark:text-zinc-400">Laba penjualan</span>
                <span class="font-medium {{ $labaPenjualan > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-zinc-400' }}">
                    Rp {{ number_format($labaPenjualan, 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-3">
                <span class="text-zinc-600 dark:text-zinc-400">Total laba / rugi bulan ini</span>
                <span class="font-medium {{ $totalLabaRugiBulan > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : ($totalLabaRugiBulan < 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-400') }}">
                    Rp {{ number_format($totalLabaRugiBulan, 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-3">
                <span class="text-zinc-600 dark:text-zinc-400">Pinjam modal kasir</span>
                <span class="font-medium {{ $laporan->pinjam_modal_kasir > 0 ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400' }}">
                    Rp {{ number_format($laporan->pinjam_modal_kasir, 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-3">
                <span class="text-zinc-600 dark:text-zinc-400">Tambahan modal</span>
                <span class="font-medium {{ $laporan->tambahan_modal > 0 ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400' }}">
                    Rp {{ number_format($laporan->tambahan_modal, 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-3">
                <span class="text-zinc-600 dark:text-zinc-400">Setor laba makelar</span>
                <span class="font-medium {{ $laporan->setor_laba_mkl > 0 ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400' }}">
                    Rp {{ number_format($laporan->setor_laba_mkl, 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-3">
                <span class="text-zinc-600 dark:text-zinc-400">Setor modal makelar</span>
                <span class="font-medium {{ $laporan->setor_modal_mkl > 0 ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400' }}">
                    Rp {{ number_format($laporan->setor_modal_mkl, 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-3">
                <span class="text-zinc-600 dark:text-zinc-400">Pembulatan</span>
                <span class="font-medium {{ $laporan->pembulatan != 0 ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400' }}">
                    Rp {{ number_format($laporan->pembulatan, 0, ',', '.') }}
                </span>
            </div>
            <div class="flex flex-col justify-between gap-1 bg-zinc-50 px-5 py-4 dark:bg-white/4 sm:flex-row sm:items-center">
                <div>
                    <div class="font-medium text-zinc-900 dark:text-zinc-100">Saldo Akhir Laporan Harian</div>
                    <div class="text-xs text-zinc-500 dark:text-zinc-400">Kalkulasi otomatis</div>
                </div>
                <div class="text-2xl font-semibold {{ $saldoAkhir < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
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

                const tbody = document.getElementById('detail_items_body');
                tbody.innerHTML = '';
                data.items.forEach(item => {
                    const tr = document.createElement('tr');
                    tr.className = 'border-b border-gray-100 hover:bg-gray-50';
                    const tdName = document.createElement('td');
                    tdName.className = 'py-2 px-3 font-medium text-gray-900';
                    tdName.textContent = item.display_nama || (item.kode_barang ? `${item.kode_barang} - ${item.nama_barang}` : item.nama_barang);

                    const tdQty = document.createElement('td');
                    tdQty.className = 'py-2 px-3 text-center text-gray-600';
                    tdQty.textContent = parseFloat(item.qty).toLocaleString('id-ID');

                    const tdHarga = document.createElement('td');
                    tdHarga.className = 'py-2 px-3 text-right text-gray-700';
                    tdHarga.textContent = `Rp ${parseFloat(item.harga_satuan).toLocaleString('id-ID')}`;

                    const tdTotal = document.createElement('td');
                    tdTotal.className = 'py-2 px-3 text-right font-medium text-gray-900';
                    tdTotal.textContent = `Rp ${parseFloat(item.total).toLocaleString('id-ID')}`;

                    tr.append(tdName, tdQty, tdHarga, tdTotal);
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
