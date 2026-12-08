<?php

namespace App\Exports\Sheets;

use App\Models\NotaItem;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PenjualanSheetExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected string $tanggal;

    private int $rowNumber = 0;

    public function __construct(string $tanggal)
    {
        $this->tanggal = $tanggal;
    }

    public function title(): string
    {
        return 'Penjualan';
    }

    public function headings(): array
    {
        return [
            'No',
            'Kode Nota',
            'Status',
            'Kode Barang',
            'Nama Barang',
            'Qty',
            'Harga Satuan (Rp)',
            'Total (Rp)',
        ];
    }

    public function collection(): Enumerable
    {
        return NotaItem::with('notaPenjualan')
            ->whereHas('notaPenjualan.laporanHarian', function ($q) {
                $q->where('tanggal', $this->tanggal);
            })->get();
    }

    public function map(mixed $row): array
    {
        $this->rowNumber++;

        return [
            $this->rowNumber,
            $row->notaPenjualan->kode_nota ?? '-',
            strtoupper($row->notaPenjualan->status ?? '-'),
            $row->kode_barang ?: '-',
            $row->nama_barang,
            $row->qty,
            $row->harga_satuan,
            $row->total,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF0F6E56'],
                ],
            ],
        ];
    }
}
