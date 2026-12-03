<?php

namespace App\Http\Requests\Admin;

use App\Services\Admin\StoreAreaService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AdminTutupBukuFilterRequest extends FormRequest
{
    public const ALLOWED_STATUSES = ['all', 'open', 'belum_ada_laporan', 'closed'];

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

        $this->merge([
            'tanggal_pantau' => $this->input('tanggal_pantau') ?: Carbon::today()->format('Y-m-d'),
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

        return [
            'tanggal_pantau' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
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
            'tanggal_pantau.date_format' => 'Format tanggal pantau harus YYYY-MM-DD.',
            'tanggal_pantau.before_or_equal' => 'Tanggal pantau tidak boleh melebihi hari ini.',
            'status_pantau.in' => 'Filter status tutup buku tidak valid.',
        ];
    }

    /**
     * @return array{
     *     tanggal_pantau: string,
     *     tanggal_pantau_formatted: string,
     *     area: ?string,
     *     areas: array<int, string>,
     *     stores: array<int, string>,
     *     status_pantau: string,
     *     query_params: array<string, mixed>
     * }
     */
    public function resolvedFilters(): array
    {
        $validated = $this->validated();
        $tanggalPantau = (string) $validated['tanggal_pantau'];
        $areas = $validated['areas'] ?? [];
        $area = ! empty($areas) ? implode(',', $areas) : null;
        $stores = $validated['stores'] ?? [];
        $statusPantau = (string) ($validated['status_pantau'] ?? 'all');

        $queryParams = ['tanggal_pantau' => $tanggalPantau];
        if (! empty($areas)) {
            $queryParams['areas'] = $areas;
        }
        if (! empty($stores)) {
            $queryParams['stores'] = $stores;
        }
        if ($statusPantau !== 'all') {
            $queryParams['status_pantau'] = $statusPantau;
        }

        return [
            'tanggal_pantau' => $tanggalPantau,
            'tanggal_pantau_formatted' => Carbon::parse($tanggalPantau)->format('d/m/Y'),
            'area' => $area,
            'areas' => $areas,
            'stores' => $stores,
            'status_pantau' => $statusPantau,
            'query_params' => $queryParams,
        ];
    }
}
