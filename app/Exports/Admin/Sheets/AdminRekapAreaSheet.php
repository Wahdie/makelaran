<?php

namespace App\Exports\Admin\Sheets;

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

class AdminRekapAreaSheet implements FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
{
    protected int $rowCount = 0;

    /** @var array<int, int> */
    protected array $subtotalRows = [];

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{areas: array<int, array<string, mixed>>, grand_total: array<string, float|int>}  $rekapData
     */
    public function __construct(
        protected array $filters,
        protected array $rekapData,
        protected string $exportedBy
    ) {}

    public function title(): string
    {
        return 'Rekap per Area';
    }

    public function array(): array
    {
        $this->subtotalRows = [];
        $selectedAreas = $this->filters['areas'] ?? (! empty($this->filters['area']) ? [$this->filters['area']] : []);
        $areaLabel = ! empty($selectedAreas) ? implode(', ', $selectedAreas) : 'Semua Area';
        $statusLabel = match ((string) ($this->filters['status'] ?? 'all')) {
            'completed' => 'LAPORAN SELESAI',
            'closed' => 'TUTUP LAPORAN',
            'open' => 'BELUM TUTUP LAPORAN',
            default => 'ALL',
        };

        $rows = [
            ['REKAP MAKELARAN LINTAS TOKO PER AREA'],
            ['Periode: '.($this->filters['periode_label'] ?? '-')." · Area: {$areaLabel} · Status: {$statusLabel}"],
            ['Diekspor: '.now()->format('d/m/Y H:i')." · Oleh: {$this->exportedBy}"],
            [''],
            [
                'Area',
                'Kode Toko',
                'Nama Toko',
                'Saldo Awal (Rp)',
                'Total Pembelian (Rp)',
                'Total Penjualan (Rp)',
                'Laba/Rugi (Rp)',
                'Saldo Akhir (Rp)',
                'Jumlah Nota',
                'Hari Aktif',
                'Belum Tutup Laporan',
            ],
        ];

        foreach ($this->rekapData['areas'] as $areaGroup) {
            foreach ($areaGroup['stores'] as $store) {
                $rows[] = [
                    $areaGroup['nama_area'],
                    $store['kode_toko'],
                    $store['store_call'],
                    (float) ($store['saldo_awal'] ?? 0.0),
                    (float) $store['total_pembelian'],
                    (float) $store['total_penjualan'],
                    (float) $store['laba_rugi'],
                    (float) ($store['saldo_akhir'] ?? 0.0),
                    (int) $store['jumlah_nota'],
                    (int) $store['hari_aktif'],
                    (int) $store['hari_belum_tutup_buku'],
                ];
            }

            $sub = $areaGroup['subtotal'];
            $rows[] = [
                'SUBTOTAL '.$areaGroup['nama_area'],
                '',
                $sub['active_store_count'].' / '.$sub['store_count'].' toko aktif',
                (float) ($sub['saldo_awal'] ?? 0.0),
                (float) $sub['total_pembelian'],
                (float) $sub['total_penjualan'],
                (float) $sub['laba_rugi'],
                (float) ($sub['saldo_akhir'] ?? 0.0),
                (int) $sub['jumlah_nota'],
                (int) $sub['hari_aktif'],
                (int) $sub['hari_belum_tutup_buku'],
            ];
            $this->subtotalRows[] = count($rows);
        }

        $grand = $this->rekapData['grand_total'];
        $rows[] = [
            'GRAND TOTAL',
            '',
            $grand['active_store_count'].' / '.$grand['store_count'].' toko aktif',
            (float) ($grand['saldo_awal'] ?? 0.0),
            (float) $grand['total_pembelian'],
            (float) $grand['total_penjualan'],
            (float) $grand['laba_rugi'],
            (float) ($grand['saldo_akhir'] ?? 0.0),
            (int) $grand['jumlah_nota'],
            (int) $grand['hari_aktif'],
            (int) $grand['hari_belum_tutup_buku'],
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

        $sheet->getStyle('A5:K5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0F6E56']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(26);

        if ($lastRow >= 6) {
            $sheet->getStyle('D6:H'.$lastRow)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('I6:K'.$lastRow)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('B6:B'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('I6:K'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            foreach ($this->subtotalRows as $subRow) {
                $sheet->getStyle("A{$subRow}:K{$subRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']],
                ]);
            }

            $sheet->getStyle("A{$lastRow}:K{$lastRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF085041']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE1F5EE']],
            ]);

            $sheet->getStyle("A5:K{$lastRow}")->applyFromArray([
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
