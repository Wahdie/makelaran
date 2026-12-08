<!-- ================= MODAL LANGKAH 2: APPROVAL KEPALA TOKO / DEPUTY ================= -->
<div id="modalApprovalKepalaToko" class="modal-backdrop-anim fixed inset-0 z-50 hidden bg-zinc-950/55 flex items-center justify-center p-4 no-print">
    <div class="modal-card-anim bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-200/80 dark:border-slate-800 ring-1 ring-black/5 dark:ring-white/10">
        <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-[#0c1322]">
            <div class="flex items-center space-x-2">
                <div class="w-7 h-7 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center font-bold text-xs">
                    2
                </div>
                <div>
                    <h3 class="font-bold text-sm text-gray-900 dark:text-white">Approval Tutup Laporan Harian</h3>
                    <p class="text-[11px] text-gray-500">
                        Langkah 2 dari 2:
                        @if(!empty($hasAnyTransaction))
                            Persetujuan Kepala Toko (hari bertransaksi)
                        @else
                            Persetujuan Kepala Toko / Deputy (hari tanpa transaksi)
                        @endif
                    </p>
                </div>
            </div>
            <button type="button" onclick="closeApprovalKepalaTokoModal()" class="w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-700 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-slate-800 transition cursor-pointer text-sm font-bold">✕</button>
        </div>

        <div class="p-5 space-y-4">
            <div class="bg-[#E1F5EE] border border-[#5DCAA5] rounded-md p-2.5 text-xs text-[#085041] flex items-center gap-2">
                <svg class="w-4 h-4 text-[#0F6E56] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                <div>
                    <div>Kasir Terverifikasi: <strong id="ktModalKasirName">-</strong></div>
                    <span class="text-[11px] text-[#085041]/80">
                        @if(!empty($hasAnyTransaction))
                            Semua nota penjualan telah diperiksa. Hari ini memiliki transaksi sehingga persetujuan wajib menggunakan kredensial <strong>Kepala Toko</strong>.
                        @else
                            Hari ini tanpa transaksi. Kredensial <strong>Kepala Toko</strong> atau <strong>Deputy berizin (approve_lap = 1)</strong> dapat digunakan untuk menutup laporan.
                        @endif
                    </span>
                </div>
            </div>

            <!-- Form Otentikasi Tutup Laporan (Anti-Cache / Anti-Autofill) -->
            <form autocomplete="off" onsubmit="submitTutupBuku(); return false;" class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 uppercase tracking-wider mb-1">
                        @if(!empty($hasAnyTransaction))
                            NIP Kepala Toko <span class="text-red-500">*</span>
                        @else
                            NIP Petugas (Kepala Toko / Deputy) <span class="text-red-500">*</span>
                        @endif
                    </label>
                    <input type="text" id="approval_officer_nip" name="approval_officer_id" placeholder="Masukkan NIP Petugas"
                           autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                           data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other"
                           class="w-full border border-gray-300 rounded-md px-3 py-1.5 text-xs font-medium text-gray-800 focus:ring-1 focus:ring-[#0F6E56]">
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 uppercase tracking-wider mb-1">
                        Password <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="approval_officer_code" name="approval_auth_key" placeholder="••••••••"
                           autocomplete="one-time-code" autocorrect="off" autocapitalize="off" spellcheck="false"
                           data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other"
                           style="-webkit-text-security: disc !important; text-security: disc !important;"
                           class="input-security-mask w-full border border-gray-300 rounded-md px-3 py-1.5 text-xs font-medium text-gray-800 focus:ring-1 focus:ring-[#0F6E56]">
                </div>
            </form>

            <div id="approval_error_msg" class="hidden text-xs text-red-600 font-medium"></div>

            <div class="flex items-center justify-end space-x-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeApprovalKepalaTokoModal()"
                        class="border border-gray-300 px-3.5 py-1.5 rounded-md text-xs font-medium text-gray-700 hover:bg-gray-50">
                    Batal
                </button>
                <button type="button" onclick="submitTutupBuku()" id="btn_confirm_tutup_buku"
                        class="bg-amber-600 hover:bg-amber-700 text-white px-4 py-1.5 rounded-md text-xs font-medium transition cursor-pointer">
                    Konfirmasi Tutup Laporan
                </button>
            </div>
        </div>
    </div>
</div>
