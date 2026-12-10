@extends('layouts.admin')

@section('page_title', 'Scanner Persetujuan HO')
@section('page_subtitle', 'Pindai QR struk pengesahan toko untuk menyetujui laporan harian (Laporan Selesai) · Khusus Super Admin')

@push('head')
    @vite(['resources/js/admin-scanner.js'])
@endpush

@section('content')
<div class="space-y-5">
    {{-- Notifikasi Besar Berwarna Hasil Scan --}}
    <div id="scannerResultBanner"
         class="hidden rounded-2xl border-2 px-6 py-5 shadow-md transition-all"
         role="status" aria-live="polite">
        <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
            <div class="space-y-1">
                <div id="scannerResultTitle" class="text-lg font-bold tracking-tight uppercase">-</div>
                <div id="scannerResultMessage" class="text-sm font-medium opacity-95">-</div>
                <div id="scannerResultMeta" class="hidden pt-1 font-mono text-xs opacity-90">-</div>
            </div>
        </div>
    </div>

    {{-- Kartu Utama Scanner dengan 3 Mode Input --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-white/8 dark:bg-[#11151f]">
        {{-- Top Brand Bar --}}
        <div class="flex flex-col justify-between gap-2 bg-[#0F6E56] px-5 py-3.5 text-white sm:flex-row sm:items-center">
            <div class="flex items-center gap-2.5">
                <svg class="h-4 w-4 text-emerald-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                </svg>
                <h2 class="text-sm font-semibold tracking-tight">Pemindai QR Pengesahan Laporan Harian</h2>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="btnToggleScannerMute"
                        class="inline-flex h-7 items-center rounded-md border border-white/25 bg-white/10 px-2.5 text-xs font-medium text-white hover:bg-white/20 cursor-pointer">
                    Suara: Aktif
                </button>
            </div>
        </div>

        {{-- Tab Selector 3 Mode Input --}}
        <div class="flex flex-wrap border-b border-zinc-200/80 bg-zinc-50/80 px-5 pt-3 dark:border-white/8 dark:bg-white/[0.02]" role="tablist">
            <button type="button" id="tabBtnUsb" onclick="switchScannerTab('usb')"
                    class="scanner-tab-btn -mb-px border-b-2 border-[#0F6E56] px-4 py-2.5 text-xs font-semibold text-[#0F6E56] cursor-pointer dark:border-emerald-400 dark:text-emerald-400">
                1. Alat Scan USB (2D / QR)
            </button>
            <button type="button" id="tabBtnCamera" onclick="switchScannerTab('camera')"
                    class="scanner-tab-btn -mb-px border-b-2 border-transparent px-4 py-2.5 text-xs font-medium text-zinc-500 hover:text-zinc-800 cursor-pointer dark:text-zinc-400 dark:hover:text-zinc-200">
                2. Kamera Laptop / HP
            </button>
            <button type="button" id="tabBtnManual" onclick="switchScannerTab('manual')"
                    class="scanner-tab-btn -mb-px border-b-2 border-transparent px-4 py-2.5 text-xs font-medium text-zinc-500 hover:text-zinc-800 cursor-pointer dark:text-zinc-400 dark:hover:text-zinc-200">
                3. Input Manual (Cadangan)
            </button>
        </div>

        <div class="p-5">
            {{-- Panel 1: Alat Scan USB (Keyboard Wedge) --}}
            <div id="tabPanelUsb" class="space-y-4">
                <div class="rounded-lg border border-amber-200 bg-amber-50/80 px-4 py-3 text-xs text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-200">
                    <span class="font-semibold">Perhatian perangkat:</span> Pastikan alat scan USB yang dipakai adalah
                    <span class="font-semibold underline">scanner 2D / QR</span> (scanner barcode 1D tidak dapat membaca QR Code).
                    Kolom di bawah otomatis selalu fokus — cukup tembak QR pada struk dan alat akan mengirim Enter otomatis.
                </div>

                <form id="usbScannerForm" class="flex flex-col gap-3 sm:flex-row">
                    <input type="text"
                           id="usbScannerInput"
                           autocomplete="off"
                           spellcheck="false"
                           placeholder="Siap menerima hasil scan QR dari alat scan USB (contoh: MKL-BDG261208)..."
                           class="h-11 flex-1 rounded-xl border-2 border-[#0F6E56]/50 bg-white px-4 font-mono text-sm text-zinc-900 placeholder-zinc-400 focus:border-[#0F6E56] focus:outline-none focus:ring-4 focus:ring-[#0F6E56]/15 dark:border-emerald-500/40 dark:bg-[#161b26] dark:text-zinc-100">
                    <button type="submit"
                            class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-[#0F6E56] px-5 text-xs font-semibold text-white transition-colors hover:bg-[#085041] cursor-pointer">
                        Proses Scan
                    </button>
                </form>
            </div>

            {{-- Panel 2: Kamera Laptop / HP (getUserMedia + jsQR Lokal) --}}
            <div id="tabPanelCamera" class="hidden space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p id="scannerCameraStatus" class="text-xs text-zinc-600 dark:text-zinc-400">
                        Kamera tidak aktif. Akses kamera membutuhkan koneksi HTTPS (atau localhost).
                    </p>
                    <div class="flex items-center gap-2">
                        <button type="button" id="btnStartCamera"
                                class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0F6E56] px-4 text-xs font-semibold text-white hover:bg-[#085041] cursor-pointer">
                            Aktifkan Kamera
                        </button>
                        <button type="button" id="btnStopCamera"
                                class="hidden inline-flex h-9 items-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-4 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-300">
                            Matikan Kamera
                        </button>
                    </div>
                </div>

                <div class="relative mx-auto flex aspect-video max-w-md items-center justify-center overflow-hidden rounded-xl border border-zinc-200 bg-zinc-950 dark:border-white/10">
                    <div id="scannerCameraPlaceholder" class="px-6 text-center text-xs text-zinc-400">
                        Klik <span class="font-semibold text-white">Aktifkan Kamera</span> lalu arahkan QR Code pada struk pengesahan ke tengah layar.
                    </div>
                    <video id="scannerCameraVideo" class="hidden h-full w-full object-cover" muted playsinline></video>
                    <canvas id="scannerCameraCanvas" class="hidden"></canvas>
                </div>
            </div>

            {{-- Panel 3: Input Manual Cadangan (2 langkah: Lookup ringkasan lalu Setujui) --}}
            <div id="tabPanelManual" class="hidden space-y-4">
                <p class="text-xs text-zinc-600 dark:text-zinc-400">
                    Gunakan input manual apabila scanner fisik atau kamera sedang terkendala. Masukkan Kode Laporan yang tercetak di bawah QR pada struk
                    (contoh: <code class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] dark:bg-white/10">MKL-BDG261208</code>), lalu periksa ringkasan sebelum menyetujui.
                </p>

                <form id="manualScannerForm" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="flex-1">
                        <label for="manualKodeInput" class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                            Kode Laporan
                        </label>
                        <input type="text"
                               id="manualKodeInput"
                               autocomplete="off"
                               spellcheck="false"
                               placeholder="MKL-BDG261208"
                               class="h-10 w-full rounded-lg border border-zinc-200 bg-white px-3 font-mono text-xs uppercase text-zinc-900 focus:border-[#0F6E56] focus:outline-none dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                    </div>
                    <button type="submit" id="btnLookupManual"
                            class="inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-[#0F6E56] bg-white px-4 text-xs font-semibold text-[#0F6E56] transition-colors hover:bg-[#0F6E56]/10 cursor-pointer dark:border-emerald-400 dark:bg-[#161b26] dark:text-emerald-300 dark:hover:bg-emerald-500/10">
                        Periksa Kode Laporan
                    </button>
                </form>

                {{-- Kartu Ringkasan Pratinjau (muncul setelah Lookup sukses) --}}
                <div id="manualLookupPreview" class="hidden rounded-xl border border-zinc-200/90 bg-zinc-50/80 p-4 dark:border-white/10 dark:bg-[#161b26]">
                    <div class="flex flex-col justify-between gap-3 border-b border-zinc-200/80 pb-3 sm:flex-row sm:items-center dark:border-white/10">
                        <div>
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Pratinjau Dokumen Laporan</div>
                            <div id="manualPreviewKode" class="mt-0.5 font-mono text-sm font-bold text-zinc-900 dark:text-zinc-100">-</div>
                        </div>
                        <span id="manualPreviewStatusBadge" class="inline-flex w-fit items-center rounded-md px-2.5 py-1 text-[11px] font-semibold">-</span>
                    </div>

                    <dl class="mt-3 grid grid-cols-1 gap-3 text-xs sm:grid-cols-3">
                        <div>
                            <dt class="text-zinc-500 dark:text-zinc-400">Toko / Area</dt>
                            <dd id="manualPreviewToko" class="mt-0.5 font-semibold text-zinc-900 dark:text-zinc-100">-</dd>
                        </div>
                        <div>
                            <dt class="text-zinc-500 dark:text-zinc-400">Tanggal &amp; Tutup Buku</dt>
                            <dd id="manualPreviewTanggalTutup" class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">-</dd>
                        </div>
                        <div>
                            <dt class="text-zinc-500 dark:text-zinc-400">Saldo Akhir</dt>
                            <dd id="manualPreviewSaldoAkhir" class="mt-0.5 font-mono font-semibold text-zinc-900 dark:text-zinc-100">-</dd>
                        </div>
                        <div>
                            <dt class="text-zinc-500 dark:text-zinc-400">Nominal Setor Laba</dt>
                            <dd id="manualPreviewSetorNominal" class="mt-0.5 font-mono font-medium text-zinc-900 dark:text-zinc-100">-</dd>
                        </div>
                        <div>
                            <dt class="text-zinc-500 dark:text-zinc-400">Persetujuan Admin Area</dt>
                            <dd id="manualPreviewSetorStatus" class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">-</dd>
                        </div>
                        <div>
                            <dt class="text-zinc-500 dark:text-zinc-400">Status Laporan Selesai (HO)</dt>
                            <dd id="manualPreviewHqStatus" class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">-</dd>
                        </div>
                    </dl>

                    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200/80 pt-3 dark:border-white/10">
                        <a id="manualPreviewDetailLink" href="#" class="text-xs font-medium text-[#0F6E56] hover:underline dark:text-emerald-400">
                            Lihat detail laporan &rarr;
                        </a>
                        <div class="flex items-center gap-2">
                            <button type="button" id="btnCancelManualPreview"
                                    class="inline-flex h-9 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 hover:bg-zinc-100 cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:bg-white/5">
                                Bersihkan
                            </button>
                            <button type="button" id="btnConfirmManualApprove"
                                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0F6E56] px-4 text-xs font-semibold text-white hover:bg-[#085041] disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer">
                                Setujui Laporan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Daftar Scan Sesi Ini --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-white/8 dark:bg-[#11151f]">
        <div class="flex items-center justify-between border-b border-zinc-200/80 px-5 py-3.5 dark:border-white/8">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Daftar Scan Sesi Ini</h3>
            <span id="scannerSessionCount" class="font-mono text-xs text-zinc-500 dark:text-zinc-400">0 scan</span>
        </div>
        <div class="sticky-table-wrap">
            <table class="w-full border-collapse text-left text-xs">
                <thead class="border-b border-zinc-200/80 bg-zinc-50 text-zinc-600 dark:border-white/8 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="w-24 px-4 py-2.5 font-semibold">Waktu</th>
                        <th class="px-4 py-2.5 font-semibold">Toko</th>
                        <th class="px-4 py-2.5 font-semibold">Tanggal</th>
                        <th class="px-4 py-2.5 text-right font-semibold">Saldo Akhir</th>
                        <th class="px-4 py-2.5 text-center font-semibold">Hasil</th>
                        <th class="px-4 py-2.5 font-semibold">Keterangan</th>
                    </tr>
                </thead>
                <tbody id="scannerSessionHistoryBody" class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8">
                    <tr id="scannerHistoryEmptyRow">
                        <td colspan="6" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                            Belum ada hasil pemindaian pada sesi ini.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.switchScannerTab = function (tab) {
        const panels = {
            usb: document.getElementById('tabPanelUsb'),
            camera: document.getElementById('tabPanelCamera'),
            manual: document.getElementById('tabPanelManual'),
        };
        const buttons = {
            usb: document.getElementById('tabBtnUsb'),
            camera: document.getElementById('tabBtnCamera'),
            manual: document.getElementById('tabBtnManual'),
        };

        if (tab !== 'camera' && typeof window.__stopHoScannerCamera === 'function') {
            window.__stopHoScannerCamera();
        }

        Object.keys(panels).forEach(function (k) {
            if (panels[k]) panels[k].classList.toggle('hidden', k !== tab);
            if (buttons[k]) {
                const active = (k === tab);
                buttons[k].classList.toggle('border-[#0F6E56]', active);
                buttons[k].classList.toggle('text-[#0F6E56]', active);
                buttons[k].classList.toggle('font-semibold', active);
                buttons[k].classList.toggle('dark:border-emerald-400', active);
                buttons[k].classList.toggle('dark:text-emerald-400', active);
                buttons[k].classList.toggle('border-transparent', !active);
                buttons[k].classList.toggle('text-zinc-500', !active);
                buttons[k].classList.toggle('font-medium', !active);
            }
        });

        if (tab === 'usb') {
            const inp = document.getElementById('usbScannerInput');
            if (inp) inp.focus();
        }
    };

    window.addEventListener('DOMContentLoaded', function () {
        if (typeof window.initHoQrScanner === 'function') {
            window.initHoQrScanner({
                approveUrl: @json(route('admin.scanner.approve')),
                lookupUrl: @json(route('admin.scanner.lookup')),
                csrfToken: @json(csrf_token()),
            });
        }
    });
</script>
@endpush
