<!-- ================= MODAL NOTA PENJUALAN BARU ================= -->
<div id="modalNotaBaru" class="modal-backdrop-anim fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-md flex items-center justify-center p-3 no-print">
    <div class="modal-card-anim bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl max-w-5xl w-full max-h-[94vh] flex flex-col overflow-hidden border border-slate-200/80 dark:border-slate-800 ring-1 ring-black/5 dark:ring-white/10">
        <!-- Header Modal Nota -->
        <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-[#0c1322] border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <div class="flex items-center space-x-3">
                <h3 class="font-bold text-base text-gray-900 dark:text-white">Buat Nota Penjualan</h3>
                <span class="text-xs font-medium text-gray-500 border-l border-gray-200 dark:border-slate-700 pl-3">
                    {{ $laporan->kode_toko ?? session('kode_toko') }} {{ session('store_call') }} || {{ \Carbon\Carbon::parse($tanggal)->format('d M Y') }}
                </span>
            </div>
            <button type="button" onclick="closeModalNotaBaru()" class="w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-700 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-slate-800 transition cursor-pointer text-sm font-bold">✕</button>
        </div>

        <!-- Body: Form Input Nota & Barang -->
        <div class="p-4 overflow-y-auto flex-1 space-y-4 bg-gray-50/50">

            <!-- Card 1: Input Petugas Transaksi (Kasir & User Sales) -->
            <div class="bg-white border border-gray-200 rounded-md p-4 space-y-3">
                <h4 class="text-xs font-medium uppercase tracking-wide text-gray-600 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-[#0F6E56]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                    Petugas Transaksi
                </h4>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <!-- Kasir -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Kasir <span class="text-red-500">*</span>
                        </label>
                        <select id="nota_kasir" class="select2-petugas w-full" data-placeholder="-- Pilih Kasir --">
                            <option value="">-- Pilih Kasir --</option>
                            @if(isset($kasirUsers) && count($kasirUsers) > 0)
                                @foreach($kasirUsers as $userKasir)
                                    <option value="{{ $userKasir->nama }}" {{ (isset($defaultKasir) && $defaultKasir == $userKasir->nama) ? 'selected' : '' }}>
                                        {{ $userKasir->nip }} - {{ $userKasir->nama }} {{ $userKasir->panggilan ? '('.$userKasir->panggilan.')' : '' }} ({{ $userKasir->nama_jabatan ?? 'Kasir' }})
                                    </option>
                                @endforeach
                            @elseif(isset($staffUsers))
                                @foreach($staffUsers as $staff)
                                    <option value="{{ $staff->nama }}" {{ (isset($defaultKasir) && $defaultKasir == $staff->nama) ? 'selected' : '' }}>
                                        {{ $staff->nip }} - {{ $staff->nama }} {{ $staff->panggilan ? '('.$staff->panggilan.')' : '' }}
                                    </option>
                                @endforeach
                            @endif
                        </select>
                    </div>

                    <!-- User Sales -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            User Sales <span class="text-red-500">*</span>
                        </label>
                        <select id="nota_sales" class="select2-petugas w-full" data-placeholder="-- Pilih User Sales --">
                            <option value="">-- Pilih User Sales --</option>
                            @if(isset($salesUsers) && count($salesUsers) > 0)
                                @foreach($salesUsers as $userSales)
                                    <option value="{{ $userSales->nama }}">
                                        {{ $userSales->nip }} - {{ $userSales->nama }} {{ $userSales->panggilan ? '('.$userSales->panggilan.')' : '' }} ({{ $userSales->nama_jabatan ?? 'Sales' }})
                                    </option>
                                @endforeach
                            @elseif(isset($staffUsers))
                                @foreach($staffUsers as $staff)
                                    <option value="{{ $staff->nama }}">
                                        {{ $staff->nip }} - {{ $staff->nama }} {{ $staff->panggilan ? '('.$staff->panggilan.')' : '' }}
                                    </option>
                                @endforeach
                            @endif
                        </select>
                    </div>
                </div>
            </div>

            <!-- Card 2: Form Input Item Barang -->
            <div class="bg-white border border-gray-200 rounded-md p-4 space-y-3">
                <h4 class="text-xs font-medium uppercase tracking-wide text-gray-600 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-[#0F6E56]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>
                    Input Item Barang
                </h4>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5">
                    <!-- Barang Select2 Search & Autocomplete -->
                    <div class="md:col-span-5">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Barang (Max: 50 Karakter) <span class="text-red-500">*</span>
                        </label>
                        <select id="select_nama_barang" class="w-full" data-placeholder="Cari atau ketik nama barang..."></select>
                    </div>

                    <!-- Satuan -->
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Satuan
                        </label>
                        <input type="text" id="input_satuan" value="Unit"
                               class="w-full bg-white border border-gray-300 rounded-md px-3 py-1.5 text-xs text-gray-800 font-medium focus:ring-1 focus:ring-[#0F6E56]">
                    </div>

                    <!-- QTY -->
                    <div class="md:col-span-1">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            QTY
                        </label>
                        <input type="text" inputmode="decimal" autocomplete="off" id="input_qty" value="1" placeholder="1"
                               class="w-full bg-white border border-gray-300 rounded-md px-2.5 py-1.5 text-xs font-semibold text-gray-800 focus:ring-1 focus:ring-[#0F6E56]"
                               onfocus="this.select()"
                               oninput="sanitizeNumericInput(this, true, false); calculateItemTotal()">
                    </div>

                    <!-- Harga -->
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Harga (Rp)
                        </label>
                        <input type="text" inputmode="numeric" autocomplete="off" id="input_harga_satuan" value="" placeholder="0"
                               class="w-full bg-white border border-gray-300 rounded-md px-3 py-1.5 text-xs font-semibold text-gray-800 focus:ring-1 focus:ring-[#0F6E56] tabular-nums"
                               onfocus="this.select()"
                               oninput="formatCurrencyInput(this, false); calculateItemTotal()">
                    </div>

                    <!-- Diskon -->
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Diskon (Rp)
                        </label>
                        <input type="text" inputmode="numeric" autocomplete="off" id="input_diskon" value="" placeholder="0"
                               class="w-full bg-white border border-gray-300 rounded-md px-3 py-1.5 text-xs font-semibold text-gray-800 focus:ring-1 focus:ring-[#0F6E56] tabular-nums"
                               onfocus="this.select()"
                               oninput="formatCurrencyInput(this, false); calculateItemTotal()">
                    </div>
                </div>

                <!-- Row Total & Tambah Button -->
                <div class="flex items-center justify-between pt-2 border-t border-gray-100">
                    <div class="flex items-center space-x-2 text-xs">
                        <span class="text-gray-500 font-medium">Subtotal Item:</span>
                        <span class="text-gray-900 font-semibold text-sm">Rp <span id="input_total_display">0</span></span>
                    </div>
                    <button type="button" onclick="addItemToNota()" id="btnTambahItemNota"
                            class="bg-[#0F6E56] hover:bg-[#085041] text-white px-4 py-1.5 rounded-md text-xs font-medium transition inline-flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Tambah Item
                    </button>
                </div>
            </div>

            <!-- Card 3: Daftar Barang (Tunggal & Konsisten) -->
            <div class="bg-white border border-gray-200 rounded-md p-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h4 class="font-medium text-sm text-gray-900">Daftar Barang</h4>
                        <div class="text-xs text-gray-500 font-medium mt-0.5">
                            Total Semua: <span class="font-semibold text-[#0F6E56] text-sm">Rp <span id="display_grand_total_nota">0</span></span>
                        </div>
                    </div>

                    <!-- Tombol Action: Bayar -->
                    <div class="flex items-center space-x-2">
                        <!-- Bayar: Membuka modal pembayaran kasir -->
                        <button type="button" onclick="openPaymentModal()" id="btnBukaModalBayar"
                                class="bg-[#0F6E56] hover:bg-[#085041] text-white px-4 py-1.5 rounded-md text-xs font-medium transition inline-flex items-center gap-1.5 cursor-pointer"
                                title="Buka modal pembayaran kasir">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            Bayar
                        </button>
                    </div>
                </div>

                <!-- Tabel Tunggal Konsisten (Scrollable max-h-[220px]) -->
                <div class="border border-gray-200 rounded-md overflow-hidden max-h-[220px] overflow-y-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="bg-[#0F6E56] text-white font-medium uppercase tracking-wider sticky top-0 z-10">
                            <tr>
                                <th class="py-2.5 px-3 w-10 text-center">NO</th>
                                <th class="py-2.5 px-3">BARANG</th>
                                <th class="py-2.5 px-3 text-center w-20">JUMLAH</th>
                                <th class="py-2.5 px-3 text-right w-24">HARGA</th>
                                <th class="py-2.5 px-3 text-right w-24">DISKON</th>
                                <th class="py-2.5 px-3 text-right w-28">TOTAL</th>
                                <th class="py-2.5 px-3 w-40">MIXING</th>
                                <th class="py-2.5 px-3 text-center w-12">#</th>
                            </tr>
                        </thead>
                        <tbody id="nota_items_table_body" class="divide-y divide-gray-100 bg-white">
                            <tr id="empty_nota_row">
                                <td colspan="8" class="py-8 text-center text-gray-400 italic">
                                    No data available in table
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>
