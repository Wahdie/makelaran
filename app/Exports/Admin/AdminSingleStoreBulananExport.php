<?php

namespace App\Exports\Admin;

use App\Exports\Admin\Sheets\AdminDetailItemPenjualanSheet;
use App\Exports\Admin\Sheets\AdminDetailPembelianSheet;
use App\Exports\Admin\Sheets\AdminDetailPenjualanSheet;
use App\Exports\Admin\Sheets\AdminSingleStoreRekapHarianSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Ekspor bulanan lengkap (full tanggal + saldo berjalan) untuk 1 toko terpilih,
 * menggunakan format 4-sheet identik dengan ekspor bulanan halaman toko namun 100% read-only.
 */
class AdminSingleStoreBulananExport implements Export, WithMultipleSheets
{
    use Exportable;

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{store: array<string, string>, days: array<int, array<string, mixed>>, subtotal: array<string, float|int>}  $storeCalendarData
     * @param  array<int, int>  $laporanIds
     * @param  array<string, array<string, string>>  $storesMap
     */
    public function __construct(
        protected array $filters,
        protected array $storeCalendarData,
        protected array $laporanIds,
        protected array $storesMap,
        protected string $exportedBy = 'Admin'
    ) {}

    public function sheets(): array
    {
        return [
            new AdminSingleStoreRekapHarianSheet($this->filters, $this->storeCalendarData, $this->exportedBy),
            new AdminDetailPembelianSheet($this->filters, $this->laporanIds, $this->storesMap, $this->exportedBy),
            new AdminDetailPenjualanSheet($this->filters, $this->laporanIds, $this->storesMap, $this->exportedBy),
            new AdminDetailItemPenjualanSheet($this->filters, $this->laporanIds, $this->storesMap, $this->exportedBy),
        ];
    }
}
