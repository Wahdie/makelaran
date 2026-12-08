<?php

namespace App\Http\Requests\Admin;

use App\Services\Admin\StoreAreaService;
use App\Services\RiwayatBulananService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AdminTutupBukuFilterRequest extends FormRequest
{
    public const ALLOWED_STATUSES = ['all', 'open', 'belum_ada_laporan', 'closed'];

    public const ALLOWED_MODES = ['bulanan', 'harian'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $stores = $this->input('stores', []);
        if (is_string($stores)) {
            $stores = $stores === '' ? [] : array_map('trim', explode(',', $stores));
        }

        if (is_array($stores)) {
            $stores = array_values(array_filter(
                array_map(fn ($v) => trim((string) $v), $stores),
                fn (string $v) => $v !== ''
            ));
        } else {
            $stores = [];
        }

        $rawAreas = [];
        $areasInput = $this->input('areas', []);
        if (is_string($areasInput)) {
            $rawAreas = array_merge($rawAreas, explode(',', $areasInput));
        } elseif (is_array($areasInput)) {
            foreach ($areasInput as $item) {
                $rawAreas = array_merge($rawAreas, explode(',', (string) $item));
            }
        }

        $legacyArea = $this->input('area');
        if (is_string($legacyArea)) {
            $rawAreas = array_merge($rawAreas, explode(',', $legacyArea));
        } elseif (is_array($legacyArea)) {
            foreach ($legacyArea as $item) {
                $rawAreas = array_merge($rawAreas, explode(',', (string) $item));
            }
        }

        $areas = array_values(array_unique(array_filter(
            array_map(fn ($v) => strtoupper(trim((string) $v)), $rawAreas),
            fn (string $v) => $v !== ''
        )));

        $areaString = count($areas) > 0 ? implode(',', $areas) : null;

        // Tentukan mode_pantau:
        // - Jika dikirim eksplisit -> pakai nilainya
        // - Jika tanggal_pantau dikirim tanpa mode_pantau -> otomatis 'harian' (backward-compatible)
        // - Default tanpa parameter -> 'bulanan' (bulan berjalan)
        $explicitMode = trim((string) $this->input('mode_pantau', ''));
        $hasTanggalInput = trim((string) $this->input('tanggal_pantau', '')) !== '';
        $modePantau = $explicitMode !== ''
            ? $explicitMode
            : ($hasTanggalInput ? 'harian' : 'bulanan');

        $today = Carbon::today();
        $bulanPantau = trim((string) $this->input('bulan_pantau', ''));
        if ($bulanPantau === '') {
            $bulanNum = (int) $this->input('bulan_num', 0);
            $tahunNum = (int) $this->input('tahun_num', 0);
            if ($bulanNum >= 1 && $bulanNum <= 12 && $tahunNum >= 2020) {
                $bulanPantau = sprintf('%04d-%02d', $tahunNum, $bulanNum);
            } else {
                $bulanPantau = $today->format('Y-m');
            }
        }

        $this->merge([
            'mode_pantau' => $modePantau,
            'bulan_pantau' => $bulanPantau,
            'tanggal_pantau' => $this->input('tanggal_pantau') ?: $today->format('Y-m-d'),
            'area' => $areaString,
            'areas' => $areas,
            'stores' => $stores,
            'status_pantau' => $this->input('status_pantau', 'all'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $today = Carbon::today()->format('Y-m-d');
        $mode = (string) $this->input('mode_pantau', 'bulanan');

        return [
            'mode_pantau' => ['required', 'in:'.implode(',', self::ALLOWED_MODES)],
            'bulan_pantau' => ['required', 'date_format:Y-m'],
            'tanggal_pantau' => $mode === 'harian'
                ? ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today]
                : ['nullable', 'date_format:Y-m-d'],
            'area' => ['nullable', 'string', 'max:500'],
            'areas' => ['nullable', 'array', 'max:100'],
            'areas.*' => ['string', 'max:30'],
            'stores' => ['nullable', 'array', 'max:300'],
            'stores.*' => ['string', 'max:20'],
            'status_pantau' => ['required', 'in:'.implode(',', self::ALLOWED_STATUSES)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->input('mode_pantau') === 'bulanan') {
                $bulanStr = (string) $this->input('bulan_pantau');
                $monthStart = Carbon::createFromFormat('Y-m-d', $bulanStr.'-01')->startOfMonth();
                if ($monthStart->gt(Carbon::today()->startOfMonth())) {
                    $validator->errors()->add('bulan_pantau', 'Bulan pantau tidak boleh melebihi bulan berjalan.');
                }
            }

            $areas = $this->input('areas', []);
            if (is_array($areas) && ! empty($areas)) {
                if (! app(StoreAreaService::class)->isValidArea($areas)) {
                    $validator->errors()->add('area', 'Area yang dipilih tidak ditemukan.');
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mode_pantau.in' => 'Mode pantau tutup buku tidak valid.',
            'bulan_pantau.date_format' => 'Format bulan pantau harus YYYY-MM.',
            'tanggal_pantau.date_format' => 'Format tanggal pantau harus YYYY-MM-DD.',
            'tanggal_pantau.before_or_equal' => 'Tanggal pantau tidak boleh melebihi hari ini.',
            'status_pantau.in' => 'Filter status tutup buku tidak valid.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvedFilters(): array
    {
        $validated = $this->validated();
        $modePantau = (string) ($validated['mode_pantau'] ?? 'bulanan');
        $bulanPantau = (string) ($validated['bulan_pantau'] ?? Carbon::today()->format('Y-m'));
        $tanggalPantau = (string) ($validated['tanggal_pantau'] ?? Carbon::today()->format('Y-m-d'));
        $areas = $validated['areas'] ?? [];
        $area = ! empty($areas) ? implode(',', $areas) : null;
        $stores = $validated['stores'] ?? [];
        $statusPantau = (string) ($validated['status_pantau'] ?? 'all');

        [$tahunNum, $bulanNum] = array_map('intval', explode('-', $bulanPantau));
        $namaBulanList = RiwayatBulananService::NAMA_BULAN;
        $namaBulan = $namaBulanList[$bulanNum] ?? ('Bulan '.$bulanNum);
        $bulanPantauLabel = "{$namaBulan} {$tahunNum}";

        $queryParams = ['mode_pantau' => $modePantau];
        if ($modePantau === 'bulanan') {
            $queryParams['bulan_pantau'] = $bulanPantau;
        } else {
            $queryParams['tanggal_pantau'] = $tanggalPantau;
        }
        if (! empty($areas)) {
            $queryParams['areas'] = $areas;
        }
        if (! empty($stores)) {
            $queryParams['stores'] = $stores;
        }
        if ($statusPantau !== 'all') {
            $queryParams['status_pantau'] = $statusPantau;
        }

        $nowYear = (int) Carbon::today()->year;
        $availableYears = range($nowYear, min(2024, $nowYear));

        return [
            'mode_pantau' => $modePantau,
            'bulan_pantau' => $bulanPantau,
            'bulan_num' => $bulanNum,
            'tahun_num' => $tahunNum,
            'bulan_pantau_label' => $bulanPantauLabel,
            'nama_bulan_list' => $namaBulanList,
            'available_years' => $availableYears,
            'tanggal_pantau' => $tanggalPantau,
            'tanggal_pantau_formatted' => Carbon::parse($tanggalPantau)->format('d/m/Y'),
            'periode_label' => $modePantau === 'bulanan'
                ? 'Bulan '.$bulanPantauLabel
                : 'Tanggal '.Carbon::parse($tanggalPantau)->format('d/m/Y'),
            'area' => $area,
            'areas' => $areas,
            'stores' => $stores,
            'status_pantau' => $statusPantau,
            'query_params' => $queryParams,
        ];
    }
}
