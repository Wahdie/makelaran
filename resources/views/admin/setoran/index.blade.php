@extends('layouts.admin')

@section('page_title', 'Setoran Laba — Admin Area')
@section('page_subtitle', 'Cakupan: ' . implode(', ', $scope['area_labels']) . ' (' . count($scope['stores']) . ' toko aktif) · ' . $month['label'])

@section('content')
<div class="space-y-5">
    @if($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300">
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Ringkasan 4 Kartu Status --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total pengajuan</div>
            <div class="mt-1.5 text-2xl font-semibold text-zinc-900 tabular-nums dark:text-zinc-100">{{ $counts['total'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-amber-700 dark:text-amber-400">Menunggu keputusan</div>
            <div class="mt-1.5 text-2xl font-semibold text-amber-600 tabular-nums dark:text-amber-400">{{ $counts['pending'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-emerald-700 dark:text-emerald-400">Disetujui</div>
            <div class="mt-1.5 text-2xl font-semibold text-[#0F6E56] tabular-nums dark:text-emerald-400">{{ $counts['approved'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200/80 bg-white p-4 dark:border-white/8 dark:bg-[#11151f]">
            <div class="text-xs font-medium text-rose-700 dark:text-rose-400">Ditolak</div>
            <div class="mt-1.5 text-2xl font-semibold text-rose-600 tabular-nums dark:text-rose-400">{{ $counts['rejected'] }}</div>
        </div>
    </div>

    {{-- Kartu Utama Daftar Setoran Laba --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-white/8 dark:bg-[#11151f]">
        <div class="flex flex-col justify-between gap-2 bg-[#0F6E56] px-5 py-3.5 text-white sm:flex-row sm:items-center">
            <div class="flex items-center gap-2.5">
                <svg class="h-4 w-4 text-emerald-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                <h2 class="text-sm font-semibold tracking-tight">Persetujuan Setoran Laba — {{ $month['label'] }}</h2>
            </div>
            <div class="text-xs text-emerald-100">
                Keputusan Disetujui bersifat final &amp; wajib lampirkan bukti
            </div>
        </div>

        {{-- Filter Bar: Bulan, Area (Multi-Select Select2), Toko (Multi-Select Select2), Status --}}
        <form id="setoranKaFilterForm" method="GET" action="{{ route('admin.setoran.index') }}"
              class="grid grid-cols-1 items-end gap-3 border-b border-zinc-200/80 bg-zinc-50/70 px-5 py-3.5 md:grid-cols-2 xl:grid-cols-12 dark:border-white/8 dark:bg-white/[0.02]">
            <input type="hidden" name="bulan" id="kaBulanHidden" value="{{ $month['bulan_param'] }}">

            <div class="xl:col-span-3">
                <label class="mb-1 block text-[11px] font-medium text-zinc-600 dark:text-zinc-400">Bulan</label>
                <div class="grid grid-cols-2 gap-1.5">
                    <select id="kaMonthSelect"
                            class="h-9 w-full rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 focus:border-[#0F6E56] focus:outline-none dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                        @foreach($month['nama_bulan_list'] as $mNum => $mName)
                            <option value="{{ str_pad((string) $mNum, 2, '0', STR_PAD_LEFT) }}" @selected((int) $month['bulan'] === (int) $mNum)>
                                {{ $mName }}
                            </option>
                        @endforeach
                    </select>
                    <select id="kaYearSelect"
                            class="h-9 w-full rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 tabular-nums focus:border-[#0F6E56] focus:outline-none dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                        @foreach($month['available_years'] as $yr)
                            <option value="{{ $yr }}" @selected((int) $month['tahun'] === (int) $yr)>{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="xl:col-span-3">
                <label for="kaAreaFilter" class="mb-1 block text-[11px] font-medium text-zinc-600 dark:text-zinc-400">Area</label>
                <select id="kaAreaFilter" name="areas[]" multiple="multiple"
                        data-placeholder="Semua area saya ({{ $areas->count() }})"
                        class="select2-multi w-full">
                    @foreach($areas as $ar)
                        <option value="{{ $ar['kode_area'] }}" @selected(in_array(strtoupper((string) $ar['kode_area']), $selectedAreas, true))>
                            {{ $ar['nama_area'] }} ({{ $ar['store_count'] }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="xl:col-span-3">
                <label for="kaStoreFilter" class="mb-1 block text-[11px] font-medium text-zinc-600 dark:text-zinc-400">Toko</label>
                <select id="kaStoreFilter" name="stores[]" multiple="multiple"
                        data-placeholder="Semua toko area saya ({{ count($scope['stores']) }})"
                        class="select2-multi w-full">
                    @foreach($stores as $st)
                        <option value="{{ $st['kode_toko'] }}" @selected(in_array($st['kode_toko'], $selectedStores, true))>
                            {{ $st['kode_toko'] }} · {{ $st['store_call'] }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="xl:col-span-2">
                <label for="kaStatusFilter" class="mb-1 block text-[11px] font-medium text-zinc-600 dark:text-zinc-400">Status</label>
                <select id="kaStatusFilter" name="status"
                        class="h-9 w-full rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800 focus:border-[#0F6E56] focus:outline-none dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
                    <option value="">Semua status</option>
                    <option value="pending" @selected($selectedStatus === 'pending')>Menunggu</option>
                    <option value="approved" @selected($selectedStatus === 'approved')>Disetujui</option>
                    <option value="rejected" @selected($selectedStatus === 'rejected')>Ditolak</option>
                </select>
            </div>

            <div class="flex items-center gap-2 xl:col-span-1 xl:justify-end">
                <button type="submit"
                        class="inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-[#0F6E56] px-3.5 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer">
                    Terapkan
                </button>
            </div>
        </form>

        {{-- Tabel Setoran Laba --}}
        <div class="sticky-table-wrap">
            <table class="w-full border-collapse text-left text-xs">
                <thead class="border-b border-zinc-200/80 bg-zinc-50 text-zinc-600 dark:border-white/8 dark:bg-[#151a26] dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Tanggal</th>
                        <th class="px-4 py-3 font-semibold">Toko</th>
                        <th class="px-4 py-3 text-right font-semibold">Nominal</th>
                        <th class="px-4 py-3 text-center font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold">Bukti / Alasan</th>
                        <th class="w-44 px-4 py-3 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200/70 tabular-nums dark:divide-white/8">
                    @forelse($rows as $row)
                        <tr class="transition-colors hover:bg-zinc-50/90 dark:hover:bg-white/[0.03]">
                            <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-zinc-900 dark:text-zinc-100">
                                <div>{{ $row['tanggal_formatted'] }}</div>
                                @if($row['is_past_month'])
                                    <span class="mt-0.5 inline-block rounded bg-zinc-100 px-1.5 py-0.5 font-sans text-[10px] font-medium text-zinc-500 dark:bg-white/10 dark:text-zinc-400">
                                        Bulan lewat
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $row['store_call'] }}</div>
                                <div class="font-mono text-[11px] text-zinc-500 dark:text-zinc-400">{{ $row['kode_toko'] }} · {{ $row['nama_area'] }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold {{ $row['nominal'] < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-zinc-900 dark:text-zinc-100' }}">
                                Rp {{ number_format($row['nominal'], 0, ',', '.') }}
                                @if($row['nominal'] < 0)
                                    <div class="text-[10px] font-normal text-rose-500">Koreksi negatif</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-center">
                                @if($row['status'] === 'approved')
                                    <span class="inline-flex items-center rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        Disetujui
                                    </span>
                                @elseif($row['status'] === 'rejected')
                                    <span class="inline-flex items-center rounded-md bg-rose-600 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        Ditolak
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-md bg-amber-500 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        Menunggu
                                    </span>
                                @endif
                            </td>
                            <td class="max-w-xs px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                @if($row['status'] === 'approved')
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if($row['bukti_url'])
                                            <button type="button"
                                                    onclick="openBuktiModal('{{ $row['bukti_url'] }}', '{{ $row['bukti_ext'] }}', '{{ addslashes($row['store_call'] . ' - ' . $row['tanggal_formatted']) }}')"
                                                    class="inline-flex h-7 items-center gap-1 rounded-md border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-700 hover:border-[#0F6E56] hover:text-[#0F6E56] cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-200">
                                                Lihat Bukti
                                            </button>
                                        @endif
                                        @if($row['catatan'])
                                            <span class="text-[11px] text-zinc-500 dark:text-zinc-400">Catatan: {{ $row['catatan'] }}</span>
                                        @endif
                                    </div>
                                    <div class="mt-1 text-[11px] text-zinc-400">
                                        {{ $row['decided_name'] }} · {{ $row['decided_at_formatted'] }}
                                    </div>
                                @elseif($row['status'] === 'rejected')
                                    <div class="text-rose-700 dark:text-rose-300">{{ $row['alasan_tolak'] }}</div>
                                    <div class="mt-1 text-[11px] text-zinc-400">
                                        {{ $row['decided_name'] }} · {{ $row['decided_at_formatted'] }}
                                    </div>
                                @else
                                    <span class="text-zinc-400 dark:text-zinc-500">Menunggu verifikasi bukti &amp; keputusan</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-center">
                                @if($row['can_approve'])
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                                onclick="openApproveModal({{ $row['laporan_id'] }}, '{{ addslashes($row['store_call']) }}', '{{ $row['tanggal_formatted'] }}', {{ json_encode($row['nominal_current']) }}, {{ $row['is_past_month'] ? 'true' : 'false' }})"
                                                class="inline-flex h-8 items-center gap-1 rounded-lg bg-[#0F6E56] px-3 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer">
                                            Setujui
                                        </button>

                                        @if($row['can_reject'])
                                            <button type="button"
                                                    onclick="openRejectModal({{ $row['laporan_id'] }}, '{{ addslashes($row['store_call']) }}', '{{ $row['tanggal_formatted'] }}', {{ json_encode($row['nominal_current']) }})"
                                                    class="inline-flex h-8 items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-3 text-xs font-medium text-rose-700 transition-colors hover:bg-rose-100 cursor-pointer dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-300">
                                                Tolak
                                            </button>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-xs text-zinc-400 dark:text-zinc-500">
                                        {{ $row['status'] === 'approved' ? 'Final' : 'Menunggu koreksi toko' }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-zinc-500 dark:text-zinc-400">
                                Tidak ada data setoran laba untuk filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- MODAL APPROVE SETORAN LABA (TIDAK bisa ditutup lewat klik backdrop / tombol Esc) --}}
<div id="modalApproveSetoran" class="fixed inset-0 z-50 hidden items-center justify-center bg-zinc-950/60 p-4" role="dialog" aria-modal="true">
    <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-2xl dark:border-white/10 dark:bg-[#11151f]">
        <div class="flex items-center justify-between border-b border-zinc-200/80 bg-[#0F6E56] px-5 py-3.5 text-white dark:border-white/10">
            <div>
                <h3 class="text-sm font-semibold">Setujui Setoran Laba</h3>
                <p id="approveModalSubtitle" class="text-xs text-emerald-100">-</p>
            </div>
            <button type="button" onclick="closeApproveModal()"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md text-emerald-100 hover:bg-white/10 hover:text-white cursor-pointer"
                    aria-label="Tutup">✕</button>
        </div>

        <form id="formApproveSetoran" method="POST" action="" enctype="multipart/form-data" class="space-y-4 p-5">
            @csrf
            <input type="hidden" name="confirmed_nominal" id="approveConfirmedNominal" value="0">

            <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 dark:border-emerald-800/50 dark:bg-emerald-950/30">
                <div class="text-[11px] font-medium text-emerald-700 dark:text-emerald-300">Konfirmasi Nominal Setor Laba</div>
                <div id="approveNominalDisplay" class="mt-0.5 text-xl font-bold text-[#0F6E56] tabular-nums dark:text-emerald-400">Rp 0</div>
                <div class="mt-1 text-[11px] text-emerald-700/80 dark:text-emerald-300/80">
                    Keputusan persetujuan bersifat final dan tidak dapat dibatalkan.
                </div>
            </div>

            <div>
                <label for="approveBuktiInput" class="mb-1 block text-xs font-semibold text-zinc-800 dark:text-zinc-200">
                    Upload Bukti Setoran <span class="text-rose-600">*</span>
                </label>
                <input type="file"
                       id="approveBuktiInput"
                       name="bukti"
                       required
                       accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                       class="block w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-700 file:mr-3 file:rounded-md file:border-0 file:bg-[#0F6E56] file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white hover:file:bg-[#085041] dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-200">
                <p class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                    Format JPG, JPEG, PNG, atau PDF · Maksimal 5 MB (divalidasi server).
                </p>
            </div>

            <div id="pastMonthSelisihWrap" class="hidden rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-300">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="ada_selisih" id="approveAdaSelisih" value="1"
                           class="mt-0.5 h-4 w-4 rounded border-amber-400 text-[#0F6E56] focus:ring-[#0F6E56]">
                    <span>
                        <strong class="font-semibold">Ada selisih nominal pada laporan bulan lewat</strong>
                        <span class="block text-[11px] opacity-85">Jika dicentang, catatan di bawah WAJIB diisi. Koreksi nominal dilakukan toko melalui Setor Laba di hari ini.</span>
                    </span>
                </label>
            </div>

            <div>
                <label for="approveCatatanInput" class="mb-1 block text-xs font-semibold text-zinc-800 dark:text-zinc-200">
                    Catatan <span id="approveCatatanRequiredMark" class="hidden text-rose-600">*</span>
                    <span id="approveCatatanOptionalMark" class="font-normal text-zinc-400">(opsional)</span>
                </label>
                <textarea id="approveCatatanInput"
                          name="catatan"
                          rows="3"
                          maxlength="1000"
                          placeholder="Catatan tambahan atau keterangan selisih..."
                          class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-800 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-zinc-200/80 pt-3 dark:border-white/8">
                <button type="button" onclick="closeApproveModal()"
                        class="h-9 rounded-lg border border-zinc-200 bg-white px-4 text-xs font-medium text-zinc-700 hover:bg-zinc-50 cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300">
                    Batal
                </button>
                <button type="submit" id="btnSubmitApprove"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0F6E56] px-4 text-xs font-semibold text-white hover:bg-[#085041] disabled:opacity-60 cursor-pointer">
                    Konfirmasi &amp; Setujui
                </button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL TOLAK SETORAN LABA (TIDAK bisa ditutup lewat klik backdrop / tombol Esc) --}}
<div id="modalRejectSetoran" class="fixed inset-0 z-50 hidden items-center justify-center bg-zinc-950/60 p-4" role="dialog" aria-modal="true">
    <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-2xl dark:border-white/10 dark:bg-[#11151f]">
        <div class="flex items-center justify-between border-b border-zinc-200/80 bg-rose-600 px-5 py-3.5 text-white dark:border-white/10">
            <div>
                <h3 class="text-sm font-semibold">Tolak Setoran Laba</h3>
                <p id="rejectModalSubtitle" class="text-xs text-rose-100">-</p>
            </div>
            <button type="button" onclick="closeRejectModal()"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md text-rose-100 hover:bg-white/10 hover:text-white cursor-pointer"
                    aria-label="Tutup">✕</button>
        </div>

        <form id="formRejectSetoran" method="POST" action="" class="space-y-4 p-5">
            @csrf
            <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-3.5 text-xs text-rose-800 dark:border-rose-800/50 dark:bg-rose-950/30 dark:text-rose-300">
                Nominal saat ini: <strong id="rejectNominalDisplay" class="tabular-nums">Rp 0</strong>.
                Setelah ditolak, field Setor Laba pada tanggal tersebut akan terbuka kembali di sisi toko agar kasir dapat mengoreksi nominal dan mengajukan ulang.
            </div>

            <div>
                <label for="rejectAlasanInput" class="mb-1 block text-xs font-semibold text-zinc-800 dark:text-zinc-200">
                    Alasan Penolakan <span class="text-rose-600">*</span>
                </label>
                <textarea id="rejectAlasanInput"
                          name="alasan_tolak"
                          rows="3"
                          required
                          minlength="5"
                          maxlength="1000"
                          placeholder="Tuliskan alasan penolakan secara jelas (mis. nominal tidak sesuai mutasi bank)..."
                          class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-800 focus:border-rose-500 focus:outline-none focus:ring-2 focus:ring-rose-500/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-zinc-200/80 pt-3 dark:border-white/8">
                <button type="button" onclick="closeRejectModal()"
                        class="h-9 rounded-lg border border-zinc-200 bg-white px-4 text-xs font-medium text-zinc-700 hover:bg-zinc-50 cursor-pointer dark:border-white/10 dark:bg-transparent dark:text-zinc-300">
                    Batal
                </button>
                <button type="submit" id="btnSubmitReject"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-60 cursor-pointer">
                    Tolak Setoran
                </button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL PREVIEW BUKTI SETORAN (memakai ulang modal lampiran zoom/rotate/pan yang responsif) --}}
@include('harian.modals.attachment')
@endsection

@push('scripts')
<script>
    (function () {
        const filterForm = document.getElementById('setoranKaFilterForm');
        const bulanHidden = document.getElementById('kaBulanHidden');
        const monthSel = document.getElementById('kaMonthSelect');
        const yearSel = document.getElementById('kaYearSelect');

        function syncBulan() {
            if (bulanHidden && monthSel && yearSel) {
                bulanHidden.value = yearSel.value + '-' + monthSel.value;
            }
        }
        if (filterForm) {
            filterForm.addEventListener('submit', syncBulan);
        }
        if (monthSel) monthSel.addEventListener('change', function () { syncBulan(); filterForm.submit(); });
        if (yearSel) yearSel.addEventListener('change', function () { syncBulan(); filterForm.submit(); });

        const scopeStoresCatalog = @json($allScopeStores->values());

        function rebuildKaStoreOptions(areaCodes) {
            const $stores = window.jQuery('#kaStoreFilter');
            if (!$stores.length) return;

            const currentSelected = $stores.val() || [];
            const areaSet = new Set(
                (Array.isArray(areaCodes) ? areaCodes : [])
                    .map((c) => String(c || '').trim().toUpperCase())
                    .filter((c) => c !== '')
            );

            $stores.empty();
            scopeStoresCatalog.forEach(function (store) {
                if (areaSet.size > 0 && !areaSet.has(String(store.kode_area || '').toUpperCase())) {
                    return;
                }
                const isSelected = currentSelected.includes(store.kode_toko);
                const label = `${store.kode_toko} · ${store.store_call}`;
                $stores.append(new Option(label, store.kode_toko, isSelected, isSelected));
            });

            $stores.trigger('change');
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (window.jQuery && window.jQuery.fn.select2) {
                window.jQuery('#kaAreaFilter').select2({
                    placeholder: window.jQuery('#kaAreaFilter').data('placeholder') || 'Semua area saya',
                    allowClear: true,
                    closeOnSelect: false,
                    width: '100%',
                    language: {
                        noResults: function () { return 'Area tidak ditemukan'; }
                    }
                });

                window.jQuery('#kaStoreFilter').select2({
                    placeholder: window.jQuery('#kaStoreFilter').data('placeholder') || 'Semua toko area saya',
                    allowClear: true,
                    closeOnSelect: false,
                    width: '100%',
                    language: {
                        noResults: function () { return 'Toko tidak ditemukan'; }
                    }
                });

                window.jQuery('#kaAreaFilter').on('change', function () {
                    rebuildKaStoreOptions(window.jQuery(this).val() || []);
                });
            }
        });

        const selisihCheckbox = document.getElementById('approveAdaSelisih');
        const catatanInput = document.getElementById('approveCatatanInput');
        const reqMark = document.getElementById('approveCatatanRequiredMark');
        const optMark = document.getElementById('approveCatatanOptionalMark');

        function syncSelisihRequirement() {
            if (!selisihCheckbox || !catatanInput) return;
            const mustFill = selisihCheckbox.checked;
            catatanInput.required = mustFill;
            if (reqMark) reqMark.classList.toggle('hidden', !mustFill);
            if (optMark) optMark.classList.toggle('hidden', mustFill);
        }
        if (selisihCheckbox) {
            selisihCheckbox.addEventListener('change', syncSelisihRequirement);
        }

        // Proteksi double-submit pada form Approve & Tolak
        const approveForm = document.getElementById('formApproveSetoran');
        if (approveForm) {
            approveForm.addEventListener('submit', function () {
                const btn = document.getElementById('btnSubmitApprove');
                if (btn) {
                    btn.disabled = true;
                    btn.textContent = 'Menyimpan...';
                }
            });
        }

        const rejectForm = document.getElementById('formRejectSetoran');
        if (rejectForm) {
            rejectForm.addEventListener('submit', function () {
                const btn = document.getElementById('btnSubmitReject');
                if (btn) {
                    btn.disabled = true;
                    btn.textContent = 'Memproses...';
                }
            });
        }

        function formatRp(num) {
            const n = Number(num || 0);
            return (n < 0 ? '-Rp ' : 'Rp ') + Math.abs(Math.round(n)).toLocaleString('id-ID');
        }

        window.openApproveModal = function (laporanId, storeCall, tanggalFormatted, nominal, isPastMonth) {
            const modal = document.getElementById('modalApproveSetoran');
            const form = document.getElementById('formApproveSetoran');
            form.action = '/admin/setoran/' + laporanId + '/approve';
            document.getElementById('approveModalSubtitle').textContent = storeCall + ' · ' + tanggalFormatted;
            document.getElementById('approveConfirmedNominal').value = nominal;
            document.getElementById('approveNominalDisplay').textContent = formatRp(nominal);
            document.getElementById('approveBuktiInput').value = '';
            document.getElementById('approveCatatanInput').value = '';

            const selisihWrap = document.getElementById('pastMonthSelisihWrap');
            if (selisihWrap && selisihCheckbox) {
                selisihCheckbox.checked = false;
                selisihWrap.classList.toggle('hidden', !isPastMonth);
                syncSelisihRequirement();
            }

            const btn = document.getElementById('btnSubmitApprove');
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Konfirmasi & Setujui';
            }

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        };

        window.closeApproveModal = function () {
            const modal = document.getElementById('modalApproveSetoran');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        };

        window.openRejectModal = function (laporanId, storeCall, tanggalFormatted, nominal) {
            const modal = document.getElementById('modalRejectSetoran');
            const form = document.getElementById('formRejectSetoran');
            form.action = '/admin/setoran/' + laporanId + '/reject';
            document.getElementById('rejectModalSubtitle').textContent = storeCall + ' · ' + tanggalFormatted;
            document.getElementById('rejectNominalDisplay').textContent = formatRp(nominal);
            document.getElementById('rejectAlasanInput').value = '';

            const btn = document.getElementById('btnSubmitReject');
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Tolak Setoran';
            }

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        };

        window.closeRejectModal = function () {
            const modal = document.getElementById('modalRejectSetoran');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        };

        window.openBuktiModal = function (url, ext, title) {
            window.openAttachmentModal(url, ext, title, 'Bukti Setoran');
        };

        window.closeBuktiModal = function () {
            window.closeAttachmentModal();
        };
    })();
</script>
@include('harian.modals._attachment-script')
@endpush
