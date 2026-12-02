<!-- ================= MODAL PEMBAYARAN KASIR ================= -->
<div id="modalPembayaranKasir" class="modal-backdrop-anim fixed inset-0 z-60 hidden bg-slate-950/60 backdrop-blur-md flex items-center justify-center p-3 sm:p-4 no-print">
    <div class="modal-card-anim bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl max-w-lg w-full overflow-hidden border border-slate-200/80 dark:border-slate-800 ring-1 ring-black/5 dark:ring-white/10 flex flex-col">
        <!-- Header Pembayaran -->
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/70 dark:bg-[#0c1322]">
            <div class="flex items-center space-x-3">
                <div class="w-9 h-9 rounded-xl bg-[#E1F5EE] text-[#0F6E56] dark:bg-emerald-950/60 dark:text-emerald-400 flex items-center justify-center font-bold shadow-xs">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                </div>
                <div>
                    <h3 class="font-extrabold text-base text-slate-900 dark:text-white leading-tight">Pembayaran Kasir</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Input nominal pembayaran &amp; hitung kembalian</p>
                </div>
            </div>
            <button type="button" onclick="closePaymentModal()"
                    class="w-8 h-8 rounded-full flex items-center justify-center text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-slate-200 dark:hover:bg-slate-800 transition cursor-pointer text-base font-bold"
                    title="Tutup">✕</button>
        </div>

        <!-- Body Form Pembayaran -->
        <div class="p-6 space-y-5">
            <!-- Box Total Tagihan -->
            <div class="bg-gradient-to-br from-[#E1F5EE] to-teal-50/60 dark:from-emerald-950/30 dark:to-slate-900 border-2 border-[#5DCAA5] dark:border-emerald-800 rounded-2xl p-4 text-center shadow-xs">
                <span class="text-xs font-black uppercase tracking-widest text-[#085041] dark:text-emerald-400">TOTAL TAGIHAN</span>
                <div class="text-3xl font-black text-[#0F6E56] dark:text-emerald-400 mt-1 tabular-nums tracking-tight">
                    Rp <span id="pay_grand_total_display">0</span>
                </div>
                <!-- Petugas Ringkasan -->
                <div class="mt-2.5 text-xs text-slate-600 dark:text-slate-300 flex items-center justify-center gap-2 flex-wrap">
                    <span class="bg-white/90 dark:bg-slate-800 px-3 py-1 rounded-lg border border-slate-200 dark:border-slate-700 shadow-xs font-medium">
                        Kasir: <strong id="pay_kasir_summary" class="text-slate-900 dark:text-white font-bold">-</strong>
                    </span>
                    <span class="bg-white/90 dark:bg-slate-800 px-3 py-1 rounded-lg border border-slate-200 dark:border-slate-700 shadow-xs font-medium">
                        Sales: <strong id="pay_sales_summary" class="text-slate-900 dark:text-white font-bold">-</strong>
                    </span>
                </div>
            </div>

            <!-- Input Uang Dibayarkan -->
            <div>
                <label for="input_bayar_nominal" class="block text-xs font-extrabold text-slate-800 dark:text-slate-200 uppercase tracking-wider mb-1.5">
                    Uang Diterima / Dibayar (Rp) <span class="text-red-500">*</span>
                </label>
                <div class="relative rounded-xl shadow-xs">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-slate-500 dark:text-slate-400 font-extrabold text-base">
                        Rp
                    </div>
                    <input type="text" inputmode="numeric" autocomplete="off" id="input_bayar_nominal" placeholder="0" autofocus
                           class="w-full pl-12 pr-4 py-3 bg-white dark:bg-[#070b12] border-2 border-slate-300 dark:border-slate-700 rounded-xl text-2xl font-black text-slate-900 dark:text-white placeholder-slate-400 focus:border-[#0F6E56] dark:focus:border-emerald-400 focus:ring-4 focus:ring-[#0F6E56]/15 transition-all tabular-nums"
                           onfocus="this.select()"
                           oninput="formatCurrencyInput(this, false); calculateKembalian()">
                </div>
            </div>

            <!-- Quick Cash Buttons (Pilihan Cepat Nominal) -->
            <div>
                <span class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-2">
                    Pilihan Cepat Nominal:
                </span>
                <div class="grid grid-cols-3 gap-2.5">
                    <button type="button" onclick="setQuickCash('pas')"
                            class="px-3 py-2.5 text-xs sm:text-sm font-extrabold rounded-xl border-2 border-[#5DCAA5] bg-[#E1F5EE] hover:bg-emerald-100 text-[#0F6E56] dark:bg-emerald-950/50 dark:border-emerald-700 dark:text-emerald-300 dark:hover:bg-emerald-900/60 transition-all active:scale-95 cursor-pointer shadow-xs flex items-center justify-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        Uang Pas
                    </button>
                    <button type="button" onclick="setQuickCash(20000)"
                            class="px-3 py-2.5 text-xs sm:text-sm font-bold rounded-xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-700 hover:border-slate-400 transition-all active:scale-95 cursor-pointer shadow-xs tabular-nums text-center">
                        +20.000
                    </button>
                    <button type="button" onclick="setQuickCash(50000)"
                            class="px-3 py-2.5 text-xs sm:text-sm font-bold rounded-xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-700 hover:border-slate-400 transition-all active:scale-95 cursor-pointer shadow-xs tabular-nums text-center">
                        +50.000
                    </button>
                    <button type="button" onclick="setQuickCash(100000)"
                            class="px-3 py-2.5 text-xs sm:text-sm font-bold rounded-xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-700 hover:border-slate-400 transition-all active:scale-95 cursor-pointer shadow-xs tabular-nums text-center">
                        +100.000
                    </button>
                    <button type="button" onclick="setQuickCash(200000)"
                            class="px-3 py-2.5 text-xs sm:text-sm font-bold rounded-xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-700 hover:border-slate-400 transition-all active:scale-95 cursor-pointer shadow-xs tabular-nums text-center">
                        +200.000
                    </button>
                    <button type="button" onclick="setQuickCash(500000)"
                            class="px-3 py-2.5 text-xs sm:text-sm font-bold rounded-xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-700 hover:border-slate-400 transition-all active:scale-95 cursor-pointer shadow-xs tabular-nums text-center">
                        +500.000
                    </button>
                </div>
            </div>

            <!-- Box Kembalian -->
            <div id="box_kembalian" class="rounded-2xl p-4 border-2 bg-slate-50 dark:bg-slate-900 border-slate-200 dark:border-slate-800 transition-all">
                <div class="flex items-center justify-between">
                    <div>
                        <span id="label_kembalian" class="text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            KEMBALIAN
                        </span>
                        <div class="text-2xl font-black text-slate-900 dark:text-white mt-0.5 tabular-nums">
                            Rp <span id="pay_kembalian_display">0</span>
                        </div>
                    </div>
                    <div id="badge_kembalian_status" class="text-xs font-bold px-3 py-1 rounded-full bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border border-slate-300 dark:border-slate-700 shadow-xs">
                        Belum Dibayar
                    </div>
                </div>
            </div>
        </div>

        <!-- Actions Footer -->
        <div class="px-6 py-4 bg-slate-50/70 dark:bg-[#0c1322] border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-3">
            <button type="button" id="btnBatalPembayaran" onclick="closePaymentModal()"
                    class="px-5 py-2.5 border-2 border-slate-300 dark:border-slate-700 rounded-xl text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 bg-white dark:bg-slate-800 transition active:scale-95 cursor-pointer shadow-xs">
                Batal
            </button>
            <button type="button" id="btnSelesaikanPembayaran" onclick="executeFinalPayment()"
                    class="px-6 py-2.5 bg-gradient-to-r from-[#0F6E56] to-[#0b5442] hover:from-[#0b5442] hover:to-[#083e31] text-white rounded-xl text-sm font-bold shadow-md shadow-[#0F6E56]/20 hover:shadow-lg hover:shadow-[#0F6E56]/30 transition active:scale-95 flex items-center gap-2 cursor-pointer">
                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                </svg>
                Selesaikan Pembayaran
            </button>
        </div>
    </div>
</div>
