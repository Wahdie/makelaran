<!-- ================= MODAL TAMBAH PEMBELIAN ================= -->
<div id="modalPembelian" class="modal-backdrop-anim fixed inset-0 z-50 hidden bg-zinc-950/55 flex items-center justify-center p-4 no-print">
    <div class="modal-card-anim bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl max-w-lg w-full overflow-hidden border border-slate-200/80 dark:border-slate-800 ring-1 ring-black/5 dark:ring-white/10">
        <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-[#0c1322]">
            <h3 class="font-bold text-sm text-gray-900 dark:text-white">Tambah Entri Pembelian</h3>
            <button type="button" onclick="closeModalPembelian()" class="w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-700 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-slate-800 transition cursor-pointer text-sm font-bold">✕</button>
        </div>

        <form id="formPembelian" action="{{ route('pembelian.store') }}" method="POST" enctype="multipart/form-data" class="p-5 space-y-4">
            @csrf
            <input type="hidden" name="laporan_harian_id" value="{{ $laporan->id ?? '' }}">

            <div>
                <label for="nama_supplier" class="block text-xs font-medium text-gray-700 uppercase tracking-wider mb-1">
                    Nama Supplier <span class="text-red-500">*</span>
                </label>
                <input type="text" name="nama_supplier" id="nama_supplier" required
                       placeholder="Masukkan Nama Supplier"
                       class="w-full border border-gray-300 rounded-md px-3 py-1.5 text-sm focus:ring-1 focus:ring-[#0F6E56] focus:border-[#0F6E56]">
            </div>

            <div>
                <label for="harga_total" class="block text-xs font-medium text-gray-700 uppercase tracking-wider mb-1">
                    Harga Total (Rp) <span class="text-red-500">*</span>
                </label>
                <input type="text" inputmode="numeric" autocomplete="off" name="harga_total" id="harga_total" required
                       placeholder="0"
                       onfocus="this.select()"
                       oninput="formatCurrencyInput(this, false)"
                       class="w-full border border-gray-300 rounded-md px-3 py-1.5 text-sm font-semibold text-gray-900 focus:ring-1 focus:ring-[#0F6E56] focus:border-[#0F6E56] tabular-nums">
            </div>

            <div>
                <label for="keterangan" class="block text-xs font-medium text-gray-700 uppercase tracking-wider mb-1">
                    Keterangan (Opsional)
                </label>
                <input type="text" name="keterangan" id="keterangan"
                       placeholder="Keterangan transaksi..."
                       class="w-full border border-gray-300 rounded-md px-3 py-1.5 text-sm focus:ring-1 focus:ring-[#0F6E56] focus:border-[#0F6E56]">
            </div>

            <div>
                <label for="attachment" class="block text-xs font-medium text-gray-700 uppercase tracking-wider mb-1">
                    Lampiran Bukti (Foto / PDF - Max 5MB) <span class="text-red-500">*</span>
                </label>
                <input type="file" name="attachment" id="attachment" accept="image/*,application/pdf" required
                       class="w-full text-xs text-gray-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-medium file:bg-[#E1F5EE] file:text-[#0F6E56] hover:file:bg-emerald-100">
                <div id="attachmentCompressInfo" class="hidden mt-1.5 p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span id="attachmentCompressText"></span>
                </div>
            </div>

            <div class="flex items-center justify-end space-x-2 pt-3 border-t border-gray-100">
                <button type="button" id="btnBatalPembelian" onclick="closeModalPembelian()"
                        class="border border-gray-300 px-3.5 py-1.5 rounded-md text-xs font-medium hover:bg-gray-50 text-gray-700">
                    Batal
                </button>
                <button type="submit" id="btnSimpanPembelian"
                        class="bg-[#0F6E56] hover:bg-[#085041] text-white px-4 py-1.5 rounded-md text-xs font-medium transition cursor-pointer">
                    Simpan Entri
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const attachInput = document.getElementById('attachment');
    const infoBox = document.getElementById('attachmentCompressInfo');
    const infoText = document.getElementById('attachmentCompressText');

    // Ketentuan A4:
    // - Sisi terpanjang maks 2560 px, kualitas awal 0.92
    // - Gambar <= 1,5 MB dikirim apa adanya tanpa kompresi ulang
    // - Jika hasil kompresi > 4,5 MB, turunkan kualitas bertahap (minimal 0.75)
    // - PDF / non-gambar tidak diproses
    const PASS_THROUGH_LIMIT_BYTES = 1.5 * 1024 * 1024;
    const TARGET_MAX_BYTES = 4.5 * 1024 * 1024;
    const MAX_DIMENSION = 2560;
    const INITIAL_QUALITY = 0.92;
    const MIN_QUALITY = 0.75;
    const QUALITY_STEP = 0.05;

    if (attachInput) {
        attachInput.addEventListener('change', async function(e) {
            const file = e.target.files[0];
            if (!file) {
                if (infoBox) infoBox.classList.add('hidden');
                return;
            }

            // Jika file PDF atau non-gambar, jangan diproses (kirim apa adanya)
            if (!file.type.startsWith('image/')) {
                if (infoBox && infoText) {
                    infoBox.className = 'mt-1.5 p-2 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700 flex items-center gap-1.5';
                    infoText.textContent = `Dokumen: ${file.name} (${(file.size / 1024).toFixed(0)} KB)`;
                }
                return;
            }

            // Gambar <= 1,5 MB dikirim apa adanya tanpa re-encode
            if (file.size <= PASS_THROUGH_LIMIT_BYTES) {
                if (infoBox && infoText) {
                    infoBox.className = 'mt-1.5 p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 flex items-center gap-1.5';
                    infoText.textContent = `Foto dikirim apa adanya (${(file.size / 1024).toFixed(0)} KB · kualitas asli terjaga)`;
                }
                return;
            }

            // Tampilkan status sedang kompresi
            if (infoBox && infoText) {
                infoBox.className = 'mt-1.5 p-2 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-800 flex items-center gap-1.5';
                infoText.textContent = 'Mengoptimasi ukuran foto agar tetap tajam terbaca...';
            }

            try {
                const compressedFile = await compressImageFile(file);
                const dataTransfer = new DataTransfer();
                dataTransfer.items.add(compressedFile);
                attachInput.files = dataTransfer.files;

                if (infoBox && infoText) {
                    infoBox.className = 'mt-1.5 p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 flex items-center gap-1.5';
                    const origMb = (file.size / (1024 * 1024)).toFixed(2);
                    const newMb = (compressedFile.size / (1024 * 1024)).toFixed(2);
                    infoText.textContent = `Foto dioptimasi: ${origMb} MB → ${newMb} MB (resolusi tajam maks 2560 px)`;
                }
            } catch (err) {
                console.warn('Gagal kompres gambar di browser, menggunakan file asli:', err);
                if (infoBox && infoText) {
                    infoBox.className = 'mt-1.5 p-2 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700 flex items-center gap-1.5';
                    infoText.textContent = `File siap diupload (${(file.size / 1024).toFixed(0)} KB)`;
                }
            }
        });
    }

    function canvasToJpegBlob(canvas, quality) {
        return new Promise((resolve) => {
            canvas.toBlob((blob) => resolve(blob), 'image/jpeg', quality);
        });
    }

    function compressImageFile(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = new Image();
                img.onload = async function() {
                    let width = img.width;
                    let height = img.height;

                    if (width > MAX_DIMENSION || height > MAX_DIMENSION) {
                        if (width > height) {
                            height = Math.round((height * MAX_DIMENSION) / width);
                            width = MAX_DIMENSION;
                        } else {
                            width = Math.round((width * MAX_DIMENSION) / height);
                            height = MAX_DIMENSION;
                        }
                    }

                    const canvas = document.createElement('canvas');
                    canvas.width = width;
                    canvas.height = height;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, width, height);

                    let quality = INITIAL_QUALITY;
                    let blob = await canvasToJpegBlob(canvas, quality);

                    // Jika hasil > 4,5 MB, turunkan kualitas bertahap sampai minimal 0.75
                    while (blob && blob.size > TARGET_MAX_BYTES && quality > MIN_QUALITY) {
                        quality = Math.max(MIN_QUALITY, +(quality - QUALITY_STEP).toFixed(2));
                        blob = await canvasToJpegBlob(canvas, quality);
                    }

                    if (!blob) {
                        resolve(file);
                        return;
                    }

                    const baseName = file.name.substring(0, file.name.lastIndexOf('.')) || file.name;
                    const newFileName = `${baseName}_compressed.jpg`;
                    const newFile = new File([blob], newFileName, { type: 'image/jpeg' });
                    resolve(newFile);
                };
                img.onerror = () => reject(new Error('Gagal memuat image'));
                img.src = e.target.result;
            };
            reader.onerror = () => reject(new Error('Gagal membaca file'));
            reader.readAsDataURL(file);
        });
    }
});
</script>
