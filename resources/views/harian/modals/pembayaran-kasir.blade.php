<!-- ================= MODAL PEMBAYARAN KASIR ================= -->
<div id="modalPembayaranKasir" class="modal-backdrop-anim fixed inset-0 z-60 hidden bg-zinc-950/55 flex items-center justify-center p-3 sm:p-4 no-print">
    <div class="modal-card-anim bg-white dark:bg-[#0f172a] rounded-2xl shadow-xl max-w-md w-full overflow-hidden border border-zinc-200 dark:border-slate-800 flex flex-col">
        <!-- Header Pembayaran -->
        <div class="px-5 py-3.5 border-b border-zinc-200/80 dark:border-slate-800 flex items-center justify-between bg-zinc-50/70 dark:bg-[#0c1322]">
            <div>
                <h3 class="font-semibold text-sm text-zinc-900 dark:text-white leading-tight">Pembayaran Kasir</h3>
                <p class="text-xs text-zinc-500 dark:text-slate-400 mt-0.5">Nominal pembayaran otomatis terisi sesuai total tagihan</p>
            </div>
            <button type="button" onclick="closePaymentModal()"
                    class="w-7 h-7 rounded-full flex items-center justify-center text-zinc-400 hover:text-zinc-700 dark:hover:text-white hover:bg-zinc-200/70 dark:hover:bg-slate-800 transition cursor-pointer text-sm font-bold"
                    title="Tutup">✕</button>
        </div>

        <!-- Body Form Pembayaran -->
        <div class="p-5 space-y-4">
            <!-- Ringkasan Total Tagihan & Petugas -->
            <div class="rounded-xl border border-emerald-200/80 bg-emerald-50/60 dark:border-emerald-900/50 dark:bg-emerald-950/25 p-4">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-emerald-900 dark:text-emerald-300">Total tagihan</span>
                    <div class="text-xl font-semibold text-[#0F6E56] dark:text-emerald-400 tabular-nums">
                        Rp <span id="pay_grand_total_display">0</span>
                    </div>
                </div>
                <div class="mt-2.5 pt-2.5 border-t border-emerald-200/70 dark:border-emerald-900/50 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-600 dark:text-slate-300">
                    <span>Kasir: <strong id="pay_kasir_summary" class="font-medium text-zinc-900 dark:text-white">-</strong></span>
                    <span>Sales: <strong id="pay_sales_summary" class="font-medium text-zinc-900 dark:text-white">-</strong></span>
                </div>
            </div>

            <!-- Input Nominal Pembayaran (otomatis terisi total tagihan, tanpa kalkulator) -->
            <div>
                <label for="input_bayar_nominal" class="block text-xs font-medium text-zinc-700 dark:text-slate-200 mb-1.5">
                    Nominal Dibayar (Rp) <span class="text-red-500">*</span>
                </label>
                <div class="relative rounded-lg">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-zinc-500 dark:text-slate-400 font-medium text-sm">
                        Rp
                    </div>
                    <input type="text" inputmode="numeric" autocomplete="off" id="input_bayar_nominal" placeholder="0" autofocus
                           class="w-full pl-10 pr-3.5 py-2.5 bg-white dark:bg-[#070b12] border border-zinc-300 dark:border-slate-700 rounded-lg text-lg font-semibold text-zinc-900 dark:text-white placeholder-zinc-400 focus:border-[#0F6E56] dark:focus:border-emerald-400 focus:ring-2 focus:ring-[#0F6E56]/15 focus:outline-none transition tabular-nums"
                           onfocus="this.select()"
                           oninput="formatCurrencyInput(this, false); calculateKembalian()">
                </div>
            </div>

            <!-- Info Kembalian Ringkas -->
            <div id="box_kembalian" class="flex items-center justify-between rounded-lg border border-zinc-200/80 bg-zinc-50 px-3.5 py-2.5 text-xs dark:border-slate-800 dark:bg-slate-900/60">
                <span id="label_kembalian" class="font-medium text-zinc-600 dark:text-slate-400">Kembalian</span>
                <div class="flex items-center gap-2">
                    <span class="font-semibold text-zinc-900 dark:text-white tabular-nums">
                        Rp <span id="pay_kembalian_display">0</span>
                    </span>
                    <span id="badge_kembalian_status" class="rounded-md bg-zinc-200/80 px-2 py-0.5 text-[11px] font-medium text-zinc-700 dark:bg-slate-800 dark:text-slate-300">
                        Uang Pas
                    </span>
                </div>
            </div>
        </div>

        <!-- Actions Footer -->
        <div class="px-5 py-3.5 bg-zinc-50/70 dark:bg-[#0c1322] border-t border-zinc-200/80 dark:border-slate-800 flex items-center justify-end gap-2">
            <button type="button" id="btnBatalPembayaran" onclick="closePaymentModal()"
                    class="px-3.5 py-2 border border-zinc-300 dark:border-slate-700 rounded-lg text-xs font-medium text-zinc-700 dark:text-slate-200 hover:bg-zinc-100 dark:hover:bg-slate-800 bg-white dark:bg-slate-800 transition cursor-pointer">
                Batal
            </button>
            <button type="button" id="btnSelesaikanPembayaran" onclick="executeFinalPayment()"
                    class="px-4 py-2 bg-[#0F6E56] hover:bg-[#085041] text-white rounded-lg text-xs font-medium transition flex items-center gap-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                Selesaikan Pembayaran
            </button>
        </div>
    </div>
</div>
