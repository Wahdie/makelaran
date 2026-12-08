<?php

namespace App\Http\Requests\Admin;

use App\Services\Admin\StoreAreaService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AdminReportFilterRequest extends FormRequest
{
    public const ALLOWED_PERIODES = ['bulanan', 'harian', 'rentang'];

    public const ALLOWED_STATUSES = ['all', 'open', 'closed', 'completed'];

    public const ALLOWED_SORTS = [
        'tanggal',
        'kode_toko',
        'saldo_awal',
        'pinjam_modal_kasir',
        'tambahan_modal',
        'total_pembelian',
        'total_penjualan',
        'laba_rugi',
        'setor_laba_mkl',
        'setor_modal_mkl',
        'pembulatan',
        'saldo_akhir',
        'status',
    ];

    public const ALLOWED_PER_PAGE = [10, 25, 50, 100];

    public const MAX_RANGE_DAYS = 366;

    protected const NAMA_BULAN = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalisasi input query string sebelum validasi.
     */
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

        $defaultPeriode = $this->routeIs('admin.laporan.index', 'admin.laporan.data') ? 'harian' : 'bulanan';
        $resolvedPeriodeInput = $this->input('periode', $defaultPeriode);
        $mergeExtra = [];

        // Halaman Rekap Bulanan hanya mendukung mode bulanan & rentang (konversi harian -> bulanan sesuai tanggalnya)
        if ($this->routeIs('admin.rekap.index') && $resolvedPeriodeInput === 'harian') {
            $resolvedPeriodeInput = 'bulanan';
            $rawTanggal = $this->input('tanggal');
            if (is_string($rawTanggal) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTanggal)) {
                try {
                    $parsedDate = Carbon::parse($rawTanggal);
                    if (! $this->filled('bulan')) {
                        $mergeExtra['bulan'] = $parsedDate->month;
                    }
                    if (! $this->filled('tahun')) {
                        $mergeExtra['tahun'] = $parsedDate->year;
                    }
                } catch (\Throwable) {
                    // Biarkan default bulan & tahun berjalan
                }
            }
        }

        $this->merge(array_merge($mergeExtra, [
            'periode' => $resolvedPeriodeInput,
            'status' => $this->input('status', 'all'),
            'area' => $areaString,
            'areas' => $areas,
            'stores' => $stores,
            'sort' => $this->input('sort', 'tanggal'),
            'dir' => strtolower((string) $this->input('dir', 'desc')),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $today = Carbon::today()->format('Y-m-d');
        $currentYear = (int) Carbon::today()->year;

        return [
            'periode' => ['required', 'in:'.implode(',', self::ALLOWED_PERIODES)],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2020,'.$currentYear],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'tanggal_selesai' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'area' => ['nullable', 'string', 'max:500'],
            'areas' => ['nullable', 'array', 'max:100'],
            'areas.*' => ['string', 'max:30'],
            'stores' => ['nullable', 'array', 'max:300'],
            'stores.*' => ['string', 'max:20'],
            'status' => ['required', 'in:'.implode(',', self::ALLOWED_STATUSES)],
            'sort' => ['nullable', 'in:'.implode(',', self::ALLOWED_SORTS)],
            'dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'in:'.implode(',', self::ALLOWED_PER_PAGE)],
        ];
    }

    /**
     * Validasi lanjutan lintas field: tolak bulan masa depan, rentang terlalu panjang, dan area tidak dikenal.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $today = Carbon::today();
            $periode = (string) $this->input('periode', 'bulanan');

            if ($periode === 'bulanan') {
                $bulan = (int) ($this->input('bulan') ?: $today->month);
                $tahun = (int) ($this->input('tahun') ?: $today->year);

                if ($tahun > $today->year || ($tahun === $today->year && $bulan > $today->month)) {
                    $validator->errors()->add('bulan', 'Periode bulan tidak boleh melebihi bulan berjalan.');
                }
            }

            if ($periode === 'rentang') {
                $mulai = $this->input('tanggal_mulai') ?: $today->copy()->startOfMonth()->format('Y-m-d');
                $selesai = $this->input('tanggal_selesai') ?: $today->format('Y-m-d');

                $mulaiCarbon = Carbon::parse($mulai);
                $selesaiCarbon = Carbon::parse($selesai);

                if ($selesaiCarbon->lt($mulaiCarbon)) {
                    $validator->errors()->add(
                        'tanggal_selesai',
                        'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.'
                    );

                    return;
                }

                $days = $mulaiCarbon->diffInDays($selesaiCarbon) + 1;
                if ($days > self::MAX_RANGE_DAYS) {
                    $validator->errors()->add(
                        'tanggal_selesai',
                        'Rentang tanggal maksimal '.self::MAX_RANGE_DAYS.' hari.'
                    );
                }
            }

            $areas = $this->input('areas', []);
            if (is_array($areas) && ! empty($areas)) {
                $storeAreaService = app(StoreAreaService::class);
                if (! $storeAreaService->isValidArea($areas)) {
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
            'periode.in' => 'Mode periode tidak valid.',
            'bulan.between' => 'Bulan harus berada di antara 1 sampai 12.',
            'tahun.between' => 'Tahun berada di luar rentang yang diizinkan.',
            'tanggal.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'tanggal.before_or_equal' => 'Tanggal tidak boleh melebihi hari ini.',
            'tanggal_mulai.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'tanggal_mulai.before_or_equal' => 'Tanggal mulai tidak boleh melebihi hari ini.',
            'tanggal_selesai.date_format' => 'Format tanggal selesai harus YYYY-MM-DD.',
            'tanggal_selesai.before_or_equal' => 'Tanggal selesai tidak boleh melebihi hari ini.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
            'status.in' => 'Filter status laporan tidak valid.',
            'sort.in' => 'Kolom pengurutan tidak valid.',
            'dir.in' => 'Arah pengurutan harus asc atau desc.',
            'per_page.in' => 'Jumlah baris per halaman tidak valid.',
        ];
    }

    /**
     * Hasil filter yang sudah tervalidasi, dinormalisasi, dan siap dipakai ulang oleh
     * Dashboard, Laporan, Rekap, maupun Ekspor Excel.
     *
     * @return array{
     *     periode: string,
     *     bulan: int,
     *     tahun: int,
     *     tanggal: string,
     *     tanggal_mulai: string,
     *     tanggal_selesai: string,
     *     start_date: string,
     *     end_date: string,
     *     monitoring_date: string,
     *     periode_label: string,
     *     area: ?string,
     *     stores: array<int, string>,
     *     status: string,
     *     sort: string,
     *     dir: string,
     *     per_page: int,
     *     query_params: array<string, mixed>
     * }
     */
    public function resolvedFilters(): array
    {
        $validated = $this->validated();
        $today = Carbon::today();

        $periode = $validated['periode'] ?? 'bulanan';
        $bulan = (int) ($validated['bulan'] ?? $today->month);
        $tahun = (int) ($validated['tahun'] ?? $today->year);
        $tanggal = $validated['tanggal'] ?? $today->format('Y-m-d');
        $tanggalMulai = $validated['tanggal_mulai'] ?? $today->copy()->startOfMonth()->format('Y-m-d');
        $tanggalSelesai = $validated['tanggal_selesai'] ?? $today->format('Y-m-d');

        if ($periode === 'harian') {
            $startDate = $tanggal;
            $endDate = $tanggal;
            $monitoringDate = $tanggal;
            $periodeLabel = Carbon::parse($tanggal)->format('d/m/Y');
        } elseif ($periode === 'rentang') {
            $startDate = $tanggalMulai;
            $endDate = $tanggalSelesai;
            $monitoringDate = $tanggalSelesai;
            $periodeLabel = Carbon::parse($startDate)->format('d/m/Y').' - '.Carbon::parse($endDate)->format('d/m/Y');
        } else {
            $startCarbon = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth();
            $endOfMonth = $startCarbon->copy()->endOfMonth();
            $effectiveEnd = $endOfMonth->gt($today) ? $today->copy() : $endOfMonth;

            $startDate = $startCarbon->format('Y-m-d');
            $endDate = $effectiveEnd->format('Y-m-d');
            $monitoringDate = $endDate;
            $namaBulan = self::NAMA_BULAN[$bulan] ?? ('Bulan '.$bulan);
            $periodeLabel = "{$namaBulan} {$tahun}";
        }

        $areas = $validated['areas'] ?? [];
        $area = ! empty($areas) ? implode(',', $areas) : null;
        $stores = $validated['stores'] ?? [];
        $status = $validated['status'] ?? 'all';
        $sort = $validated['sort'] ?? 'tanggal';
        $dir = $validated['dir'] ?? 'desc';
        $perPage = (int) ($validated['per_page'] ?? 25);

        $queryParams = ['periode' => $periode];
        if ($periode === 'harian') {
            $queryParams['tanggal'] = $tanggal;
        } elseif ($periode === 'rentang') {
            $queryParams['tanggal_mulai'] = $tanggalMulai;
            $queryParams['tanggal_selesai'] = $tanggalSelesai;
        } else {
            $queryParams['bulan'] = $bulan;
            $queryParams['tahun'] = $tahun;
        }

        if (! empty($areas)) {
            $queryParams['areas'] = $areas;
        }
        if (! empty($stores)) {
            $queryParams['stores'] = $stores;
        }
        if ($status !== 'all') {
            $queryParams['status'] = $status;
        }

        return [
            'periode' => $periode,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'tanggal' => $tanggal,
            'tanggal_mulai' => $tanggalMulai,
            'tanggal_selesai' => $tanggalSelesai,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'monitoring_date' => $monitoringDate,
            'periode_label' => $periodeLabel,
            'area' => $area,
            'areas' => $areas,
            'stores' => $stores,
            'status' => $status,
            'sort' => $sort,
            'dir' => $dir,
            'per_page' => $perPage,
            'query_params' => $queryParams,
        ];
    }
}
