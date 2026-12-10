@extends('layouts.app')

@section('content')
<div class="space-y-6">

    {{-- Header Halaman --}}
    <div class="flex flex-col justify-between gap-2 border-b border-zinc-200/80 pb-4 dark:border-white/8 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">Detail Item Penjualan</h1>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                <span class="font-mono">{{ session('kode_toko') ?? Auth::guard('makelaran')->user()?->kode_toko }}</span>
                {{ session('store_call') }} &middot;
                {{ $periodeLabel }}
            </p>
        </div>
        @if($mode === \App\Http\Controllers\DetailItemController::MODE_HARIAN)
            <a href="{{ route('riwayat.export', ['tanggal' => $tanggal]) }}"
               class="inline-flex h-9 items-center gap-1.5 self-start rounded-lg border border-zinc-200 bg-white px-3.5 text-xs font-medium text-zinc-800 transition-colors hover:bg-zinc-100 sm:self-auto dark:border-white/10 dark:bg-transparent dark:text-zinc-200 dark:hover:bg-white/5">
                <svg class="h-4 w-4 text-zinc-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Export Excel harian
            </a>
        @else
            <a href="{{ route('riwayat.export.bulanan', ['bulan' => $exportBulan, 'tahun' => $exportTahun]) }}"
               class="inline-flex h-9 items-center gap-1.5 self-start rounded-lg border border-zinc-200 bg-white px-3.5 text-xs font-medium text-zinc-800 transition-colors hover:bg-zinc-100 sm:self-auto dark:border-white/10 dark:bg-transparent dark:text-zinc-200 dark:hover:bg-white/5">
                <svg class="h-4 w-4 text-zinc-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Export Excel bulanan
            </a>
        @endif
    </div>

    {{-- Filter Bar --}}
    <form action="{{ route('detail-item.index') }}" method="GET" id="detailItemFilterForm"
          class="flex flex-col gap-3 rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">

        {{-- Baris Mode Filter --}}
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-3 dark:border-white/6">
            <div class="inline-flex rounded-lg border border-zinc-200 bg-zinc-50 p-0.5 dark:border-white/10 dark:bg-[#0b0e14]" role="tablist" aria-label="Mode filter periode">
                <input type="hidden" name="mode" id="filterModeInput" value="{{ $mode }}">
                @foreach([
                    \App\Http\Controllers\DetailItemController::MODE_HARIAN => 'Harian',
                    \App\Http\Controllers\DetailItemController::MODE_RENTANG => 'Rentang Waktu',
                    \App\Http\Controllers\DetailItemController::MODE_BULANAN => 'Bulanan',
                ] as $modeKey => $modeLabel)
                    <button type="button"
                            data-mode-btn="{{ $modeKey }}"
                            aria-pressed="{{ $mode === $modeKey ? 'true' : 'false' }}"
                            class="mode-switch-btn cursor-pointer rounded-md px-3 py-1.5 text-xs font-medium transition-colors {{ $mode === $modeKey
                                ? 'bg-[#0F6E56] text-white shadow-xs'
                                : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' }}">
                        {{ $modeLabel }}
                    </button>
                @endforeach
            </div>

            @if(! $isDefaultFilter)
                <a href="{{ route('detail-item.index') }}"
                   class="inline-flex h-8 items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:bg-white/5">
                    Hari Ini
                </a>
            @endif
        </div>

        {{-- Baris Input Filter --}}
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <div class="flex flex-wrap items-end gap-2.5">
                {{-- Input Mode Harian --}}
                <div data-mode-group="harian" class="{{ $mode === \App\Http\Controllers\DetailItemController::MODE_HARIAN ? 'flex' : 'hidden' }} flex-wrap items-end gap-2.5">
                    <div>
                        <label for="filterTanggal" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">Tanggal</label>
                        <input type="date" id="filterTanggal" name="tanggal" value="{{ $tanggal }}"
                               @disabled($mode !== \App\Http\Controllers\DetailItemController::MODE_HARIAN)
                               class="h-9 rounded-lg border border-zinc-300 bg-white px-3 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                    </div>
                </div>

                {{-- Input Mode Rentang Waktu --}}
                <div data-mode-group="rentang" class="{{ $mode === \App\Http\Controllers\DetailItemController::MODE_RENTANG ? 'flex' : 'hidden' }} flex-wrap items-end gap-2.5">
                    <div>
                        <label for="filterTanggalMulai" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">Dari Tanggal</label>
                        <input type="date" id="filterTanggalMulai" name="tanggal_mulai" value="{{ $tanggalMulai }}"
                               @disabled($mode !== \App\Http\Controllers\DetailItemController::MODE_RENTANG)
                               class="h-9 rounded-lg border border-zinc-300 bg-white px-3 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                    </div>
                    <div>
                        <label for="filterTanggalSelesai" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">Sampai Tanggal</label>
                        <input type="date" id="filterTanggalSelesai" name="tanggal_selesai" value="{{ $tanggalSelesai }}"
                               @disabled($mode !== \App\Http\Controllers\DetailItemController::MODE_RENTANG)
                               class="h-9 rounded-lg border border-zinc-300 bg-white px-3 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                    </div>
                </div>

                {{-- Input Mode Bulanan --}}
                <div data-mode-group="bulanan" class="{{ $mode === \App\Http\Controllers\DetailItemController::MODE_BULANAN ? 'flex' : 'hidden' }} flex-wrap items-end gap-2.5">
                    <div>
                        <label for="filterBulan" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">Bulan</label>
                        <select id="filterBulan" name="bulan"
                                @disabled($mode !== \App\Http\Controllers\DetailItemController::MODE_BULANAN)
                                class="h-9 rounded-lg border border-zinc-300 bg-white px-3 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                            @foreach($namaBulanList as $num => $nama)
                                <option value="{{ $num }}" @selected($bulan === $num)>{{ $nama }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="filterTahun" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">Tahun</label>
                        <select id="filterTahun" name="tahun"
                                @disabled($mode !== \App\Http\Controllers\DetailItemController::MODE_BULANAN)
                                class="h-9 rounded-lg border border-zinc-300 bg-white px-3 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                            @foreach($availableYears as $y)
                                <option value="{{ $y }}" @selected($tahun === $y)>{{ $y }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="min-w-[220px] flex-1 sm:flex-none">
                    <label for="filterSearch" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">Pencarian</label>
                    <input type="text" id="filterSearch" name="q" value="{{ $search }}"
                           placeholder="Cari nota, kode, atau nama barang..."
                           class="h-9 w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100 sm:w-64">
                </div>

                <div>
                    <label for="filterPerPage" class="mb-1 block text-xs font-medium text-zinc-600 dark:text-zinc-400">Tampil</label>
                    <select id="filterPerPage" name="per_page"
                            class="h-9 rounded-lg border border-zinc-300 bg-white px-2.5 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                        @foreach([15, 25, 50, 100] as $pp)
                            <option value="{{ $pp }}" @selected($perPage === $pp)>{{ $pp }} baris</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit"
                        class="inline-flex h-9 items-center rounded-lg bg-[#0F6E56] px-4 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer">
                    Terapkan
                </button>
                @if(! $isDefaultFilter)
                    <a href="{{ route('detail-item.index') }}"
                       class="inline-flex h-9 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:bg-white/5">
                        Reset
                    </a>
                @endif
            </div>
        </div>
    </form>

    {{-- Ringkasan Cepat --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Jumlah baris item</div>
            <div class="mt-1.5 text-xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                {{ number_format($totals['rows'], 0, ',', '.') }}
            </div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total kuantitas (Qty)</div>
            <div class="mt-1.5 text-xl font-medium text-zinc-900 tabular-nums dark:text-zinc-100">
                {{ rtrim(rtrim(number_format($totals['qty'], 2, ',', '.'), '0'), ',') }}
            </div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total nilai penjualan item</div>
            <div class="mt-1.5 text-xl font-medium text-[#0F6E56] tabular-nums dark:text-emerald-400">
                Rp {{ number_format($totals['total'], 0, ',', '.') }}
            </div>
        </div>
    </div>

    {{-- Tabel Detail Item Penjualan (Kolom identik dengan sheet "Detail Item Penjualan") --}}
    <div class="rounded-xl border border-zinc-200 bg-white dark:border-[#1e2433] dark:bg-[#11151f]">
        <div class="flex items-center justify-between rounded-t-xl border-b border-zinc-200 px-5 py-3.5 dark:border-[#1e2433]">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Daftar Item Penjualan</h2>
            <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                Menampilkan {{ $items->firstItem() ?? 0 }}&ndash;{{ $items->lastItem() ?? 0 }} dari {{ $items->total() }} item
            </span>
        </div>

        <div class="sticky-table-wrap">
            <table class="w-full border-collapse text-left text-xs">
                <thead>
                    <tr class="border-b border-zinc-200 bg-zinc-50 text-[11px] font-medium uppercase tracking-wide text-zinc-600 whitespace-nowrap dark:border-[#1e2433] dark:bg-[#151a26] dark:text-zinc-400">
                        <th class="px-3 py-3 text-center">Tanggal</th>
                        <th class="px-3 py-3 text-center">Kode Nota</th>
                        <th class="px-3 py-3 text-center">Kode Barang</th>
                        <th class="px-3 py-3">Nama Barang</th>
                        <th class="px-3 py-3 text-right">Qty</th>
                        <th class="px-3 py-3 text-right">Harga Satuan (Rp)</th>
                        <th class="px-3 py-3 text-right">Total (Rp)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 tabular-nums dark:divide-[#1e2433]">
                    @forelse($items as $row)
                        <tr class="hover:bg-zinc-50 dark:hover:bg-[#161b26]">
                            <td class="whitespace-nowrap px-3 py-2.5 text-center font-mono text-zinc-700 dark:text-zinc-300">
                                {{ \Carbon\Carbon::parse($row->tanggal)->format('d/m/Y') }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-center font-mono font-medium text-zinc-900 dark:text-zinc-100">
                                <a href="{{ route('harian.detail', ['tanggal' => \Carbon\Carbon::parse($row->tanggal)->format('Y-m-d')]) }}"
                                   class="hover:text-[#0F6E56] hover:underline dark:hover:text-emerald-400">
                                    {{ $row->kode_nota }}
                                </a>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-center font-mono text-zinc-600 dark:text-zinc-400">
                                {{ $row->kode_barang ?: '-' }}
                            </td>
                            <td class="px-3 py-2.5 font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $row->nama_barang }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300">
                                {{ rtrim(rtrim(number_format((float) $row->qty, 2, ',', '.'), '0'), ',') }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300">
                                {{ number_format((float) $row->harga_satuan, 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ number_format((float) $row->total, 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-12 text-center text-xs text-zinc-500 dark:text-zinc-400">
                                Tidak ada data item penjualan pada {{ $periodeLabel }}{{ $search !== '' ? ' untuk kata kunci "'.$search.'"' : '' }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($items->count() > 0)
                    <tfoot class="border-t border-zinc-200 bg-zinc-50 font-semibold tabular-nums dark:border-white/10 dark:bg-white/4">
                        <tr>
                            <td colspan="4" class="px-3 py-2.5 text-zinc-700 dark:text-zinc-300">
                                Total keseluruhan ({{ number_format($totals['rows'], 0, ',', '.') }} item)
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right text-zinc-900 dark:text-zinc-100">
                                {{ rtrim(rtrim(number_format($totals['qty'], 2, ',', '.'), '0'), ',') }}
                            </td>
                            <td></td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right text-[#0F6E56] dark:text-emerald-400">
                                Rp {{ number_format($totals['total'], 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        @if($items->hasPages())
            <div class="border-t border-zinc-200 px-5 py-3 dark:border-[#1e2433]">
                {{ $items->links() }}
            </div>
        @endif
    </div>

</div>
@endsection

@push('scripts')
<script>
    (function () {
        const modeInput = document.getElementById('filterModeInput');
        const modeButtons = document.querySelectorAll('[data-mode-btn]');
        const modeGroups = document.querySelectorAll('[data-mode-group]');

        if (!modeInput || !modeButtons.length) {
            return;
        }

        const activeClasses = ['bg-[#0F6E56]', 'text-white', 'shadow-xs'];
        const inactiveClasses = ['text-zinc-600', 'hover:text-zinc-900', 'dark:text-zinc-400', 'dark:hover:text-zinc-100'];

        function applyMode(nextMode) {
            modeInput.value = nextMode;

            modeButtons.forEach((btn) => {
                const isActive = btn.dataset.modeBtn === nextMode;
                btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
                if (isActive) {
                    btn.classList.remove(...inactiveClasses);
                    btn.classList.add(...activeClasses);
                } else {
                    btn.classList.remove(...activeClasses);
                    btn.classList.add(...inactiveClasses);
                }
            });

            modeGroups.forEach((group) => {
                const isActive = group.dataset.modeGroup === nextMode;
                group.classList.toggle('hidden', !isActive);
                group.classList.toggle('flex', isActive);
                group.querySelectorAll('input, select').forEach((el) => {
                    el.disabled = !isActive;
                });
            });
        }

        modeButtons.forEach((btn) => {
            btn.addEventListener('click', () => applyMode(btn.dataset.modeBtn));
        });
    })();
</script>
@endpush
