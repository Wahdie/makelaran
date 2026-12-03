<?php

namespace App\Exports;

use App\Exports\Sheets\DetailItemPenjualanSheet;
use App\Exports\Sheets\DetailPembelianSheet;
use App\Exports\Sheets\DetailPenjualanSheet;
use App\Exports\Sheets\FormatDesktopHarianSheet;
use App\Exports\Sheets\RekapHarianSheet;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class LaporanMakelaranExport implements Export, WithMultipleSheets
{
    use Exportable;

    protected int $bulan;

    protected int $tahun;

    protected string $kodeToko;

    protected string $namaToko;

    protected string $namaTokoLengkap;

    protected ?string $tanggal = null;

    protected bool $isDaily = false;

    public function __construct(
        string|Carbon|int $dateOrMonth,
        ?int $tahun = null,
        ?string $kodeToko = null,
        ?string $tanggal = null,
        ?string $namaToko = null,
        ?string $namaTokoLengkap = null
    ) {
        // Filter per toko — WAJIB: session('kode_toko') atau parameter eksplisit
        $resolvedKodeToko = $kodeToko ?: session('kode_toko') ?: Auth::guard('makelaran')->user()?->kode_toko;

        if (empty($resolvedKodeToko)) {
            throw new \Exception('Akses ditolak: Kode toko tidak ditemukan dalam session.');
        }

        $this->kodeToko = (string) $resolvedKodeToko;

        if ($tanggal !== null) {
            $this->tanggal = Carbon::parse($tanggal)->format('Y-m-d');
            $this->isDaily = true;
            $c = Carbon::parse($this->tanggal);
            $this->bulan = (int) $c->month;
            $this->tahun = (int) $c->year;
        } elseif (is_numeric($dateOrMonth) && $tahun !== null) {
            $this->bulan = (int) $dateOrMonth;
            $this->tahun = (int) $tahun;
            $this->isDaily = false;
        } else {
            $c = is_string($dateOrMonth) ? Carbon::parse($dateOrMonth) : $dateOrMonth;
            $this->bulan = (int) $c->month;
            $this->tahun = (int) $c->year;
            // Jika format string adalah Y-m-d (misal: '2026-11-25'), jadikan ekspor harian
            if (is_string($dateOrMonth) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($dateOrMonth))) {
                $this->tanggal = trim($dateOrMonth);
                $this->isDaily = true;
            }
        }

        $this->namaToko = $namaToko
            ?? session('store_call')
            ?? Auth::guard('makelaran')->user()?->store_call
            ?? ('Toko '.$this->kodeToko);

        $this->namaTokoLengkap = $namaTokoLengkap
            ?? session('nama_toko')
            ?? Auth::guard('makelaran')->user()?->nama_toko
            ?? $this->namaToko;
    }

    public function sheets(): array
    {
        $sheets = [];

        // Sheet pertama khusus ekspor harian: Laporan Harian (ringkas 1 tabel + detail)
        if ($this->isDaily && $this->tanggal !== null) {
            $sheets[] = new FormatDesktopHarianSheet($this->tanggal, $this->kodeToko, $this->namaTokoLengkap);
        }

        $sheets[] = new RekapHarianSheet($this->bulan, $this->tahun, $this->kodeToko, $this->namaToko, $this->tanggal);
        $sheets[] = new DetailPembelianSheet($this->bulan, $this->tahun, $this->kodeToko, $this->namaToko, $this->tanggal);
        $sheets[] = new DetailPenjualanSheet($this->bulan, $this->tahun, $this->kodeToko, $this->namaToko, $this->tanggal);
        $sheets[] = new DetailItemPenjualanSheet($this->bulan, $this->tahun, $this->kodeToko, $this->namaToko, $this->tanggal);

        return $sheets;
    }
}
