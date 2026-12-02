<?php

namespace App\Exports\Sheets;

use App\Models\Pembelian;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PembelianSheetExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected string $tanggal;

    private int $rowNumber = 0;

    public function __construct(string $tanggal)
    {
        $this->tanggal = $tanggal;
    }

    public function title(): string
    {
        return 'Pembelian';
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama Supplier',
            'Harga Total (Rp)',
            'Keterangan',
            'Waktu Input',
        ];
    }

    public function collection(): Enumerable
    {
        return Pembelian::whereHas('laporanHarian', function ($q) {
            $q->where('tanggal', $this->tanggal);
        })->get();
    }

    public function map(mixed $row): array
    {
        $this->rowNumber++;

        return [
            $this->rowNumber,
            $row->nama_supplier,
            $row->harga_total,
            $row->keterangan ?? '-',
            $row->created_at ? $row->created_at->format('d/m/Y H:i') : '-',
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
