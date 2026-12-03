@extends('layouts.admin')

@section('page_title', 'Laporan harian')
@section('page_subtitle', 'Periode '.$filters['periode_label'].' · Pagination server-side DataTables')

@push('head')
    @vite(['resources/js/admin-datatables.js'])
@endpush

@section('content')
<div class="space-y-6">
    {{-- Filter Bar (Semua dropdown Select2) --}}
    @include('admin.partials.filter-bar', [
        'action' => route('admin.laporan.index'),
        'filters' => $filters,
        'areas' => $areas,
        'allStores' => $allStores,
    ])

    {{-- Tabel DataTables Server-Side dengan Kolom Aksi Khusus & Footer Total Ganda --}}
    <div class="rounded-xl border border-zinc-200 bg-white dark:border-[#1e2433] dark:bg-[#11151f]">
        <div class="overflow-x-auto rounded-xl">
            <table id="laporanDataTable" class="w-full text-left text-xs">
                <thead class="bg-zinc-50 text-xs font-medium text-zinc-600 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="whitespace-nowrap px-3 py-3">Tanggal</th>
                        <th class="whitespace-nowrap px-3 py-3">Area</th>
                        <th class="whitespace-nowrap px-3 py-3">Toko</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Saldo awal</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Pinjam kasir</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Tambah modal</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Pembelian</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Penjualan</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Laba / rugi</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Setor laba</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Setor modal</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Pembulatan</th>
                        <th class="whitespace-nowrap px-3 py-3 text-right">Saldo akhir</th>
                        <th class="whitespace-nowrap px-3 py-3">Status</th>
                        <th class="whitespace-nowrap px-3 py-3">Penutup</th>
                        <th class="whitespace-nowrap px-3 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8"></tbody>
                <tfoot class="border-t border-zinc-200 text-xs tabular-nums dark:border-white/10">
                    {{-- Baris 1: Total Halaman Ini (hanya Pembelian, Penjualan, Laba/Rugi) --}}
                    <tr class="bg-zinc-50 font-medium text-zinc-800 dark:bg-white/4 dark:text-zinc-200">
                        <td colspan="3" class="px-3 py-2.5" id="ftPageLabel">
                            Total halaman ini ({{ $pageTotals['count'] }} baris)
                        </td>
                        <td colspan="3" class="px-3 py-2.5"></td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-right" id="ftPagePembelian">{{ number_format($pageTotals['total_pembelian'], 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-right" id="ftPagePenjualan">{{ number_format($pageTotals['total_penjualan'], 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-right" id="ftPageLabaRugi">{{ number_format($pageTotals['laba_rugi'], 0, ',', '.') }}</td>
                        <td colspan="7" class="px-3 py-2.5"></td>
                    </tr>

                    {{-- Baris 2: Total Seluruh Filter (hanya Pembelian, Penjualan, Laba/Rugi) --}}
                    <tr class="bg-zinc-100/90 font-semibold text-zinc-900 dark:bg-white/8 dark:text-zinc-100">
                        <td colspan="3" class="px-3 py-3" id="ftAllLabel">
                            Total seluruh filter ({{ number_format($overallTotals['count'], 0, ',', '.') }} baris)
                        </td>
                        <td colspan="3" class="px-3 py-3"></td>
                        <td class="whitespace-nowrap px-3 py-3 text-right" id="ftAllPembelian">{{ number_format($overallTotals['total_pembelian'], 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap px-3 py-3 text-right" id="ftAllPenjualan">{{ number_format($overallTotals['total_penjualan'], 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap px-3 py-3 text-right" id="ftAllLabaRugi">{{ number_format($overallTotals['laba_rugi'], 0, ',', '.') }}</td>
                        <td colspan="7" class="px-3 py-3"></td>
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
        const dataUrl = @json(route('admin.laporan.data', $filters['query_params']));

        function setSignedCell(elId, value) {
            const el = document.getElementById(elId);
            if (!el) return;
            const num = Number(value) || 0;
            el.textContent = window.formatRp(num, false);
            el.classList.remove('text-red-600', 'dark:text-red-400', 'text-[#0F6E56]', 'dark:text-emerald-400');
            if (num < 0) {
                el.classList.add('text-red-600', 'dark:text-red-400');
            } else if (num > 0) {
                el.classList.add('text-[#0F6E56]', 'dark:text-emerald-400');
            }
        }

        function updateFooterTotals(json) {
            if (!json || !json.page_totals || !json.overall_totals) return;
            const p = json.page_totals;
            const a = json.overall_totals;

            const setText = (id, txt) => {
                const el = document.getElementById(id);
                if (el) el.textContent = txt;
            };

            setText('ftPageLabel', `Total halaman ini (${Number(p.count || 0).toLocaleString('id-ID')} baris)`);
            setText('ftPagePembelian', window.formatRp(p.total_pembelian));
            setText('ftPagePenjualan', window.formatRp(p.total_penjualan));
            setSignedCell('ftPageLabaRugi', p.laba_rugi);

            setText('ftAllLabel', `Total seluruh filter (${Number(a.count || 0).toLocaleString('id-ID')} baris)`);
            setText('ftAllPembelian', window.formatRp(a.total_pembelian));
            setText('ftAllPenjualan', window.formatRp(a.total_penjualan));
            setSignedCell('ftAllLabaRugi', a.laba_rugi);
        }

        function renderActions(data, type, row) {
            return `
                <div class="inline-flex items-center justify-center gap-1">
                    <a href="${row.detail_url}" title="Lihat detail laporan"
                       class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-zinc-200 text-zinc-600 transition-colors hover:border-[#0F6E56] hover:text-[#0F6E56] dark:border-white/10 dark:text-zinc-400 dark:hover:border-emerald-500 dark:hover:text-emerald-400">
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                        </svg>
                    </a>
                    <a href="${row.print_url}" target="_blank" rel="noopener" title="Cetak struk harian"
                       class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-zinc-200 text-zinc-600 transition-colors hover:border-zinc-400 hover:text-zinc-900 dark:border-white/10 dark:text-zinc-400 dark:hover:border-zinc-500 dark:hover:text-zinc-100">
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                        </svg>
                    </a>
                    <a href="${row.export_url}" title="Ekspor Excel harian"
                       class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-zinc-200 text-zinc-600 transition-colors hover:border-zinc-400 hover:text-zinc-900 dark:border-white/10 dark:text-zinc-400 dark:hover:border-zinc-500 dark:hover:text-zinc-100">
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                    </a>
                </div>
            `;
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (typeof window.DataTable !== 'function') return;

            new window.DataTable('#laporanDataTable', {
                processing: true,
                serverSide: true,
                searching: false,
                pageLength: {{ (int) ($filters['per_page'] ?? 25) }},
                lengthMenu: [10, 25, 50, 100],
                order: [[0, 'desc']],
                language: window.ADMIN_DT_LANG,
                layout: {
                    topEnd: null
                },
                ajax: {
                    url: dataUrl,
                    type: 'GET',
                    dataSrc: function (json) {
                        updateFooterTotals(json);
                        return json.data || [];
                    }
                },
                columns: [
                    {
                        data: 'tanggal_formatted',
                        className: 'px-3 py-2.5 font-mono text-xs text-zinc-800 dark:text-zinc-200 whitespace-nowrap',
                        render: (d) => window.escapeHtml(d)
                    },
                    {
                        data: 'nama_area',
                        orderable: false,
                        className: 'px-3 py-2.5 text-zinc-600 dark:text-zinc-400 whitespace-nowrap',
                        render: (d) => window.escapeHtml(d)
                    },
                    {
                        data: 'store_call',
                        className: 'px-3 py-2.5 whitespace-nowrap',
                        render: (d, t, row) => `
                            <div class="font-medium text-zinc-900 dark:text-zinc-100">${window.escapeHtml(row.store_call)}</div>
                            <div class="font-mono text-[11px] text-zinc-500 dark:text-zinc-400">${window.escapeHtml(row.kode_toko)}</div>
                        `
                    },
                    {
                        data: 'saldo_awal',
                        className: 'px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300 whitespace-nowrap',
                        render: (d) => window.formatRp(d)
                    },
                    {
                        data: 'pinjam_modal_kasir',
                        className: 'px-3 py-2.5 text-right text-zinc-600 dark:text-zinc-400 whitespace-nowrap',
                        render: (d) => window.formatRp(d)
                    },
                    {
                        data: 'tambahan_modal',
                        className: 'px-3 py-2.5 text-right text-zinc-600 dark:text-zinc-400 whitespace-nowrap',
                        render: (d) => window.formatRp(d)
                    },
                    {
                        data: 'total_pembelian',
                        className: 'px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300 whitespace-nowrap',
                        render: (d) => window.formatRp(d)
                    },
                    {
                        data: 'total_penjualan',
                        className: 'px-3 py-2.5 text-right font-medium text-zinc-900 dark:text-zinc-100 whitespace-nowrap',
                        render: (d) => window.formatRp(d)
                    },
                    {
                        data: 'laba_rugi',
                        className: 'px-3 py-2.5 text-right font-medium whitespace-nowrap',
                        render: (d) => {
                            const num = Number(d) || 0;
                            const cls = num < 0 ? 'text-red-600 dark:text-red-400' : (num > 0 ? 'text-[#0F6E56] dark:text-emerald-400' : 'text-zinc-400');
                            return `<span class="${cls}">${window.formatRp(num)}</span>`;
                        }
                    },
                    {
                        data: 'setor_laba_mkl',
                        className: 'px-3 py-2.5 text-right text-zinc-600 dark:text-zinc-400 whitespace-nowrap',
                        render: (d) => window.formatRp(d)
                    },
                    {
                        data: 'setor_modal_mkl',
                        className: 'px-3 py-2.5 text-right text-zinc-600 dark:text-zinc-400 whitespace-nowrap',
                        render: (d) => window.formatRp(d)
                    },
                    {
                        data: 'pembulatan',
                        className: 'px-3 py-2.5 text-right text-zinc-600 dark:text-zinc-400 whitespace-nowrap',
                        render: (d) => window.formatRp(d)
                    },
                    {
                        data: 'saldo_akhir',
                        className: 'px-3 py-2.5 text-right font-semibold whitespace-nowrap',
                        render: (d) => {
                            const num = Number(d) || 0;
                            const cls = num < 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-900 dark:text-zinc-100';
                            return `<span class="${cls}">${window.formatRp(num)}</span>`;
                        }
                    },
                    {
                        data: 'status',
                        className: 'px-3 py-2.5 whitespace-nowrap',
                        render: (d) => d === 'closed'
                            ? '<span class="inline-flex items-center gap-1.5 font-medium text-[#0F6E56] dark:text-emerald-400"><span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>Closed</span>'
                            : '<span class="inline-flex items-center gap-1.5 font-medium text-amber-700 dark:text-amber-400"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Open</span>'
                    },
                    {
                        data: 'closed_by_name',
                        orderable: false,
                        className: 'px-3 py-2.5 text-zinc-600 dark:text-zinc-300 whitespace-nowrap',
                        render: (d) => d ? window.escapeHtml(d) : ''
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        className: 'px-3 py-2.5 text-center whitespace-nowrap',
                        render: renderActions
                    }
                ]
            });
        });
    })();
</script>
@endpush
