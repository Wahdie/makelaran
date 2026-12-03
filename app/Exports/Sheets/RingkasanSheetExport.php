<?php

namespace App\Exports\Sheets;

use App\Models\LaporanHarian;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RingkasanSheetExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    protected string $tanggal;

    public function __construct(string $tanggal)
    {
        $this->tanggal = $tanggal;
    }

    public function title(): string
    {
        return 'Ringkasan';
    }

    public function headings(): array
    {
        return [
            'Indikator Keuangan',
            'Nilai (Rp)',
        ];
    }

    public function array(): array
    {
        $laporan = LaporanHarian::where('tanggal', $this->tanggal)->first();

        if (! $laporan) {
            return [
                ['Status', 'Tidak ada data laporan untuk tanggal '.$this->tanggal],
            ];
        }

        $totalPembelian = $laporan->hitungTotalPembelian();
        $totalPenjualan = $laporan->hitungTotalPenjualan();
        $ringkasan = $laporan->hitungRingkasanDenganTotal($totalPembelian, $totalPenjualan);

        $labaPenjualan = $ringkasan['laba'];
        $rugiPenjualan = $ringkasan['rugi'];
        $saldoAkhir = $ringkasan['saldo_akhir'];

        return [
            ['Tanggal Laporan', $this->tanggal],
            ['Saldo Awal', $laporan->saldo_awal],
            ['Pinjam Modal Kasir', $laporan->pinjam_modal_kasir],
            ['Tambahan Modal', $laporan->tambahan_modal],
            ['Total Pembelian', $totalPembelian],
            ['Total Penjualan', $totalPenjualan],
            ['Laba Penjualan', $labaPenjualan],
            ['Rugi Penjualan', $rugiPenjualan],
            ['Setor Laba Makelar', $laporan->setor_laba_mkl],
            ['Setor Modal Makelar', $laporan->setor_modal_mkl],
            ['Pembulatan', $laporan->pembulatan],
            ['Saldo Akhir', $saldoAkhir],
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
            13 => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFE1F5EE'],
                ],
            ],
        ];
    }
}
