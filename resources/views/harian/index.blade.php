@extends('layouts.app')

@section('content')
<div class="space-y-6">

    <!-- Header Laporan & Filter Tanggal -->
    <div>
        <!-- Tutup Buku Status Banner jika hari ini sudah tutup buku -->
        @if($laporan->exists && $laporan->isClosed())
            <div class="mb-4 bg-red-50 border border-red-200 rounded-md p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs shadow-sm">
                <div class="flex items-center space-x-2.5">
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-red-100 text-red-800 border border-red-200">
                        TUTUP BUKU
                    </span>
                    <span class="text-red-900 font-medium">
                        Laporan tanggal <strong>{{ \Carbon\Carbon::parse($tanggal)->format('d/m/Y') }}</strong> telah ditutup oleh <strong>{{ $laporan->closed_by_name ?? $laporan->closed_by_nip }}</strong> pada {{ $laporan->closed_at ? $laporan->closed_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB' : '-' }}. Transaksi baru dan perubahan saldo dikunci.
                    </span>
                </div>
                @if($laporan->tanggal->isToday())
                    <button type="button" onclick="confirmBukaBuku()"
                            class="text-red-700 hover:text-red-900 font-semibold underline cursor-pointer text-xs self-start sm:self-auto">
                        Buka Kembali Buku
                    </button>
                @endif
            </div>
        @endif

        @if(!$laporan->exists)
            <div class="mb-4 bg-slate-50 border border-slate-200 rounded-md p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs shadow-sm">
                <div class="flex items-center space-x-2.5">
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-slate-200 text-slate-700 border border-slate-300">
                        ARSIP KOSONG
                    </span>
                    <span class="text-slate-600 font-medium">
                        Tidak ada riwayat aktivitas atau transaksi toko pada tanggal <strong>{{ \Carbon\Carbon::parse($tanggal)->format('d/m/Y') }}</strong>.
                    </span>
                </div>
                <a href="{{ route('harian.index') }}"
                   class="text-[#0F6E56] hover:underline font-semibold cursor-pointer text-xs self-start sm:self-auto shrink-0">
                    Kembali ke Hari Ini &rarr;
                </a>
            </div>
        @endif

        <!-- Peringatan jika hari-hari sebelumnya belum ditutup buku -->
        @if(!$laporan->isClosed() && !empty($unclosedPreviousDate))
            <div class="mb-4 bg-amber-50 border border-amber-200 rounded-md p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs shadow-sm">
                <div class="flex items-center space-x-2.5">
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                        PERHATIAN
                    </span>
                    <span class="text-amber-900 font-medium">
                        @if($unclosedPreviousCount === 1)
                            Laporan harian tanggal <strong>{{ $unclosedPreviousDate }}</strong> belum ditutup buku. Tutup buku hari ini baru dapat dilakukan setelah hari sebelumnya ditutup secara berurutan.
                        @else
                            Terdapat <strong>{{ $unclosedPreviousCount }}</strong> laporan harian sebelumnya yang belum ditutup buku (dimulai dari tanggal <strong>{{ $unclosedPreviousDate }}</strong>). Tutup buku harus dilakukan berurutan.
                        @endif
                    </span>
                </div>
                <a href="{{ route('harian.index', ['tanggal' => $unclosedPreviousRawDate]) }}"
                   class="text-amber-800 hover:text-amber-950 font-semibold underline cursor-pointer text-xs self-start sm:self-auto shrink-0">
                    Buka Laporan {{ $unclosedPreviousDate }} &rarr;
                </a>
            </div>
        @endif

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3">
            <div class="flex items-center gap-3">
                <h1 class="text-xl font-bold text-gray-900 tracking-tight">Laporan Makelaran Harian</h1>
                @if(!$laporan->exists)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                        Arsip Kosong
                    </span>
                @elseif($laporan->isClosed())
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800 border border-red-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-red-600"></span>
                        Tutup Buku
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200 shadow-xs">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-600"></span>
                        </span>
                        Open / Aktif
                    </span>
                @endif
            </div>
            <div class="text-sm font-medium text-gray-800 bg-white border border-gray-300 px-3 py-1.5 rounded-md self-start sm:self-auto shadow-xs">
                {{ $laporan->kode_toko ?? session('kode_toko') }} {{ session('store_call') }} || {{ \Carbon\Carbon::parse($tanggal)->format('d M Y') }}
            </div>
        </div>

        <!-- Filter Tanggal Bar (Auto-Reload saat ganti tanggal) -->
        <form action="{{ route('harian.index') }}" method="GET" class="flex flex-wrap items-center gap-2.5 no-print pt-1">
            <label for="tanggal" class="text-xs font-medium text-gray-600 uppercase tracking-wider">
                Pilih Tanggal:
            </label>
            <input type="date" name="tanggal" id="tanggal" value="{{ $tanggal }}" max="{{ date('Y-m-d') }}"
                   onchange="this.form.submit()"
                   class="border border-gray-300 rounded-md px-3 py-1.5 text-sm font-medium text-gray-800 bg-white focus:ring-1 focus:ring-[#0F6E56] focus:border-[#0F6E56]">
            <a href="{{ route('harian.index') }}"
                class="border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 px-3.5 py-1.5 rounded-md text-xs font-medium transition">
                Hari Ini
            </a>
        </form>
    </div>

    <!-- 3 Card Modal Awal -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <!-- Saldo Awal (Readonly) -->
        <div class="card-lift bg-[#E1F5EE] border border-[#5DCAA5] rounded-xl p-4 shadow-xs">
            <div class="text-xs font-semibold text-[#085041] mb-1 flex items-center justify-between">
                <span>Saldo Awal</span>
                <span class="w-2 h-2 rounded-full bg-[#0F6E56]"></span>
            </div>
            <div class="text-xl font-bold text-[#0F6E56] tabular-nums">
                Rp {{ number_format($laporan->saldo_awal, 0, ',', '.') }}
            </div>
        </div>

        <!-- Pinjam Modal Kasir -->
        <div class="card-lift bg-white border border-gray-300 rounded-xl p-4 shadow-xs flex items-center justify-between">
            <div>
                <div class="text-xs font-medium text-gray-500 mb-1">
                    Pinjam Modal Kasir
                </div>
                <div class="text-xl font-bold text-gray-900 tabular-nums">
                    Rp {{ number_format($laporan->pinjam_modal_kasir, 0, ',', '.') }}
                </div>
            </div>
            @if(!$laporan->isClosed())
                <button type="button" onclick="openEditModal('pinjam_modal_kasir', 'Pinjam Modal Kasir', {{ $laporan->pinjam_modal_kasir }})"
                        class="no-print p-2 rounded-lg text-gray-400 hover:text-[#0F6E56] hover:bg-emerald-50 transition cursor-pointer" title="Edit Nilai">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                </button>
            @endif
        </div>

        <!-- Tambahan Modal -->
        <div class="card-lift bg-white border border-gray-300 rounded-xl p-4 shadow-xs flex items-center justify-between">
            <div>
                <div class="text-xs font-medium text-gray-500 mb-1">
                    Tambahan Modal
                </div>
                <div class="text-xl font-bold text-gray-900 tabular-nums">
                    Rp {{ number_format($laporan->tambahan_modal, 0, ',', '.') }}
                </div>
            </div>
            @if(!$laporan->isClosed())
                <button type="button" onclick="openEditModal('tambahan_modal', 'Tambahan Modal', {{ $laporan->tambahan_modal }})"
                        class="no-print p-2 rounded-lg text-gray-400 hover:text-[#0F6E56] hover:bg-emerald-50 transition cursor-pointer" title="Edit Nilai">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                </button>
            @endif
        </div>
    </div>

    <!-- Grid Dua Kolom: Tabel Pembelian & Tabel Penjualan -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <!-- Kolom Kiri: Tabel Pembelian -->
        <div class="bg-white border border-gray-200 rounded-md shadow-sm flex flex-col overflow-hidden">
            <div class="px-4 py-3 flex items-center justify-between gap-2 border-b border-gray-200 bg-white">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="font-medium text-sm text-gray-900 truncate">Tabel Pembelian</span>
                    <span class="bg-gray-100 text-gray-600 text-xs px-2 py-0.5 rounded font-medium whitespace-nowrap shrink-0">
                        {{ $laporan->pembelian->count() }} entri
                    </span>
                </div>
                @if(!$laporan->isClosed())
                    <button type="button" onclick="openModalPembelian()"
                            class="no-print bg-[#0F6E56] hover:bg-[#085041] text-white px-3 py-1.5 rounded-md text-xs font-medium transition cursor-pointer whitespace-nowrap shrink-0">
                        + Tambah Pembelian
                    </button>
                @endif
            </div>

            <div class="overflow-x-auto flex-1 max-h-[420px] overflow-y-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead class="bg-[#0F6E56] text-white text-xs font-medium uppercase tracking-wider sticky top-0 z-10">
                        <tr>
                            <th class="py-2.5 px-3 w-10 text-center">NO</th>
                            <th class="py-2.5 px-3">NAMA SUPPLIER</th>
                            <th class="py-2.5 px-3">KETERANGAN</th>
                            <th class="py-2.5 px-3 text-right">HARGA TOTAL</th>
                            <th class="py-2.5 px-3 text-center w-16">BUKTI</th>
                            <th class="py-2.5 px-3 text-center w-12 no-print">#</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white tabular-nums">
                        @forelse($laporan->pembelian as $index => $item)
                            <tr class="hover:bg-gray-50 border-b border-gray-100 transition">
                                <td class="py-2.5 px-3 text-center text-gray-500 text-xs font-medium">{{ $index + 1 }}</td>
                                <td class="py-2.5 px-3 font-medium text-gray-900" title="{{ $item->nama_supplier }}">
                                    {{ $item->nama_supplier }}
                                </td>
                                <td class="py-2.5 px-3 text-xs text-gray-600 max-w-[150px] truncate" title="{{ $item->keterangan }}">
                                    {{ $item->keterangan ?: '-' }}
                                </td>
                                <td class="py-2.5 px-3 text-right font-medium text-gray-900">
                                    Rp {{ number_format($item->harga_total, 0, ',', '.') }}
                                </td>
                                <td class="py-2.5 px-3 text-center">
                                    @if($item->attachment_path)
                                        <button type="button"
                                                onclick="openAttachmentModal('{{ route('pembelian.attachment', $item->id) }}', '{{ strtolower(pathinfo($item->attachment_path, PATHINFO_EXTENSION)) }}', '{{ addslashes($item->nama_supplier) }}')"
                                                class="border border-gray-300 hover:bg-gray-50 text-gray-700 px-2 py-0.5 rounded text-xs font-medium transition cursor-pointer" title="Lihat Lampiran">
                                            Lihat
                                        </button>
                                    @else
                                        <span class="text-gray-300 text-xs">-</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-center no-print">
                                    @if(!$laporan->isClosed())
                                        <form id="form_delete_pembelian_{{ $item->id }}" action="{{ route('pembelian.destroy', $item->id) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button" onclick="confirmDeletePembelian({{ $item->id }}, '{{ addslashes($item->nama_supplier) }}')"
                                                    class="text-red-500 hover:text-red-700 p-1 transition cursor-pointer" title="Hapus">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-gray-300 text-xs">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-8 text-center text-gray-400 text-xs">
                                    Belum ada transaksi pembelian pada tanggal ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50 border-t border-gray-200">
                        <tr>
                            <td colspan="3" class="py-2.5 px-3 font-medium text-gray-700 uppercase text-xs">
                                Total Pembelian
                            </td>
                            <td class="py-2.5 px-3 text-right font-medium text-gray-900 text-sm tabular-nums">
                                Rp {{ number_format($totalPembelian, 0, ',', '.') }}
                            </td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Kolom Kanan: Tabel Penjualan (Nota) -->
        <div id="tabelPenjualanSection" class="bg-white border border-gray-200 rounded-md shadow-sm flex flex-col overflow-hidden">
            <div class="px-4 py-3 flex items-center justify-between gap-2 border-b border-gray-200 bg-white">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="font-medium text-sm text-gray-900 truncate">Tabel Penjualan (Daftar Nota)</span>
                    <span class="bg-gray-100 text-gray-600 text-xs px-2 py-0.5 rounded font-medium whitespace-nowrap shrink-0">
                        {{ $laporan->notaPenjualan->count() }} nota
                    </span>
                </div>
                @if(!$laporan->isClosed())
                    <button type="button" onclick="openModalNotaBaru()"
                            class="no-print bg-[#0F6E56] hover:bg-[#085041] text-white px-3 py-1.5 rounded-md text-xs font-medium transition cursor-pointer whitespace-nowrap shrink-0">
                        + Tambah Penjualan
                    </button>
                @endif
            </div>
            @if($laporan->isKasirVerified())
                <div class="px-4 py-1.5 bg-[#E1F5EE]/70 border-b border-[#5DCAA5]/50 text-[#0F6E56] text-xs font-medium flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-[#0F6E56] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span class="truncate">Kasir: {{ $laporan->kasir_verified_name }}</span>
                </div>
            @endif

            <div class="overflow-x-auto flex-1 max-h-[460px] overflow-y-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead class="bg-[#0F6E56] text-white text-xs font-medium uppercase tracking-wider sticky top-0 z-10">
                        <tr>
                            <th class="checklist-col py-2.5 px-3 w-10 text-center {{ ($laporan->isKasirVerified() && !$laporan->isClosed()) ? '' : 'hidden' }}">CEK</th>
                            <th class="py-2.5 px-3 w-10 text-center">NO</th>
                            <th class="py-2.5 px-3">KODE NOTA</th>
                            <th class="py-2.5 px-3 text-center">JML</th>
                            <th class="py-2.5 px-3 text-right">TOTAL</th>
                            <th class="py-2.5 px-3 text-center w-24">STATUS</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white">
                        @forelse($laporan->notaPenjualan as $index => $nota)
                            <!-- Record Nota (Clickable Dropdown Toggle) -->
                            <tr class="hover:bg-gray-50 border-b border-gray-100 transition cursor-pointer select-none" onclick="toggleNotaDropdown({{ $nota->id }})">
                                <td class="checklist-col py-2.5 px-3 text-center {{ ($laporan->isKasirVerified() && !$laporan->isClosed()) ? '' : 'hidden' }}" onclick="event.stopPropagation()">
                                    <input type="checkbox" id="chk-nota-{{ $nota->id }}"
                                           class="nota-checklist-box w-4 h-4 text-[#0F6E56] rounded border-gray-300 focus:ring-[#0F6E56] cursor-pointer"
                                           onchange="handleNotaCheck({{ $nota->id }}, this)">
                                </td>
                                <td class="py-2.5 px-3 text-center text-gray-500 text-xs font-medium">
                                    {{ $index + 1 }}
                                </td>
                                <td class="py-2.5 px-3 font-medium text-gray-900">
                                    <div class="flex items-center gap-1.5">
                                        <svg id="chevron-nota-{{ $nota->id }}" class="w-3.5 h-3.5 text-gray-400 transform transition-transform duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                        </svg>
                                        <span>{{ $nota->kode_nota }}</span>
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 text-center text-gray-600 text-xs">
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
                            </tr>
                            <!-- Dropdown List Item Nota -->
                            <tr id="dropdown-nota-{{ $nota->id }}" class="hidden bg-gray-50/70 border-b border-gray-200">
                                <td colspan="6" class="p-3">
                                    <div class="bg-white border border-gray-200 rounded-md p-3 shadow-xs space-y-2">
                                        <div class="flex flex-wrap items-center justify-between text-xs text-gray-600 border-b border-gray-100 pb-2 gap-2">
                                            <div class="flex items-center gap-4">
                                                <span>Kasir: <strong class="text-gray-800">{{ $nota->kasir ?? '-' }}</strong></span>
                                                <span>Sales: <strong class="text-gray-800">{{ $nota->sales ?? '-' }}</strong></span>
                                            </div>
                                            <div class="flex items-center gap-3">
                                                <span>Bayar: <strong>Rp {{ number_format($nota->bayar_nominal, 0, ',', '.') }}</strong></span>
                                                <span>Kembali: <strong>Rp {{ number_format($nota->kembalian, 0, ',', '.') }}</strong></span>
                                            </div>
                                        </div>
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-xs text-left">
                                                <thead class="text-gray-500 uppercase bg-gray-50 text-[10px]">
                                                    <tr>
                                                        <th class="py-1 px-2 text-center w-8">#</th>
                                                        <th class="py-1 px-2">Nama Barang</th>
                                                        <th class="py-1 px-2 text-center w-24">Qty</th>
                                                        <th class="py-1 px-2 text-right w-28">Harga Satuan</th>
                                                        <th class="py-1 px-2 text-right w-28">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-100">
                                                    @forelse($nota->items as $i => $item)
                                                        <tr class="hover:bg-gray-50">
                                                            <td class="py-1.5 px-2 text-center text-gray-400">{{ $i + 1 }}</td>
                                                            <td class="py-1.5 px-2 font-medium text-gray-800">{{ $item->nama_barang }}</td>
                                                            <td class="py-1.5 px-2 text-center text-gray-600">{{ number_format($item->qty, 0, ',', '.') }} {{ $item->satuan }}</td>
                                                            <td class="py-1.5 px-2 text-right text-gray-600">Rp {{ number_format($item->harga_satuan, 0, ',', '.') }}</td>
                                                            <td class="py-1.5 px-2 text-right font-medium text-gray-900">Rp {{ number_format($item->total, 0, ',', '.') }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="5" class="py-2.5 px-2 text-center text-gray-400 italic">
                                                                Tidak ada rincian barang pada nota ini.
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
                                <td colspan="6" class="py-8 text-center text-gray-400 text-xs">
                                    Belum ada nota penjualan pada tanggal ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50 border-t border-gray-200">
                        <tr>
                            <td class="checklist-col {{ $laporan->isKasirVerified() ? '' : 'hidden' }}"></td>
                            <td colspan="3" class="py-2.5 px-3 font-medium text-gray-700 uppercase text-xs">
                                Total Penjualan
                            </td>
                            <td class="py-2.5 px-3 text-right font-medium text-gray-900 text-sm">
                                Rp {{ number_format($totalPenjualan, 0, ',', '.') }}
                            </td>
                            <td></td>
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
            <!-- 1. Rugi Penjualan (Readonly) -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Rugi Penjualan</span>
                <span class="text-sm font-medium {{ $rugiPenjualan > 0 ? 'text-red-600' : 'text-gray-400' }}">
                    Rp {{ number_format($rugiPenjualan, 0, ',', '.') }}
                </span>
            </div>

            <!-- 2. Laba Penjualan (Readonly) -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Laba Penjualan</span>
                <span class="text-sm font-medium {{ $labaPenjualan > 0 ? 'text-[#0F6E56]' : 'text-gray-400' }}">
                    Rp {{ number_format($labaPenjualan, 0, ',', '.') }}
                </span>
            </div>

            <!-- 3. Total Laba/Rugi Bulan Ini (Readonly) -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-white">
                <span class="text-sm text-gray-600">Total Laba/Rugi Bulan Ini</span>
                <span class="text-sm font-medium {{ $totalLabaRugiBulan > 0 ? 'text-[#0F6E56]' : ($totalLabaRugiBulan < 0 ? 'text-red-600' : 'text-gray-400') }}">
                    Rp {{ number_format($totalLabaRugiBulan, 0, ',', '.') }}
                </span>
            </div>

            <!-- 4. Setor Laba Makelar (Editable hanya akhir bulan) -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-gray-50">
                <div class="flex items-center space-x-2">
                    <span class="text-sm font-medium text-gray-800">Setor Laba Makelar</span>
                    @if(!$isEndOfMonth)
                        <span class="text-xs bg-gray-100 text-gray-500 border border-gray-200 rounded px-1.5 py-0.5" title="Hanya diisi pada akhir bulan">
                            Khusus Akhir Bulan
                        </span>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-sm font-medium {{ $laporan->setor_laba_mkl > 0 ? 'text-gray-900' : 'text-gray-400' }} tabular-nums">
                        Rp {{ number_format($laporan->setor_laba_mkl, 0, ',', '.') }}
                    </span>
                    @if($isEndOfMonth && !$laporan->isClosed())
                        <button type="button" onclick="openEditModal('setor_laba_mkl', 'Setor Laba Makelar', {{ $laporan->setor_laba_mkl }})"
                                class="no-print p-0.5 text-gray-400 hover:text-[#0F6E56] transition cursor-pointer" title="Edit Nilai">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                            </svg>
                        </button>
                    @endif
                </div>
            </div>

            <!-- 5. Setor Modal Makelar (Editable hanya akhir bulan) -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-gray-50">
                <div class="flex items-center space-x-2">
                    <span class="text-sm font-medium text-gray-800">Setor Modal Makelar</span>
                    @if(!$isEndOfMonth)
                        <span class="text-xs bg-gray-100 text-gray-500 border border-gray-200 rounded px-1.5 py-0.5" title="Hanya diisi pada akhir bulan">
                            Khusus Akhir Bulan
                        </span>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-sm font-medium {{ $laporan->setor_modal_mkl > 0 ? 'text-gray-900' : 'text-gray-400' }} tabular-nums">
                        Rp {{ number_format($laporan->setor_modal_mkl, 0, ',', '.') }}
                    </span>
                    @if($isEndOfMonth && !$laporan->isClosed())
                        <button type="button" onclick="openEditModal('setor_modal_mkl', 'Setor Modal Makelar', {{ $laporan->setor_modal_mkl }})"
                                class="no-print p-0.5 text-gray-400 hover:text-[#0F6E56] transition cursor-pointer" title="Edit Nilai">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                            </svg>
                        </button>
                    @endif
                </div>
            </div>

            <!-- 6. Pembulatan (Editable) -->
            <div class="flex justify-between items-center px-4 py-2.5 border-b border-gray-100 bg-gray-50">
                <span class="text-sm font-medium text-gray-800">Pembulatan</span>
                <div class="flex items-center gap-2">
                    <span class="text-sm font-medium {{ $laporan->pembulatan != 0 ? 'text-gray-900' : 'text-gray-400' }} tabular-nums">
                        Rp {{ number_format($laporan->pembulatan, 0, ',', '.') }}
                    </span>
                    @if(!$laporan->isClosed())
                        <button type="button" onclick="openEditModal('pembulatan', 'Pembulatan', {{ $laporan->pembulatan }})"
                                class="no-print p-0.5 text-gray-400 hover:text-[#0F6E56] transition cursor-pointer" title="Edit Nilai">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                            </svg>
                        </button>
                    @endif
                </div>
            </div>

            <!-- 7. Saldo Akhir -->
            <div class="bg-[#E1F5EE] border-t border-[#5DCAA5] p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <div class="text-sm font-medium text-[#085041]">
                        Saldo Akhir Laporan Harian
                    </div>
                    <div class="text-xs text-[#0F6E56]">
                        Kalkulasi otomatis
                    </div>
                </div>
                <div class="text-2xl font-semibold {{ $saldoAkhir < 0 ? 'text-red-600' : 'text-[#0F6E56]' }}">
                    Rp {{ number_format($saldoAkhir, 0, ',', '.') }}
                </div>
            </div>
        </div>
    </div>

    <!-- Action Bar Bawah -->
    <div class="bg-white border border-gray-200 rounded-md p-3 shadow-sm flex flex-wrap items-center justify-end gap-2 no-print">
        @if(!$laporan->isClosed())
            <button type="button" id="btnTutupBukuHarian" onclick="handleTutupBukuClick()"
                    class="bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 text-sm rounded-md font-medium transition inline-flex items-center gap-1.5 cursor-pointer shadow-xs"
                    title="Tutup Buku Harian">
                <svg id="btnTutupBukuIcon" class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
                <span id="btnTutupBukuText">Tutup Buku Harian</span>
            </button>
        @endif

        <a href="{{ route('riwayat.export', $tanggal) }}"
           class="bg-white text-gray-700 border border-gray-300 hover:bg-gray-50 px-4 py-2 text-sm rounded-md font-medium transition inline-flex items-center gap-1.5">
            <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
            Export Excel
        </a>

        <button type="button" onclick="window.open('/harian/print?tanggal={{ $tanggal }}', '_blank')"
                class="bg-white text-gray-700 border border-gray-300 hover:bg-gray-50 px-4 py-2 text-sm rounded-md font-medium transition inline-flex items-center gap-1.5 cursor-pointer">
            <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
            </svg>
            Print Laporan
        </button>

        @if($laporan->isClosed())
        <button type="button" onclick="window.open('/harian/print-barcode?tanggal={{ $tanggal }}', '_blank')"
                class="bg-[#0F6E56] text-white hover:bg-[#085041] px-4 py-2 text-sm rounded-md font-medium transition inline-flex items-center gap-1.5 cursor-pointer shadow-xs"
                title="Cetak struk laporan dengan Barcode 1D & QR Code Verifikasi Keaslian">
            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
            </svg>
            Cetak Struk Barcode / QR
        </button>
        @endif
    </div>

</div>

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
                    html: `Tidak dapat menutup buku: ${unclosedPrevCount === 1 ? `Laporan harian tanggal <b>${unclosedPrevDate}</b> belum ditutup buku.` : `Terdapat <b>${unclosedPrevCount}</b> hari sebelumnya yang belum ditutup buku (dimulai dari tanggal <b>${unclosedPrevDate}</b>).`}<br><br>Harap selesaikan dan tutup buku hari-hari sebelumnya terlebih dahulu secara berurutan agar saldo berjalan valid.`,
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
                alert(`Tidak dapat menutup buku: Laporan tanggal ${unclosedPrevDate} belum ditutup buku.`);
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
                    text: `Masih ada ${sisa} nota penjualan yang belum diperiksa. Kepala Toko / Deputy wajib memeriksa dan mencentang semua nota di tabel penjualan sebelum menyetujui tutup buku.`,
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
            txt.textContent = 'Tutup Buku Harian';
            btn.className = 'bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 text-sm rounded-md font-medium transition inline-flex items-center gap-1.5 cursor-pointer shadow-xs';
            if (icon) {
                icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />';
            }
        } else {
            if (totalNotasCount > 0 && checkedNotaIds.size < totalNotasCount) {
                txt.textContent = `Tutup Buku (${checkedNotaIds.size}/${totalNotasCount} Diperiksa)`;
                btn.className = 'bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 text-sm rounded-md font-medium transition inline-flex items-center gap-1.5 cursor-pointer shadow-xs';
                if (icon) {
                    icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />';
                }
            } else {
                txt.textContent = 'Approval Kepala Toko (Siap Tutup Buku)';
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
                        text: `Kasir (${kasirName}) berhasil diverifikasi. Kepala Toko / Deputy silakan memeriksa dan mencentang nota pada tabel penjualan, lalu klik tombol Tutup Buku kembali untuk konfirmasi closing.`,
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
        const notes = document.getElementById('approval_notes');
        if (nip) nip.value = '';
        if (code) code.value = '';
        if (notes) notes.value = '';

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
            const notes = document.getElementById('approval_notes');
            if (nip) nip.value = '';
            if (code) code.value = '';
            if (notes) notes.value = '';
        });
    }

    let isSubmittingTutupBuku = false;
    function submitTutupBuku() {
        if (isSubmittingTutupBuku) return;

        const nip = (document.getElementById('approval_officer_nip')?.value || '').trim();
        const codeEl = document.getElementById('approval_officer_code');
        const password = codeEl?.value || '';
        const notes = (document.getElementById('approval_notes')?.value || '').trim();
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
                Memproses Tutup Buku...
            `;
        }

        fetch("{{ route('harian.tutupBuku', $laporan->id ?? 0) }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ nip, password, notes })
        })
        .then(res => res.json().then(data => ({ status: res.status, body: data })))
        .then(({ status, body }) => {
            if (status === 200 && body.success) {
                closeApprovalKepalaTokoModal();
                if (window.Swal) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Tutup Buku Berhasil!',
                        text: body.message,
                        confirmButtonColor: '#0F6E56'
                    }).then(() => window.location.reload());
                } else {
                    alert(body.message);
                    window.location.reload();
                }
            } else {
                isSubmittingTutupBuku = false;
                if (btn) {
                    btn.disabled = false;
                    btn.classList.remove('opacity-50', 'cursor-not-allowed');
                    btn.innerHTML = 'Konfirmasi Tutup Buku';
                }
                if (errorDiv) {
                    errorDiv.textContent = body.message || 'Gagal melakukan tutup buku.';
                    errorDiv.classList.remove('hidden');
                }
                if (window.Swal) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Tutup Buku Ditolak',
                        text: body.message || 'Gagal melakukan tutup buku.',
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
                btn.innerHTML = 'Konfirmasi Tutup Buku';
            }
            if (errorDiv) {
                errorDiv.textContent = 'Terjadi kesalahan sistem saat memproses tutup buku.';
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
                        }).then(() => window.location.reload());
                    } else {
                        alert(body.message);
                        window.location.reload();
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
        renderTempNotaTable();
        if (window.jQuery) {
            $('#select_nama_barang').val(null).trigger('change');
        }
        document.getElementById('input_qty').value = 1;
        document.getElementById('input_harga_satuan').value = '';
        document.getElementById('input_diskon').value = '';
        calculateItemTotal();

        openModalWithAnim('modalNotaBaru', () => {
            initSelect2Petugas();
            initSelect2Barang();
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

    // Select2 Autocomplete & Search Barang (Mendukung navigasi tombol Up/Down & Enter)
    function initSelect2Barang() {
        if (typeof jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') return;

        const $selectBarang = $('#select_nama_barang');
        if ($selectBarang.hasClass('select2-hidden-accessible')) return;

        $selectBarang.select2({
            dropdownParent: $('#modalNotaBaru'),
            width: '100%',
            placeholder: 'Ketik nama barang untuk mencari...',
            allowClear: true,
            tags: true, // Memungkinkan input nama barang baru/custom
            ajax: {
                url: '{{ route("produk.search") }}',
                dataType: 'json',
                delay: 200,
                data: function (params) {
                    return {
                        q: params.term || ''
                    };
                },
                processResults: function (data) {
                    return {
                        results: data.map(function(item) {
                            return {
                                id: item.nama_barang,
                                text: item.nama_barang,
                                satuan: item.satuan || 'Unit'
                            };
                        })
                    };
                },
                cache: true
            },
            minimumInputLength: 0
        });

        // Ketika barang dipilih (via tombol Enter atau panah Up/Down)
        $selectBarang.on('select2:select', function (e) {
            const data = e.params.data;
            if (data && data.satuan && data.satuan.trim()) {
                const satuanInput = document.getElementById('input_satuan');
                if (satuanInput) satuanInput.value = data.satuan.trim();
            }
            // Pindahkan fokus langsung ke input QTY tanpa harus menyentuh mouse
            setTimeout(() => {
                const qtyInput = document.getElementById('input_qty');
                if (qtyInput) {
                    qtyInput.focus();
                    qtyInput.select();
                }
            }, 60);
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        initSelect2Petugas();
        initSelect2Barang();
    });

    // Keyboard navigation (Enter) dari QTY -> Harga -> Diskon -> Tambah Item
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
                const dsk = document.getElementById('input_diskon');
                dsk?.focus();
                dsk?.select();
            } else if (id === 'input_diskon') {
                e.preventDefault();
                addItemToNota();
            }
        }
    });

    function calculateItemTotal() {
        const qty = parseFloat(document.getElementById('input_qty').value) || 0;
        const harga = parseRibuan(document.getElementById('input_harga_satuan').value);
        const diskon = parseRibuan(document.getElementById('input_diskon').value);
        const total = Math.max(0, (qty * harga) - diskon);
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

        let nama = '';
        if (window.jQuery) {
            nama = $('#select_nama_barang').val() || '';
            if (!nama) {
                nama = $('.select2-container--open .select2-search__field').val() || '';
            }
        }
        if (!nama) {
            const sel = document.getElementById('select_nama_barang');
            nama = sel ? sel.value : '';
        }
        nama = (nama || '').trim();

        const satuan = document.getElementById('input_satuan').value.trim() || 'Unit';
        const qty = parseFloat(document.getElementById('input_qty').value) || 0;
        const harga = parseRibuan(document.getElementById('input_harga_satuan').value);
        const diskon = parseRibuan(document.getElementById('input_diskon').value);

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

        const total = Math.max(0, (qty * harga) - diskon);

        tempNotaItems.push({
            nama_barang: nama,
            satuan: satuan,
            qty: qty,
            harga_satuan: harga,
            diskon: diskon,
            total: total
        });

        if (window.jQuery) {
            $('#select_nama_barang').val(null).trigger('change');
        }
        document.getElementById('input_qty').value = 1;
        document.getElementById('input_harga_satuan').value = '';
        document.getElementById('input_diskon').value = '';
        calculateItemTotal();

        renderTempNotaTable();

        if (window.Toast) {
            Toast.fire({
                icon: 'success',
                title: `${nama} ditambahkan ke daftar nota.`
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
                    <td colspan="8" class="py-12 text-center text-slate-400 italic">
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
            tr.innerHTML = `
                <td class="py-2.5 px-3 text-center text-slate-500 font-medium">${index + 1}</td>
                <td class="py-2.5 px-3 font-semibold text-slate-800">${item.nama_barang}</td>
                <td class="py-2.5 px-3 text-center font-medium">${item.qty} ${item.satuan}</td>
                <td class="py-2.5 px-3 text-right text-slate-600">${new Intl.NumberFormat('id-ID').format(item.harga_satuan)}</td>
                <td class="py-2.5 px-3 text-right text-slate-500">${new Intl.NumberFormat('id-ID').format(item.diskon || 0)}</td>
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
        const kasir = (window.jQuery ? $('#nota_kasir').val() : document.getElementById('nota_kasir')?.value)?.trim() || 'Kasir';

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

        // Default uang dibayarkan pas dengan total (kosongkan jika 0 agar placeholder tampil rapi)
        const bayarInput = document.getElementById('input_bayar_nominal');
        bayarInput.value = total > 0 ? formatRibuan(total) : '';
        calculateKembalian();

        openModalWithAnim('modalPembayaranKasir', () => {
            bayarInput.focus();
            bayarInput.select();
        });
    }

    function closePaymentModal() {
        closeModalWithAnim('modalPembayaranKasir');
    }

    function setQuickCash(val) {
        const total = getTempNotaGrandTotal();
        const input = document.getElementById('input_bayar_nominal');
        if (val === 'pas') {
            input.value = total > 0 ? formatRibuan(total) : '';
        } else {
            const current = parseRibuan(input.value);
            input.value = formatRibuan(current + parseFloat(val));
        }
        calculateKembalian();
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
            kembalianDisplay.className = 'text-2xl font-black text-slate-800 dark:text-slate-200 mt-0.5 tabular-nums';
            labelKembalian.textContent = 'KEMBALIAN';
            labelKembalian.className = 'text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400';
            statusBadge.className = 'text-xs font-bold px-3 py-1 rounded-full bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border border-slate-300 dark:border-slate-700 shadow-xs';
            statusBadge.textContent = 'Belum Dibayar';
            box.className = 'rounded-2xl p-4 border-2 bg-slate-50 dark:bg-slate-900 border-slate-200 dark:border-slate-800 transition-all';
        } else if (kembalian < 0) {
            const kurang = Math.abs(kembalian);
            kembalianDisplay.textContent = new Intl.NumberFormat('id-ID').format(kurang);
            kembalianDisplay.className = 'text-2xl font-black text-red-600 dark:text-red-400 mt-0.5 tabular-nums';
            labelKembalian.textContent = 'KURANG BAYAR';
            labelKembalian.className = 'text-xs font-extrabold uppercase tracking-wider text-red-600 dark:text-red-400';
            statusBadge.className = 'text-xs font-bold px-3 py-1 rounded-full bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300 border border-red-300 dark:border-red-700 shadow-xs';
            statusBadge.textContent = 'Kurang Rp ' + new Intl.NumberFormat('id-ID').format(kurang);
            box.className = 'rounded-2xl p-4 border-2 bg-red-50/70 dark:bg-red-950/20 border-red-300 dark:border-red-800 transition-all';
        } else if (kembalian === 0) {
            kembalianDisplay.textContent = '0';
            kembalianDisplay.className = 'text-2xl font-black text-[#0F6E56] dark:text-emerald-400 mt-0.5 tabular-nums';
            labelKembalian.textContent = 'KEMBALIAN';
            labelKembalian.className = 'text-xs font-extrabold uppercase tracking-wider text-[#0F6E56] dark:text-emerald-400';
            statusBadge.className = 'text-xs font-bold px-3 py-1 rounded-full bg-[#E1F5EE] text-[#0F6E56] dark:bg-emerald-950 dark:text-emerald-300 border border-[#5DCAA5] dark:border-emerald-700 shadow-xs';
            statusBadge.textContent = 'Uang Pas';
            box.className = 'rounded-2xl p-4 border-2 bg-emerald-50/70 dark:bg-emerald-950/20 border-emerald-300 dark:border-emerald-700 transition-all';
        } else {
            kembalianDisplay.textContent = new Intl.NumberFormat('id-ID').format(kembalian);
            kembalianDisplay.className = 'text-2xl font-black text-[#0F6E56] dark:text-emerald-400 mt-0.5 tabular-nums';
            labelKembalian.textContent = 'KEMBALIAN';
            labelKembalian.className = 'text-xs font-extrabold uppercase tracking-wider text-[#0F6E56] dark:text-emerald-400';
            statusBadge.className = 'text-xs font-bold px-3 py-1 rounded-full bg-[#E1F5EE] text-[#0F6E56] dark:bg-emerald-950 dark:text-emerald-300 border border-[#5DCAA5] dark:border-emerald-700 shadow-xs';
            statusBadge.textContent = 'Kembalian Rp ' + new Intl.NumberFormat('id-ID').format(kembalian);
            box.className = 'rounded-2xl p-4 border-2 bg-emerald-50/70 dark:bg-emerald-950/20 border-emerald-300 dark:border-emerald-700 transition-all';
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

        const kasir = (window.jQuery ? $('#nota_kasir').val() : document.getElementById('nota_kasir')?.value)?.trim() || 'Kasir';
        const sales = (window.jQuery ? $('#nota_sales').val() : document.getElementById('nota_sales')?.value)?.trim();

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

        const payload = {
            laporan_harian_id: {{ $laporan->id ?? 0 }},
            items: tempNotaItems,
            kasir: kasir,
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
                if (window.Swal) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil Disimpan!',
                        text: res.message || 'Nota penjualan berhasil dibuat.',
                        confirmButtonColor: '#10b981'
                    }).then(() => {
                        window.location.reload();
                    });
                } else {
                    window.location.reload();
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
        const allowNeg = (fieldName === 'pembulatan');
        editValInput.name = fieldName;
        editValInput.dataset.allowNegative = allowNeg ? 'true' : 'false';
        editValInput.value = (parseFloat(currentValue) === 0 || currentValue === '' || currentValue === null)
            ? ''
            : formatRibuan(parseFloat(currentValue), allowNeg);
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
        ['approval_officer_nip', 'approval_officer_code', 'tutup_buku_officer_nip', 'tutup_buku_officer_code', 'buka_buku_officer_nip', 'buka_buku_officer_code', 'kasir_nip', 'kasir_password', 'approval_notes'].forEach(function(id) {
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

        // Form Edit Field: bersihkan format titik ribuan (fallback 0 jika kosong) & cegah double submit
        const formEditField = document.getElementById('formEditField');
        if (formEditField) {
            formEditField.addEventListener('submit', function(e) {
                if (isSubmittingEditField) {
                    e.preventDefault();
                    return false;
                }
                const editValInput = document.getElementById('edit_field_value');
                if (editValInput) {
                    editValInput.value = String(parseRibuan(editValInput.value));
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

    @if(request('print'))
    window.addEventListener('DOMContentLoaded', function() {
        setTimeout(function() {
            window.print();
        }, 300);
    });
    @endif
</script>
@endpush
@endsection
