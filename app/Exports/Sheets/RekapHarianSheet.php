<?php

namespace App\Exports\Sheets;

use App\Http\Controllers\HarianController;
use App\Models\LaporanHarian;
use App\Models\Pembelian;
use App\Services\LaporanSyncService;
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

class RekapHarianSheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    protected int $bulan;

    protected int $tahun;

    protected string $kodeToko;

    protected string $namaToko;

    protected ?string $tanggal = null;

    protected int $rowCount = 0;

    protected array $labaRugiRows = [];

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
        return 'Rekap Harian';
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
            ? 'Laporan Makelaran — Harian — '.Carbon::parse($this->tanggal)->translatedFormat('d F Y')
            : "Laporan Makelaran — {$namaBulan} {$this->tahun}";

        // Header info sebelum data (Baris 1 - 4)
        $rows = [
            [$judul],
            ["Toko: {$this->kodeToko} · {$this->namaToko}"],
            ['Diekspor: '.now()->format('d/m/Y H:i').' · Data hanya untuk toko ini'],
            [''],
            // Baris 5: Header kolom dengan prefix (Rp)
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
            ],
        ];

        if ($this->tanggal) {
            $laporans = LaporanHarian::where('kode_toko', $this->kodeToko)
                ->where('tanggal', $this->tanggal)
                ->get();
            $lapIds = $laporans->pluck('id')->all();

            $pembelianSums = ! empty($lapIds) ? Pembelian::whereIn('laporan_harian_id', $lapIds)
                ->groupBy('laporan_harian_id')
                ->selectRaw('laporan_harian_id, SUM(harga_total) as total')
                ->pluck('total', 'laporan_harian_id')
                ->all() : [];

            $penjualanSums = ! empty($lapIds) ? DB::connection('db_makelaran')
                ->table('nota_item')
                ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
                ->whereIn('nota_penjualan.laporan_harian_id', $lapIds)
                ->groupBy('nota_penjualan.laporan_harian_id')
                ->selectRaw('nota_penjualan.laporan_harian_id, SUM(nota_item.total) as total')
                ->pluck('total', 'laporan_harian_id')
                ->all() : [];

            $sumPinjamKasir = 0;
            $sumTambahanModal = 0;
            $sumTotalBeli = 0;
            $sumTotalJual = 0;
            $sumLabaRugi = 0;
            $sumSetorLaba = 0;
            $sumSetorModal = 0;
            $sumPembulatan = 0;
            $firstSaldoAwal = $laporans->first() ? (float) $laporans->first()->saldo_awal : 0;
            $lastSaldoAkhir = $firstSaldoAwal;

            $currentRow = 6;
            $this->labaRugiRows = [];

            foreach ($laporans as $lap) {
                $beli = (float) ($pembelianSums[$lap->id] ?? 0);
                $jual = (float) ($penjualanSums[$lap->id] ?? 0);

                $labaRugi = $jual - $beli;
                $laba = max(0, $labaRugi);
                $rugi = max(0, -$labaRugi);

                $saldoAkhir = (float) $lap->saldo_awal
                    + (float) $lap->tambahan_modal
                    + (float) $lap->pinjam_modal_kasir
                    + $laba
                    - $rugi
                    - (float) $lap->setor_laba_mkl
                    - (float) $lap->setor_modal_mkl
                    + (float) $lap->pembulatan;

                $sumPinjamKasir += (float) $lap->pinjam_modal_kasir;
                $sumTambahanModal += (float) $lap->tambahan_modal;
                $sumTotalBeli += $beli;
                $sumTotalJual += $jual;
                $sumLabaRugi += $labaRugi;
                $sumSetorLaba += (float) $lap->setor_laba_mkl;
                $sumSetorModal += (float) $lap->setor_modal_mkl;
                $sumPembulatan += (float) $lap->pembulatan;
                $lastSaldoAkhir = $saldoAkhir;

                $this->labaRugiRows[$currentRow] = $labaRugi;

                $rows[] = [
                    Carbon::parse($lap->tanggal)->format('d/m/Y'),
                    (float) $lap->saldo_awal,
                    (float) $lap->pinjam_modal_kasir,
                    (float) $lap->tambahan_modal,
                    $beli,
                    $jual,
                    $labaRugi,
                    (float) $lap->setor_laba_mkl,
                    (float) $lap->setor_modal_mkl,
                    (float) $lap->pembulatan,
                    $saldoAkhir,
                ];
                $currentRow++;
            }

            $rows[] = [
                'TOTAL',
                $firstSaldoAwal,
                $sumPinjamKasir,
                $sumTambahanModal,
                $sumTotalBeli,
                $sumTotalJual,
                $sumLabaRugi,
                $sumSetorLaba,
                $sumSetorModal,
                $sumPembulatan,
                $lastSaldoAkhir,
            ];
        } else {
            // Rekap Bulanan: sertakan semua tanggal hingga batas maksimum (termasuk hari tanpa transaksi)
            LaporanSyncService::syncMonthlyRecords($this->tahun, $this->bulan, $this->kodeToko);

            $startDate = Carbon::createFromDate($this->tahun, $this->bulan, 1)->startOfMonth();
            $endDate = Carbon::createFromDate($this->tahun, $this->bulan, 1)->endOfMonth();
            $today = Carbon::today();
            $maxDate = ($this->tahun === (int) $today->year && $this->bulan === (int) $today->month)
                ? $today
                : $endDate;

            $laporanList = LaporanHarian::whereBetween('tanggal', [$startDate->format('Y-m-d'), $maxDate->format('Y-m-d')])
                ->where('kode_toko', $this->kodeToko)
                ->get()
                ->keyBy(fn ($item) => is_string($item->tanggal) ? $item->tanggal : $item->tanggal->format('Y-m-d'));

            $lastPrevLaporan = LaporanHarian::where('tanggal', '<', $startDate->format('Y-m-d'))
                ->where('kode_toko', $this->kodeToko)
                ->orderByDesc('tanggal')
                ->first();

            $runningSaldo = $lastPrevLaporan ? HarianController::calculateSaldoAkhir($lastPrevLaporan) : 0;
            if (! $lastPrevLaporan && $laporanList->isNotEmpty()) {
                $runningSaldo = (float) $laporanList->sortBy('tanggal')->first()->saldo_awal;
            }

            $lapIds = $laporanList->pluck('id')->filter()->all();

            $pembelianSums = ! empty($lapIds) ? Pembelian::whereIn('laporan_harian_id', $lapIds)
                ->groupBy('laporan_harian_id')
                ->selectRaw('laporan_harian_id, SUM(harga_total) as total')
                ->pluck('total', 'laporan_harian_id')
                ->all() : [];

            $penjualanSums = ! empty($lapIds) ? DB::connection('db_makelaran')
                ->table('nota_item')
                ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
                ->whereIn('nota_penjualan.laporan_harian_id', $lapIds)
                ->groupBy('nota_penjualan.laporan_harian_id')
                ->selectRaw('nota_penjualan.laporan_harian_id, SUM(nota_item.total) as total')
                ->pluck('total', 'laporan_harian_id')
                ->all() : [];

            $sumPinjamKasir = 0;
            $sumTambahanModal = 0;
            $sumTotalBeli = 0;
            $sumTotalJual = 0;
            $sumLabaRugi = 0;
            $sumSetorLaba = 0;
            $sumSetorModal = 0;
            $sumPembulatan = 0;
            $firstSaldoAwal = $runningSaldo;
            $lastSaldoAkhir = $runningSaldo;

            $currentRow = 6;
            $this->labaRugiRows = [];
            $currentDate = $startDate->copy();

            while ($currentDate->lte($maxDate)) {
                $tglStr = $currentDate->format('Y-m-d');
                $lap = $laporanList->get($tglStr);

                if ($lap) {
                    $beli = (float) ($pembelianSums[$lap->id] ?? 0);
                    $jual = (float) ($penjualanSums[$lap->id] ?? 0);

                    $labaRugi = $jual - $beli;
                    $laba = max(0, $labaRugi);
                    $rugi = max(0, -$labaRugi);

                    $saldoAwal = (float) $lap->saldo_awal;
                    $saldoAkhir = $saldoAwal
                        + (float) $lap->tambahan_modal
                        + (float) $lap->pinjam_modal_kasir
                        + $laba
                        - $rugi
                        - (float) $lap->setor_laba_mkl
                        - (float) $lap->setor_modal_mkl
                        + (float) $lap->pembulatan;

                    $runningSaldo = $saldoAkhir;

                    $sumPinjamKasir += (float) $lap->pinjam_modal_kasir;
                    $sumTambahanModal += (float) $lap->tambahan_modal;
                    $sumTotalBeli += $beli;
                    $sumTotalJual += $jual;
                    $sumLabaRugi += $labaRugi;
                    $sumSetorLaba += (float) $lap->setor_laba_mkl;
                    $sumSetorModal += (float) $lap->setor_modal_mkl;
                    $sumPembulatan += (float) $lap->pembulatan;
                    $lastSaldoAkhir = $saldoAkhir;

                    $this->labaRugiRows[$currentRow] = $labaRugi;

                    $rows[] = [
                        $currentDate->format('d/m/Y'),
                        $saldoAwal,
                        (float) $lap->pinjam_modal_kasir,
                        (float) $lap->tambahan_modal,
                        $beli,
                        $jual,
                        $labaRugi,
                        (float) $lap->setor_laba_mkl,
                        (float) $lap->setor_modal_mkl,
                        (float) $lap->pembulatan,
                        $saldoAkhir,
                    ];
                } else {
                    $saldoAwal = $runningSaldo;
                    $saldoAkhir = $runningSaldo;
                    $this->labaRugiRows[$currentRow] = 0;

                    $rows[] = [
                        $currentDate->format('d/m/Y'),
                        $saldoAwal,
                        0.0,
                        0.0,
                        0.0,
                        0.0,
                        0.0,
                        0.0,
                        0.0,
                        0.0,
                        $saldoAkhir,
                    ];
                }

                $currentRow++;
                $currentDate->addDay();
            }

            $rows[] = [
                'TOTAL',
                $firstSaldoAwal,
                $sumPinjamKasir,
                $sumTambahanModal,
                $sumTotalBeli,
                $sumTotalJual,
                $sumLabaRugi,
                $sumSetorLaba,
                $sumSetorModal,
                $sumPembulatan,
                $lastSaldoAkhir,
            ];
        }

        $this->rowCount = count($rows);

        return $rows;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $lastRow = $this->rowCount;

        // Freeze baris header kolom (Row 5 tetap terlihat saat scroll)
        $sheet->freezePane('A6');

        // Style Baris 1: Judul
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        // Style Baris 2 & 3: Info Toko & Waktu Ekspor
        $sheet->getStyle('A2:A3')->getFont()->setSize(10)->setColor(new Color('FF475569'));

        // Style Baris 5: Header Kolom
        $sheet->getStyle('A5:K5')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['argb' => 'FFFFFFFF'],
                'size' => 11,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF0F6E56'], // Teal Brand
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(26);

        // Format Angka Nominal: Kolom B sampai K baris 6 sampai $lastRow
        if ($lastRow >= 6) {
            $sheet->getStyle('B6:K'.$lastRow)
                ->getNumberFormat()
                ->setFormatCode('#,##0');

            // Alignment kolom tanggal di tengah
            $sheet->getStyle('A6:A'.$lastRow)
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Styling baris data & warna khusus laba/rugi (Kolom G)
            foreach ($this->labaRugiRows as $rowIdx => $labaRugiVal) {
                if ($labaRugiVal > 0) {
                    // Nilai positif = laba (hijau #E1F5EE)
                    $sheet->getStyle('G'.$rowIdx)->applyFromArray([
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FFE1F5EE'],
                        ],
                        'font' => [
                            'color' => ['argb' => 'FF0F6E56'],
                            'bold' => true,
                        ],
                    ]);
                } elseif ($labaRugiVal < 0) {
                    // Nilai negatif = rugi (merah #FEF2F2)
                    $sheet->getStyle('G'.$rowIdx)->applyFromArray([
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['argb' => 'FFFEF2F2'],
                        ],
                        'font' => [
                            'color' => ['argb' => 'FF991B1B'],
                            'bold' => true,
                        ],
                    ]);
                }
            }

            // Style Baris TOTAL di akhir (bold, background #E1F5EE)
            $sheet->getStyle('A'.$lastRow.':K'.$lastRow)->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFE1F5EE'],
                ],
            ]);
            $sheet->getStyle('A'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Borders untuk seluruh tabel A5:K{$lastRow}
            $sheet->getStyle('A5:K'.$lastRow)->applyFromArray([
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
