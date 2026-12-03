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
 * Sheet terpadu lintas toko (semua toko terfilter x semua tanggal dalam periode)
 * lengkap dengan saldo berjalan per toko, subtotal per toko, dan Grand Total.
 */
class AdminRekapHarianLengkapSheet implements FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
{
    protected int $rowCount = 0;

    /** @var array<int, int> */
    protected array $subtotalRows = [];

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{stores: array<int, array<string, mixed>>, grand_total: array<string, float|int>}  $calendarData
     */
    public function __construct(
        protected array $filters,
        protected array $calendarData,
        protected string $exportedBy
    ) {}

    public function title(): string
    {
        return 'Rekap Harian Lengkap';
    }

    public function array(): array
    {
        $this->subtotalRows = [];
        $selectedAreas = $this->filters['areas'] ?? (! empty($this->filters['area']) ? [$this->filters['area']] : []);
        $areaLabel = ! empty($selectedAreas) ? implode(', ', $selectedAreas) : 'Semua Area';

        $rows = [
            ['REKAP HARIAN LENGKAP MAKELARAN LINTAS TOKO (FULL TANGGAL)'],
            ['Periode: '.($this->filters['periode_label'] ?? '-')." · Area: {$areaLabel} · Termasuk hari tanpa transaksi"],
            ['Diekspor: '.now()->format('d/m/Y H:i')." · Oleh: {$this->exportedBy}"],
            [''],
            [
                'Area',
                'Kode Toko',
                'Toko',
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

        foreach ($this->calendarData['stores'] as $storeBlock) {
            $store = $storeBlock['store'];
            $sub = $storeBlock['subtotal'];

            foreach ($storeBlock['days'] as $day) {
                $rows[] = [
                    $store['nama_area'],
                    $store['kode_toko'],
                    $store['store_call'],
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
            }

            $rows[] = [
                'SUBTOTAL '.$store['store_call'],
                $store['kode_toko'],
                $sub['hari_aktif'].' hari aktif / '.$sub['hari_tanpa_transaksi'].' kosong',
                '',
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
                '',
            ];
            $this->subtotalRows[] = count($rows);
        }

        $grand = $this->calendarData['grand_total'];
        $rows[] = [
            'GRAND TOTAL',
            '',
            $grand['store_count'].' toko ('.$grand['hari_aktif'].' hari aktif)',
            '',
            (float) $grand['first_saldo_awal'],
            (float) $grand['pinjam_modal_kasir'],
            (float) $grand['tambahan_modal'],
            (float) $grand['total_pembelian'],
            (float) $grand['total_penjualan'],
            (float) $grand['laba_rugi'],
            (float) $grand['setor_laba_mkl'],
            (float) $grand['setor_modal_mkl'],
            (float) $grand['pembulatan'],
            (float) $grand['last_saldo_akhir'],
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

        $sheet->getStyle('A5:O5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0F6E56']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(26);

        if ($lastRow >= 6) {
            $sheet->getStyle("E6:N{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("B6:B{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D6:D{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("O6:O{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            foreach ($this->subtotalRows as $subRow) {
                $sheet->getStyle("A{$subRow}:O{$subRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']],
                ]);
            }

            $sheet->getStyle("A{$lastRow}:O{$lastRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF085041']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE1F5EE']],
            ]);

            $sheet->getStyle("A5:O{$lastRow}")->applyFromArray([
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
