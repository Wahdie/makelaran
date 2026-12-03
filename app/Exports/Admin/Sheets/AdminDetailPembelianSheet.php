<?php

namespace App\Exports\Admin\Sheets;

use App\Models\Pembelian;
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

class AdminDetailPembelianSheet implements FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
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
        return 'Detail Pembelian';
    }

    public function array(): array
    {
        $rows = [
            ['DETAIL PEMBELIAN MAKELARAN LINTAS TOKO'],
            ['Periode: '.($this->filters['periode_label'] ?? '-').' · Hanya pembelian aktif (non-hapus)'],
            ['Diekspor: '.now()->format('d/m/Y H:i')." · Oleh: {$this->exportedBy}"],
            [''],
            [
                'Tanggal',
                'Area',
                'Kode Toko',
                'Toko',
                'Nama Supplier',
                'Keterangan',
                'Harga Total (Rp)',
                'Ada Bukti?',
            ],
        ];

        $totalHarga = 0.0;

        if (! empty($this->laporanIds)) {
            $pembelianList = Pembelian::with('laporanHarian:id,tanggal,kode_toko')
                ->whereIn('laporan_harian_id', $this->laporanIds)
                ->orderBy('laporan_harian_id', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            foreach ($pembelianList as $p) {
                $lap = $p->laporanHarian;
                $kodeToko = (string) ($lap?->kode_toko ?? '');
                $storeMeta = $this->storesMap[$kodeToko] ?? null;
                $harga = (float) $p->harga_total;
                $totalHarga += $harga;

                $rows[] = [
                    $lap ? Carbon::parse($lap->tanggal)->format('d/m/Y') : '-',
                    $storeMeta['nama_area'] ?? 'Tanpa Area',
                    $kodeToko,
                    $storeMeta['store_call'] ?? ('Toko '.$kodeToko),
                    $p->nama_supplier,
                    $p->keterangan ?: '-',
                    $harga,
                    $p->attachment_path ? 'Ya' : 'Tidak',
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
            $totalHarga,
            '',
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

        $sheet->getStyle('A5:H5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0F6E56']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(26);

        if ($lastRow >= 6) {
            $sheet->getStyle("G6:G{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("A6:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C6:C{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H6:H{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle("A{$lastRow}:H{$lastRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF085041']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE1F5EE']],
            ]);

            $sheet->getStyle("A5:H{$lastRow}")->applyFromArray([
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
