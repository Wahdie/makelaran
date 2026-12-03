<?php

namespace App\Exports\Admin;

use App\Exports\Admin\Sheets\AdminDetailPembelianSheet;
use App\Exports\Admin\Sheets\AdminDetailPenjualanSheet;
use App\Exports\Admin\Sheets\AdminRekapAreaSheet;
use App\Exports\Admin\Sheets\AdminRekapHarianLengkapSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Ekspor bulanan lengkap lintas toko (>1 toko, 1 Area, atau seluruh toko):
 * 1. Rekap per Area
 * 2. Rekap Harian Lengkap (semua toko x semua tanggal + saldo berjalan & subtotal per toko)
 * 3. Detail Pembelian (aktif / non-hapus)
 * 4. Detail Penjualan
 */
class AdminBulananLengkapExport implements Export, WithMultipleSheets
{
    use Exportable;

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{areas: array<int, array<string, mixed>>, grand_total: array<string, float|int>}  $rekapData
     * @param  array{stores: array<int, array<string, mixed>>, grand_total: array<string, float|int>, laporan_ids: array<int, int>}  $calendarData
     * @param  array<string, array<string, string>>  $storesMap
     */
    public function __construct(
        protected array $filters,
        protected array $rekapData,
        protected array $calendarData,
        protected array $storesMap,
        protected string $exportedBy = 'Admin'
    ) {}

    public function sheets(): array
    {
        return [
            new AdminRekapAreaSheet($this->filters, $this->rekapData, $this->exportedBy),
            new AdminRekapHarianLengkapSheet($this->filters, $this->calendarData, $this->exportedBy),
            new AdminDetailPembelianSheet($this->filters, $this->calendarData['laporan_ids'], $this->storesMap, $this->exportedBy),
            new AdminDetailPenjualanSheet($this->filters, $this->calendarData['laporan_ids'], $this->storesMap, $this->exportedBy),
        ];
    }
}
