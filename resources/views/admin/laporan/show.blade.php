@extends('layouts.admin')

@php
    $laporan = $detail['laporan'];
    $store = $detail['store'];
    $tanggalFormatted = $detail['tanggal_carbon']->locale('id')->translatedFormat('l, d F Y');
    $prevLap = $detail['prev_laporan'] ?? null;
    $nextLap = $detail['next_laporan'] ?? null;
@endphp

@section('page_title', 'Detail laporan harian')
@section('page_subtitle', ($laporan->kode ? $laporan->kode.' · ' : '').$store['store_call'].' ('.$store['kode_toko'].') · '.$store['nama_area'].' · '.$tanggalFormatted)

@section('content')
<div class="space-y-6">
    {{-- Bar Navigasi, Pager Previous/Next ala Odoo & Tombol Aksi --}}
    <div class="flex flex-col justify-between gap-3 border-b border-zinc-200/80 pb-4 dark:border-white/8 lg:flex-row lg:items-center">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <a href="{{ route('admin.laporan.index', ['bulan' => $bulanParam ?? $detail['tanggal_carbon']->format('Y-m')]) }}"
               class="inline-flex items-center gap-1 font-medium text-zinc-600 transition-colors hover:text-[#0F6E56] dark:text-zinc-400 dark:hover:text-emerald-400">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                Area
            </a>
            @if(($store['area_id'] ?? 0) > 0)
                <span class="text-zinc-300 dark:text-zinc-700">/</span>
                <a href="{{ route('admin.laporan.area', ['areaId' => $store['area_id'], 'bulan' => $bulanParam ?? $detail['tanggal_carbon']->format('Y-m')]) }}"
                   class="font-medium text-zinc-600 transition-colors hover:text-[#0F6E56] dark:text-zinc-400 dark:hover:text-emerald-400">
                    {{ $store['nama_area'] }}
                </a>
            @endif
            @if(($store['id'] ?? 0) > 0)
                <span class="text-zinc-300 dark:text-zinc-700">/</span>
                <a href="{{ route('admin.laporan.toko', ['storeId' => $store['id'], 'bulan' => $bulanParam ?? $detail['tanggal_carbon']->format('Y-m')]) }}"
                   class="font-medium text-zinc-600 transition-colors hover:text-[#0F6E56] dark:text-zinc-400 dark:hover:text-emerald-400">
                    {{ $store['store_call'] }}
                </a>
            @endif
            <span class="text-zinc-300 dark:text-zinc-700">/</span>
            <span class="font-mono text-xs font-semibold text-zinc-700 dark:text-zinc-200">{{ $laporan->kode ?: '#'.$laporan->id }}</span>

            {{-- Status Laporan --}}
            @if($laporan->isHqApproved())
                <span class="ml-1 inline-flex items-center rounded-md bg-emerald-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                    Laporan Selesai
                </span>
            @elseif($laporan->isClosed() && $laporan->hasSetorLaba() && !$laporan->isSetorLabaApproved())
                <span class="ml-1 inline-flex items-center rounded-md bg-sky-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                    Menunggu Admin Area
                </span>
            @elseif($laporan->isClosed())
                <span class="ml-1 inline-flex items-center rounded-md bg-amber-500 px-2 py-0.5 text-[11px] font-semibold text-white">
                    Menunggu Scan HO
                </span>
            @else
                <span class="ml-1 inline-flex items-center rounded-md bg-rose-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                    Belum Tutup Laporan
                </span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {{-- Pager Previous / Next Tanggal Toko (ala Odoo) --}}
            <div class="inline-flex items-center overflow-hidden rounded-lg border border-[#0F6E56]/35 bg-white shadow-xs dark:border-emerald-500/35 dark:bg-[#11151f]"
                 role="group" aria-label="Navigasi tanggal laporan toko">
                @if($prevLap)
                    <a href="{{ route('admin.laporan.show', $prevLap['id']) }}"
                       title="Laporan sebelumnya ({{ $prevLap['tanggal_formatted'] }})"
                       class="inline-flex h-9 items-center gap-1.5 border-r border-[#0F6E56]/25 bg-[#0F6E56]/12 px-3 text-xs font-semibold text-[#0F6E56] transition-colors hover:bg-[#0F6E56] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#0F6E56] dark:border-emerald-500/25 dark:bg-emerald-500/15 dark:text-emerald-300 dark:hover:bg-emerald-600 dark:hover:text-white">
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                        </svg>
                        <span class="hidden sm:inline font-mono">{{ $prevLap['tanggal_formatted'] }}</span>
                    </a>
                @else
                    <span class="inline-flex h-9 cursor-not-allowed items-center border-r border-zinc-200 bg-zinc-100 px-3 text-xs text-zinc-400 dark:border-white/10 dark:bg-white/4 dark:text-zinc-600"
                          title="Tidak ada laporan sebelumnya" aria-disabled="true">
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                        </svg>
                    </span>
                @endif

                <span class="bg-white px-3.5 font-mono text-xs font-semibold text-zinc-900 dark:bg-[#11151f] dark:text-zinc-100">
                    {{ $detail['tanggal_carbon']->format('d/m/Y') }}
                </span>

                @if($nextLap)
                    <a href="{{ route('admin.laporan.show', $nextLap['id']) }}"
                       title="Laporan berikutnya ({{ $nextLap['tanggal_formatted'] }})"
                       class="inline-flex h-9 items-center gap-1.5 border-l border-[#0F6E56]/25 bg-[#0F6E56]/12 px-3 text-xs font-semibold text-[#0F6E56] transition-colors hover:bg-[#0F6E56] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#0F6E56] dark:border-emerald-500/25 dark:bg-emerald-500/15 dark:text-emerald-300 dark:hover:bg-emerald-600 dark:hover:text-white">
                        <span class="hidden sm:inline font-mono">{{ $nextLap['tanggal_formatted'] }}</span>
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                @else
                    <span class="inline-flex h-9 cursor-not-allowed items-center border-l border-zinc-200 bg-zinc-100 px-3 text-xs text-zinc-400 dark:border-white/10 dark:bg-white/4 dark:text-zinc-600"
                          title="Tidak ada laporan berikutnya" aria-disabled="true">
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </span>
                @endif
            </div>

            <a href="{{ route('admin.laporan.exportHarian', $laporan->id) }}"
               class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0F6E56] px-3.5 text-xs font-medium text-white transition-colors hover:bg-[#085041]">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                Ekspor Excel harian
            </a>
        </div>
    </div>

    {{-- 4 Kartu Ringkasan Utama --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Saldo awal</div>
            <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($laporan->saldo_awal, 0, ',', '.') }}
            </div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total pembelian</div>
            <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($detail['total_pembelian'], 0, ',', '.') }}
            </div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total penjualan</div>
            <div class="mt-2 text-2xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                Rp {{ number_format($detail['total_penjualan'], 0, ',', '.') }}
            </div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Saldo akhir</div>
            <div class="mt-2 text-2xl font-medium tabular-nums {{ $detail['saldo_akhir'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
                Rp {{ number_format($detail['saldo_akhir'], 0, ',', '.') }}
            </div>
        </div>
    </div>

    {{-- Jejak Verifikasi Kasir, Pengesahan Tutup Buku & Persetujuan HO --}}
    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Verifikasi kasir</div>
            @if($laporan->isKasirVerified())
                <div class="mt-2 flex items-center justify-between gap-2">
                    <div>
                        <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $laporan->kasir_verified_name }}</div>
                        @if($laporan->kasir_verified_nip)
                            <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                                NIP {{ $detail['kasir_verified_nip_masked'] }}
                            </div>
                        @endif
                    </div>
                    <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $laporan->kasir_verified_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') }} WIB
                    </span>
                </div>
            @else
                <div class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">Belum ada verifikasi kasir</div>
            @endif
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Pengesahan tutup laporan</div>
            @if($laporan->isClosed())
                <div class="mt-2 flex items-center justify-between gap-2">
                    <div>
                        <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $laporan->closed_by_name }}</div>
                        @if($laporan->closed_by_nip)
                            <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                                NIP {{ $detail['closed_by_nip_masked'] }}
                            </div>
                        @endif
                    </div>
                    <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $laporan->closed_at ? $laporan->closed_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB' : '' }}
                    </span>
                </div>
            @else
                <div class="mt-2 text-xs text-amber-700 dark:text-amber-400">Laporan masih berstatus terbuka</div>
            @endif
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 dark:border-white/8 dark:bg-[#11151f]">
            <div class="flex items-center justify-between gap-2">
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Persetujuan Akunting HO</div>
                @if($laporan->isHqApproved() && !empty(($adminNavCaps ?? [])['is_super_admin']))
                    <button type="button"
                            onclick="document.getElementById('modalRevokeHq').classList.remove('hidden'); document.getElementById('modalRevokeHq').classList.add('flex');"
                            class="text-[11px] font-medium text-rose-600 hover:underline cursor-pointer dark:text-rose-400">
                        Batalkan
                    </button>
                @endif
            </div>
            @if($laporan->isHqApproved())
                <div class="mt-2 flex items-center justify-between gap-2">
                    <div>
                        <div class="text-sm font-semibold text-[#0F6E56] dark:text-emerald-400">{{ $laporan->hq_approved_name }}</div>
                        <div class="text-[11px] text-zinc-500 dark:text-zinc-400">Laporan Selesai</div>
                    </div>
                    <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $laporan->hq_approved_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') }} WIB
                    </span>
                </div>
            @elseif($laporan->isClosed() && $laporan->hasSetorLaba() && !$laporan->isSetorLabaApproved())
                <div class="mt-2 text-xs text-sky-700 dark:text-sky-400">Menunggu persetujuan Setor Laba oleh Admin Area</div>
            @elseif($laporan->isClosed())
                <div class="mt-2 text-xs text-amber-700 dark:text-amber-400">Menunggu scan QR oleh Akunting HO</div>
            @else
                <div class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">Belum tutup laporan</div>
            @endif
        </div>
    </div>

    @if($laporan->isHqApproved() && !empty(($adminNavCaps ?? [])['is_super_admin']))
        {{-- Modal Pembatalan Persetujuan HO (khusus Super Admin, wajib alasan) --}}
        <div id="modalRevokeHq" class="fixed inset-0 z-50 hidden items-center justify-center bg-zinc-950/60 p-4" role="dialog" aria-modal="true">
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-2xl dark:border-white/10 dark:bg-[#11151f]">
                <div class="flex items-center justify-between bg-rose-600 px-5 py-3.5 text-white">
                    <h3 class="text-sm font-semibold">Batalkan Persetujuan HO</h3>
                    <button type="button"
                            onclick="document.getElementById('modalRevokeHq').classList.add('hidden'); document.getElementById('modalRevokeHq').classList.remove('flex');"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-md text-rose-100 hover:bg-white/10 cursor-pointer">✕</button>
                </div>
                <form method="POST" action="{{ route('admin.laporan.revokeHq', $laporan->id) }}" class="space-y-4 p-5">
                    @csrf
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">
                        Pembatalan akan mengosongkan status <strong class="text-zinc-900 dark:text-zinc-100">Laporan Selesai</strong> sehingga laporan kembali berstatus <strong class="text-zinc-900 dark:text-zinc-100">Menunggu Scan HO</strong>. Aksi ini dicatat permanen di audit log.
                    </p>
                    <div>
                        <label for="revokeHqAlasan" class="mb-1 block text-xs font-semibold text-zinc-800 dark:text-zinc-200">
                            Alasan Pembatalan <span class="text-rose-600">*</span>
                        </label>
                        <textarea id="revokeHqAlasan" name="alasan" rows="3" required minlength="5" maxlength="1000"
                                  placeholder="Jelaskan alasan pembatalan persetujuan HO..."
                                  class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-900 focus:border-rose-500 focus:outline-none dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100"></textarea>
                    </div>
                    <div class="flex items-center justify-end gap-2 border-t border-zinc-200/80 pt-3 dark:border-white/8">
                        <button type="button"
                                onclick="document.getElementById('modalRevokeHq').classList.add('hidden'); document.getElementById('modalRevokeHq').classList.remove('flex');"
                                class="h-9 rounded-lg border border-zinc-200 px-4 text-xs font-medium text-zinc-700 hover:bg-zinc-50 cursor-pointer dark:border-white/10 dark:text-zinc-300">
                            Tutup
                        </button>
                        <button type="submit"
                                class="h-9 rounded-lg bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700 cursor-pointer">
                            Konfirmasi Pembatalan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Grid Pembelian & Daftar Nota Penjualan --}}
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        {{-- Daftar Pembelian --}}
        <div class="flex flex-col overflow-hidden rounded-xl border border-zinc-200/80 bg-white dark:border-white/8 dark:bg-[#11151f]">
            <div class="flex items-center justify-between border-b border-zinc-200/80 px-5 py-3.5 dark:border-white/8">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Daftar pembelian</h2>
                <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $laporan->pembelian->count() }} entri</span>
            </div>
            <div class="sticky-table-wrap">
                <table class="w-full border-collapse text-left text-xs">
                    <thead class="border-b border-zinc-200/80 bg-zinc-50 text-zinc-600 dark:border-white/8 dark:bg-[#151a26] dark:text-zinc-400">
                        <tr>
                            <th class="w-10 px-3 py-2.5 text-center font-medium">No</th>
                            <th class="px-3 py-2.5 font-medium">Supplier</th>
                            <th class="px-3 py-2.5 font-medium">Keterangan</th>
                            <th class="px-3 py-2.5 text-right font-medium">Total</th>
                            <th class="w-20 px-3 py-2.5 text-center font-medium">Bukti</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8">
                        @forelse($laporan->pembelian as $idx => $item)
                            <tr class="transition-colors hover:bg-zinc-50/80 dark:hover:bg-white/4">
                                <td class="px-3 py-2.5 text-center font-mono text-zinc-500">{{ $idx + 1 }}</td>
                                <td class="px-3 py-2.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $item->nama_supplier }}</td>
                                <td class="px-3 py-2.5 text-zinc-600 dark:text-zinc-400">{{ $item->keterangan }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right font-medium text-zinc-900 dark:text-zinc-100">
                                    Rp {{ number_format($item->harga_total, 0, ',', '.') }}
                                </td>
                                <td class="px-3 py-2.5 text-center">
                                    @if($item->attachment_path)
                                        <button type="button"
                                                onclick="openAttachmentModal('{{ route('admin.pembelian.attachment', $item->id) }}', '{{ strtolower(pathinfo($item->attachment_path, PATHINFO_EXTENSION)) }}', '{{ addslashes($item->nama_supplier) }}')"
                                                class="inline-flex h-7 items-center rounded-md border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-700 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:border-emerald-500 dark:hover:text-emerald-400">
                                            Lihat
                                        </button>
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
                                Rp {{ number_format($detail['total_pembelian'], 0, ',', '.') }}
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Daftar Nota Penjualan & Rincian Item --}}
        <div class="flex flex-col overflow-hidden rounded-xl border border-zinc-200/80 bg-white dark:border-white/8 dark:bg-[#11151f]">
            <div class="flex items-center justify-between border-b border-zinc-200/80 px-5 py-3.5 dark:border-white/8">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Daftar nota penjualan</h2>
                <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $laporan->notaPenjualan->count() }} nota</span>
            </div>
            <div class="divide-y divide-zinc-200/80 dark:divide-white/8">
                @forelse($laporan->notaPenjualan as $nota)
                    @php
                        $notaTotal = (float) $nota->items->sum('total');
                        $kasirVal = trim((string) ($nota->kasir ?? ''));
                        $salesVal = trim((string) ($nota->sales ?? ''));
                        $kplVal = trim((string) ($nota->kepala_toko ?? ''));
                    @endphp
                    <div class="p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <span class="font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">{{ $nota->kode_nota }}</span>
                                @if($nota->status === 'approved')
                                    <span class="inline-flex items-center gap-1 text-xs font-medium text-[#0F6E56] dark:text-emerald-400">
                                        <span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                                        Approved
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-400">
                                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                        Pending
                                    </span>
                                @endif
                            </div>
                            <div class="text-sm font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                                Rp {{ number_format($notaTotal, 0, ',', '.') }}
                            </div>
                        </div>

                        {{-- Hanya tampilkan nilai riil dari DB; biarkan kosong bila null/kosong --}}
                        <div class="mt-1.5 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            <span>Kasir: <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $kasirVal }}</span></span>
                            <span>Sales: <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $salesVal }}</span></span>
                            <span>Kepala toko: <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $kplVal }}</span></span>
                        </div>

                        @if($nota->items->isNotEmpty())
                            <div class="mt-3 overflow-x-auto rounded-lg border border-zinc-200/70 dark:border-white/8">
                                <table class="w-full border-collapse text-left text-xs tabular-nums">
                                    <thead class="bg-zinc-50 text-zinc-600 dark:bg-white/4 dark:text-zinc-400">
                                        <tr>
                                            <th class="px-3 py-1.5 font-medium">Barang</th>
                                            <th class="px-3 py-1.5 text-center font-medium">Qty</th>
                                            <th class="px-3 py-1.5 text-right font-medium">Harga</th>
                                            <th class="px-3 py-1.5 text-right font-medium">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-zinc-200/60 dark:divide-white/8">
                                        @foreach($nota->items as $item)
                                            <tr>
                                                <td class="px-3 py-1.5 text-zinc-800 dark:text-zinc-200">{{ $item->display_nama }}</td>
                                                <td class="px-3 py-1.5 text-center text-zinc-600 dark:text-zinc-400">
                                                    {{ rtrim(rtrim(number_format((float) $item->qty, 2, ',', '.'), '0'), ',') }}
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-1.5 text-right text-zinc-600 dark:text-zinc-400">
                                                    Rp {{ number_format($item->harga_satuan, 0, ',', '.') }}
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-1.5 text-right font-medium text-zinc-900 dark:text-zinc-100">
                                                    Rp {{ number_format($item->total, 0, ',', '.') }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="mt-2 text-xs text-zinc-400">Tidak ada rincian item pada nota ini</div>
                        @endif
                    </div>
                @empty
                    <div class="px-4 py-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
                        Tidak ada nota penjualan pada tanggal ini
                    </div>
                @endforelse
            </div>
            <div class="flex items-center justify-between border-t border-zinc-200 bg-zinc-50 px-5 py-3 text-xs font-medium dark:border-white/10 dark:bg-white/4">
                <span class="text-zinc-700 dark:text-zinc-300">Total penjualan</span>
                <span class="text-sm font-semibold text-zinc-900 tabular-nums dark:text-zinc-100">
                    Rp {{ number_format($detail['total_penjualan'], 0, ',', '.') }}
                </span>
            </div>
        </div>
    </div>

    {{-- Ringkasan Keuangan Harian --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white dark:border-white/8 dark:bg-[#11151f]">
        <div class="border-b border-zinc-200/80 px-5 py-3.5 dark:border-white/8">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Ringkasan keuangan harian</h3>
        </div>
        <div class="divide-y divide-zinc-200/70 text-sm tabular-nums dark:divide-white/8">
            <div class="flex items-center justify-between px-5 py-2.5">
                <span class="text-zinc-600 dark:text-zinc-400">Rugi penjualan</span>
                <span class="font-medium {{ $detail['rugi_penjualan'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-400' }}">
                    Rp {{ number_format($detail['rugi_penjualan'], 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-2.5">
                <span class="text-zinc-600 dark:text-zinc-400">Laba penjualan</span>
                <span class="font-medium {{ $detail['laba_penjualan'] > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-zinc-400' }}">
                    Rp {{ number_format($detail['laba_penjualan'], 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-2.5">
                <span class="text-zinc-600 dark:text-zinc-400">Total laba / rugi bulan ini ({{ $store['store_call'] }})</span>
                <span class="font-medium {{ $detail['total_laba_rugi_bulan'] < 0 ? 'text-red-600 dark:text-red-400' : ($detail['total_laba_rugi_bulan'] > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-zinc-400') }}">
                    Rp {{ number_format($detail['total_laba_rugi_bulan'], 0, ',', '.') }}
                </span>
            </div>
            <div class="flex items-center justify-between px-5 py-2.5">
                <span class="text-zinc-600 dark:text-zinc-400">Pinjam modal kasir</span>
                <span class="font-medium text-zinc-900 dark:text-zinc-100">Rp {{ number_format($laporan->pinjam_modal_kasir, 0, ',', '.') }}</span>
            </div>
            <div class="flex items-center justify-between px-5 py-2.5">
                <span class="text-zinc-600 dark:text-zinc-400">Tambahan modal</span>
                <span class="font-medium text-zinc-900 dark:text-zinc-100">Rp {{ number_format($laporan->tambahan_modal, 0, ',', '.') }}</span>
            </div>
            <div class="flex items-center justify-between px-5 py-2.5">
                <span class="text-zinc-600 dark:text-zinc-400">Setor laba makelar</span>
                <span class="font-medium text-zinc-900 dark:text-zinc-100">Rp {{ number_format($laporan->setor_laba_mkl, 0, ',', '.') }}</span>
            </div>
            <div class="flex items-center justify-between px-5 py-2.5">
                <span class="text-zinc-600 dark:text-zinc-400">Setor modal makelar</span>
                <span class="font-medium text-zinc-900 dark:text-zinc-100">Rp {{ number_format($laporan->setor_modal_mkl, 0, ',', '.') }}</span>
            </div>
            <div class="flex items-center justify-between px-5 py-2.5">
                <span class="text-zinc-600 dark:text-zinc-400">Pembulatan</span>
                <span class="font-medium text-zinc-900 dark:text-zinc-100">Rp {{ number_format($laporan->pembulatan, 0, ',', '.') }}</span>
            </div>
            <div class="flex flex-col justify-between gap-1 bg-zinc-50 px-5 py-4 dark:bg-white/4 sm:flex-row sm:items-center">
                <div class="font-medium text-zinc-900 dark:text-zinc-100">Saldo akhir laporan harian</div>
                <div class="text-2xl font-medium {{ $detail['saldo_akhir'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}">
                    Rp {{ number_format($detail['saldo_akhir'], 0, ',', '.') }}
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Memakai ulang modal preview bukti pembelian (zoom/rotate/pan) bawaan toko --}}
@include('harian.modals.attachment')
@endsection

@push('scripts')
<script>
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
            zoomControls.classList.add('hidden');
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
            img.style.transition = animate ? 'transform 0.18s cubic-bezier(0.22, 1, 0.36, 1)' : 'none';
            img.style.transform = `translate(${currentAttachmentPanX}px, ${currentAttachmentPanY}px) scale(${currentAttachmentZoom}) rotate(${currentAttachmentRotation}deg)`;
        }
        if (percentEl) {
            percentEl.textContent = `${Math.round(currentAttachmentZoom * 100)}%`;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const container = document.getElementById('attachmentContainer');
        const img = document.getElementById('attachmentImage');
        if (!container || !img) return;

        const startDrag = (x, y) => {
            if (img.classList.contains('hidden')) return;
            isAttachmentDragging = true;
            startAttachmentDragX = x;
            startAttachmentDragY = y;
            initialAttachmentPanX = currentAttachmentPanX;
            initialAttachmentPanY = currentAttachmentPanY;
            container.classList.add('cursor-grabbing');
            container.classList.remove('cursor-grab');
        };
        const moveDrag = (x, y) => {
            if (!isAttachmentDragging) return;
            currentAttachmentPanX = initialAttachmentPanX + (x - startAttachmentDragX);
            currentAttachmentPanY = initialAttachmentPanY + (y - startAttachmentDragY);
            updateAttachmentTransform(false);
        };
        const endDrag = () => {
            if (!isAttachmentDragging) return;
            isAttachmentDragging = false;
            container.classList.remove('cursor-grabbing');
            container.classList.add('cursor-grab');
        };

        container.addEventListener('mousedown', (e) => { if (e.button === 0) { e.preventDefault(); startDrag(e.clientX, e.clientY); } });
        window.addEventListener('mousemove', (e) => { if (isAttachmentDragging) { e.preventDefault(); moveDrag(e.clientX, e.clientY); } });
        window.addEventListener('mouseup', endDrag);
        container.addEventListener('wheel', (e) => {
            if (!img.classList.contains('hidden')) {
                e.preventDefault();
                zoomAttachment(e.deltaY < 0 ? 0.2 : -0.2);
            }
        }, { passive: false });
        container.addEventListener('dblclick', (e) => {
            if (!img.classList.contains('hidden')) {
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
    });
</script>
@endpush
