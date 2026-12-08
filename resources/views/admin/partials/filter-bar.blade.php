@php
    $namaBulanList = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $todayStr = now()->format('Y-m-d');
    $currentYear = (int) now()->year;
    $allowDaily = $allowDaily ?? true;
    $selectedPeriode = old('periode', $filters['periode'] ?? 'bulanan');
    if (! $allowDaily && $selectedPeriode === 'harian') {
        $selectedPeriode = 'bulanan';
    }
    $selectedAreas = old('areas', $filters['areas'] ?? (! empty($filters['area']) ? explode(',', (string) $filters['area']) : []));
    if (! is_array($selectedAreas)) {
        $selectedAreas = $selectedAreas === '' ? [] : explode(',', (string) $selectedAreas);
    }
    $selectedAreas = array_values(array_unique(array_filter(array_map(fn ($v) => strtoupper(trim((string) $v)), $selectedAreas))));
    $selectedStores = old('stores', $filters['stores'] ?? []);
    if (! is_array($selectedStores)) {
        $selectedStores = [];
    }
    $selectedStatus = old('status', $filters['status'] ?? 'all');
@endphp

<div class="rounded-xl border border-zinc-200/80 bg-white p-4 shadow-2xs dark:border-white/8 dark:bg-[#11151f]">
    @if($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-700 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-300">
            <div class="font-medium mb-1">Filter tidak valid</div>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="GET" action="{{ $action }}" id="adminFilterForm" class="space-y-4">
        @if(! empty($preserveSort))
            <input type="hidden" name="sort" value="{{ $filters['sort'] ?? 'tanggal' }}">
            <input type="hidden" name="dir" value="{{ $filters['dir'] ?? 'desc' }}">
            <input type="hidden" name="per_page" value="{{ $filters['per_page'] ?? 25 }}">
        @endif

        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-12">
            {{-- Mode Periode (Select2) --}}
            <div class="xl:col-span-2">
                <label for="filterPeriode" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    Mode periode
                </label>
                <select id="filterPeriode" name="periode" class="admin-select2-single">
                    <option value="bulanan" @selected($selectedPeriode === 'bulanan')>Bulanan</option>
                    @if($allowDaily)
                        <option value="harian" @selected($selectedPeriode === 'harian')>Tanggal tunggal</option>
                    @endif
                    <option value="rentang" @selected($selectedPeriode === 'rentang')>Rentang tanggal</option>
                </select>
            </div>

            {{-- Input Periode: Bulanan (Select2) --}}
            <div id="periodeBulananGroup" class="grid grid-cols-2 gap-2 xl:col-span-3 {{ $selectedPeriode === 'bulanan' ? '' : 'hidden' }}">
                <div>
                    <label for="filterBulan" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Bulan
                    </label>
                    <select id="filterBulan" name="bulan" class="admin-select2-single">
                        @foreach($namaBulanList as $num => $nama)
                            <option value="{{ $num }}" @selected((int) ($filters['bulan'] ?? now()->month) === $num)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filterTahun" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Tahun
                    </label>
                    <select id="filterTahun" name="tahun" class="admin-select2-single">
                        @for($y = $currentYear; $y >= 2020; $y--)
                            <option value="{{ $y }}" @selected((int) ($filters['tahun'] ?? $currentYear) === $y)>{{ $y }}</option>
                        @endfor
                    </select>
                </div>
            </div>

            @if($allowDaily)
                {{-- Input Periode: Tanggal Tunggal --}}
                <div id="periodeHarianGroup" class="xl:col-span-3 {{ $selectedPeriode === 'harian' ? '' : 'hidden' }}">
                    <label for="filterTanggal" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Tanggal laporan
                    </label>
                    <input type="date" id="filterTanggal" name="tanggal"
                           max="{{ $todayStr }}"
                           value="{{ old('tanggal', $filters['tanggal'] ?? $todayStr) }}"
                           class="h-9 w-full rounded-lg border border-zinc-300 bg-white px-2.5 text-sm font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                </div>
            @endif

            {{-- Input Periode: Rentang Tanggal --}}
            <div id="periodeRentangGroup" class="grid grid-cols-2 gap-2 xl:col-span-3 {{ $selectedPeriode === 'rentang' ? '' : 'hidden' }}">
                <div>
                    <label for="filterTanggalMulai" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Mulai
                    </label>
                    <input type="date" id="filterTanggalMulai" name="tanggal_mulai"
                           max="{{ $todayStr }}"
                           value="{{ old('tanggal_mulai', $filters['tanggal_mulai'] ?? now()->startOfMonth()->format('Y-m-d')) }}"
                           class="h-9 w-full rounded-lg border border-zinc-300 bg-white px-2 text-xs font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                </div>
                <div>
                    <label for="filterTanggalSelesai" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                        Selesai
                    </label>
                    <input type="date" id="filterTanggalSelesai" name="tanggal_selesai"
                           max="{{ $todayStr }}"
                           value="{{ old('tanggal_selesai', $filters['tanggal_selesai'] ?? $todayStr) }}"
                           class="h-9 w-full rounded-lg border border-zinc-300 bg-white px-2 text-xs font-medium text-zinc-900 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/15 dark:border-white/12 dark:bg-[#0b0e14] dark:text-zinc-100">
                </div>
            </div>

            {{-- Filter Multi-Select Area (Select2) --}}
            <div class="xl:col-span-2">
                <label for="filterArea" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    Area
                </label>
                <select id="filterArea" name="areas[]" multiple="multiple" data-placeholder="Semua area ({{ $allStores->count() }})">
                    @foreach($areas as $areaItem)
                        <option value="{{ $areaItem['kode_area'] }}" @selected(in_array(strtoupper($areaItem['kode_area']), $selectedAreas, true))>
                            {{ $areaItem['nama_area'] }} ({{ $areaItem['store_count'] }})
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Filter Multi-Select Toko (Select2) --}}
            <div class="xl:col-span-3">
                <label for="filterStores" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    Toko
                </label>
                <select id="filterStores" name="stores[]" multiple="multiple" data-placeholder="Semua toko pada area terpilih">
                    @foreach($allStores as $storeItem)
                        @if(empty($selectedAreas) || in_array(strtoupper($storeItem['kode_area']), $selectedAreas, true))
                            <option value="{{ $storeItem['kode_toko'] }}" @selected(in_array($storeItem['kode_toko'], $selectedStores, true))>
                                {{ $storeItem['kode_toko'] }} · {{ $storeItem['store_call'] }}
                            </option>
                        @endif
                    @endforeach
                </select>
            </div>

            {{-- Filter Status Buku (Select2) --}}
            <div class="xl:col-span-2">
                <label for="filterStatus" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    Status buku
                </label>
                <select id="filterStatus" name="status" class="admin-select2-single">
                    <option value="all" @selected($selectedStatus === 'all')>Semua status</option>
                    <option value="open" @selected($selectedStatus === 'open')>Belum tutup laporan</option>
                    <option value="closed" @selected($selectedStatus === 'closed')>Tutup laporan</option>
                    <option value="completed" @selected($selectedStatus === 'completed')>Laporan Selesai</option>
                </select>
            </div>
        </div>

        {{-- Baris Ringkasan & Aksi --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200/70 pt-3 dark:border-white/8">
            <div class="flex flex-wrap items-center gap-3 text-xs text-zinc-500 dark:text-zinc-400">
                <span>Periode <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $filters['periode_label'] }}</span></span>
                @if(! empty($selectedAreas))
                    <span>&middot; Area <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ count($selectedAreas) <= 3 ? implode(', ', $selectedAreas) : count($selectedAreas).' area dipilih' }}</span></span>
                @endif
                @if(! empty($filters['stores']))
                    <span>&middot; <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ count($filters['stores']) }} toko dipilih</span></span>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ $action }}"
                   class="inline-flex h-9 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-white/10 dark:bg-transparent dark:text-zinc-300 dark:hover:bg-white/5">
                    Reset
                </a>
                {{-- Dropdown Opsi Ekspor Excel (Ringkas Transaksi vs Bulanan Lengkap Full Tanggal) --}}
                <div class="relative" id="adminExportDropdownWrapper">
                    <button type="button" id="btnAdminExportMenu"
                            aria-haspopup="true" aria-expanded="false"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-800 transition-colors hover:bg-zinc-100 cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-200 dark:hover:bg-white/5">
                        <svg class="h-4 w-4 text-zinc-500 dark:text-zinc-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span>Ekspor Excel</span>
                        <svg class="h-3.5 w-3.5 text-zinc-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>

                    <div id="adminExportDropdownMenu"
                         class="absolute right-0 z-40 mt-1.5 hidden w-72 overflow-hidden rounded-xl border border-zinc-200 bg-white p-1.5 shadow-lg dark:border-white/10 dark:bg-[#151a26]">
                        <a href="{{ route('admin.export', $filters['query_params'] ?? []) }}"
                           class="block rounded-lg px-3 py-2 text-left transition-colors hover:bg-zinc-100 dark:hover:bg-white/6">
                            <div class="text-xs font-medium text-zinc-900 dark:text-zinc-100">
                                Ekspor ringkas (transaksi)
                            </div>
                            <div class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                Hanya tanggal yang memiliki laporan transaksi
                            </div>
                        </a>
                        <a href="{{ route('admin.export.bulanan', $filters['query_params'] ?? []) }}"
                           class="mt-0.5 block rounded-lg px-3 py-2 text-left transition-colors hover:bg-zinc-100 dark:hover:bg-white/6">
                            <div class="text-xs font-medium text-[#0F6E56] dark:text-emerald-400">
                                Ekspor bulanan lengkap (full tanggal)
                            </div>
                            <div class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                Semua tanggal termasuk hari kosong + saldo berjalan (1 toko = format toko)
                            </div>
                        </a>
                    </div>
                </div>
                <button type="submit"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0F6E56] px-4 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer">
                    Terapkan filter
                </button>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
    (function () {
        const allStoresCatalog = @json($allStores->values());

        function syncPeriodeInputs() {
            const mode = document.getElementById('filterPeriode')?.value || 'bulanan';
            document.getElementById('periodeBulananGroup')?.classList.toggle('hidden', mode !== 'bulanan');
            document.getElementById('periodeHarianGroup')?.classList.toggle('hidden', mode !== 'harian');
            document.getElementById('periodeRentangGroup')?.classList.toggle('hidden', mode !== 'rentang');

            const elBulan = document.getElementById('filterBulan');
            const elTahun = document.getElementById('filterTahun');
            const elTanggal = document.getElementById('filterTanggal');
            const elMulai = document.getElementById('filterTanggalMulai');
            const elSelesai = document.getElementById('filterTanggalSelesai');

            if (elBulan) elBulan.disabled = mode !== 'bulanan';
            if (elTahun) elTahun.disabled = mode !== 'bulanan';
            if (elTanggal) elTanggal.disabled = mode !== 'harian';
            if (elMulai) elMulai.disabled = mode !== 'rentang';
            if (elSelesai) elSelesai.disabled = mode !== 'rentang';
        }

        function rebuildStoreOptionsForAreas(areaCodes, preserveSelection) {
            const $stores = window.jQuery('#filterStores');
            if (!$stores.length) return;

            const currentSelected = preserveSelection ? ($stores.val() || []) : [];
            const normalizedAreas = (Array.isArray(areaCodes) ? areaCodes : (areaCodes ? [areaCodes] : []))
                .map((code) => String(code || '').trim().toUpperCase())
                .filter((code) => code !== '');
            const areaSet = new Set(normalizedAreas);

            $stores.empty();

            allStoresCatalog.forEach(function (store) {
                if (areaSet.size > 0 && !areaSet.has((store.kode_area || '').toUpperCase())) {
                    return;
                }
                const isSelected = currentSelected.includes(store.kode_toko);
                const label = `${store.kode_toko} · ${store.store_call}`;
                const option = new Option(label, store.kode_toko, isSelected, isSelected);
                $stores.append(option);
            });

            $stores.trigger('change');
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (window.jQuery && window.jQuery.fn.select2) {
                // Pastikan semua dropdown filter memakai Select2 dengan kotak pencarian aktif
                window.jQuery('#adminFilterForm .admin-select2-single').select2({
                    width: '100%',
                    minimumResultsForSearch: 0,
                    language: {
                        noResults: function () { return 'Tidak ditemukan'; }
                    }
                });

                window.jQuery('#filterArea').select2({
                    placeholder: window.jQuery('#filterArea').data('placeholder') || 'Semua area',
                    allowClear: true,
                    closeOnSelect: false,
                    width: '100%',
                    language: {
                        noResults: function () { return 'Area tidak ditemukan'; }
                    }
                });

                window.jQuery('#filterStores').select2({
                    placeholder: 'Semua toko pada area terpilih',
                    allowClear: true,
                    closeOnSelect: false,
                    width: '100%',
                    language: {
                        noResults: function () { return 'Toko tidak ditemukan'; }
                    }
                });

                window.jQuery('#filterPeriode').on('change', syncPeriodeInputs);
                window.jQuery('#filterArea').on('change', function () {
                    rebuildStoreOptionsForAreas(window.jQuery(this).val() || [], true);
                });
            }

            syncPeriodeInputs();

            // Toggle dropdown Ekspor Excel
            const exportBtn = document.getElementById('btnAdminExportMenu');
            const exportMenu = document.getElementById('adminExportDropdownMenu');
            const exportWrap = document.getElementById('adminExportDropdownWrapper');
            if (exportBtn && exportMenu && exportWrap) {
                exportBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    const isHidden = exportMenu.classList.toggle('hidden');
                    exportBtn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
                });
                document.addEventListener('click', function (e) {
                    if (!exportWrap.contains(e.target)) {
                        exportMenu.classList.add('hidden');
                        exportBtn.setAttribute('aria-expanded', 'false');
                    }
                });
            }
        });
    })();
</script>
@endpush
