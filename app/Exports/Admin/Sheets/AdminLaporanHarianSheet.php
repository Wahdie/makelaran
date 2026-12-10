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

class AdminLaporanHarianSheet implements FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
{
    protected int $rowCount = 0;

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{rows: array<int, array<string, mixed>>, totals: array<string, float|int>, laporan_ids: array<int, int>}  $laporanData
     */
    public function __construct(
        protected array $filters,
        protected array $laporanData,
        protected string $exportedBy
    ) {}

    public function title(): string
    {
        return 'Laporan Harian';
    }

    public function array(): array
    {
        $selectedAreas = $this->filters['areas'] ?? (! empty($this->filters['area']) ? [$this->filters['area']] : []);
        $areaLabel = ! empty($selectedAreas) ? implode(', ', $selectedAreas) : 'Semua Area';

        $rows = [
            ['DAFTAR LAPORAN HARIAN MAKELARAN LINTAS TOKO'],
            ['Periode: '.($this->filters['periode_label'] ?? '-')." · Area: {$areaLabel}"],
            ['Diekspor: '.now()->format('d/m/Y H:i')." · Oleh: {$this->exportedBy}"],
            [''],
            [
                'Tanggal',
                'Area',
                'Kode Toko',
                'Toko',
                'Saldo Awal (Rp)',
                'Pinjam Kasir (Rp)',
                'Tambahan Modal (Rp)',
                'Pembelian (Rp)',
                'Penjualan (Rp)',
                'Laba/Rugi (Rp)',
                'Setor Laba (Rp)',
                'Setor Modal (Rp)',
                'Pembulatan (Rp)',
                'Saldo Akhir (Rp)',
                'Status',
                'Penutup',
                'Kode Laporan',
            ],
        ];

        foreach ($this->laporanData['rows'] as $item) {
            $rows[] = [
                $item['tanggal_formatted'],
                $item['nama_area'],
                $item['kode_toko'],
                $item['store_call'],
                (float) $item['saldo_awal'],
                (float) $item['pinjam_modal_kasir'],
                (float) $item['tambahan_modal'],
                (float) $item['total_pembelian'],
                (float) $item['total_penjualan'],
                (float) $item['laba_rugi'],
                (float) $item['setor_laba_mkl'],
                (float) $item['setor_modal_mkl'],
                (float) $item['pembulatan'],
                (float) $item['saldo_akhir'],
                ! empty($item['is_hq_approved']) ? 'Laporan Selesai' : ($item['status'] === 'closed' ? 'Tutup Laporan' : 'Open'),
                $item['closed_by_name'] ?: '-',
                $item['kode'] ?: '-',
            ];
        }

        $tot = $this->laporanData['totals'];
        $rows[] = [
            'TOTAL',
            '',
            '',
            $tot['count'].' laporan',
            '',
            (float) $tot['pinjam_modal_kasir'],
            (float) $tot['tambahan_modal'],
            (float) $tot['total_pembelian'],
            (float) $tot['total_penjualan'],
            (float) $tot['laba_rugi'],
            (float) $tot['setor_laba_mkl'],
            (float) $tot['setor_modal_mkl'],
            (float) $tot['pembulatan'],
            '',
            '',
            $tot['jumlah_nota'].' nota',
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

        $sheet->getStyle('A5:Q5')->applyFromArray([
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
            $sheet->getStyle("A6:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C6:C{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("O6:O{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("Q6:Q{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle("A{$lastRow}:Q{$lastRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF085041']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE1F5EE']],
            ]);

            $sheet->getStyle("A5:Q{$lastRow}")->applyFromArray([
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
