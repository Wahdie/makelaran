@extends('layouts.app')

@section('content')
<div class="space-y-6">

    {{-- Banner Status & Header Laporan --}}
    <div class="space-y-4">
        @if($laporan->exists && $laporan->isHqApproved())
            <div class="flex flex-col justify-between gap-3 rounded-xl border border-emerald-200/80 bg-emerald-50/70 px-4 py-3 text-xs dark:border-emerald-900/50 dark:bg-emerald-950/25 sm:flex-row sm:items-center">
                <div class="flex items-start gap-2.5 sm:items-center">
                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-[#0F6E56] sm:mt-0 dark:bg-emerald-400"></span>
                    <span class="text-emerald-950 dark:text-emerald-200">
                        <span class="font-semibold">Laporan Selesai</span> &middot;
                        Laporan tanggal <span class="font-medium">{{ \Carbon\Carbon::parse($tanggal)->format('d/m/Y') }}</span> telah disetujui Pusat oleh <span class="font-medium">{{ $laporan->hq_approved_name ?? '-' }}</span> pada {{ $laporan->hq_approved_at ? $laporan->hq_approved_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : '-' }}. Laporan terkunci permanen dan tidak dapat dibuka kembali.
                    </span>
                </div>
            </div>
        @elseif($laporan->exists && $laporan->isClosed())
            <div class="flex flex-col justify-between gap-3 rounded-xl border border-red-200/80 bg-red-50/70 px-4 py-3 text-xs dark:border-red-900/50 dark:bg-red-950/25 sm:flex-row sm:items-center">
                <div class="flex items-start gap-2.5 sm:items-center">
                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-red-600 sm:mt-0 dark:bg-red-400"></span>
                    <span class="text-red-900 dark:text-red-200">
                        <span class="font-semibold">Tutup Laporan</span> &middot;
                        Laporan tanggal <span class="font-medium">{{ \Carbon\Carbon::parse($tanggal)->format('d/m/Y') }}</span> telah ditutup oleh <span class="font-medium">{{ $laporan->closed_by_name ?? $laporan->closed_by_nip }}</span> pada {{ $laporan->closed_at ? $laporan->closed_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : '-' }}. Transaksi baru dan perubahan saldo dikunci.
                    </span>
                </div>
                @if($laporan->tanggal->isToday() && !$laporan->isHqApproved())
                    <button type="button" onclick="confirmBukaBuku()"
                            class="shrink-0 self-start text-xs font-medium text-red-700 underline transition-colors hover:text-red-900 cursor-pointer sm:self-auto dark:text-red-300">
                        Buka kembali buku
                    </button>
                @endif
            </div>
        @endif

        @if(!$laporan->exists)
            <div class="flex flex-col justify-between gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50 px-4 py-3 text-xs dark:border-white/8 dark:bg-white/4 sm:flex-row sm:items-center">
                <div class="flex items-start gap-2.5 sm:items-center">
                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-zinc-400 sm:mt-0"></span>
                    <span class="text-zinc-700 dark:text-zinc-300">
                        <span class="font-semibold">ARSIP KOSONG</span> &middot;
                        @if(!empty($firstReportDate))
                            Tanggal <span class="font-medium">{{ \Carbon\Carbon::parse($tanggal)->format('d/m/Y') }}</span> berada sebelum awal penggunaan sistem di toko ini (mulai <span class="font-medium">{{ $firstReportDate }}</span>). Tidak ada record laporan yang dibuat untuk tanggal ini.
                        @else
                            Belum ada riwayat laporan untuk tanggal <span class="font-medium">{{ \Carbon\Carbon::parse($tanggal)->format('d/m/Y') }}</span> karena sistem belum digunakan pada tanggal tersebut. Tidak ada record laporan yang dibuat.
                        @endif
                    </span>
                </div>
                <a href="{{ route('harian.index') }}"
                   class="shrink-0 self-start text-xs font-medium text-[#0F6E56] hover:underline sm:self-auto dark:text-emerald-400">
                    Kembali ke hari ini &rarr;
                </a>
            </div>
        @endif

        {{-- Guard A12: Banner Blokir Hari Ini karena Tanggal Sebelumnya Belum Tutup Buku --}}
        @if($isToday && $laporan->exists && !$laporan->isClosed() && !empty($blockingUnclosedDate))
            <div id="bannerBlokirTransaksi" class="flex flex-col justify-between gap-3 rounded-xl border border-amber-300/90 bg-amber-50 px-4 py-3.5 text-xs dark:border-amber-800/70 dark:bg-amber-950/35 sm:flex-row sm:items-center">
                <div class="flex items-start gap-2.5 sm:items-center">
                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-amber-500 sm:mt-0"></span>
                    <span class="text-amber-950 dark:text-amber-200">
                        <span class="font-semibold">Transaksi hari ini diblokir</span> &middot;
                        Laporan harian tanggal <span class="font-semibold">{{ $blockingUnclosedDate['formatted_dash'] }}</span> belum ditutup laporan. Silakan buka tanggal tersebut dan selesaikan tutup laporan terlebih dahulu sebelum menginput transaksi baru hari ini.
                    </span>
                </div>
                <a href="{{ route('harian.index', ['tanggal' => $blockingUnclosedDate['raw']]) }}"
                   class="inline-flex h-8 shrink-0 items-center self-start rounded-lg bg-amber-600 px-3 text-xs font-medium text-white transition-colors hover:bg-amber-700 sm:self-auto whitespace-nowrap">
                    Buka Tanggal {{ $blockingUnclosedDate['formatted_dash'] }}
                </a>
            </div>
        @elseif(!$isToday && $laporan->exists && !$laporan->isClosed())
            {{-- Guard A12: Banner Info Tanggal Lampau (Hanya Penutupan Buku Diizinkan) --}}
            <div class="flex flex-col justify-between gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50 px-4 py-3 text-xs dark:border-white/10 dark:bg-white/4 sm:flex-row sm:items-center">
                <div class="flex items-start gap-2.5 sm:items-center">
                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-zinc-500 sm:mt-0"></span>
                    <span class="text-zinc-700 dark:text-zinc-300">
                        <span class="font-semibold">Mode Penutupan Tanggal Lampau</span> &middot;
                        Input dan perubahan transaksi hanya diizinkan pada tanggal hari ini. Pada tanggal ini, silakan selesaikan verifikasi kasir dan tutup laporan.
                    </span>
                </div>
                <a href="{{ route('harian.index') }}"
                   class="shrink-0 self-start text-xs font-medium text-[#0F6E56] hover:underline sm:self-auto dark:text-emerald-400">
                    Kembali ke hari ini &rarr;
                </a>
            </div>
        @endif

        @if($laporan->exists && !$laporan->isClosed() && !empty($unclosedPreviousDate) && (!$isToday || empty($blockingUnclosedDate)))
            <div class="flex flex-col justify-between gap-3 rounded-xl border border-amber-200/80 bg-amber-50/70 px-4 py-3 text-xs dark:border-amber-900/50 dark:bg-amber-950/25 sm:flex-row sm:items-center">
                <div class="flex items-start gap-2.5 sm:items-center">
                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-amber-500 sm:mt-0"></span>
                    <span class="text-amber-900 dark:text-amber-200">
                        <span class="font-semibold">Perhatian</span> &middot;
                        @if($unclosedPreviousCount === 1)
                            Laporan harian tanggal <span class="font-medium">{{ $unclosedPreviousDate }}</span> belum ditutup laporan. Tutup laporan baru dapat dilakukan setelah hari sebelumnya ditutup secara berurutan.
                        @else
                            Terdapat <span class="font-medium">{{ $unclosedPreviousCount }}</span> laporan harian sebelumnya yang belum ditutup laporan (dimulai dari tanggal <span class="font-medium">{{ $unclosedPreviousDate }}</span>). Tutup laporan harus dilakukan berurutan.
                        @endif
                    </span>
                </div>
                <a href="{{ route('harian.index', ['tanggal' => $unclosedPreviousRawDate]) }}"
                   class="shrink-0 self-start text-xs font-medium text-amber-800 underline transition-colors hover:text-amber-950 sm:self-auto dark:text-amber-300">
                    Buka Tanggal {{ \Carbon\Carbon::parse($unclosedPreviousRawDate)->format('d-m-Y') }} &rarr;
                </a>
            </div>
        @endif

        {{-- Baris Judul, Status & Filter Tanggal --}}
        <div class="flex flex-col justify-between gap-4 border-b border-zinc-200/80 pb-4 dark:border-white/8 lg:flex-row lg:items-center">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">Laporan Makelaran Harian</h1>
                    @if($laporan->exists && ! empty($laporan->kode))
                        <span class="inline-flex items-center rounded-md border border-zinc-200 bg-zinc-50 px-2 py-0.5 font-mono text-xs font-semibold text-zinc-700 dark:border-white/10 dark:bg-white/5 dark:text-zinc-200">
                            {{ $laporan->kode }}
                        </span>
                    @endif
                    @if(!$laporan->exists)
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                            <span class="h-1.5 w-1.5 rounded-full bg-zinc-400"></span>
                            Arsip kosong
                        </span>
                    @elseif($laporan->isHqApproved())
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#0F6E56] dark:text-emerald-400">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                            Laporan Selesai
                        </span>
                    @elseif($laporan->isClosed() && $laporan->hasSetorLaba() && !$laporan->isSetorLabaApproved())
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-sky-700 dark:text-sky-400">
                            <span class="h-1.5 w-1.5 rounded-full bg-sky-600 dark:bg-sky-400"></span>
                            Menunggu Admin Area
                        </span>
                    @elseif($laporan->isClosed())
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-red-700 dark:text-red-400">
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
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    <span class="font-mono">{{ $laporan->kode_toko ?? session('kode_toko') }}</span>
                    {{ session('store_call') }} &middot;
                    {{ \Carbon\Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d F Y') }}
                </p>
            </div>

            <form action="{{ route('harian.index') }}" method="GET" class="flex flex-wrap items-center gap-2 no-print">
                <label for="tanggal" class="text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    Tanggal
                </label>
                <input type="date" name="tanggal" id="tanggal" value="{{ $tanggal }}" max="{{ date('Y-m-d') }}"
                       onchange="this.form.submit()"
                       class="h-9 rounded-lg border border-zinc-300 bg-white px-2.5 text-sm font-medium text-zinc-900 transition-colors focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#11151f] dark:text-zinc-100">
                <a href="{{ route('harian.index') }}"
                   class="inline-flex h-9 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:bg-white/5">
                    Hari ini
                </a>
            </form>
        </div>
    </div>

    {{-- 3 Kartu Modal Awal --}}
    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        {{-- Saldo Awal --}}
        <div class="mkl-panel mkl-kpi p-5">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Saldo awal</div>
            <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($laporan->saldo_awal, 0, ',', '.') }}
            </div>
        </div>

        {{-- Pinjam Modal Kasir --}}
        <div class="mkl-panel mkl-kpi flex items-start justify-between gap-2 p-5">
            <div>
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Pinjam modal kasir</div>
                <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                    Rp {{ number_format($laporan->pinjam_modal_kasir, 0, ',', '.') }}
                </div>
            </div>
            @if($canTransact)
                <button type="button" onclick="openEditModal('pinjam_modal_kasir', 'Pinjam Modal Kasir', {{ $laporan->pinjam_modal_kasir }})"
                        class="no-print inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-zinc-500 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:text-zinc-400 dark:hover:border-emerald-500 dark:hover:text-emerald-400"
                        title="Edit nilai">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                </button>
            @elseif($isToday && !$laporan->isClosed() && !empty($blockingUnclosedDate))
                <button type="button" disabled
                        class="no-print inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-zinc-300 opacity-60 cursor-not-allowed dark:border-white/10 dark:text-zinc-600"
                        title="Diblokir: selesaikan tutup laporan tanggal {{ $blockingUnclosedDate['formatted_dash'] }} terlebih dahulu">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                </button>
            @endif
        </div>

        {{-- Tambahan Modal --}}
        <div class="mkl-panel mkl-kpi flex items-start justify-between gap-2 p-5">
            <div>
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Tambahan modal</div>
                <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                    Rp {{ number_format($laporan->tambahan_modal, 0, ',', '.') }}
                </div>
            </div>
            @if($canTransact)
                <button type="button" onclick="openEditModal('tambahan_modal', 'Tambahan Modal', {{ $laporan->tambahan_modal }})"
                        class="no-print inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-zinc-500 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:text-zinc-400 dark:hover:border-emerald-500 dark:hover:text-emerald-400"
                        title="Edit nilai">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                </button>
            @elseif($isToday && !$laporan->isClosed() && !empty($blockingUnclosedDate))
                <button type="button" disabled
                        class="no-print inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-zinc-300 opacity-60 cursor-not-allowed dark:border-white/10 dark:text-zinc-600"
                        title="Diblokir: selesaikan tutup laporan tanggal {{ $blockingUnclosedDate['formatted_dash'] }} terlebih dahulu">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                </button>
            @endif
        </div>
    </div>

    {{-- Grid Dua Kolom: Tabel Pembelian & Tabel Penjualan --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">

        {{-- Kolom Kiri: Tabel Pembelian --}}
        <div class="mkl-panel flex flex-col">
            <div class="mkl-panel-head flex items-center justify-between gap-2 px-4 py-3">
                <div class="flex items-center gap-2 min-w-0">
                    <h2 class="truncate text-sm font-semibold">Tabel Pembelian</h2>
                    <span class="shrink-0 font-mono text-xs opacity-80">
                        {{ $laporan->pembelian->count() }} entri
                    </span>
                </div>
                @if($canTransact)
                    <button type="button" onclick="openModalPembelian()"
                            class="no-print inline-flex h-8 shrink-0 items-center rounded-lg bg-[#0F6E56] px-3 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer whitespace-nowrap">
                        + Tambah pembelian
                    </button>
                @elseif($isToday && !$laporan->isClosed() && !empty($blockingUnclosedDate))
                    <button type="button" disabled
                            class="no-print inline-flex h-8 shrink-0 items-center rounded-lg bg-zinc-200 px-3 text-xs font-medium text-zinc-500 cursor-not-allowed whitespace-nowrap dark:bg-white/10 dark:text-zinc-500"
                            title="Diblokir: tutup laporan tanggal {{ $blockingUnclosedDate['formatted_dash'] }} terlebih dahulu">
                        + Tambah pembelian
                    </button>
                @endif
            </div>

            <div class="max-h-96 flex-1 overflow-x-auto overflow-y-auto rounded-b-xl">
                <table class="mkl-tbl w-full border-collapse text-left text-xs">
                    <thead class="mkl-tbl-head sticky top-0 z-10">
                        <tr>
                            <th class="w-10 px-3 py-2.5 text-center font-semibold">No</th>
                            <th class="px-3 py-2.5 font-semibold">Supplier</th>
                            <th class="px-3 py-2.5 font-semibold">KETERANGAN</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Total</th>
                            <th class="w-16 px-3 py-2.5 text-center font-semibold">Bukti</th>
                            <th class="w-12 px-3 py-2.5 text-center font-semibold no-print">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="mkl-tbl-body mkl-tbl-zebra tabular-nums">
                        @forelse($laporan->pembelian as $index => $item)
                            <tr class="hover:bg-zinc-50 dark:hover:bg-[#161b26]">
                                <td class="px-3 py-2.5 text-center font-mono text-zinc-500">{{ $index + 1 }}</td>
                                <td class="px-3 py-2.5 font-medium text-zinc-900 dark:text-zinc-100" title="{{ $item->nama_supplier }}">
                                    {{ $item->nama_supplier }}
                                </td>
                                <td class="max-w-36 truncate px-3 py-2.5 text-zinc-600 dark:text-zinc-400" title="{{ $item->keterangan }}">
                                    {{ $item->keterangan ?: '-' }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right font-medium text-zinc-900 dark:text-zinc-100">
                                    Rp {{ number_format($item->harga_total, 0, ',', '.') }}
                                </td>
                                <td class="px-3 py-2.5 text-center">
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
                                <td class="px-3 py-2.5 text-center no-print">
                                    @if($canTransact)
                                        <form id="form_delete_pembelian_{{ $item->id }}" action="{{ route('pembelian.destroy', $item->id) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button" onclick="confirmDeletePembelian({{ $item->id }}, '{{ addslashes($item->nama_supplier) }}')"
                                                    class="inline-flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition-colors hover:bg-red-50 hover:text-red-600 cursor-pointer dark:hover:bg-red-950/30 dark:hover:text-red-400"
                                                    title="Hapus">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </form>
                                    @elseif($isToday && !$laporan->isClosed() && !empty($blockingUnclosedDate))
                                        <button type="button" disabled
                                                class="inline-flex h-7 w-7 items-center justify-center rounded-md text-zinc-300 opacity-60 cursor-not-allowed dark:text-zinc-600"
                                                title="Diblokir: tutup laporan tanggal {{ $blockingUnclosedDate['formatted_dash'] }} terlebih dahulu">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    @else
                                        <span class="text-zinc-300 dark:text-zinc-600">&mdash;</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
                                    Belum ada transaksi pembelian pada tanggal ini
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="mkl-tbl-foot font-medium">
                        <tr>
                            <td colspan="3" class="px-3 py-2.5 font-semibold">
                                Total pembelian
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold tabular-nums">
                                Rp {{ number_format($totalPembelian, 0, ',', '.') }}
                            </td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Kolom Kanan: Tabel Penjualan (Daftar Nota) --}}
        <div id="tabelPenjualanSection" class="mkl-panel flex flex-col">
            <div class="mkl-panel-head flex items-center justify-between gap-2 px-4 py-3">
                <div class="flex items-center gap-2 min-w-0">
                    <h2 class="truncate text-sm font-semibold">Tabel Penjualan (Daftar Nota)</h2>
                    <span class="shrink-0 font-mono text-xs opacity-80">
                        {{ $laporan->notaPenjualan->count() }} nota
                    </span>
                </div>
                @if($canTransact)
                    <button type="button" onclick="openModalNotaBaru()"
                            class="no-print inline-flex h-8 shrink-0 items-center rounded-lg bg-[#0F6E56] px-3 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer whitespace-nowrap">
                        + Tambah penjualan
                    </button>
                @elseif($isToday && !$laporan->isClosed() && !empty($blockingUnclosedDate))
                    <button type="button" disabled
                            class="no-print inline-flex h-8 shrink-0 items-center rounded-lg bg-zinc-200 px-3 text-xs font-medium text-zinc-500 cursor-not-allowed whitespace-nowrap dark:bg-white/10 dark:text-zinc-500"
                            title="Diblokir: tutup laporan tanggal {{ $blockingUnclosedDate['formatted_dash'] }} terlebih dahulu">
                        + Tambah penjualan
                    </button>
                @endif
            </div>
            @if($laporan->isKasirVerified())
                <div class="flex items-center gap-2 border-b border-zinc-200 bg-zinc-50 px-4 py-2 text-xs text-[#0F6E56] dark:border-[#1e2433] dark:bg-[#151a26] dark:text-emerald-400">
                    <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                    <span class="truncate font-medium">Kasir terverifikasi: {{ $laporan->kasir_verified_name }}</span>
                </div>
            @endif

            <div class="max-h-96 flex-1 overflow-x-auto overflow-y-auto rounded-b-xl">
                <table class="mkl-tbl w-full border-collapse text-left text-xs">
                    <thead class="mkl-tbl-head sticky top-0 z-10">
                        <tr>
                            <th class="checklist-col w-10 px-3 py-2.5 text-center font-semibold {{ ($laporan->isKasirVerified() && !$laporan->isClosed()) ? '' : 'hidden' }}">Cek</th>
                            <th class="w-10 px-3 py-2.5 text-center font-semibold">No</th>
                            <th class="px-3 py-2.5 font-semibold">Kode nota</th>
                            <th class="px-3 py-2.5 text-center font-semibold">Item</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Total</th>
                            <th class="w-24 px-3 py-2.5 text-center font-semibold no-print">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="mkl-tbl-body tabular-nums">
                        @forelse($laporan->notaPenjualan as $index => $nota)
                            <tr class="cursor-pointer select-none hover:bg-zinc-50 dark:hover:bg-[#161b26]" onclick="toggleNotaDropdown({{ $nota->id }})">
                                <td class="checklist-col px-3 py-2.5 text-center {{ ($laporan->isKasirVerified() && !$laporan->isClosed()) ? '' : 'hidden' }}" onclick="event.stopPropagation()">
                                    <input type="checkbox" id="chk-nota-{{ $nota->id }}"
                                           class="nota-checklist-box h-4 w-4 rounded border-zinc-300 text-[#0F6E56] focus:ring-[#0F6E56] cursor-pointer"
                                           onchange="handleNotaCheck({{ $nota->id }}, this)">
                                </td>
                                <td class="px-3 py-2.5 text-center font-mono text-zinc-500">
                                    {{ $index + 1 }}
                                </td>
                                <td class="px-3 py-2.5 font-mono font-medium text-zinc-900 dark:text-zinc-100">
                                    <div class="flex items-center gap-1.5">
                                        <svg id="chevron-nota-{{ $nota->id }}" class="h-3.5 w-3.5 shrink-0 text-zinc-400 transition-transform duration-150" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                        </svg>
                                        <span>{{ $nota->kode_nota }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 text-center text-zinc-600 dark:text-zinc-400">
                                    {{ $nota->items->count() }} item
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right font-medium text-zinc-900 dark:text-zinc-100">
                                    Rp {{ number_format($nota->total, 0, ',', '.') }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center no-print" onclick="event.stopPropagation()">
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
                                </td>
                            </tr>
                            {{-- Dropdown Rincian Item Nota --}}
                            <tr id="dropdown-nota-{{ $nota->id }}" class="hidden bg-zinc-50/70 dark:bg-white/2">
                                <td colspan="6" class="p-3">
                                    <div class="space-y-2 rounded-lg border border-zinc-200/80 bg-white p-3 dark:border-white/8 dark:bg-[#11151f]">
                                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200/70 pb-2 text-xs text-zinc-600 dark:border-white/8 dark:text-zinc-400">
                                            <div class="flex flex-wrap items-center gap-4">
                                                <span>Kasir: <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $nota->kasir ?? '-' }}</span></span>
                                                <span>Sales: <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $nota->sales ?? '-' }}</span></span>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-3 tabular-nums">
                                                <span>Bayar: <span class="font-medium text-zinc-900 dark:text-zinc-100">Rp {{ number_format($nota->bayar_nominal, 0, ',', '.') }}</span></span>
                                                <span>Kembali: <span class="font-medium text-zinc-900 dark:text-zinc-100">Rp {{ number_format($nota->kembalian, 0, ',', '.') }}</span></span>
                                            </div>
                                        </div>
                                        <div class="overflow-x-auto rounded-md border border-slate-200 dark:border-slate-700">
                                            <table class="mkl-tbl w-full text-left text-xs tabular-nums">
                                                <thead class="mkl-tbl-head">
                                                    <tr>
                                                        <th class="w-8 px-2 py-1.5 text-center font-semibold">No</th>
                                                        <th class="px-2 py-1.5 font-semibold">Barang</th>
                                                        <th class="w-24 px-2 py-1.5 text-center font-semibold">Qty</th>
                                                        <th class="w-28 px-2 py-1.5 text-right font-semibold">Harga satuan</th>
                                                        <th class="w-28 px-2 py-1.5 text-right font-semibold">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="mkl-tbl-body mkl-tbl-zebra">
                                                    @forelse($nota->items as $i => $item)
                                                        <tr>
                                                            <td class="px-2 py-1.5 text-center font-mono text-zinc-400">{{ $i + 1 }}</td>
                                                            <td class="px-2 py-1.5 font-medium text-zinc-800 dark:text-zinc-200">{{ $item->display_nama }}</td>
                                                            <td class="px-2 py-1.5 text-center text-zinc-600 dark:text-zinc-400">{{ rtrim(rtrim(number_format((float) $item->qty, 2, ',', '.'), '0'), ',') }}</td>
                                                            <td class="whitespace-nowrap px-2 py-1.5 text-right text-zinc-600 dark:text-zinc-400">Rp {{ number_format($item->harga_satuan, 0, ',', '.') }}</td>
                                                            <td class="whitespace-nowrap px-2 py-1.5 text-right font-medium text-zinc-900 dark:text-zinc-100">Rp {{ number_format($item->total, 0, ',', '.') }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="5" class="px-2 py-3 text-center text-zinc-500 dark:text-zinc-400">
                                                                Tidak ada rincian barang pada nota ini
                                                            </td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
                                    Belum ada nota penjualan pada tanggal ini
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="mkl-tbl-foot font-medium">
                        <tr>
                            <td class="checklist-col {{ ($laporan->isKasirVerified() && !$laporan->isClosed()) ? '' : 'hidden' }}"></td>
                            <td colspan="3" class="px-3 py-2.5 font-semibold">
                                Total penjualan
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold tabular-nums">
                                Rp {{ number_format($totalPenjualan, 0, ',', '.') }}
                            </td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

    </div>

    {{-- Panel Ringkasan Keuangan Harian --}}
    <div class="mkl-panel overflow-hidden">
        <div class="mkl-panel-head px-5 py-3.5">
            <h3 class="text-sm font-semibold">
                Ringkasan keuangan
            </h3>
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

            @php
                $setorStatus = $laporan->exists ? $laporan->setorLabaApprovalStatus() : 'none';
            @endphp
            <div class="flex flex-col gap-2 bg-zinc-50/60 px-5 py-3 dark:bg-white/2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-medium text-zinc-800 dark:text-zinc-200">Setor laba makelar</span>
                        @if($setorStatus === 'approved')
                            <span class="inline-flex items-center gap-1 rounded-md bg-emerald-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                                Disetujui Admin Area
                            </span>
                        @elseif($setorStatus === 'rejected')
                            <span class="inline-flex items-center gap-1 rounded-md bg-rose-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                                Ditolak
                            </span>
                        @elseif($setorStatus === 'pending')
                            <span class="inline-flex items-center gap-1 rounded-md bg-amber-500 px-2 py-0.5 text-[11px] font-semibold text-white">
                                Menunggu Admin Area
                            </span>
                        @endif
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="font-medium {{ $laporan->setor_laba_mkl != 0 ? ($laporan->setor_laba_mkl < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-zinc-900 dark:text-zinc-100') : 'text-zinc-400' }}">
                            Rp {{ number_format($laporan->setor_laba_mkl, 0, ',', '.') }}
                        </span>
                        @if($canEditSetorLaba)
                            <button type="button" onclick="openEditModal('setor_laba_mkl', 'Setor Laba Makelar', {{ $laporan->setor_laba_mkl }})"
                                    class="no-print inline-flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition-colors hover:bg-zinc-100 hover:text-[#0F6E56] cursor-pointer dark:hover:bg-white/6 dark:hover:text-emerald-400"
                                    title="{{ $setorStatus === 'rejected' ? 'Koreksi Setor Laba' : 'Edit nilai' }}">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                            </button>
                        @elseif(!empty($existingMonthlySetorLaba) && $isToday && !$laporan->isClosed())
                            <button type="button" disabled
                                    class="no-print inline-flex h-7 w-7 items-center justify-center rounded-md text-zinc-300 opacity-60 cursor-not-allowed dark:text-zinc-600"
                                    title="Setor laba bulan ini sudah diinput pada tanggal {{ $existingMonthlySetorLaba['tanggal_formatted'] }}">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                            </button>
                        @elseif($isToday && !$laporan->isClosed() && !empty($blockingUnclosedDate) && $setorStatus !== 'approved')
                            <button type="button" disabled
                                    class="no-print inline-flex h-7 w-7 items-center justify-center rounded-md text-zinc-300 opacity-60 cursor-not-allowed dark:text-zinc-600"
                                    title="Diblokir: tutup laporan tanggal {{ $blockingUnclosedDate['formatted_dash'] }} terlebih dahulu">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                            </button>
                        @endif
                    </div>
                </div>

                @if($setorStatus === 'rejected' && $setoranLabaApproval)
                    <div class="flex flex-col justify-between gap-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 sm:flex-row sm:items-center dark:border-rose-800/60 dark:bg-rose-950/30 dark:text-rose-200">
                        <div>
                            <span class="font-semibold">Alasan penolakan Admin Area ({{ $setoranLabaApproval->decided_name }}):</span>
                            <span>{{ $setoranLabaApproval->alasan_tolak }}</span>
                        </div>
                        @if($canAjukanUlangSetoran)
                            <form action="{{ route('harian.ajukanUlangSetoran', $laporan->id) }}" method="POST" class="shrink-0 no-print">
                                @csrf
                                <button type="submit"
                                        class="inline-flex h-7 items-center rounded-md bg-rose-600 px-3 text-xs font-medium text-white transition-colors hover:bg-rose-700 cursor-pointer">
                                    Ajukan Ulang
                                </button>
                            </form>
                        @endif
                    </div>
                @elseif($setorStatus === 'approved' && $setoranLabaApproval)
                    <div class="text-[11px] text-emerald-700 dark:text-emerald-400">
                        Disetujui oleh {{ $setoranLabaApproval->decided_name }} pada {{ $setoranLabaApproval->decided_at ? $setoranLabaApproval->decided_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : '-' }} (terkunci permanen).
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-zinc-500 dark:text-zinc-400">
                    <span>
                        Laba bulan ini belum disetor:
                        <strong class="font-semibold tabular-nums {{ $labaBelumDisetorBulan < 0 ? 'text-rose-600 dark:text-rose-400' : ($labaBelumDisetorBulan > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-zinc-600 dark:text-zinc-300') }}">
                            {{ $labaBelumDisetorBulan < 0 ? '-Rp ' : 'Rp ' }}{{ number_format(abs($labaBelumDisetorBulan), 0, ',', '.') }}
                        </strong>
                    </span>
                    @if($totalSetorLabaBulan != 0)
                        <span class="tabular-nums">
                            Sudah disetor bulan ini: {{ $totalSetorLabaBulan < 0 ? '-Rp ' : 'Rp ' }}{{ number_format(abs($totalSetorLabaBulan), 0, ',', '.') }}
                        </span>
                    @endif
                </div>

                @if(!empty($existingMonthlySetorLaba))
                    <div class="text-[11px] text-amber-700 dark:text-amber-400">
                        Setor laba bulan ini sudah diinput pada tanggal
                        <a href="{{ route('harian.index', ['tanggal' => $existingMonthlySetorLaba['tanggal_raw']]) }}" class="font-semibold underline hover:text-amber-900 dark:hover:text-amber-200">{{ $existingMonthlySetorLaba['tanggal_formatted'] }}</a>
                        (Rp {{ number_format($existingMonthlySetorLaba['nominal'], 0, ',', '.') }}). Batas input setor laba adalah 1x per bulan.
                    </div>
                @endif
            </div>

            <div class="flex items-center justify-between bg-zinc-50/60 px-5 py-3 dark:bg-white/2">
                <span class="font-medium text-zinc-800 dark:text-zinc-200">Setor modal makelar</span>
                <div class="flex items-center gap-2">
                    <span class="font-medium {{ $laporan->setor_modal_mkl > 0 ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400' }}">
                        Rp {{ number_format($laporan->setor_modal_mkl, 0, ',', '.') }}
                    </span>
                    @if($canTransact)
                        <button type="button" onclick="openEditModal('setor_modal_mkl', 'Setor Modal Makelar', {{ $laporan->setor_modal_mkl }})"
                                class="no-print inline-flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition-colors hover:bg-zinc-100 hover:text-[#0F6E56] cursor-pointer dark:hover:bg-white/6 dark:hover:text-emerald-400"
                                title="Edit nilai">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                            </svg>
                        </button>
                    @elseif($isToday && !$laporan->isClosed() && !empty($blockingUnclosedDate))
                        <button type="button" disabled
                                class="no-print inline-flex h-7 w-7 items-center justify-center rounded-md text-zinc-300 opacity-60 cursor-not-allowed dark:text-zinc-600"
                                title="Diblokir: tutup laporan tanggal {{ $blockingUnclosedDate['formatted_dash'] }} terlebih dahulu">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                            </svg>
                        </button>
                    @endif
                </div>
            </div>

            <div class="flex items-center justify-between bg-zinc-50/60 px-5 py-3 dark:bg-white/2">
                <span class="font-medium text-zinc-800 dark:text-zinc-200">Pembulatan</span>
                <div class="flex items-center gap-2">
                    <span class="font-medium {{ $laporan->pembulatan != 0 ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400' }}">
                        Rp {{ number_format($laporan->pembulatan, 0, ',', '.') }}
                    </span>
                    @if($canTransact)
                        <button type="button" onclick="openEditModal('pembulatan', 'Pembulatan', {{ $laporan->pembulatan }})"
                                class="no-print inline-flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition-colors hover:bg-zinc-100 hover:text-[#0F6E56] cursor-pointer dark:hover:bg-white/6 dark:hover:text-emerald-400"
                                title="Edit nilai (-99 s.d. 99)">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                            </svg>
                        </button>
                    @elseif($isToday && !$laporan->isClosed() && !empty($blockingUnclosedDate))
                        <button type="button" disabled
                                class="no-print inline-flex h-7 w-7 items-center justify-center rounded-md text-zinc-300 opacity-60 cursor-not-allowed dark:text-zinc-600"
                                title="Diblokir: tutup laporan tanggal {{ $blockingUnclosedDate['formatted_dash'] }} terlebih dahulu">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                            </svg>
                        </button>
                    @endif
                </div>
            </div>

            {{-- Momen Fokus Utama: Saldo Akhir Laporan Harian --}}
            <div class="mkl-tbl-foot flex flex-col justify-between gap-1 px-5 py-4 sm:flex-row sm:items-center">
                <div>
                    <div class="font-semibold">
                        Saldo Akhir Laporan Harian
                    </div>
                    <div class="text-xs text-slate-600 dark:text-slate-300">
                        Kalkulasi otomatis dari saldo berjalan
                    </div>
                </div>
                <div class="text-2xl font-semibold {{ $saldoAkhir < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
                    Rp {{ number_format($saldoAkhir, 0, ',', '.') }}
                </div>
            </div>
        </div>
    </div>

    {{-- Action Bar Bawah --}}
    @if($laporan->exists)
        <div class="mkl-panel flex flex-wrap items-center justify-end gap-2 p-3 no-print">
            <a href="{{ route('riwayat.export', $tanggal) }}"
               class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3.5 text-xs font-medium text-zinc-800 transition-colors hover:bg-zinc-100 dark:border-white/10 dark:bg-transparent dark:text-zinc-200 dark:hover:bg-white/5">
                <svg class="h-4 w-4 text-zinc-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Export Excel
            </a>

            @if(!$laporan->isClosed())
                <button type="button" id="btnTutupBukuHarian" onclick="handleTutupBukuClick()"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-amber-600 px-4 text-xs font-medium text-white transition-colors hover:bg-amber-700 cursor-pointer"
                        title="Tutup laporan harian">
                    <svg id="btnTutupBukuIcon" class="h-4 w-4 text-white" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                    <span id="btnTutupBukuText">Tutup laporan harian</span>
                </button>
            @endif

            @if($laporan->isClosed())
                <button type="button" onclick="window.open('/harian/print-barcode?tanggal={{ $tanggal }}', '_blank')"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0F6E56] px-4 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer"
                        title="Cetak struk laporan dengan Barcode 1D dan QR Code verifikasi keaslian">
                    <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                    </svg>
                    Cetak struk barcode / QR
                </button>
            @endif
        </div>
    @endif

</div>

    {{-- Hidden Form POST Cetak Nota setelah Pembayaran (CSRF + Tab Baru) --}}
    <form id="formPrintNotaAfterPay" action="" method="POST" target="_blank" class="hidden no-print">
        @csrf
    </form>

    {{-- ================= MODALS TERPISAH ================= --}}
    @include('harian.modals.pembelian')
    @include('harian.modals.nota-baru')
    @include('harian.modals.pembayaran-kasir')
    @include('harian.modals.edit-field')
    @include('harian.modals.attachment')
    @include('harian.modals.verifikasi-kasir')
    @include('harian.modals.approval-kepala-toko')

@push('scripts')
<script>
    // =========================================================================
    // UNIVERSAL MODAL ANIMATION CONTROLLER (SPRING POP-IN & SMOOTH EXIT)
    // =========================================================================
    function openModalWithAnim(modalId, callback) {
        const modal = typeof modalId === 'string' ? document.getElementById(modalId) : modalId;
        if (!modal) return;
        modal.classList.remove('is-closing', 'hidden');
        modal.classList.add('modal-backdrop-anim');
        if (typeof callback === 'function') {
            setTimeout(callback, 60);
        }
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

    // Filter input angka agar tidak perlu pakai type="number" (bebas tombol up/down & scroll tidak sengaja)
    function sanitizeNumericInput(el, allowDecimal = false, allowNegative = false) {
        let val = el.value;
        if (allowDecimal) {
            val = val.replace(/,/g, '.');
        }
        const isNegative = allowNegative && val.startsWith('-');
        val = val.replace(allowDecimal ? /[^0-9.]/g : /[^0-9]/g, '');
        if (allowDecimal) {
            const parts = val.split('.');
            if (parts.length > 2) {
                val = parts[0] + '.' + parts.slice(1).join('');
            }
        }
        // Hapus angka 0 berlebih di depan (misal 05000 -> 5000), tapi tetap pertahankan 0.5 untuk desimal
        val = val.replace(/^0+(?=\d)/, '');
        el.value = (isNegative ? '-' : '') + val;
    }

    // Format angka menjadi tampilan ribuan bertitik secara visual (contoh: 150000 -> "150.000")
    function formatRibuan(value, allowNegative = false) {
        if (value === null || value === undefined || value === '') return '';
        let str = String(value).trim();
        const isNegative = allowNegative && str.startsWith('-');
        if (typeof value === 'number') {
            str = String(Math.round(Math.abs(value)));
        } else {
            str = str.replace(/[^0-9]/g, '');
        }
        str = str.replace(/^0+(?=\d)/, '');
        if (str === '') return isNegative ? '-' : '';
        const formatted = str.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return (isNegative ? '-' : '') + formatted;
    }

    // Ubah teks bertitik ribuan kembali ke angka murni (contoh: "150.000" -> 150000)
    function parseRibuan(value) {
        if (value === null || value === undefined || value === '') return 0;
        const cleaned = String(value).replace(/\./g, '').replace(/[^0-9-]/g, '');
        const num = parseFloat(cleaned);
        return isNaN(num) ? 0 : num;
    }

    // Handler oninput untuk input mata uang bertitik ribuan + mempertahankan posisi kursor
    function formatCurrencyInput(el, allowNegative = false) {
        const start = el.selectionStart;
        const oldVal = el.value;
        const prefix = start !== null ? oldVal.slice(0, start) : oldVal;
        const hasLeadingMinus = allowNegative && oldVal.startsWith('-') && prefix.length > 0;
        const digitsBeforeCursor = prefix.replace(/[^0-9]/g, '').length + (hasLeadingMinus ? 1 : 0);

        const formatted = formatRibuan(oldVal, allowNegative);
        el.value = formatted;

        if (start !== null) {
            let newPos = 0;
            let seen = 0;
            for (let i = 0; i < formatted.length && seen < digitsBeforeCursor; i++) {
                if (formatted[i] !== '.') {
                    seen++;
                }
                newPos = i + 1;
            }
            el.setSelectionRange(newPos, newPos);
        }
    }

    // Tutup Buku 2 Langkah dalam 1 Tombol Utama:
    // Klik 1: Verifikasi Kasir (Tahap 1)
    // Checklist Nota: Tiap cek otomatis membuka dropdown item
    // Klik 2: Approval Kepala Toko / Deputy (Tahap 2) setelah semua nota dicentang
    let isKasirVerified = {{ $laporan->isKasirVerified() ? 'true' : 'false' }};
    let verifiedKasirData = @json($laporan->isKasirVerified() ? ['nip' => $laporan->kasir_verified_nip, 'nama' => $laporan->kasir_verified_name] : null);
    const checkedNotaIds = new Set();
    const totalNotasCount = {{ $laporan->notaPenjualan->count() }};
    const unclosedPrevCount = {{ $unclosedPreviousCount ?? 0 }};
    const unclosedPrevDate = @json($unclosedPreviousDate ?? null);
    const unclosedPrevRawDate = @json($unclosedPreviousRawDate ?? null);

    function handleTutupBukuClick() {
        if (unclosedPrevCount > 0) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Hari Sebelumnya Belum Ditutup',
                    html: `Tidak dapat menutup laporan: ${unclosedPrevCount === 1 ? `Laporan harian tanggal <b>${unclosedPrevDate}</b> belum ditutup laporan.` : `Terdapat <b>${unclosedPrevCount}</b> hari sebelumnya yang belum ditutup laporan (dimulai dari tanggal <b>${unclosedPrevDate}</b>).`}<br><br>Harap selesaikan dan tutup laporan hari-hari sebelumnya terlebih dahulu secara berurutan agar saldo berjalan valid.`,
                    showCancelButton: true,
                    confirmButtonColor: '#0F6E56',
                    confirmButtonText: `Buka Laporan ${unclosedPrevDate}`,
                    cancelButtonText: 'Tutup'
                }).then((result) => {
                    if (result.isConfirmed && unclosedPrevRawDate) {
                        window.location.href = `{{ route('harian.index') }}?tanggal=${unclosedPrevRawDate}`;
                    }
                });
            } else {
                alert(`Tidak dapat menutup laporan: Laporan tanggal ${unclosedPrevDate} belum ditutup laporan.`);
            }
            return;
        }

        if (!isKasirVerified) {
            openVerifikasiKasirModal();
            return;
        }

        if (totalNotasCount > 0 && checkedNotaIds.size < totalNotasCount) {
            const sisa = totalNotasCount - checkedNotaIds.size;
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Pemeriksaan Belum Lengkap',
                    text: `Masih ada ${sisa} nota penjualan yang belum diperiksa. Kepala Toko wajib memeriksa dan mencentang semua nota di tabel penjualan sebelum menyetujui tutup laporan.`,
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert(`Masih ada ${sisa} nota yang belum dicentang. Silakan periksa semua nota terlebih dahulu.`);
            }
            const tbl = document.getElementById('tabelPenjualanSection');
            if (tbl) tbl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        openApprovalKepalaTokoModal();
    }

    function updateTutupBukuButtonState() {
        const btn = document.getElementById('btnTutupBukuHarian');
        const txt = document.getElementById('btnTutupBukuText');
        const icon = document.getElementById('btnTutupBukuIcon');
        if (!btn || !txt) return;

        if (!isKasirVerified) {
            txt.textContent = 'Tutup Laporan Harian';
            btn.className = 'bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 text-sm rounded-md font-medium transition inline-flex items-center gap-1.5 cursor-pointer shadow-xs';
            if (icon) {
                icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />';
            }
        } else {
            if (totalNotasCount > 0 && checkedNotaIds.size < totalNotasCount) {
                txt.textContent = `Tutup Laporan (${checkedNotaIds.size}/${totalNotasCount} Diperiksa)`;
                btn.className = 'bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 text-sm rounded-md font-medium transition inline-flex items-center gap-1.5 cursor-pointer shadow-xs';
                if (icon) {
                    icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />';
                }
            } else {
                txt.textContent = 'Approval Kepala Toko (Siap Tutup Laporan)';
                btn.className = 'bg-[#0F6E56] hover:bg-[#085041] text-white px-4 py-2 text-sm rounded-md font-medium transition inline-flex items-center gap-1.5 cursor-pointer shadow-xs ring-2 ring-emerald-400/50';
                if (icon) {
                    icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />';
                }
            }
        }
    }

    function openVerifikasiKasirModal() {
        const nip = document.getElementById('kasir_nip');
        const code = document.getElementById('kasir_password');
        if (nip) nip.value = '';
        if (code) code.value = '';
        document.getElementById('kasir_verify_error')?.classList.add('hidden');
        openModalWithAnim('modalVerifikasiKasir', () => { if (nip) nip.focus(); });
    }

    function closeVerifikasiKasirModal() {
        closeModalWithAnim('modalVerifikasiKasir', () => {
            const nip = document.getElementById('kasir_nip');
            const code = document.getElementById('kasir_password');
            if (nip) nip.value = '';
            if (code) code.value = '';
        });
    }

    let isSubmittingKasirVerify = false;
    function submitVerifikasiKasir() {
        if (isSubmittingKasirVerify) return;

        const nip = (document.getElementById('kasir_nip')?.value || '').trim();
        const codeEl = document.getElementById('kasir_password');
        const password = codeEl?.value || '';
        const errorDiv = document.getElementById('kasir_verify_error');

        if (codeEl) codeEl.value = '';

        if (!nip || !password) {
            if (errorDiv) {
                errorDiv.textContent = 'Harap masukkan NIP dan Password kasir.';
                errorDiv.classList.remove('hidden');
            }
            return;
        }

        isSubmittingKasirVerify = true;
        const btn = document.getElementById('btnSubmitVerifikasiKasir');
        if (btn) {
            btn.disabled = true;
            btn.classList.add('opacity-50', 'cursor-not-allowed');
            btn.innerHTML = `
                <svg class="animate-spin -ml-1 mr-2 h-3.5 w-3.5 text-white inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                Memverifikasi...
            `;
        }

        fetch("{{ route('harian.verifyKasir', $laporan->id ?? 0) }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ nip, password })
        })
        .then(res => res.json().then(data => ({ status: res.status, body: data })))
        .then(({ status, body }) => {
            isSubmittingKasirVerify = false;
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('opacity-50', 'cursor-not-allowed');
                btn.innerHTML = 'Verifikasi Kasir &amp; Lanjutkan &rarr;';
            }
            if (status === 200 && body.success) {
                closeVerifikasiKasirModal();
                isKasirVerified = true;
                verifiedKasirData = body.kasir;
                const kasirName = body.kasir?.nama || nip;

                // Tampilkan nama kasir terverifikasi pada modal approval KT
                const ktKasirBadge = document.getElementById('ktModalKasirName');
                if (ktKasirBadge) ktKasirBadge.textContent = kasirName;

                // Munculkan kolom checklist di tabel penjualan
                document.querySelectorAll('.checklist-col').forEach(el => el.classList.remove('hidden'));

                updateTutupBukuButtonState();

                // Scroll ke tabel penjualan
                const tbl = document.getElementById('tabelPenjualanSection');
                if (tbl) tbl.scrollIntoView({ behavior: 'smooth', block: 'center' });

                if (window.Swal) {
                    Swal.fire({
                        icon: 'info',
                        title: 'Kasir Terverifikasi',
                        text: `Kasir (${kasirName}) berhasil diverifikasi. Silakan periksa dan centang nota pada tabel penjualan, lalu klik tombol Tutup Laporan kembali untuk konfirmasi penutupan.`,
                        confirmButtonColor: '#0F6E56'
                    });
                }
            } else {
                if (errorDiv) {
                    errorDiv.textContent = body.message || 'Verifikasi kasir gagal.';
                    errorDiv.classList.remove('hidden');
                }
            }
        })
        .catch(() => {
            isSubmittingKasirVerify = false;
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('opacity-50', 'cursor-not-allowed');
                btn.innerHTML = 'Verifikasi Kasir &amp; Lanjutkan &rarr;';
            }
            if (errorDiv) {
                errorDiv.textContent = 'Terjadi kesalahan sistem saat memverifikasi kasir.';
                errorDiv.classList.remove('hidden');
            }
        });
    }

    // Toggle dropdown item list nota
    function toggleNotaDropdown(notaId, forceOpen = false) {
        const row = document.getElementById(`dropdown-nota-${notaId}`);
        const chevron = document.getElementById(`chevron-nota-${notaId}`);
        if (!row) return;

        const isCurrentlyHidden = row.classList.contains('hidden') || row.style.display === 'none';
        if (forceOpen || isCurrentlyHidden) {
            row.classList.remove('hidden');
            row.style.display = 'table-row';
            if (chevron) chevron.classList.add('rotate-90');
        } else {
            row.classList.add('hidden');
            row.style.display = 'none';
            if (chevron) chevron.classList.remove('rotate-90');
        }
    }

    // State checklist nota untuk Tutup Buku (client-side only review)
    function handleNotaCheck(notaId, checkbox) {
        if (checkbox.checked) {
            checkedNotaIds.add(notaId);
            // Otomatis buka dropdown list item agar Kepala Toko membaca detail transaksi
            toggleNotaDropdown(notaId, true);
        } else {
            checkedNotaIds.delete(notaId);
        }
        updateTutupBukuButtonState();
    }

    // Tahap 2: Buka Modal Approval Kepala Toko / Deputy
    function openApprovalKepalaTokoModal() {
        if (totalNotasCount > 0 && checkedNotaIds.size < totalNotasCount) {
            const sisa = totalNotasCount - checkedNotaIds.size;
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Pemeriksaan Belum Lengkap',
                    text: `Masih ada ${sisa} nota yang belum dicentang/diperiksa oleh Kepala Toko.`,
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert(`Harap periksa dan centang seluruh nota (${checkedNotaIds.size}/${totalNotasCount}) terlebih dahulu.`);
            }
            return;
        }

        const nip = document.getElementById('approval_officer_nip');
        const code = document.getElementById('approval_officer_code');
        if (nip) nip.value = '';
        if (code) code.value = '';

        if (verifiedKasirData?.nama) {
            const ktKasirBadge = document.getElementById('ktModalKasirName');
            if (ktKasirBadge) ktKasirBadge.textContent = verifiedKasirData.nama;
        }

        document.getElementById('approval_error_msg')?.classList.add('hidden');
        openModalWithAnim('modalApprovalKepalaToko', () => { if (nip) nip.focus(); });
    }

    function closeApprovalKepalaTokoModal() {
        closeModalWithAnim('modalApprovalKepalaToko', () => {
            const nip = document.getElementById('approval_officer_nip');
            const code = document.getElementById('approval_officer_code');
            if (nip) nip.value = '';
            if (code) code.value = '';
        });
    }

    let isSubmittingTutupBuku = false;
    function submitTutupBuku() {
        if (isSubmittingTutupBuku) return;

        const nip = (document.getElementById('approval_officer_nip')?.value || '').trim();
        const codeEl = document.getElementById('approval_officer_code');
        const password = codeEl?.value || '';
        const errorDiv = document.getElementById('approval_error_msg');

        if (codeEl) codeEl.value = '';

        if (!nip || !password) {
            if (errorDiv) {
                errorDiv.textContent = 'Harap masukkan NIP dan Password Kepala Toko / Deputy.';
                errorDiv.classList.remove('hidden');
            }
            return;
        }

        isSubmittingTutupBuku = true;
        const btn = document.getElementById('btn_confirm_tutup_buku');
        if (btn) {
            btn.disabled = true;
            btn.classList.add('opacity-50', 'cursor-not-allowed');
            btn.innerHTML = `
                <svg class="animate-spin -ml-1 mr-2 h-3.5 w-3.5 text-white inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                Memproses Tutup Laporan...
            `;
        }

        fetch("{{ route('harian.tutupBuku', $laporan->id ?? 0) }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ nip, password })
        })
        .then(res => res.json().then(data => ({ status: res.status, body: data })))
        .then(({ status, body }) => {
            if (status === 200 && body.success) {
                closeApprovalKepalaTokoModal();
                if (window.Swal) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Tutup Laporan Berhasil!',
                        text: body.message,
                        confirmButtonColor: '#0F6E56'
                    }).then(() => reloadHarianPage());
                } else {
                    alert(body.message);
                    reloadHarianPage();
                }
            } else {
                isSubmittingTutupBuku = false;
                if (btn) {
                    btn.disabled = false;
                    btn.classList.remove('opacity-50', 'cursor-not-allowed');
                    btn.innerHTML = 'Konfirmasi Tutup Laporan';
                }
                if (errorDiv) {
                    errorDiv.textContent = body.message || 'Gagal melakukan tutup laporan.';
                    errorDiv.classList.remove('hidden');
                }
                if (window.Swal) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Tutup Laporan Ditolak',
                        text: body.message || 'Gagal melakukan tutup laporan.',
                        confirmButtonColor: '#0F6E56'
                    });
                }
            }
        })
        .catch(() => {
            isSubmittingTutupBuku = false;
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('opacity-50', 'cursor-not-allowed');
                btn.innerHTML = 'Konfirmasi Tutup Laporan';
            }
            if (errorDiv) {
                errorDiv.textContent = 'Terjadi kesalahan sistem saat memproses tutup laporan.';
                errorDiv.classList.remove('hidden');
            }
        });
    }

    // Buka Buku Harian untuk hari ini (tanpa NIP/password)
    function confirmBukaBuku() {
        const doOpen = () => {
            fetch("{{ route('harian.bukaBuku', $laporan->id ?? 0) }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(body => {
                if (body.success) {
                    if (window.Swal) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Buku Dibuka Kembali',
                            text: body.message,
                            confirmButtonColor: '#0F6E56'
                        }).then(() => reloadHarianPage());
                    } else {
                        alert(body.message);
                        reloadHarianPage();
                    }
                } else {
                    if (window.Swal) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: body.message || 'Gagal membuka kembali buku.',
                            confirmButtonColor: '#0F6E56'
                        });
                    } else {
                        alert(body.message || 'Gagal membuka kembali buku.');
                    }
                }
            })
            .catch(() => {
                alert('Terjadi kesalahan saat memproses buka buku.');
            });
        };

        if (window.Swal) {
            Swal.fire({
                icon: 'question',
                title: 'Buka Kembali Buku Hari Ini?',
                text: 'Membuka kembali buku harian akan mengizinkan penambahan dan pengubahan transaksi hari ini. Status verifikasi kasir dan persetujuan nota penjualan akan direset kembali ke pending.',
                showCancelButton: true,
                confirmButtonColor: '#0F6E56',
                cancelButtonColor: '#6B7280',
                confirmButtonText: 'Ya, Buka Buku',
                cancelButtonText: 'Batal'
            }).then(result => {
                if (result.isConfirmed) {
                    doOpen();
                }
            });
        } else {
            if (confirm('Apakah Anda yakin ingin membuka kembali buku transaksi hari ini?')) {
                doOpen();
            }
        }
    }
    let tempNotaItems = [];
    let currentDetailNotaId = null;

    function formatRupiah(number) {
        return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR' }).format(number);
    }

    // Modal Pembelian
    let isSubmittingPembelian = false;
    function openModalPembelian() {
        isSubmittingPembelian = false;
        const btn = document.getElementById('btnSimpanPembelian');
        if (btn) {
            btn.disabled = false;
            btn.classList.remove('opacity-50', 'cursor-not-allowed');
            btn.innerHTML = 'Simpan Entri';
        }
        const btnBatal = document.getElementById('btnBatalPembelian');
        if (btnBatal) {
            btnBatal.disabled = false;
            btnBatal.classList.remove('opacity-50', 'cursor-not-allowed');
        }
        openModalWithAnim('modalPembelian');
    }
    function closeModalPembelian() {
        closeModalWithAnim('modalPembelian');
        const infoBox = document.getElementById('attachmentCompressInfo');
        if (infoBox) infoBox.classList.add('hidden');
    }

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

        openModalWithAnim('modalAttachment');
    }

    function closeAttachmentModal() {
        closeModalWithAnim('modalAttachment', () => {
            const img = document.getElementById('attachmentImage');
            const pdf = document.getElementById('attachmentPdf');
            if (img) img.src = '';
            if (pdf) pdf.src = '';
            currentAttachmentZoom = 1;
            currentAttachmentPanX = 0;
            currentAttachmentPanY = 0;
            currentAttachmentRotation = 0;
        });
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
                    currentAttachmentPanY = 40; // Bias slightly downwards so top of invoice is clear
                    updateAttachmentTransform(true);
                }
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        initAttachmentPanControls();
    });

    // Modal Nota Baru
    let isSubmittingNota = false;
    function openModalNotaBaru() {
        isSubmittingNota = false;
        const btnSelesaikan = document.getElementById('btnSelesaikanPembayaran');
        if (btnSelesaikan) {
            btnSelesaikan.disabled = false;
            btnSelesaikan.classList.remove('opacity-50', 'cursor-not-allowed');
            btnSelesaikan.innerHTML = `
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                Selesaikan Pembayaran
            `;
        }
        const btnBukaBayar = document.getElementById('btnBukaModalBayar');
        if (btnBukaBayar) {
            btnBukaBayar.disabled = false;
            btnBukaBayar.classList.remove('opacity-50', 'cursor-not-allowed');
        }
        const btnTambahItem = document.getElementById('btnTambahItemNota');
        if (btnTambahItem) {
            btnTambahItem.disabled = false;
            btnTambahItem.classList.remove('opacity-50', 'cursor-not-allowed');
        }

        tempNotaItems = [];
        selectedBarangMeta = { kode_barang: null, nama_barang: '' };
        renderTempNotaTable();
        if (window.jQuery) {
            $('#nota_kasir').val('').trigger('change');
            $('#nota_sales').val('').trigger('change');
            $('#select_nama_barang').val(null).trigger('change');
        }
        document.getElementById('input_qty').value = 1;
        document.getElementById('input_harga_satuan').value = '';
        calculateItemTotal();

        openModalWithAnim('modalNotaBaru', () => {
            initSelect2Petugas();
            initSelect2Barang();
            if (window.jQuery) {
                $('#nota_kasir').val('').trigger('change');
                $('#nota_sales').val('').trigger('change');
            }
        });
    }
    function closeModalNotaBaru() {
        closeModalWithAnim('modalNotaBaru');
    }

    function initSelect2Petugas() {
        if (typeof jQuery !== 'undefined' && typeof jQuery.fn.select2 !== 'undefined') {
            $('.select2-petugas').each(function() {
                const $select = $(this);
                if (!$select.hasClass('select2-hidden-accessible')) {
                    $select.select2({
                        dropdownParent: $('#modalNotaBaru'),
                        width: '100%',
                        placeholder: $select.data('placeholder') || '-- Pilih --'
                    });
                }
            });
        }
    }

    // Select2 Autocomplete & Search Barang (A1: dukung kode_barang + nama_barang, tetap boleh ketik bebas)
    let selectedBarangMeta = { kode_barang: null, nama_barang: '' };

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function initSelect2Barang() {
        if (typeof jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') return;

        const $selectBarang = $('#select_nama_barang');
        if ($selectBarang.hasClass('select2-hidden-accessible')) return;

        $selectBarang.select2({
            dropdownParent: $('#modalNotaBaru'),
            width: '100%',
            placeholder: 'Cari kode / nama barang atau ketik bebas...',
            allowClear: true,
            tags: true, // Memungkinkan input nama barang baru/custom tanpa kode
            createTag: function (params) {
                const term = (params.term || '').trim();
                if (term === '') return null;
                return {
                    id: term,
                    text: term,
                    kode_barang: null,
                    nama_barang: term,
                    isCustomTag: true
                };
            },
            ajax: {
                url: '{{ route("produk.search") }}',
                dataType: 'json',
                delay: 200,
                data: function (params) {
                    return {
                        q: params.term || ''
                    };
                },
                transport: function (params, success, failure) {
                    const req = jQuery.ajax(params);
                    req.then(success);
                    req.fail(function (jqXHR, textStatus) {
                        // Jika endpoint/Portal gagal merespons, tetap kembalikan array kosong agar input bebas (tags) tetap lancar
                        if (textStatus === 'abort') {
                            failure();
                            return;
                        }
                        success([]);
                    });
                    return req;
                },
                processResults: function (data) {
                    const list = Array.isArray(data) ? data : [];
                    return {
                        results: list.map(function(item) {
                            const kode = (item.kode_barang || '').trim();
                            const nama = (item.nama_barang || '').trim();
                            return {
                                id: kode ? `${kode}|||${nama}` : nama,
                                text: kode ? `${kode} - ${nama}` : nama,
                                kode_barang: kode || null,
                                nama_barang: nama,
                                source: item.source || (kode ? 'tmabrg' : 'local')
                            };
                        })
                    };
                },
                cache: true
            },
            templateResult: function (item) {
                if (item.loading) return item.text;
                const $row = jQuery('<div class="flex items-center justify-between gap-2"></div>');
                $row.append(jQuery('<span class="truncate"></span>').text(item.text || ''));
                if (item.source === 'barkos') {
                    $row.append(jQuery('<span class="shrink-0 rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-medium text-[#0F6E56]">Barkos</span>'));
                } else if (item.isCustomTag) {
                    $row.append(jQuery('<span class="shrink-0 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800">Ketik baru</span>'));
                }
                return $row;
            },
            minimumInputLength: 0
        });

        // Ketika barang dipilih (via tombol Enter atau panah Up/Down)
        $selectBarang.on('select2:select', function (e) {
            const data = e.params.data || {};
            selectedBarangMeta = {
                kode_barang: data.kode_barang ? String(data.kode_barang).trim() : null,
                nama_barang: (data.nama_barang || data.text || '').trim()
            };
            // Pindahkan fokus langsung ke input QTY tanpa harus menyentuh mouse
            setTimeout(() => {
                const qtyInput = document.getElementById('input_qty');
                if (qtyInput) {
                    qtyInput.focus();
                    qtyInput.select();
                }
            }, 60);
        });

        $selectBarang.on('select2:clear', function () {
            selectedBarangMeta = { kode_barang: null, nama_barang: '' };
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        initSelect2Petugas();
        initSelect2Barang();
    });

    // Keyboard navigation (Enter) dari QTY -> Harga -> Tambah Item
    document.addEventListener('keydown', function(e) {
        const modal = document.getElementById('modalNotaBaru');
        if (!modal || modal.classList.contains('hidden')) return;

        if (e.key === 'Enter') {
            const id = e.target?.id;
            if (id === 'input_qty') {
                e.preventDefault();
                const hrg = document.getElementById('input_harga_satuan');
                hrg?.focus();
                hrg?.select();
            } else if (id === 'input_harga_satuan') {
                e.preventDefault();
                addItemToNota();
            }
        }
    });

    function calculateItemTotal() {
        const qty = parseFloat(document.getElementById('input_qty').value) || 0;
        const harga = parseRibuan(document.getElementById('input_harga_satuan').value);
        const total = Math.max(0, qty * harga);
        const el = document.getElementById('input_total_display');
        if (el) {
            const formatted = new Intl.NumberFormat('id-ID').format(total);
            if ('value' in el) el.value = formatted;
            el.textContent = formatted;
        }
    }

    let isAddingItemToNota = false;
    function addItemToNota() {
        if (isAddingItemToNota) return;
        isAddingItemToNota = true;
        setTimeout(() => { isAddingItemToNota = false; }, 300);

        let kodeBarang = selectedBarangMeta.kode_barang || null;
        let nama = (selectedBarangMeta.nama_barang || '').trim();

        if (!nama) {
            let rawVal = '';
            if (window.jQuery) {
                rawVal = $('#select_nama_barang').val() || '';
                if (!rawVal) {
                    rawVal = $('.select2-container--open .select2-search__field').val() || '';
                }
            }
            if (!rawVal) {
                const sel = document.getElementById('select_nama_barang');
                rawVal = sel ? sel.value : '';
            }
            rawVal = String(rawVal || '').trim();
            if (rawVal.includes('|||')) {
                const parts = rawVal.split('|||');
                kodeBarang = parts[0]?.trim() || null;
                nama = parts.slice(1).join('|||').trim();
            } else {
                kodeBarang = null;
                nama = rawVal;
            }
        }

        const qty = parseFloat(document.getElementById('input_qty').value) || 0;
        const harga = parseRibuan(document.getElementById('input_harga_satuan').value);

        if (!nama) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Peringatan',
                    text: 'Silakan pilih atau ketik nama barang terlebih dahulu.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('Silakan pilih atau ketik nama barang.');
            }
            return;
        }
        if (qty <= 0) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Peringatan',
                    text: 'Jumlah (QTY) harus lebih besar dari 0.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('Jumlah (QTY) harus lebih besar dari 0.');
            }
            return;
        }
        if (harga < 0) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Peringatan',
                    text: 'Harga satuan tidak boleh negatif.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('Harga satuan tidak boleh negatif.');
            }
            return;
        }

        const total = Math.max(0, qty * harga);
        const displayNama = kodeBarang ? `${kodeBarang} - ${nama}` : nama;

        tempNotaItems.push({
            kode_barang: kodeBarang,
            nama_barang: nama,
            display_nama: displayNama,
            qty: qty,
            harga_satuan: harga,
            total: total
        });

        selectedBarangMeta = { kode_barang: null, nama_barang: '' };
        if (window.jQuery) {
            $('#select_nama_barang').val(null).trigger('change');
        }
        document.getElementById('input_qty').value = 1;
        document.getElementById('input_harga_satuan').value = '';
        calculateItemTotal();

        renderTempNotaTable();

        if (window.Toast) {
            Toast.fire({
                icon: 'success',
                title: `${displayNama} ditambahkan ke daftar nota.`
            });
        }

        // Buka kembali Select2 barang untuk mengetik item berikutnya
        setTimeout(() => {
            if (window.jQuery) {
                $('#select_nama_barang').select2('open');
            }
        }, 150);
    }

    function removeItemFromNota(index) {
        tempNotaItems.splice(index, 1);
        renderTempNotaTable();
        if (window.Toast) {
            Toast.fire({
                icon: 'info',
                title: 'Barang dihapus dari daftar nota.'
            });
        }
    }

    function renderTempNotaTable() {
        const tbody = document.getElementById('nota_items_table_body');
        const count = tempNotaItems.length;

        tbody.innerHTML = '';

        if (count === 0) {
            tbody.innerHTML = `
                <tr id="empty_nota_row">
                    <td colspan="7" class="py-12 text-center text-slate-400 italic">
                        No data available in table
                    </td>
                </tr>`;
            document.getElementById('display_grand_total_nota').textContent = '0';
            return;
        }

        let grandTotal = 0;
        tempNotaItems.forEach((item, index) => {
            grandTotal += item.total;
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-slate-50/80 transition';
            const labelBarang = item.display_nama || (item.kode_barang ? `${item.kode_barang} - ${item.nama_barang}` : item.nama_barang);
            tr.innerHTML = `
                <td class="py-2.5 px-3 text-center text-slate-500 font-medium">${index + 1}</td>
                <td class="py-2.5 px-3 font-semibold text-slate-800">${escapeHtml(labelBarang)}</td>
                <td class="py-2.5 px-3 text-center font-medium">${item.qty}</td>
                <td class="py-2.5 px-3 text-right text-slate-600">${new Intl.NumberFormat('id-ID').format(item.harga_satuan)}</td>
                <td class="py-2.5 px-3 text-right font-black text-slate-900">${new Intl.NumberFormat('id-ID').format(item.total)}</td>
                <td class="py-2.5 px-3">
                    <input type="text" placeholder="Nama mixing (opsional)" class="w-full bg-white border border-gray-300 rounded px-2 py-1 text-xs focus:ring-1 focus:ring-[#0F6E56]">
                </td>
                <td class="py-2.5 px-3 text-center">
                    <button type="button" onclick="removeItemFromNota(${index})"
                            class="text-red-500 hover:text-red-700 p-1 transition cursor-pointer" title="Hapus">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </button>
                </td>
            `;
            tbody.appendChild(tr);
        });

        document.getElementById('display_grand_total_nota').textContent = new Intl.NumberFormat('id-ID').format(grandTotal);
    }

    // Modal Pembayaran Kasir Functions
    function getTempNotaGrandTotal() {
        return tempNotaItems.reduce((acc, item) => acc + (parseFloat(item.total) || 0), 0);
    }

    function openPaymentModal() {
        if (tempNotaItems.length === 0) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Daftar Barang Kosong',
                    text: 'Daftar item nota masih kosong. Tambahkan minimal 1 barang sebelum melakukan pembayaran.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('Daftar item nota masih kosong. Tambahkan minimal 1 barang.');
            }
            return;
        }

        const kasir = (window.jQuery ? $('#nota_kasir').val() : document.getElementById('nota_kasir')?.value)?.trim();
        if (!kasir) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Kasir Wajib Dipilih',
                    text: 'Silakan pilih Kasir terlebih dahulu sebelum melakukan pembayaran.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('Kasir wajib dipilih.');
            }
            return;
        }

        const sales = (window.jQuery ? $('#nota_sales').val() : document.getElementById('nota_sales')?.value)?.trim();
        if (!sales) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'User Sales Wajib Dipilih',
                    text: 'Silakan pilih User Sales terlebih dahulu sebelum melakukan pembayaran.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('User Sales wajib dipilih.');
            }
            return;
        }

        const total = getTempNotaGrandTotal();

        isSubmittingNota = false;
        const btnSelesaikan = document.getElementById('btnSelesaikanPembayaran');
        if (btnSelesaikan) {
            btnSelesaikan.disabled = false;
            btnSelesaikan.classList.remove('opacity-50', 'cursor-not-allowed');
            btnSelesaikan.innerHTML = `
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                Selesaikan Pembayaran
            `;
        }
        const btnBatalPay = document.getElementById('btnBatalPembayaran');
        if (btnBatalPay) {
            btnBatalPay.disabled = false;
            btnBatalPay.classList.remove('opacity-50', 'cursor-not-allowed');
        }

        document.getElementById('pay_grand_total_display').textContent = new Intl.NumberFormat('id-ID').format(total);
        document.getElementById('pay_kasir_summary').textContent = kasir;
        document.getElementById('pay_sales_summary').textContent = sales || '-';

        // Nominal pembayaran otomatis terisi sesuai total tagihan
        const bayarInput = document.getElementById('input_bayar_nominal');
        bayarInput.value = total > 0 ? formatRibuan(total) : '0';
        calculateKembalian();

        openModalWithAnim('modalPembayaranKasir', () => {
            bayarInput.focus();
            bayarInput.select();
        });
    }

    function closePaymentModal() {
        closeModalWithAnim('modalPembayaranKasir');
    }

    function calculateKembalian() {
        const total = getTempNotaGrandTotal();
        const bayar = parseRibuan(document.getElementById('input_bayar_nominal').value);
        const kembalian = bayar - total;

        const kembalianDisplay = document.getElementById('pay_kembalian_display');
        const statusBadge = document.getElementById('badge_kembalian_status');
        const labelKembalian = document.getElementById('label_kembalian');
        const box = document.getElementById('box_kembalian');

        if (bayar <= 0) {
            kembalianDisplay.textContent = '0';
            labelKembalian.textContent = 'Kembalian';
            labelKembalian.className = 'font-medium text-zinc-600 dark:text-slate-400';
            statusBadge.className = 'rounded-md bg-zinc-200/80 px-2 py-0.5 text-[11px] font-medium text-zinc-700 dark:bg-slate-800 dark:text-slate-300';
            statusBadge.textContent = 'Belum Dibayar';
            box.className = 'flex items-center justify-between rounded-lg border border-zinc-200/80 bg-zinc-50 px-3.5 py-2.5 text-xs dark:border-slate-800 dark:bg-slate-900/60';
        } else if (kembalian < 0) {
            const kurang = Math.abs(kembalian);
            kembalianDisplay.textContent = new Intl.NumberFormat('id-ID').format(kurang);
            labelKembalian.textContent = 'Kurang Bayar';
            labelKembalian.className = 'font-medium text-red-700 dark:text-red-400';
            statusBadge.className = 'rounded-md bg-red-100 px-2 py-0.5 text-[11px] font-medium text-red-700 dark:bg-red-950 dark:text-red-300';
            statusBadge.textContent = 'Kurang Bayar';
            box.className = 'flex items-center justify-between rounded-lg border border-red-200 bg-red-50/70 px-3.5 py-2.5 text-xs dark:border-red-900/50 dark:bg-red-950/25';
        } else if (kembalian === 0) {
            kembalianDisplay.textContent = '0';
            labelKembalian.textContent = 'Kembalian';
            labelKembalian.className = 'font-medium text-[#0F6E56] dark:text-emerald-400';
            statusBadge.className = 'rounded-md bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-[#0F6E56] dark:bg-emerald-950 dark:text-emerald-300';
            statusBadge.textContent = 'Uang Pas';
            box.className = 'flex items-center justify-between rounded-lg border border-emerald-200/80 bg-emerald-50/60 px-3.5 py-2.5 text-xs dark:border-emerald-900/50 dark:bg-emerald-950/25';
        } else {
            kembalianDisplay.textContent = new Intl.NumberFormat('id-ID').format(kembalian);
            labelKembalian.textContent = 'Kembalian';
            labelKembalian.className = 'font-medium text-[#0F6E56] dark:text-emerald-400';
            statusBadge.className = 'rounded-md bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-[#0F6E56] dark:bg-emerald-950 dark:text-emerald-300';
            statusBadge.textContent = 'Lebih Bayar';
            box.className = 'flex items-center justify-between rounded-lg border border-emerald-200/80 bg-emerald-50/60 px-3.5 py-2.5 text-xs dark:border-emerald-900/50 dark:bg-emerald-950/25';
        }
    }

    function executeFinalPayment() {
        if (isSubmittingNota) return;

        const total = getTempNotaGrandTotal();
        const bayar = parseRibuan(document.getElementById('input_bayar_nominal').value);
        const kembalian = bayar - total;

        if (bayar < total) {
            const kurang = Math.abs(kembalian);
            if (window.Swal) {
                Swal.fire({
                    title: 'Uang Kurang',
                    text: `Uang yang dibayarkan kurang Rp ${new Intl.NumberFormat('id-ID').format(kurang)} dari total tagihan. Apakah ingin tetap melanjutkan?`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#0F6E56',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Tetap Lanjutkan',
                    cancelButtonText: 'Perbaiki Nominal',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        submitNotaPenjualan('pending', bayar, kembalian);
                    }
                });
            } else {
                if (confirm(`Uang kurang Rp ${new Intl.NumberFormat('id-ID').format(kurang)}. Lanjutkan?`)) {
                    submitNotaPenjualan('pending', bayar, kembalian);
                }
            }
            return;
        }

        submitNotaPenjualan('pending', bayar, kembalian);
    }

    function submitNotaDirectly(statusType) {
        if (isSubmittingNota) return;

        if (tempNotaItems.length === 0) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Daftar Barang Kosong',
                    text: 'Daftar item nota masih kosong. Tambahkan minimal 1 barang sebelum menyimpan.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('Daftar item nota masih kosong. Tambahkan minimal 1 barang.');
            }
            return;
        }

        const sales = (window.jQuery ? $('#nota_sales').val() : document.getElementById('nota_sales')?.value)?.trim();
        if (!sales) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'User Sales Wajib Dipilih',
                    text: 'Silakan pilih User Sales terlebih dahulu sebelum menyimpan nota.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('User Sales wajib dipilih.');
            }
            return;
        }

        if (window.Swal) {
            Swal.fire({
                title: 'Simpan Nota Pending?',
                text: 'Nota akan disimpan sebagai pending tanpa nominal pembayaran langsung.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#f59e0b',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Simpan Pending',
                cancelButtonText: 'Batal',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    submitNotaPenjualan('pending', 0, 0);
                }
            });
        } else {
            submitNotaPenjualan('pending', 0, 0);
        }
    }

    function submitNotaPenjualan(statusType, bayarNominal = 0, kembalianNominal = 0) {
        if (isSubmittingNota) return;

        if (tempNotaItems.length === 0) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Daftar Barang Kosong',
                    text: 'Daftar item nota masih kosong. Tambahkan minimal 1 barang sebelum menyimpan.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('Daftar item nota masih kosong. Tambahkan minimal 1 barang.');
            }
            return;
        }

        const kasir = (window.jQuery ? $('#nota_kasir').val() : document.getElementById('nota_kasir')?.value)?.trim();
        const sales = (window.jQuery ? $('#nota_sales').val() : document.getElementById('nota_sales')?.value)?.trim();

        if (!kasir) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Kasir Wajib Dipilih',
                    text: 'Silakan pilih Kasir terlebih dahulu.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('Kasir wajib dipilih.');
            }
            return;
        }

        if (!sales) {
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'User Sales Wajib Dipilih',
                    text: 'Silakan pilih User Sales terlebih dahulu.',
                    confirmButtonColor: '#0F6E56'
                });
            } else {
                alert('User Sales wajib dipilih.');
            }
            return;
        }

        isSubmittingNota = true;

        const btnSelesaikan = document.getElementById('btnSelesaikanPembayaran');
        const btnBatalPay = document.getElementById('btnBatalPembayaran');
        if (btnSelesaikan) {
            btnSelesaikan.disabled = true;
            btnSelesaikan.classList.add('opacity-50', 'cursor-not-allowed');
            btnSelesaikan.innerHTML = `
                <svg class="animate-spin -ml-1 mr-2 h-3.5 w-3.5 text-white inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                Menyimpan...
            `;
        }
        if (btnBatalPay) {
            btnBatalPay.disabled = true;
            btnBatalPay.classList.add('opacity-50', 'cursor-not-allowed');
        }

        const btnBukaBayar = document.getElementById('btnBukaModalBayar');
        if (btnBukaBayar) {
            btnBukaBayar.disabled = true;
            btnBukaBayar.classList.add('opacity-50', 'cursor-not-allowed');
        }
        const btnTambahItem = document.getElementById('btnTambahItemNota');
        if (btnTambahItem) {
            btnTambahItem.disabled = true;
            btnTambahItem.classList.add('opacity-50', 'cursor-not-allowed');
        }

        const resetNotaButtons = () => {
            isSubmittingNota = false;
            if (btnSelesaikan) {
                btnSelesaikan.disabled = false;
                btnSelesaikan.classList.remove('opacity-50', 'cursor-not-allowed');
                btnSelesaikan.innerHTML = `
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    Selesaikan Pembayaran
                `;
            }
            if (btnBatalPay) {
                btnBatalPay.disabled = false;
                btnBatalPay.classList.remove('opacity-50', 'cursor-not-allowed');
            }
            if (btnBukaBayar) {
                btnBukaBayar.disabled = false;
                btnBukaBayar.classList.remove('opacity-50', 'cursor-not-allowed');
            }
            if (btnTambahItem) {
                btnTambahItem.disabled = false;
                btnTambahItem.classList.remove('opacity-50', 'cursor-not-allowed');
            }
        };

        const kasirSelect = document.getElementById('nota_kasir');
        const kasirNip = (window.jQuery
            ? $('#nota_kasir option:selected').data('nip')
            : kasirSelect?.options?.[kasirSelect.selectedIndex]?.dataset?.nip) || null;

        const payload = {
            laporan_harian_id: {{ $laporan->id ?? 0 }},
            items: tempNotaItems,
            kasir: kasir,
            kasir_nip: kasirNip ? String(kasirNip).trim() : null,
            sales: sales,
            bayar_nominal: bayarNominal,
            kembalian: kembalianNominal,
            _token: document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        };

        fetch('{{ route('nota.store') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': payload._token
            },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(res => {
            if (res.success) {
                const createdNotaId = res.nota_id;
                const printUrl = res.print_url || (createdNotaId ? `/nota/${createdNotaId}/print` : '');
                if (window.Swal) {
                    let printedAfterPay = false;
                    Swal.fire({
                        icon: 'success',
                        title: 'Nota Berhasil Disimpan!',
                        text: res.message || 'Nota penjualan berhasil dibuat.',
                        showCancelButton: Boolean(createdNotaId),
                        confirmButtonText: createdNotaId ? 'Cetak Nota' : 'Selesai',
                        cancelButtonText: 'Tutup',
                        confirmButtonColor: '#0F6E56',
                        cancelButtonColor: '#64748b',
                        preConfirm: () => {
                            if (createdNotaId && printUrl) {
                                const printForm = document.getElementById('formPrintNotaAfterPay');
                                if (printForm) {
                                    printForm.action = printUrl;
                                    printForm.submit();
                                    printedAfterPay = true;
                                }
                            }
                            return true;
                        }
                    }).then(() => {
                        if (printedAfterPay) {
                            setTimeout(() => reloadHarianPage(), 250);
                        } else {
                            reloadHarianPage();
                        }
                    });
                } else {
                    reloadHarianPage();
                }
            } else {
                resetNotaButtons();
                if (window.Swal) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Menyimpan',
                        text: res.message || 'Gagal menyimpan nota.',
                        confirmButtonColor: '#ef4444'
                    });
                } else {
                    alert(res.message || 'Gagal menyimpan nota.');
                }
            }
        })
        .catch(() => {
            resetNotaButtons();
            if (window.Swal) {
                Swal.fire({
                    icon: 'error',
                    title: 'Kesalahan Sistem',
                    text: 'Terjadi kesalahan jaringan saat menyimpan nota.',
                    confirmButtonColor: '#ef4444'
                });
            } else {
                alert('Terjadi kesalahan saat menyimpan nota.');
            }
        });
    }

    // Navigasi ulang ringan memanfaatkan cache aset browser + tampilkan indikator loading
    function reloadHarianPage() {
        if (window.Swal) {
            Swal.fire({
                title: 'Memuat ulang data...',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
        }
        window.location.assign(window.location.href);
    }

    // SweetAlert Konfirmasi Hapus Pembelian
    function confirmDeletePembelian(id, supplier) {
        if (window.Swal) {
            Swal.fire({
                title: 'Hapus Pembelian?',
                text: `Apakah Anda yakin ingin menghapus entri pembelian dari "${supplier}"? Data yang dihapus tidak dapat dikembalikan.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    document.getElementById(`form_delete_pembelian_${id}`)?.submit();
                }
            });
        } else {
            if (confirm(`Hapus entri pembelian dari ${supplier}?`)) {
                document.getElementById(`form_delete_pembelian_${id}`)?.submit();
            }
        }
    }

    // Modal Edit Field Finansial
    let isSubmittingEditField = false;

    function handleEditFieldInput(input) {
        if (!input) return;
        if (input.dataset.isPembulatan === 'true') {
            const raw = String(input.value || '');
            const isNeg = raw.trimStart().startsWith('-');
            let digits = raw.replace(/[^0-9]/g, '');
            if (digits.length > 1) {
                digits = digits.replace(/^0+/, '') || '0';
            }
            // Batasi langsung maksimal 2 digit (-99 s.d. 99) agar user tidak bisa mengetik > 99 atau < -99
            if (digits.length > 2) {
                digits = digits.slice(0, 2);
            }
            input.value = isNeg
                ? (digits === '0' ? '-' : ('-' + digits))
                : digits;
            return;
        }
        const allowNeg = input.dataset.allowNegative === 'true';
        formatCurrencyInput(input, allowNeg);
    }

    function openEditModal(fieldName, fieldLabel, currentValue) {
        isSubmittingEditField = false;
        const btnEdit = document.getElementById('btnSimpanEditField');
        if (btnEdit) {
            btnEdit.disabled = false;
            btnEdit.classList.remove('opacity-50', 'cursor-not-allowed');
            btnEdit.innerHTML = 'Simpan Perubahan';
        }
        document.getElementById('edit_field_title').textContent = `Ubah ${fieldLabel}`;
        document.getElementById('edit_field_label').textContent = `${fieldLabel} (Rp)`;
        document.getElementById('edit_field_name').name = fieldName;
        const editValInput = document.getElementById('edit_field_value');
        const editHint = document.getElementById('edit_field_hint');
        const isPembulatan = (fieldName === 'pembulatan');
        const isSetorLaba = (fieldName === 'setor_laba_mkl');
        const allowNegative = isPembulatan || isSetorLaba;
        editValInput.name = fieldName;
        editValInput.dataset.allowNegative = allowNegative ? 'true' : 'false';
        editValInput.dataset.isPembulatan = isPembulatan ? 'true' : 'false';
        if (isPembulatan) {
            editValInput.maxLength = 3;
            editValInput.setAttribute('inputmode', 'text');
        } else if (isSetorLaba) {
            editValInput.removeAttribute('maxlength');
            editValInput.setAttribute('inputmode', 'text');
        } else {
            editValInput.removeAttribute('maxlength');
            editValInput.setAttribute('inputmode', 'numeric');
        }
        if (editHint) {
            if (isPembulatan) {
                editHint.textContent = 'Bilangan bulat antara -99 sampai 99 (maks. 2 digit).';
                editHint.classList.remove('hidden');
            } else if (isSetorLaba) {
                editHint.textContent = 'Bilangan bulat positif atau negatif (contoh -50.000 khusus koreksi kelebihan setor bulan lalu). Setiap setoran/koreksi melewati persetujuan Admin Area.';
                editHint.classList.remove('hidden');
            } else {
                editHint.textContent = '';
                editHint.classList.add('hidden');
            }
        }
        editValInput.value = (parseFloat(currentValue) === 0 || currentValue === '' || currentValue === null)
            ? ''
            : (isPembulatan ? String(Math.trunc(parseFloat(currentValue))) : formatRibuan(parseFloat(currentValue), allowNegative));
        openModalWithAnim('modalEditField', () => {
            editValInput.focus();
            editValInput.select();
        });
    }
    function closeEditModal() {
        closeModalWithAnim('modalEditField');
    }

    // Pastikan browser tidak mem-prefill atau menyimpan cache kredensial pada input approval
    // Dan pasang proteksi pencegahan double submit pada form entri data
    window.addEventListener('DOMContentLoaded', function() {
        updateTutupBukuButtonState();
        ['approval_officer_nip', 'approval_officer_code', 'tutup_buku_officer_nip', 'tutup_buku_officer_code', 'buka_buku_officer_nip', 'buka_buku_officer_code', 'kasir_nip', 'kasir_password'].forEach(function(id) {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });

        // Form Pembelian: bersihkan format titik ribuan sebelum kirim & cegah double submit
        const formPembelian = document.getElementById('formPembelian');
        if (formPembelian) {
            formPembelian.addEventListener('submit', function(e) {
                if (isSubmittingPembelian) {
                    e.preventDefault();
                    return false;
                }
                const hargaTotalInput = document.getElementById('harga_total');
                if (hargaTotalInput) {
                    const numericHarga = parseRibuan(hargaTotalInput.value);
                    if (numericHarga < 1) {
                        e.preventDefault();
                        hargaTotalInput.focus();
                        if (window.Swal) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Harga Tidak Valid',
                                text: 'Harga total pembelian harus lebih besar dari 0.',
                                confirmButtonColor: '#0F6E56'
                            });
                        } else {
                            alert('Harga total pembelian harus lebih besar dari 0.');
                        }
                        return false;
                    }
                    hargaTotalInput.value = String(numericHarga);
                }
                isSubmittingPembelian = true;
                const btn = document.getElementById('btnSimpanPembelian');
                if (btn) {
                    btn.disabled = true;
                    btn.classList.add('opacity-50', 'cursor-not-allowed');
                    btn.innerHTML = `
                        <svg class="animate-spin -ml-1 mr-2 h-3.5 w-3.5 text-white inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        Menyimpan...
                    `;
                }
                const btnBatal = document.getElementById('btnBatalPembelian');
                if (btnBatal) {
                    btnBatal.disabled = true;
                    btnBatal.classList.add('opacity-50', 'cursor-not-allowed');
                }
            });
        }

        // Form Edit Field: bersihkan format titik ribuan (fallback 0 jika kosong), validasi pembulatan -99..99 & cegah double submit
        const formEditField = document.getElementById('formEditField');
        if (formEditField) {
            formEditField.addEventListener('submit', function(e) {
                if (isSubmittingEditField) {
                    e.preventDefault();
                    return false;
                }
                const editValInput = document.getElementById('edit_field_value');
                if (editValInput) {
                    const parsedVal = parseRibuan(editValInput.value);
                    if (editValInput.name === 'pembulatan') {
                        if (!Number.isInteger(parsedVal) || parsedVal < -99 || parsedVal > 99) {
                            e.preventDefault();
                            editValInput.focus();
                            if (window.Swal) {
                                Swal.fire({
                                    icon: 'warning',
                                    title: 'Nilai Pembulatan Tidak Valid',
                                    text: 'Pembulatan harus berupa bilangan bulat antara -99 sampai 99.',
                                    confirmButtonColor: '#0F6E56'
                                });
                            } else {
                                alert('Pembulatan harus berupa bilangan bulat antara -99 sampai 99.');
                            }
                            return false;
                        }
                    }
                    editValInput.value = String(parsedVal);
                }
                isSubmittingEditField = true;
                const btn = document.getElementById('btnSimpanEditField');
                if (btn) {
                    btn.disabled = true;
                    btn.classList.add('opacity-50', 'cursor-not-allowed');
                    btn.innerHTML = `
                        <svg class="animate-spin -ml-1 mr-2 h-3.5 w-3.5 text-white inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        Menyimpan...
                    `;
                }
            });
        }
    });
</script>
@endpush
@endsection
