<?php

namespace App\Http\Controllers;

use App\Exports\LaporanMakelaranExport;
use App\Services\RiwayatBulananService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class RiwayatController extends Controller
{
    public function __construct(
        protected RiwayatBulananService $riwayatBulananService
    ) {}

    /**
     * Hitung ringkasan data bulanan per toko memakai service bersama RiwayatBulananService.
     */
    protected function getMonthlyData(int $tahun, int $bulan, ?string $kodeToko, $user = null): array
    {
        if (! $kodeToko) {
            abort(403, 'Akses ditolak: Kode toko tidak ditemukan.');
        }

        $namaToko = session('nama_toko')
            ?? $user?->nama_toko
            ?? ('Toko '.$kodeToko);

        return $this->riwayatBulananService->getMonthlyData(
            $tahun,
            $bulan,
            $kodeToko,
            $namaToko,
            $user?->id ? (int) $user->id : null,
            false,
            true
        );
    }

    /**
     * Display report history and monthly summary list.
     */
    public function index(Request $request)
    {
        $user = Auth::guard('makelaran')->user();
        $kodeToko = session('kode_toko') ?? $user?->kode_toko;

        $bulan = (int) $request->query('bulan', date('m'));
        $tahun = (int) $request->query('tahun', date('Y'));

        $data = $this->getMonthlyData($tahun, $bulan, $kodeToko, $user);

        return view('riwayat.index', $data);
    }

    /**
     * Print view: Cetak rekapitulasi transaksi satu bulan (A4 Landscape rapi).
     */
    public function print(Request $request)
    {
        $user = Auth::guard('makelaran')->user();
        $kodeToko = session('kode_toko') ?? $user?->kode_toko;

        $bulan = (int) $request->query('bulan', date('m'));
        $tahun = (int) $request->query('tahun', date('Y'));

        $data = $this->getMonthlyData($tahun, $bulan, $kodeToko, $user);
        $data['userNama'] = $user?->username ?? 'Petugas Toko';

        return view('riwayat.print', $data);
    }

    /**
     * Export seluruh transaksi satu bulan ke Excel.
     */
    public function exportBulanan(Request $request)
    {
        $user = Auth::guard('makelaran')->user();
        $kodeToko = session('kode_toko') ?? $user?->kode_toko;

        if (! $kodeToko) {
            abort(403, 'Akses ditolak: Kode toko tidak ditemukan.');
        }

        $bulan = (int) $request->query('bulan', date('m'));
        $tahun = (int) $request->query('tahun', date('Y'));

        $bulanPad = str_pad((string) $bulan, 2, '0', STR_PAD_LEFT);
        $filename = "Laporan_Makelaran_Bulanan_{$tahun}_{$bulanPad}.xlsx";

        return Excel::download(new LaporanMakelaranExport($bulan, $tahun, $kodeToko), $filename);
    }

    /**
     * Export daily report to Excel with 5 sheets and store filtering.
     */
    public function exportHarian($tanggal)
    {
        $cleanCarbon = Carbon::parse($tanggal);
        if ($cleanCarbon->gt(Carbon::today())) {
            return redirect()->route('riwayat.index')->with('error', 'Tanggal laporan tidak boleh melebihi hari ini.');
        }

        $cleanDate = $cleanCarbon->format('Y-m-d');
        $kodeToko = session('kode_toko') ?: Auth::guard('makelaran')->user()?->kode_toko;

        if (! $kodeToko) {
            abort(403, 'Akses ditolak: Kode toko tidak ditemukan dalam session.');
        }

        $filename = 'Laporan_Makelaran_Harian_'.$cleanDate.'.xlsx';

        return Excel::download(new LaporanMakelaranExport($cleanDate, null, $kodeToko, $cleanDate), $filename);
    }

    /**
     * Backward-compatible alias for exportHarian.
     */
    public function export($tanggal)
    {
        return $this->exportHarian($tanggal);
    }
}
