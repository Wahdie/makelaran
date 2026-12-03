<?php

namespace App\Exports\Admin;

use App\Exports\Admin\Sheets\AdminDetailPembelianSheet;
use App\Exports\Admin\Sheets\AdminDetailPenjualanSheet;
use App\Exports\Admin\Sheets\AdminLaporanHarianSheet;
use App\Exports\Admin\Sheets\AdminRekapAreaSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AdminLaporanExport implements Export, WithMultipleSheets
{
    use Exportable;

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{areas: array<int, array<string, mixed>>, grand_total: array<string, float|int>}  $rekapData
     * @param  array{rows: array<int, array<string, mixed>>, totals: array<string, float|int>, laporan_ids: array<int, int>}  $laporanData
     * @param  array<string, array<string, string>>  $storesMap
     */
    public function __construct(
        protected array $filters,
        protected array $rekapData,
        protected array $laporanData,
        protected array $storesMap,
        protected string $exportedBy = 'Admin'
    ) {}

    public function sheets(): array
    {
        return [
            new AdminRekapAreaSheet($this->filters, $this->rekapData, $this->exportedBy),
            new AdminLaporanHarianSheet($this->filters, $this->laporanData, $this->exportedBy),
            new AdminDetailPembelianSheet($this->filters, $this->laporanData['laporan_ids'], $this->storesMap, $this->exportedBy),
            new AdminDetailPenjualanSheet($this->filters, $this->laporanData['laporan_ids'], $this->storesMap, $this->exportedBy),
        ];
    }
}
