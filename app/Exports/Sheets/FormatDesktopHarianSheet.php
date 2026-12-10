<?php

namespace App\Exports\Sheets;

use App\Models\LaporanHarian;
use App\Models\Pembelian;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;


/// Sheet awal yang disesuaikan dengan laporan excel pada app desktop sebelumnya.
class FormatDesktopHarianSheet implements FromArray, WithStrictNullComparison, WithStyles, WithTitle
{
    protected string $tanggal;

    protected string $kodeToko;

    protected string $namaToko;

    protected array $boldRows = [];

    protected array $currencyRowsColB = [];

    protected ?int $totalPembelianRow = null;

    protected array $pembelianDetailRows = [];

    protected ?int $totalPenjualanRow = null;

    protected array $notaDetailRows = [];

    protected array $itemDetailRows = [];

    protected ?int $saldoAkhirRow = null;

    protected ?int $totalLabaRugiBulananRow = null;

    protected int $tableStartRow = 6;

    protected int $tableEndRow = 6;

    protected int $maxColALength = 36;

    protected int $maxColBLength = 24;

    public function __construct(string $tanggal, string $kodeToko, string $namaToko)
    {
        $this->tanggal = Carbon::parse($tanggal)->format('Y-m-d');
        $this->kodeToko = $kodeToko;
        $this->namaToko = $namaToko;
    }

    public function title(): string
    {
        return 'Laporan Harian';
    }

    public function array(): array
    {
        // Reset penanda baris styling agar aman bila dipanggil berulang
        $this->boldRows = [];
        $this->currencyRowsColB = [];
        $this->totalPembelianRow = null;
        $this->pembelianDetailRows = [];
        $this->totalPenjualanRow = null;
        $this->notaDetailRows = [];
        $this->itemDetailRows = [];
        $this->saldoAkhirRow = null;
        $this->totalLabaRugiBulananRow = null;
        $this->maxColALength = 36;
        $this->maxColBLength = 24;

        $laporan = LaporanHarian::with(['pembelian', 'notaPenjualan.items'])
            ->where('kode_toko', $this->kodeToko)
            ->where('tanggal', $this->tanggal)
            ->first();

        if ($laporan) {
            $saldoAwal = (float) $laporan->saldo_awal;
            $pinjamModal = (float) $laporan->pinjam_modal_kasir;
            $tambahanModal = (float) $laporan->tambahan_modal;
            $setorLaba = (float) $laporan->setor_laba_mkl;
            $setorModal = (float) $laporan->setor_modal_mkl;
            $pembulatan = (float) $laporan->pembulatan;
            $pembelianList = $laporan->pembelian;
            $notaList = $laporan->notaPenjualan;
        } else {
            $prevLaporan = LaporanHarian::where('kode_toko', $this->kodeToko)
                ->where('tanggal', '<', $this->tanggal)
                ->orderByDesc('tanggal')
                ->first();

            $saldoAwal = $prevLaporan ? $prevLaporan->hitungSaldoAkhir() : 0.0;
            $pinjamModal = 0.0;
            $tambahanModal = 0.0;
            $setorLaba = 0.0;
            $setorModal = 0.0;
            $pembulatan = 0.0;
            $pembelianList = collect();
            $notaList = collect();
        }

        $totalPembelian = (float) $pembelianList->sum('harga_total');
        $totalPenjualan = (float) $notaList->sum(fn ($nota) => (float) $nota->items->sum('total'));

        $ringkasan = $laporan
            ? $laporan->hitungRingkasanDenganTotal($totalPembelian, $totalPenjualan)
            : LaporanHarian::hitungRingkasanDariKomponen(
                $saldoAwal,
                $pinjamModal,
                $tambahanModal,
                $totalPembelian,
                $totalPenjualan,
                $setorLaba,
                $setorModal,
                $pembulatan
            );

        $labaPenjualan = $ringkasan['laba'];
        $rugiPenjualan = $ringkasan['rugi'];
        $saldoAkhir = $ringkasan['saldo_akhir'];

        // Akumulasi Total Laba/Rugi Bulanan (dari awal bulan hingga tanggal laporan)
        $startOfMonth = Carbon::parse($this->tanggal)->startOfMonth()->format('Y-m-d');
        $bulanLapIds = LaporanHarian::where('kode_toko', $this->kodeToko)
            ->whereBetween('tanggal', [$startOfMonth, $this->tanggal])
            ->pluck('id')
            ->all();

        $beliBulan = ! empty($bulanLapIds)
            ? (float) Pembelian::whereIn('laporan_harian_id', $bulanLapIds)->sum('harga_total')
            : 0.0;

        $jualBulan = ! empty($bulanLapIds)
            ? (float) DB::connection('db_makelaran')
                ->table('nota_item')
                ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
                ->whereIn('nota_penjualan.laporan_harian_id', $bulanLapIds)
                ->sum('nota_item.total')
            : 0.0;

        $totalLabaRugiBulanan = $jualBulan - $beliBulan;

        // Nama petugas tanda tangan (Kasir & Kepala Toko / Deputi)
        $namaKasir = $laporan?->kasir_verified_name
            ?: $notaList->pluck('kasir')->filter()->first()
            ?: '-';

        $namaKepalaToko = $laporan?->closed_by_name
            ?: $notaList->pluck('kepala_toko')->filter()->first()
            ?: '-';

        $rows = [];
        $pushRow = function (array $row, bool $isBold = false, bool $isCurrencyColB = false, int $extraIndentChars = 0) use (&$rows): int {
            $rows[] = $row;
            $rowNumber = count($rows);

            if (isset($row[0])) {
                $this->maxColALength = max($this->maxColALength, mb_strlen((string) $row[0]) + $extraIndentChars);
            }
            if (isset($row[1])) {
                $colBText = is_numeric($row[1])
                    ? number_format((float) $row[1], 0, ',', '.')
                    : (string) $row[1];
                $this->maxColBLength = max($this->maxColBLength, mb_strlen($colBText));
            }

            if ($isBold) {
                $this->boldRows[] = $rowNumber;
            }
            if ($isCurrencyColB) {
                $this->currencyRowsColB[] = $rowNumber;
            }

            return $rowNumber;
        };

        // =====================================================================
        // SATU TABEL TERPADU 2 KOLOM (A & B) FORMAT DESKTOP + DETAIL RINGKAS
        // =====================================================================
        $pushRow(['LAPORAN MAKELARAN', ''], true);
        $pushRow(['', '']);
        $pushRow(['Tanggal', $this->tanggal]);
        $pushRow(['Kode Laporan', $laporan?->kode ?: '-']);
        $pushRow(['Toko', "{$this->kodeToko} - {$this->namaToko}"]);
        $pushRow(['', '']);

        $this->tableStartRow = $pushRow(['Saldo Awal', $saldoAwal], false, true);
        $pushRow(['Pinjam Modal Kasir', $pinjamModal], false, true);
        $pushRow(['Tambahan Modal', $tambahanModal], false, true);

        // Total Pembelian + rincian supplier langsung di bawahnya (Level 1)
        $this->totalPembelianRow = $pushRow(['Total Pembelian', $totalPembelian], true, true);

        if ($pembelianList->isEmpty()) {
            $this->pembelianDetailRows[] = $pushRow(['- Tidak ada pembelian', 0], false, true, 6);
        } else {
            foreach ($pembelianList as $pembelian) {
                $ket = trim((string) ($pembelian->keterangan ?? ''));
                $label = $ket !== ''
                    ? "• {$pembelian->nama_supplier} ({$ket})"
                    : "• {$pembelian->nama_supplier}";

                $this->pembelianDetailRows[] = $pushRow([$label, (float) $pembelian->harga_total], false, true, 6);
            }
        }

        // Total Penjualan + rincian nota (Level 1) & item barang (Level 2) langsung di bawahnya
        $this->totalPenjualanRow = $pushRow(['Total Penjualan', $totalPenjualan], true, true);

        if ($notaList->isEmpty()) {
            $this->notaDetailRows[] = $pushRow(['- Tidak ada penjualan', 0], false, true, 6);
        } else {
            foreach ($notaList as $nota) {
                $notaTotal = (float) $nota->items->sum('total');
                $this->notaDetailRows[] = $pushRow(["• {$nota->kode_nota}", $notaTotal], false, true, 6);

                foreach ($nota->items->values() as $idx => $item) {
                    $prefix = $idx < 26 ? chr(97 + $idx).'.' : ($idx + 1).'.';
                    $qtyStr = rtrim(rtrim(number_format((float) $item->qty, 2, ',', '.'), '0'), ',');
                    $hargaStr = number_format((float) $item->harga_satuan, 0, ',', '.');
                    $itemLabel = "{$prefix} {$item->display_nama} ({$qtyStr} x {$hargaStr})";

                    $this->itemDetailRows[] = $pushRow([$itemLabel, (float) $item->total], false, true, 12);
                }
            }
        }

        $pushRow(['Setor Laba Makelaran', $setorLaba], false, true);
        $pushRow(['Setor Modal Makelaran', $setorModal], false, true);
        $pushRow(['Pembulatan', $pembulatan], false, true);

        $this->saldoAkhirRow = $pushRow(['Saldo Akhir', $saldoAkhir], true, true);

        $pushRow(['Laba Penjualan Makelaran', $labaPenjualan], false, true);
        $pushRow(['Rugi Penjualan Makelaran', $rugiPenjualan], false, true);
        $this->totalLabaRugiBulananRow = $pushRow(['Total Laba/Rugi Bulanan', $totalLabaRugiBulanan], true, true);
        $this->tableEndRow = $this->totalLabaRugiBulananRow;

        $pushRow(['', '']);

        // Tanda Tangan
        $pushRow(['Kasir', 'Kepala Toko/Deputi'], true);
        $pushRow(['', '']);
        $pushRow(['', '']);
        $pushRow([$namaKasir, $namaKepalaToko]);

        return $rows;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        // Atur lebar kolom A & B dengan buffer ekstra agar teks ber-indent tidak terpotong
        $sheet->getColumnDimension('A')->setWidth(min(80, max(38, $this->maxColALength + 4)));
        $sheet->getColumnDimension('B')->setWidth(min(50, max(28, $this->maxColBLength + 6)));

        // Judul utama LAPORAN MAKELARAN
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF0F6E56']],
        ]);

        // Border rapi untuk satu tabel utama 2 kolom (A:B)
        $sheet->getStyle("A{$this->tableStartRow}:B{$this->tableEndRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFE2E8F0']],
                'outline' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF0F6E56']],
            ],
        ]);

        // Baris bold
        foreach ($this->boldRows as $rowNum) {
            $sheet->getStyle("A{$rowNum}:B{$rowNum}")->getFont()->setBold(true);
        }

        // Format angka ribuan pada Kolom B
        foreach ($this->currencyRowsColB as $rowNum) {
            $sheet->getStyle("B{$rowNum}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("B{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        // Highlight baris Total Pembelian
        if ($this->totalPembelianRow) {
            $r = $this->totalPembelianRow;
            $sheet->getStyle("A{$r}:B{$r}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF0F6E56'],
                ],
            ]);
        }

        // Level 1: Rincian Pembelian (indent 2, latar abu-abu sangat lembut, font sedikit lebih kecil)
        foreach ($this->pembelianDetailRows as $r) {
            $sheet->getStyle("A{$r}:B{$r}")->applyFromArray([
                'font' => ['size' => 9.5, 'color' => ['argb' => 'FF475569']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFF8FAFC'],
                ],
            ]);
            $sheet->getStyle("A{$r}")->getAlignment()->setIndent(2);
        }

        // Highlight baris Total Penjualan
        if ($this->totalPenjualanRow) {
            $r = $this->totalPenjualanRow;
            $sheet->getStyle("A{$r}:B{$r}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF0F6E56'],
                ],
            ]);
        }

        // Level 1: Kode Nota Penjualan (indent 2, semi-tegas)
        foreach ($this->notaDetailRows as $r) {
            $sheet->getStyle("A{$r}:B{$r}")->applyFromArray([
                'font' => ['size' => 9.5, 'bold' => true, 'color' => ['argb' => 'FF334155']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFF8FAFC'],
                ],
            ]);
            $sheet->getStyle("A{$r}")->getAlignment()->setIndent(2);
        }

        // Level 2: Detail Item Penjualan (indent 5, italic, abu-abu lembut, 9pt agar sangat jelas hanya detail)
        foreach ($this->itemDetailRows as $r) {
            $sheet->getStyle("A{$r}:B{$r}")->applyFromArray([
                'font' => ['size' => 9, 'italic' => true, 'color' => ['argb' => 'FF64748B']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFFCFDFF'],
                ],
            ]);
            $sheet->getStyle("A{$r}")->getAlignment()->setIndent(5);
        }

        // Highlight Saldo Akhir
        if ($this->saldoAkhirRow) {
            $r = $this->saldoAkhirRow;
            $sheet->getStyle("A{$r}:B{$r}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF085041']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFE1F5EE'],
                ],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF0F6E56']],
                    'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['argb' => 'FF0F6E56']],
                ],
            ]);
        }

        // Highlight Total Laba/Rugi Bulanan
        if ($this->totalLabaRugiBulananRow) {
            $r = $this->totalLabaRugiBulananRow;
            $sheet->getStyle("A{$r}:B{$r}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF085041']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFF0FDF4'],
                ],
            ]);
        }

        return null;
    }
}
