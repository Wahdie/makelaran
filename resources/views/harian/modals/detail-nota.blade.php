<!-- ================= MODAL DETAIL NOTA ================= -->
<div id="modalDetailNota" class="modal-backdrop-anim fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-md flex items-center justify-center p-4 no-print">
    <div class="modal-card-anim bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl max-w-xl w-full overflow-hidden border border-slate-200/80 dark:border-slate-800 ring-1 ring-black/5 dark:ring-white/10">
        <!-- Header Detail -->
        <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-[#0c1322]">
            <div>
                <h3 id="detail_kode_nota" class="font-bold text-sm text-gray-900 dark:text-white">Detail Nota Penjualan</h3>
                <p id="detail_tanggal" class="text-xs text-gray-400 mt-0.5">-</p>
            </div>
            <div class="flex items-center space-x-2">
                <div id="detail_status_badge"></div>
                <button type="button" onclick="closeDetailNota()" class="w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-700 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-slate-800 transition cursor-pointer text-sm font-bold" title="Tutup">✕</button>
            </div>
        </div>

        <div class="p-5 space-y-4">
            <!-- Info Petugas Transaksi & Pembayaran -->
            <div class="grid grid-cols-3 gap-2 bg-gray-50 border border-gray-200 rounded-md p-3 text-xs">
                <div>
                    <span class="block text-[10px] uppercase font-medium text-gray-400">Kasir</span>
                    <span id="detail_kasir" class="font-semibold text-gray-800">-</span>
                </div>
                <div>
                    <span class="block text-[10px] uppercase font-medium text-gray-400">Sales</span>
                    <span id="detail_sales" class="font-semibold text-gray-800">-</span>
                </div>
                <div>
                    <span class="block text-[10px] uppercase font-medium text-gray-400">Kepala Toko</span>
                    <span id="detail_kepala_toko" class="font-semibold text-gray-800">-</span>
                </div>
            </div>

            <!-- Tabel Item Nota (Scrollable max-h-[300px]) -->
            <div class="border border-gray-200 rounded-md overflow-hidden max-h-[300px] overflow-y-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-[#0F6E56] text-white font-medium uppercase tracking-wider sticky top-0 z-10">
                        <tr>
                            <th class="py-2.5 px-3">Nama Barang</th>
                            <th class="py-2.5 px-3 text-center">Qty</th>
                            <th class="py-2.5 px-3 text-right">Harga Satuan</th>
                            <th class="py-2.5 px-3 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody id="detail_items_body" class="divide-y divide-gray-100 bg-white tabular-nums">
                    </tbody>
                    <tfoot class="bg-gray-50 border-t border-gray-200 font-medium text-xs sticky bottom-0">
                        <tr>
                            <td colspan="3" class="py-2 px-3 text-gray-700">Total Keseluruhan</td>
                            <td id="detail_total_amount" class="py-2 px-3 text-right text-sm font-semibold text-[#0F6E56] tabular-nums"></td>
                        </tr>
                        <tr>
                            <td colspan="3" class="py-1.5 px-3 text-gray-600">Uang Diterima / Dibayar</td>
                            <td id="detail_bayar_nominal" class="py-1.5 px-3 text-right text-gray-800 font-medium tabular-nums"></td>
                        </tr>
                        <tr>
                            <td colspan="3" class="py-1.5 px-3 text-gray-600">Kembalian</td>
                            <td id="detail_kembalian" class="py-1.5 px-3 text-right font-semibold text-[#0F6E56] tabular-nums"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="flex justify-end pt-2 border-t border-gray-100">
                <button type="button" onclick="closeDetailNota()"
                        class="border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-1.5 rounded-md text-xs font-medium transition cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>
</div>
