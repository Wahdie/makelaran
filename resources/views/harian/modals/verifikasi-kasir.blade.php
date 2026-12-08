<!-- ================= MODAL LANGKAH 1: VERIFIKASI KASIR ================= -->
<div id="modalVerifikasiKasir" class="modal-backdrop-anim fixed inset-0 z-50 hidden bg-zinc-950/55 flex items-center justify-center p-4 no-print">
    <div class="modal-card-anim bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-200/80 dark:border-slate-800 ring-1 ring-black/5 dark:ring-white/10">
        <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-[#0c1322]">
            <div class="flex items-center space-x-2">
                <div class="w-7 h-7 rounded-lg bg-[#E1F5EE] text-[#0F6E56] flex items-center justify-center font-bold text-xs">
                    1
                </div>
                <div>
                    <h3 class="font-bold text-sm text-gray-900 dark:text-white">Verifikasi Kasir - Tutup Laporan</h3>
                    <p class="text-[11px] text-gray-500">Langkah 1 dari 2: Otentikasi Kasir yang Bertugas</p>
                </div>
            </div>
            <button type="button" onclick="closeVerifikasiKasirModal()" class="w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-700 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-slate-800 transition cursor-pointer text-sm font-bold">✕</button>
        </div>

        <div class="p-5 space-y-4">
            <p class="text-xs text-gray-600 dark:text-zinc-300">
                Sebelum persetujuan Kepala Toko / Deputy, kasir yang bertugas (dari toko ini maupun kasir dalam area yang sama) harus memasukkan NIP dan password untuk membuka daftar periksa (checklist) transaksi.
            </p>

            <form autocomplete="off" onsubmit="submitVerifikasiKasir(); return false;" class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 uppercase tracking-wider mb-1">
                        NIP Kasir <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="kasir_nip" name="kasir_officer_nip" placeholder="Masukkan NIP Kasir"
                           autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                           data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other"
                           class="w-full border border-gray-300 rounded-md px-3 py-1.5 text-xs font-medium text-gray-800 focus:ring-1 focus:ring-[#0F6E56]">
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 uppercase tracking-wider mb-1">
                        Password Kasir <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="kasir_password" name="kasir_auth_key" placeholder="••••••••"
                           autocomplete="one-time-code" autocorrect="off" autocapitalize="off" spellcheck="false"
                           data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other"
                           style="-webkit-text-security: disc !important; text-security: disc !important;"
                           class="input-security-mask w-full border border-gray-300 rounded-md px-3 py-1.5 text-xs font-medium text-gray-800 focus:ring-1 focus:ring-[#0F6E56]">
                </div>
            </form>

            <div id="kasir_verify_error" class="hidden text-xs text-red-600 font-medium"></div>

            <div class="flex items-center justify-end space-x-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeVerifikasiKasirModal()"
                        class="border border-gray-300 px-3.5 py-1.5 rounded-md text-xs font-medium text-gray-700 hover:bg-gray-50">
                    Batal
                </button>
                <button type="button" onclick="submitVerifikasiKasir()" id="btnSubmitVerifikasiKasir"
                        class="bg-[#0F6E56] hover:bg-[#085041] text-white px-4 py-1.5 rounded-md text-xs font-medium transition cursor-pointer">
                    Verifikasi Kasir &amp; Lanjutkan &rarr;
                </button>
            </div>
        </div>
    </div>
</div>
