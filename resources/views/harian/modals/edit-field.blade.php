<!-- ================= MODAL EDIT FIELD FINANSIAL ================= -->
<div id="modalEditField" class="modal-backdrop-anim fixed inset-0 z-50 hidden bg-zinc-950/55 flex items-center justify-center p-4 no-print">
    <div class="modal-card-anim bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl max-w-sm w-full overflow-hidden border border-slate-200/80 dark:border-slate-800 ring-1 ring-black/5 dark:ring-white/10">
        <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-[#0c1322]">
            <h3 id="edit_field_title" class="font-bold text-sm text-gray-900 dark:text-white">Ubah Nilai</h3>
            <button type="button" onclick="closeEditModal()" class="w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-700 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-slate-800 transition cursor-pointer text-sm font-bold">✕</button>
        </div>

        <form id="formEditField" action="{{ route('harian.field') }}" method="POST" class="p-5 space-y-4">
            @csrf
            <input type="hidden" name="laporan_harian_id" value="{{ $laporan->id ?? '' }}">
            <input type="hidden" name="field_name" id="edit_field_name">

            <div>
                <label id="edit_field_label" class="block text-xs font-medium text-gray-700 uppercase tracking-wider mb-1">
                    Nilai Baru (Rp)
                </label>
                <input type="text" inputmode="numeric" autocomplete="off" id="edit_field_value" placeholder="0"
                       onfocus="this.select()"
                       oninput="handleEditFieldInput(this)"
                       class="w-full border border-gray-300 rounded-md px-3 py-1.5 text-base font-semibold text-gray-900 focus:ring-1 focus:ring-[#0F6E56] tabular-nums">
                <p id="edit_field_hint" class="hidden mt-1.5 text-[11px] text-zinc-500 dark:text-zinc-400"></p>
            </div>

            <div class="flex items-center justify-end space-x-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeEditModal()"
                        class="border border-gray-300 px-3 py-1.5 rounded-md text-xs font-medium text-gray-700 hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit" id="btnSimpanEditField"
                        class="bg-[#0F6E56] hover:bg-[#085041] text-white px-3.5 py-1.5 rounded-md text-xs font-medium transition cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
