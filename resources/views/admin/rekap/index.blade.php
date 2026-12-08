@extends('layouts.admin')

@section('page_title', 'Rekap bulanan')
@section('page_subtitle', 'Rekap per toko dikelompokkan per area · Periode '.$filters['periode_label'])

@push('head')
    @vite(['resources/js/admin-datatables.js'])
@endpush

@section('content')
@php
    $grand = $rekap['grand_total'];
    $fmtRp = fn (float|int $val): string => ($val < 0 ? '-Rp ' : 'Rp ').number_format(abs($val), 0, ',', '.');
    $bulanParam = \Carbon\Carbon::parse($filters['start_date'])->format('Y-m');
    $flatRows = [];
    foreach ($rekap['areas'] as $areaGroup) {
        foreach ($areaGroup['stores'] as $storeRow) {
            $storeId = (int) ($storeRow['store_id'] ?? 0);
            $flatRows[] = [
                'kode_area' => $areaGroup['kode_area'],
                'nama_area' => $areaGroup['nama_area'],
                'kode_toko' => $storeRow['kode_toko'],
                'store_call' => $storeRow['store_call'],
                'saldo_awal' => (float) ($storeRow['saldo_awal'] ?? 0.0),
                'total_pembelian' => (float) $storeRow['total_pembelian'],
                'total_penjualan' => (float) $storeRow['total_penjualan'],
                'laba_rugi' => (float) $storeRow['laba_rugi'],
                'saldo_akhir' => (float) ($storeRow['saldo_akhir'] ?? 0.0),
                'jumlah_nota' => (int) $storeRow['jumlah_nota'],
                'hari_aktif' => (int) $storeRow['hari_aktif'],
                'hari_belum_tutup_buku' => (int) $storeRow['hari_belum_tutup_buku'],
                'has_activity' => (bool) $storeRow['has_activity'],
                'has_transaction' => (bool) ($storeRow['has_transaction'] ?? false),
                'laporan_url' => $storeId > 0
                    ? route('admin.laporan.toko', ['storeId' => $storeId, 'bulan' => $bulanParam])
                    : route('admin.laporan.index', ['bulan' => $bulanParam]),
            ];
        }
    }
@endphp

<div class="space-y-6">
    {{-- Filter Bar (Bulanan & Rentang tanggal; tanpa Tanggal tunggal) --}}
    @include('admin.partials.filter-bar', [
        'action' => route('admin.rekap.index'),
        'filters' => $filters,
        'areas' => $areas,
        'allStores' => $allStores,
        'allowDaily' => false,
    ])

    {{-- Ringkasan Cepat + Toggle Toko Tanpa Aktivitas --}}
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200/80 bg-white px-5 py-3.5 text-xs dark:border-white/8 dark:bg-[#11151f]">
        <div class="flex flex-wrap items-center gap-5 tabular-nums text-zinc-600 dark:text-zinc-400">
            <span>Area <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ count($rekap['areas']) }}</span></span>
            <span>Toko bertransaksi <span class="font-medium text-[#0F6E56] dark:text-emerald-400">{{ $grand['transaction_store_count'] ?? $grand['active_store_count'] }}</span> / {{ $grand['store_count'] }}</span>
            <span>Hari aktif <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ number_format($grand['hari_aktif'], 0, ',', '.') }}</span></span>
            <span>Belum tutup laporan <span class="font-medium {{ $grand['hari_belum_tutup_buku'] > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-zinc-900 dark:text-zinc-100' }}">{{ number_format($grand['hari_belum_tutup_buku'], 0, ',', '.') }}</span></span>
        </div>

        <label class="inline-flex items-center gap-2 cursor-pointer select-none text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" id="toggleHideInactiveStores"
                   class="h-4 w-4 rounded border-zinc-300 text-[#0F6E56] focus:ring-[#0F6E56]">
            <span>Sembunyikan toko tanpa aktivitas</span>
        </label>
    </div>

    {{-- Tabel Pivot Rekap Bulanan (DataTables + Pengelompokan & Subtotal per Area, tanpa kolom cari) --}}
    <div class="rounded-xl border border-zinc-200 bg-white dark:border-[#1e2433] dark:bg-[#11151f]">
        <div class="overflow-x-auto rounded-xl">
            <table id="rekapDataTable" class="w-full text-left text-xs">
                <thead class="bg-zinc-50 text-xs font-medium text-zinc-600 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3 text-left">Area</th>
                        <th class="px-4 py-3 text-left">Toko</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Saldo awal</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Total pembelian</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Total penjualan</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Laba / rugi</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Saldo akhir</th>
                        <th class="whitespace-nowrap px-3 py-3 text-center">Nota</th>
                        <th class="whitespace-nowrap px-3 py-3 text-center">Hari aktif</th>
                        <th class="whitespace-nowrap px-3 py-3 text-center">Belum tutup laporan</th>
                        <th class="w-16 px-3 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 tabular-nums dark:divide-[#1e2433]">
                    @foreach($flatRows as $row)
                        <tr data-area-name="{{ $row['nama_area'] }}"
                            data-has-activity="{{ $row['has_activity'] ? '1' : '0' }}"
                            data-has-transaction="{{ $row['has_transaction'] ? '1' : '0' }}"
                            data-saldo-awal="{{ $row['saldo_awal'] }}"
                            data-pembelian="{{ $row['total_pembelian'] }}"
                            data-penjualan="{{ $row['total_penjualan'] }}"
                            data-laba-rugi="{{ $row['laba_rugi'] }}"
                            data-saldo-akhir="{{ $row['saldo_akhir'] }}"
                            data-nota="{{ $row['jumlah_nota'] }}"
                            data-hari-aktif="{{ $row['hari_aktif'] }}"
                            data-belum-tutup="{{ $row['hari_belum_tutup_buku'] }}"
                            class="hover:bg-zinc-50 dark:hover:bg-[#161b26]">
                            <td class="px-4 py-2.5 text-zinc-600 dark:text-zinc-400 whitespace-nowrap">{{ $row['nama_area'] }}</td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $row['store_call'] }}</span>
                                <span class="ml-1.5 font-mono text-[11px] text-zinc-400">{{ $row['kode_toko'] }}</span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300" data-order="{{ $row['saldo_awal'] }}">
                                {{ $fmtRp($row['saldo_awal']) }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300" data-order="{{ $row['total_pembelian'] }}">
                                {{ $fmtRp($row['total_pembelian']) }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-medium text-zinc-900 dark:text-zinc-100" data-order="{{ $row['total_penjualan'] }}">
                                {{ $fmtRp($row['total_penjualan']) }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-medium {{ $row['laba_rugi'] < 0 ? 'text-red-600 dark:text-red-400' : ($row['laba_rugi'] > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-zinc-400') }}" data-order="{{ $row['laba_rugi'] }}">
                                {{ $fmtRp($row['laba_rugi']) }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold {{ $row['saldo_akhir'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-900 dark:text-zinc-100' }}" data-order="{{ $row['saldo_akhir'] }}">
                                {{ $fmtRp($row['saldo_akhir']) }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-center text-zinc-600 dark:text-zinc-300" data-order="{{ $row['jumlah_nota'] }}">
                                {{ number_format($row['jumlah_nota'], 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-center font-medium text-zinc-800 dark:text-zinc-200" data-order="{{ $row['hari_aktif'] }}">
                                {{ $row['hari_aktif'] }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-center" data-order="{{ $row['hari_belum_tutup_buku'] }}">
                                @if($row['hari_belum_tutup_buku'] > 0)
                                    <span class="inline-flex items-center gap-1 font-medium text-amber-700 dark:text-amber-400">
                                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                        {{ $row['hari_belum_tutup_buku'] }} hari
                                    </span>
                                @else
                                    <span class="text-zinc-400">0</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-center">
                                <a href="{{ $row['laporan_url'] }}" title="Lihat laporan harian toko ini"
                                   class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-zinc-200 text-zinc-600 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] dark:border-white/10 dark:text-zinc-400 dark:hover:border-emerald-500 dark:hover:text-emerald-400">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    </svg>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-zinc-200 bg-zinc-100/90 font-semibold text-zinc-900 tabular-nums dark:border-white/10 dark:bg-white/8 dark:text-zinc-100">
                    <tr>
                        <td colspan="2" class="px-4 py-3" id="rekapGrandLabel">
                            Grand Total ({{ $grand['transaction_store_count'] ?? $grand['active_store_count'] }} toko bertransaksi)
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-right" id="rekapGrandSaldoAwal">
                            {{ $fmtRp($grand['saldo_awal'] ?? 0) }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-right" id="rekapGrandPembelian">
                            {{ $fmtRp($grand['total_pembelian']) }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-right" id="rekapGrandPenjualan">
                            {{ $fmtRp($grand['total_penjualan']) }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-right {{ $grand['laba_rugi'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400' }}" id="rekapGrandLabaRugi">
                            {{ $fmtRp($grand['laba_rugi']) }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-right {{ ($grand['saldo_akhir'] ?? 0) < 0 ? 'text-red-600 dark:text-red-400' : '' }}" id="rekapGrandSaldoAkhir">
                            {{ $fmtRp($grand['saldo_akhir'] ?? 0) }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-center" id="rekapGrandNota">
                            {{ number_format($grand['jumlah_nota'], 0, ',', '.') }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-center" id="rekapGrandHariAktif">
                            {{ number_format($grand['hari_aktif'], 0, ',', '.') }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-center" id="rekapGrandBelumTutup">
                            {{ number_format($grand['hari_belum_tutup_buku'], 0, ',', '.') }}
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        function sumRows(rowNodes) {
            const aggByArea = {};
            const grand = {
                saldo_awal: 0,
                total_pembelian: 0,
                total_penjualan: 0,
                laba_rugi: 0,
                saldo_akhir: 0,
                jumlah_nota: 0,
                hari_aktif: 0,
                hari_belum_tutup_buku: 0,
                store_count: 0,
                tx_count: 0
            };

            rowNodes.forEach((tr) => {
                const areaName = tr.getAttribute('data-area-name') || 'Tanpa Area';
                const saldoAwal = Number(tr.getAttribute('data-saldo-awal')) || 0;
                const pembelian = Number(tr.getAttribute('data-pembelian')) || 0;
                const penjualan = Number(tr.getAttribute('data-penjualan')) || 0;
                const labaRugi = Number(tr.getAttribute('data-laba-rugi')) || 0;
                const saldoAkhir = Number(tr.getAttribute('data-saldo-akhir')) || 0;
                const nota = Number(tr.getAttribute('data-nota')) || 0;
                const hariAktif = Number(tr.getAttribute('data-hari-aktif')) || 0;
                const belumTutup = Number(tr.getAttribute('data-belum-tutup')) || 0;
                const hasTx = tr.getAttribute('data-has-transaction') === '1';

                if (!aggByArea[areaName]) {
                    aggByArea[areaName] = {
                        saldo_awal: 0,
                        total_pembelian: 0,
                        total_penjualan: 0,
                        laba_rugi: 0,
                        saldo_akhir: 0,
                        jumlah_nota: 0,
                        hari_aktif: 0,
                        hari_belum_tutup_buku: 0,
                        store_count: 0,
                        tx_count: 0
                    };
                }

                const a = aggByArea[areaName];
                a.saldo_awal += saldoAwal;
                a.total_pembelian += pembelian;
                a.total_penjualan += penjualan;
                a.laba_rugi += labaRugi;
                a.saldo_akhir += saldoAkhir;
                a.jumlah_nota += nota;
                a.hari_aktif += hariAktif;
                a.hari_belum_tutup_buku += belumTutup;
                a.store_count += 1;
                if (hasTx) a.tx_count += 1;

                grand.saldo_awal += saldoAwal;
                grand.total_pembelian += pembelian;
                grand.total_penjualan += penjualan;
                grand.laba_rugi += labaRugi;
                grand.saldo_akhir += saldoAkhir;
                grand.jumlah_nota += nota;
                grand.hari_aktif += hariAktif;
                grand.hari_belum_tutup_buku += belumTutup;
                grand.store_count += 1;
                if (hasTx) grand.tx_count += 1;
            });

            return { aggByArea, grand };
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (typeof window.DataTable !== 'function') return;

            const toggle = document.getElementById('toggleHideInactiveStores');

            const dt = new window.DataTable('#rekapDataTable', {
                pageLength: 50,
                lengthMenu: [25, 50, 100, 250],
                order: [[0, 'asc'], [4, 'desc']],
                language: window.ADMIN_DT_LANG,
                layout: {
                    topEnd: null
                },
                columnDefs: [
                    { targets: [10], orderable: false, searchable: false }
                ],
                drawCallback: function () {
                    const api = this.api();
                    const tbody = api.table().body();
                    if (!tbody) return;

                    // Hapus baris grup/subtotal sementara sebelum render ulang
                    tbody.querySelectorAll('tr.rekap-area-banner, tr.rekap-area-subtotal').forEach((el) => el.remove());

                    // Hitung subtotal area & grand total berdasarkan baris yang sedang terfilter
                    const appliedNodes = Array.from(api.rows({ search: 'applied' }).nodes());
                    const { aggByArea, grand } = sumRows(appliedNodes);

                    const setText = (id, txt) => {
                        const el = document.getElementById(id);
                        if (el) el.textContent = txt;
                    };
                    setText('rekapGrandLabel', `Grand Total (${grand.tx_count} toko bertransaksi)`);
                    setText('rekapGrandSaldoAwal', window.formatRp(grand.saldo_awal, true));
                    setText('rekapGrandPembelian', window.formatRp(grand.total_pembelian, true));
                    setText('rekapGrandPenjualan', window.formatRp(grand.total_penjualan, true));
                    const lrGrandEl = document.getElementById('rekapGrandLabaRugi');
                    if (lrGrandEl) {
                        lrGrandEl.textContent = window.formatRp(grand.laba_rugi, true);
                        lrGrandEl.classList.remove('text-red-600', 'dark:text-red-400', 'text-[#0F6E56]', 'dark:text-emerald-400');
                        if (grand.laba_rugi < 0) {
                            lrGrandEl.classList.add('text-red-600', 'dark:text-red-400');
                        } else {
                            lrGrandEl.classList.add('text-[#0F6E56]', 'dark:text-emerald-400');
                        }
                    }
                    setText('rekapGrandSaldoAkhir', window.formatRp(grand.saldo_akhir, true));
                    setText('rekapGrandNota', grand.jumlah_nota.toLocaleString('id-ID'));
                    setText('rekapGrandHariAktif', grand.hari_aktif.toLocaleString('id-ID'));
                    setText('rekapGrandBelumTutup', grand.hari_belum_tutup_buku.toLocaleString('id-ID'));

                    const rows = Array.from(api.rows({ page: 'current' }).nodes());
                    let lastArea = null;

                    const makeSubtotalRow = (areaName) => {
                        const sub = aggByArea[areaName];
                        if (!sub) return null;
                        const tr = document.createElement('tr');
                        tr.className = 'rekap-area-subtotal bg-zinc-50 font-medium text-zinc-800 dark:bg-white/4 dark:text-zinc-200';
                        const lrCls = sub.laba_rugi < 0 ? 'text-red-600 dark:text-red-400' : 'text-[#0F6E56] dark:text-emerald-400';
                        const saCls = sub.saldo_akhir < 0 ? 'text-red-600 dark:text-red-400' : '';
                        tr.innerHTML = `
                            <td colspan="2" class="px-4 py-2 text-right text-xs text-zinc-600 dark:text-zinc-400">Subtotal ${window.escapeHtml(areaName)}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right">${window.formatRp(sub.saldo_awal, true)}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right">${window.formatRp(sub.total_pembelian, true)}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right">${window.formatRp(sub.total_penjualan, true)}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right ${lrCls}">${window.formatRp(sub.laba_rugi, true)}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right font-semibold ${saCls}">${window.formatRp(sub.saldo_akhir, true)}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-center">${sub.jumlah_nota.toLocaleString('id-ID')}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-center">${sub.hari_aktif.toLocaleString('id-ID')}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-center">${sub.hari_belum_tutup_buku.toLocaleString('id-ID')}</td>
                            <td></td>
                        `;
                        return tr;
                    };

                    rows.forEach((rowNode) => {
                        const areaName = rowNode.getAttribute('data-area-name') || 'Tanpa Area';
                        if (lastArea !== areaName) {
                            if (lastArea !== null) {
                                const prevSub = makeSubtotalRow(lastArea);
                                if (prevSub) rowNode.parentNode.insertBefore(prevSub, rowNode);
                            }

                            const banner = document.createElement('tr');
                            banner.className = 'rekap-area-banner bg-zinc-100/80 font-semibold text-zinc-800 dark:bg-white/8 dark:text-zinc-100';
                            const sub = aggByArea[areaName];
                            const meta = sub ? `${sub.tx_count} dari ${sub.store_count} toko bertransaksi` : '';
                            banner.innerHTML = `
                                <td colspan="11" class="px-4 py-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>${window.escapeHtml(areaName)}</span>
                                        <span class="text-xs font-normal text-zinc-500 dark:text-zinc-400">${window.escapeHtml(meta)}</span>
                                    </div>
                                </td>
                            `;
                            rowNode.parentNode.insertBefore(banner, rowNode);
                            lastArea = areaName;
                        }
                    });

                    if (lastArea !== null && rows.length > 0) {
                        const lastSub = makeSubtotalRow(lastArea);
                        if (lastSub) tbody.appendChild(lastSub);
                    }
                }
            });

            // Filter resmi DataTables 3: tampilkan hanya toko yang memiliki transaksi saat checkbox aktif
            const applyHideInactiveFilter = () => {
                if (toggle && toggle.checked) {
                    dt.search.fixed('hideWithoutTransaction', function (searchStr, data, index) {
                        const rowNode = dt.row(index).node();
                        return rowNode?.getAttribute('data-has-transaction') === '1';
                    });
                } else {
                    dt.search.fixed('hideWithoutTransaction', null);
                }
                dt.draw();
            };

            if (toggle) {
                toggle.addEventListener('change', applyHideInactiveFilter);
            }
        });
    })();
</script>
@endpush
