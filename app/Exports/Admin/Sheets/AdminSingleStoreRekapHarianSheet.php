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

/**
 * Sheet Rekap Harian 1 toko (full tanggal kalender + saldo berjalan) — identik dengan RekapHarianSheet toko,
 * 100% read-only tanpa menulis ke database.
 */
class AdminSingleStoreRekapHarianSheet implements FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
{
    protected int $rowCount = 0;

    /** @var array<int, float> */
    protected array $labaRugiRows = [];

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{store: array<string, string>, days: array<int, array<string, mixed>>, subtotal: array<string, float|int>}  $storeCalendarData
     */
    public function __construct(
        protected array $filters,
        protected array $storeCalendarData,
        protected string $exportedBy
    ) {}

    public function title(): string
    {
        return 'Rekap Harian';
    }

    public function array(): array
    {
        $this->labaRugiRows = [];
        $store = $this->storeCalendarData['store'];
        $sub = $this->storeCalendarData['subtotal'];

        $rows = [
            ['Laporan Makelaran — '.($this->filters['periode_label'] ?? '-')],
            ["Toko: {$store['kode_toko']} · {$store['store_call']} ({$store['nama_area']})"],
            ['Diekspor: '.now()->format('d/m/Y H:i')." · Oleh: {$this->exportedBy} · Semua tanggal (termasuk hari tanpa transaksi)"],
            [''],
            [
                'Tanggal',
                'Saldo Awal (Rp)',
                'Pinjam Kasir (Rp)',
                'Tambahan Modal (Rp)',
                'Total Beli (Rp)',
                'Total Jual (Rp)',
                'Laba/Rugi (Rp)',
                'Setor Laba (Rp)',
                'Setor Modal (Rp)',
                'Pembulatan (Rp)',
                'Saldo Akhir (Rp)',
                'Status',
            ],
        ];

        $currentRow = 6;
        foreach ($this->storeCalendarData['days'] as $day) {
            $this->labaRugiRows[$currentRow] = (float) $day['laba_rugi'];
            $rows[] = [
                $day['tanggal_formatted'],
                (float) $day['saldo_awal'],
                (float) $day['pinjam_modal_kasir'],
                (float) $day['tambahan_modal'],
                (float) $day['total_pembelian'],
                (float) $day['total_penjualan'],
                (float) $day['laba_rugi'],
                (float) $day['setor_laba_mkl'],
                (float) $day['setor_modal_mkl'],
                (float) $day['pembulatan'],
                (float) $day['saldo_akhir'],
                $day['status'],
            ];
            $currentRow++;
        }

        $rows[] = [
            'TOTAL',
            (float) $sub['first_saldo_awal'],
            (float) $sub['pinjam_modal_kasir'],
            (float) $sub['tambahan_modal'],
            (float) $sub['total_pembelian'],
            (float) $sub['total_penjualan'],
            (float) $sub['laba_rugi'],
            (float) $sub['setor_laba_mkl'],
            (float) $sub['setor_modal_mkl'],
            (float) $sub['pembulatan'],
            (float) $sub['last_saldo_akhir'],
            $sub['hari_aktif'].' hari aktif',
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

        $sheet->getStyle('A5:L5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0F6E56']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(26);

        if ($lastRow >= 6) {
            $sheet->getStyle("B6:K{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("A6:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("L6:L{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            foreach ($this->labaRugiRows as $rowIdx => $val) {
                if ($val > 0) {
                    $sheet->getStyle("G{$rowIdx}")->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE1F5EE']],
                        'font' => ['color' => ['argb' => 'FF0F6E56'], 'bold' => true],
                    ]);
                } elseif ($val < 0) {
                    $sheet->getStyle("G{$rowIdx}")->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEF2F2']],
                        'font' => ['color' => ['argb' => 'FF991B1B'], 'bold' => true],
                    ]);
                }
            }

            $sheet->getStyle("A{$lastRow}:L{$lastRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF085041']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE1F5EE']],
            ]);

            $sheet->getStyle("A5:L{$lastRow}")->applyFromArray([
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
