<?php

namespace App\Exports\Admin\Sheets;

use App\Models\NotaItem;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AdminDetailItemPenjualanSheet implements FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
{
    protected int $rowCount = 0;

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>  $laporanIds
     * @param  array<string, array<string, string>>  $storesMap
     */
    public function __construct(
        protected array $filters,
        protected array $laporanIds,
        protected array $storesMap,
        protected string $exportedBy
    ) {}

    public function title(): string
    {
        return 'Detail Item Penjualan';
    }

    public function array(): array
    {
        $rows = [
            ['DETAIL ITEM PENJUALAN MAKELARAN'],
            ['Periode: '.($this->filters['periode_label'] ?? '-')],
            ['Diekspor: '.now()->format('d/m/Y H:i')." · Oleh: {$this->exportedBy}"],
            [''],
            [
                'Tanggal',
                'Area',
                'Kode Toko',
                'Toko',
                'Kode Nota',
                'Kode Barang',
                'Nama Barang',
                'Qty',
                'Harga Satuan (Rp)',
                'Total (Rp)',
            ],
        ];

        $totalNilai = 0.0;

        if (! empty($this->laporanIds)) {
            $items = NotaItem::with(['notaPenjualan:id,laporan_harian_id,kode_nota', 'notaPenjualan.laporanHarian:id,tanggal,kode_toko'])
                ->whereHas('notaPenjualan', fn ($q) => $q->whereIn('laporan_harian_id', $this->laporanIds))
                ->orderBy('nota_penjualan_id', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            foreach ($items as $item) {
                $nota = $item->notaPenjualan;
                $lap = $nota?->laporanHarian;
                $kodeToko = (string) ($lap?->kode_toko ?? '');
                $storeMeta = $this->storesMap[$kodeToko] ?? null;
                $subtotal = (float) $item->total;
                $totalNilai += $subtotal;

                $rows[] = [
                    $lap ? Carbon::parse($lap->tanggal)->format('d/m/Y') : '-',
                    $storeMeta['nama_area'] ?? 'Tanpa Area',
                    $kodeToko,
                    $storeMeta['store_call'] ?? ('Toko '.$kodeToko),
                    $nota?->kode_nota ?? '-',
                    $item->kode_barang ?: '-',
                    $item->nama_barang,
                    (float) $item->qty,
                    (float) $item->harga_satuan,
                    $subtotal,
                ];
            }
        }

        $rows[] = [
            'TOTAL',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            $totalNilai,
        ];

        $this->rowCount = count($rows);

        return $rows;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $lastRow = $this->rowCount;
        $sheet->freezePane('A6');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2:A3')->getFont()->setSize(10)->setColor(new Color('FF475569'));

        $sheet->getStyle('A5:J5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0F6E56']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(26);

        if ($lastRow >= 6) {
            $sheet->getStyle("I6:J{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("A6:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C6:C{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F6:F{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H6:H{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle("A{$lastRow}:J{$lastRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF085041']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE1F5EE']],
            ]);

            $sheet->getStyle("A5:J{$lastRow}")->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['argb' => 'FFCBD5E1'],
                    ],
                ],
            ]);
        }

        return [];
    }
}
