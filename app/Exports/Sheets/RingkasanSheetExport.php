<?php

namespace App\Exports\Sheets;

use App\Models\LaporanHarian;
use Illuminate\Support\Facades\DB;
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

        $totalPembelian = (float) $laporan->pembelian()->sum('harga_total');
        $totalPenjualan = (float) DB::connection('db_makelaran')
            ->table('nota_item')
            ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
            ->where('nota_penjualan.laporan_harian_id', $laporan->id)
            ->sum('nota_item.total');

        $labaRugi = $totalPenjualan - $totalPembelian;
        $labaPenjualan = max(0, $labaRugi);
        $rugiPenjualan = max(0, -$labaRugi);

        $saldoAkhir = (float) $laporan->saldo_awal
            + (float) $laporan->tambahan_modal
            + (float) $laporan->pinjam_modal_kasir
            + $labaPenjualan
            - $rugiPenjualan
            - (float) $laporan->setor_laba_mkl
            - (float) $laporan->setor_modal_mkl
            + (float) $laporan->pembulatan;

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
