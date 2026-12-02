<?php

namespace App\Exports\Sheets;

use App\Models\NotaPenjualan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DetailPenjualanSheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    protected int $bulan;

    protected int $tahun;

    protected string $kodeToko;

    protected string $namaToko;

    protected ?string $tanggal = null;

    protected int $rowCount = 0;

    public function __construct(int $bulan, int $tahun, string $kodeToko, string $namaToko, ?string $tanggal = null)
    {
        $this->bulan = $bulan;
        $this->tahun = $tahun;
        $this->kodeToko = $kodeToko;
        $this->namaToko = $namaToko;
        $this->tanggal = $tanggal;
    }

    public function title(): string
    {
        return 'Detail Nota Penjualan';
    }

    public function array(): array
    {
        $namaBulanList = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $namaBulan = $namaBulanList[$this->bulan] ?? 'Bulan '.$this->bulan;

        $judul = $this->tanggal
            ? 'Laporan Makelaran — Detail Nota Penjualan Harian — '.Carbon::parse($this->tanggal)->translatedFormat('d F Y')
            : "Laporan Makelaran — Detail Nota Penjualan — {$namaBulan} {$this->tahun}";

        $rows = [
            [$judul],
            ["Toko: {$this->kodeToko} · {$this->namaToko}"],
            ['Diekspor: '.now()->format('d/m/Y H:i').' · Data hanya untuk toko ini'],
            [''],
            // Baris 5: Header kolom
            [
                'Tanggal',
                'Kode Nota',
                'Jumlah Item',
                'Total Nota (Rp)',
                'Status',
                'Approved Oleh',
                'Waktu Approve',
            ],
        ];

        // Filter: hanya nota dari toko yang login (via laporan_harian.kode_toko)
        $notas = NotaPenjualan::with(['laporanHarian', 'items'])
            ->whereHas('laporanHarian', function ($q) {
                $q->where('kode_toko', $this->kodeToko);
                if ($this->tanggal) {
                    $q->where('tanggal', $this->tanggal);
                } else {
                    $q->whereMonth('tanggal', $this->bulan)
                        ->whereYear('tanggal', $this->tahun);
                }
            })
            ->orderBy('id', 'asc')
            ->get();

        // Ambil nama approver dari db_wamb.user
        $approverIds = $notas->pluck('approved_by')->filter()->unique()->values();
        $approverNames = [];
        if ($approverIds->isNotEmpty()) {
            $approverNames = DB::connection('db_wamb')->table('user')
                ->whereIn('id', $approverIds)
                ->pluck('nama', 'id')
                ->toArray();
        }

        $sumItems = 0;
        $sumTotal = 0;

        foreach ($notas as $nota) {
            $itemCount = count($nota->items);
            $notaTotal = (float) $nota->items->sum('total');

            $sumItems += $itemCount;
            $sumTotal += $notaTotal;

            $tgl = $nota->laporanHarian?->tanggal ?? ($nota->created_at ? $nota->created_at->format('Y-m-d') : date('Y-m-d'));
            $statusStr = $nota->status === 'approved' ? 'Approved' : 'Pending';
            $approverStr = $approverNames[$nota->approved_by] ?? ($nota->approved_by ? ('User #'.$nota->approved_by) : '-');
            $waktuApproveStr = $nota->approved_at ? Carbon::parse($nota->approved_at)->format('d/m/Y H:i') : '-';

            $rows[] = [
                Carbon::parse($tgl)->format('d/m/Y'),
                $nota->kode_nota,
                $itemCount,
                $notaTotal,
                $statusStr,
                $approverStr,
                $waktuApproveStr,
            ];
        }

        // Baris TOTAL di akhir
        $rows[] = [
            'TOTAL',
            '',
            $sumItems,
            $sumTotal,
            '',
            '',
            '',
        ];

        $this->rowCount = count($rows);

        return $rows;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $lastRow = $this->rowCount;

        $sheet->freezePane('A6');

        // Style Baris 1: Judul
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        // Style Baris 2 & 3: Info
        $sheet->getStyle('A2:A3')->getFont()->setSize(10)->setColor(new Color('FF475569'));

        // Style Baris 5: Header Kolom
        $sheet->getStyle('A5:G5')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['argb' => 'FFFFFFFF'],
                'size' => 11,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF0F6E56'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(26);

        if ($lastRow >= 6) {
            // NumberFormat untuk Kolom D (Total Nota)
            $sheet->getStyle('D6:D'.$lastRow)
                ->getNumberFormat()
                ->setFormatCode('#,##0');

            // Alignment
            $sheet->getStyle('A6:B'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('C6:C'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('E6:G'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Style Baris TOTAL di akhir
            $sheet->getStyle('A'.$lastRow.':G'.$lastRow)->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFE1F5EE'],
                ],
            ]);
            $sheet->getStyle('A'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Borders
            $sheet->getStyle('A5:G'.$lastRow)->applyFromArray([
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
