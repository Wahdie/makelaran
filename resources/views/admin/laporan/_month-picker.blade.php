@props([
    'action',
    'month',
    'formId' => 'monthPickerForm',
])

<form id="{{ $formId }}" method="GET" action="{{ $action }}" class="flex flex-wrap items-center gap-2">
    <input type="hidden" name="bulan" id="{{ $formId }}_bulan" value="{{ $month['bulan_param'] }}">

    <label for="{{ $formId }}_month_select" class="text-xs font-medium text-zinc-600 dark:text-zinc-400">
        Periode bulan
    </label>

    <select id="{{ $formId }}_month_select"
            aria-label="Pilih bulan"
            class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-800 focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
        @foreach($month['nama_bulan_list'] as $mNum => $mName)
            <option value="{{ str_pad((string) $mNum, 2, '0', STR_PAD_LEFT) }}" @selected((int) $month['bulan'] === (int) $mNum)>
                {{ $mName }}
            </option>
        @endforeach
    </select>

    <select id="{{ $formId }}_year_select"
            aria-label="Pilih tahun"
            class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-800 tabular-nums focus:border-[#0F6E56] focus:outline-none focus:ring-2 focus:ring-[#0F6E56]/20 dark:border-white/10 dark:bg-[#161b26] dark:text-zinc-100">
        @foreach($month['available_years'] as $yr)
            <option value="{{ $yr }}" @selected((int) $month['tahun'] === (int) $yr)>
                {{ $yr }}
            </option>
        @endforeach
    </select>

    <button type="submit"
            class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0F6E56] px-3.5 text-xs font-medium text-white transition-colors hover:bg-[#085041] cursor-pointer">
        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
        </svg>
        Tampilkan
    </button>
</form>

@push('scripts')
<script>
    (function () {
        const form = document.getElementById(@json($formId));
        if (!form) return;
        const hiddenInput = document.getElementById(@json($formId . '_bulan'));
        const monthSel = document.getElementById(@json($formId . '_month_select'));
        const yearSel = document.getElementById(@json($formId . '_year_select'));

        function syncBulan() {
            if (hiddenInput && monthSel && yearSel) {
                hiddenInput.value = yearSel.value + '-' + monthSel.value;
            }
        }

        if (monthSel) {
            monthSel.addEventListener('change', function () {
                syncBulan();
                form.submit();
            });
        }
        if (yearSel) {
            yearSel.addEventListener('change', function () {
                syncBulan();
                form.submit();
            });
        }
        form.addEventListener('submit', syncBulan);
    })();
</script>
@endpush
