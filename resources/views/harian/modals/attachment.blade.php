<!-- ================= MODAL LIHAT ATTACHMENT DENGAN ZOOM IN / ZOOM OUT ================= -->
<div id="modalAttachment" class="modal-backdrop-anim fixed inset-0 z-50 hidden bg-slate-950/70 backdrop-blur-md flex items-center justify-center p-3 sm:p-5 select-none no-print">
    <div class="modal-card-anim bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl max-w-4xl w-full max-h-[92vh] flex flex-col overflow-hidden border border-slate-200/80 dark:border-slate-800 ring-1 ring-black/5 dark:ring-white/10">
        <!-- Header Modal Attachment -->
        <div class="px-5 py-3 border-b border-gray-200 dark:border-slate-800 flex items-center justify-between bg-white dark:bg-[#0c1322]">
            <div class="flex items-center space-x-2.5">
                <div class="w-7 h-7 rounded-md bg-[#E1F5EE] text-[#0F6E56] flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                    </svg>
                </div>
                <div>
                    <h3 id="attachmentModalTitle" class="font-medium text-sm text-gray-900 leading-tight">Lampiran Pembelian</h3>
                    <p id="attachmentModalSubtitle" class="text-xs text-gray-500">Bukti struk / invoice transaksi</p>
                </div>
            </div>

            <!-- Toolbar: Zoom In, Zoom Out, Reset, Rotate, Open in new tab, Close -->
            <div class="flex items-center space-x-1.5">
                <!-- Zoom Controls Container -->
                <div id="attachmentZoomControls" class="flex items-center bg-white border border-gray-300 rounded-md p-0.5">
                    <button type="button" onclick="zoomAttachment(-0.25)"
                            class="p-1 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded transition cursor-pointer" title="Perkecil (Zoom Out)">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4" />
                        </svg>
                    </button>
                    <button type="button" onclick="resetZoomAttachment()" id="attachmentZoomPercentage"
                            class="px-2 py-0.5 text-xs font-medium text-gray-700 hover:text-gray-900 cursor-pointer" title="Reset Ukuran (100%)">
                        100%
                    </button>
                    <button type="button" onclick="zoomAttachment(0.25)"
                            class="p-1 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded transition cursor-pointer" title="Perbesar (Zoom In)">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                    </button>
                    <span class="text-gray-300 mx-0.5">|</span>
                    <button type="button" onclick="rotateAttachment(90)"
                            class="p-1 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded transition cursor-pointer" title="Putar 90° (Rotate)">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                    </button>
                    <span class="text-gray-300 mx-0.5">|</span>
                    <button type="button" onclick="resetZoomAttachment()"
                            class="px-1.5 py-0.5 text-xs text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded transition cursor-pointer" title="Reset Posisi & Zoom">
                        Reset
                    </button>
                </div>

                <!-- Buka File Asli -->
                <a id="attachmentOpenNewTab" href="#" target="_blank"
                   class="p-1.5 text-gray-500 hover:text-gray-900 rounded-md hover:bg-gray-100 transition" title="Buka Tab Baru">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                    </svg>
                </a>

                <!-- Tutup Modal -->
                <button type="button" onclick="closeAttachmentModal()"
                        class="p-1.5 text-gray-400 hover:text-gray-700 rounded-md hover:bg-gray-100 transition cursor-pointer" title="Tutup">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        <!-- Body Preview Attachment -->
        <div id="attachmentContainer" class="flex-1 overflow-hidden p-4 flex items-center justify-center bg-gray-950 min-h-[380px] max-h-[75vh] relative select-none cursor-grab active:cursor-grabbing">
            <!-- Preview Gambar dengan Zoom & Pan Transform -->
            <img id="attachmentImage" src="" alt="Pratinjau Lampiran" draggable="false"
                 class="max-w-full max-h-[70vh] object-contain rounded transition-transform duration-75 origin-center hidden select-none pointer-events-none">

            <!-- Preview Dokumen PDF -->
            <iframe id="attachmentPdf" src="" class="w-full h-[70vh] rounded-md border border-gray-700 bg-white hidden"></iframe>

            <!-- Fallback Berkas Lainnya -->
            <div id="attachmentFallback" class="text-center py-12 text-gray-300 hidden space-y-2">
                <svg class="w-10 h-10 mx-auto text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <p class="font-medium text-sm text-gray-200">Format berkas tidak dapat dipratinjau langsung.</p>
                <p class="text-xs text-gray-400">Klik tombol di bawah untuk mengunduh atau membuka berkas.</p>
                <div class="pt-2">
                    <a id="attachmentDownloadBtn" href="#" target="_blank"
                       class="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-[#0F6E56] text-white rounded-md text-xs font-medium hover:bg-[#085041] transition">
                        Buka / Unduh Berkas
                    </a>
                </div>
            </div>
        </div>

        <!-- Footer Modal: Petunjuk Navigasi & Shortcut -->
        <div class="px-4 py-2 bg-gray-100 border-t border-gray-200 flex items-center justify-between text-[11px] text-gray-500">
            <span class="flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122" />
                </svg>
                Klik &amp; geser mouse untuk menggeser gambar &middot; Scroll mouse untuk zoom &middot; Double-click untuk toggle zoom
            </span>
            <button type="button" onclick="resetZoomAttachment()" class="text-xs text-[#0F6E56] hover:underline font-medium cursor-pointer">
                Reset Tampilan
            </button>
        </div>
    </div>
</div>
