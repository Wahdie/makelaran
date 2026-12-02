<?php

namespace App\Http\Controllers;

use App\Exports\LaporanMakelaranExport;
use App\Models\LaporanHarian;
use App\Models\Pembelian;
use App\Services\LaporanSyncService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class RiwayatController extends Controller
{
    /**
     * Hitung ringkasan data bulanan per toko.
     */
    protected function getMonthlyData(int $tahun, int $bulan, ?string $kodeToko, $user = null): array
    {
        if (! $kodeToko) {
            abort(403, 'Akses ditolak: Kode toko tidak ditemukan.');
        }

        // Validasi input tahun dan bulan (tidak boleh masa depan atau di luar 1-12)
        $now = Carbon::now();
        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) $now->month;
        }
        if ($tahun < 2020 || $tahun > (int) $now->year) {
            $tahun = (int) $now->year;
        }
        if ($tahun === (int) $now->year && $bulan > (int) $now->month) {
            $bulan = (int) $now->month;
        }

        // Auto-sync record harian dalam bulan bersangkutan agar tidak ada tanggal yang bolong
        LaporanSyncService::syncMonthlyRecords($tahun, $bulan, $kodeToko, $user?->id);

        $startDate = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth();
        $endDate = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth();

        $today = Carbon::today();
        // Batasi hingga hari ini jika bulan berjalan, atau sampai akhir bulan jika bulan lampau
        $maxDate = ($tahun === (int) $today->year && $bulan === (int) $today->month)
            ? $today
            : $endDate;

        $laporanList = LaporanHarian::whereBetween('tanggal', [$startDate->format('Y-m-d'), $maxDate->format('Y-m-d')])
            ->where('kode_toko', $kodeToko)
            ->get()
            ->keyBy(fn ($item) => is_string($item->tanggal) ? $item->tanggal : $item->tanggal->format('Y-m-d'));

        // Saldo awal dari laporan aktif terakhir sebelum bulan ini
        $lastPrevLaporan = LaporanHarian::where('tanggal', '<', $startDate->format('Y-m-d'))
            ->where('kode_toko', $kodeToko)
            ->orderByDesc('tanggal')
            ->first();

        $runningSaldo = $lastPrevLaporan ? HarianController::calculateSaldoAkhir($lastPrevLaporan) : 0;
        if (! $lastPrevLaporan && $laporanList->isNotEmpty()) {
            $runningSaldo = (float) $laporanList->sortBy('tanggal')->first()->saldo_awal;
        }

        $laporanIds = $laporanList->pluck('id')->filter()->all();

        // Agregasi efisien 2 query untuk seluruh bulan (eliminasi N+1)
        $pembelianSums = ! empty($laporanIds) ? Pembelian::whereIn('laporan_harian_id', $laporanIds)
            ->groupBy('laporan_harian_id')
            ->selectRaw('laporan_harian_id, SUM(harga_total) as total')
            ->pluck('total', 'laporan_harian_id')
            ->all() : [];

        $penjualanSums = ! empty($laporanIds) ? DB::connection('db_makelaran')
            ->table('nota_item')
            ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
            ->whereIn('nota_penjualan.laporan_harian_id', $laporanIds)
            ->groupBy('nota_penjualan.laporan_harian_id')
            ->selectRaw('nota_penjualan.laporan_harian_id, SUM(nota_item.total) as total')
            ->pluck('total', 'laporan_harian_id')
            ->all() : [];

        $currentDate = $startDate->copy();
        $dailySummaries = [];
        $totalPembelianBulan = 0;
        $totalPenjualanBulan = 0;
        $totalLabaRugiBulan = 0;

        while ($currentDate->lte($maxDate)) {
            $tglStr = $currentDate->format('Y-m-d');
            $lap = $laporanList->get($tglStr);

            if ($lap) {
                $totalBeli = (float) ($pembelianSums[$lap->id] ?? 0);
                $totalJual = (float) ($penjualanSums[$lap->id] ?? 0);
                $labaRugi = $totalJual - $totalBeli;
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

                $totalPembelianBulan += $totalBeli;
                $totalPenjualanBulan += $totalJual;
                $totalLabaRugiBulan += $labaRugi;

                $dailySummaries[] = [
                    'id' => $lap->id,
                    'tanggal' => $lap->tanggal instanceof Carbon ? $lap->tanggal : Carbon::parse($lap->tanggal),
                    'saldo_awal' => $saldoAwal,
                    'pinjam_kasir' => (float) $lap->pinjam_modal_kasir,
                    'tambah_modal' => (float) $lap->tambahan_modal,
                    'total_beli' => $totalBeli,
                    'total_jual' => $totalJual,
                    'laba_rugi' => $labaRugi,
                    'setor_laba' => (float) $lap->setor_laba_mkl,
                    'setor_modal' => (float) $lap->setor_modal_mkl,
                    'pembulatan' => (float) $lap->pembulatan,
                    'saldo_akhir' => $saldoAkhir,
                    'status' => $lap->status,
                    'closed_at' => $lap->closed_at,
                    'closed_by_name' => $lap->closed_by_name,
                    'has_activity' => true,
                ];
            } else {
                // Hari tanpa transaksi / libur: tetap ditampilkan dengan saldo awal dan saldo akhir yang sama
                $dailySummaries[] = [
                    'id' => null,
                    'tanggal' => $currentDate->copy(),
                    'saldo_awal' => $runningSaldo,
                    'pinjam_kasir' => 0.0,
                    'tambah_modal' => 0.0,
                    'total_beli' => 0.0,
                    'total_jual' => 0.0,
                    'laba_rugi' => 0.0,
                    'setor_laba' => 0.0,
                    'setor_modal' => 0.0,
                    'pembulatan' => 0.0,
                    'saldo_akhir' => $runningSaldo,
                    'status' => 'no_activity',
                    'closed_at' => null,
                    'closed_by_name' => null,
                    'has_activity' => false,
                ];
            }

            $currentDate->addDay();
        }

        $saldoAkhirBulan = $runningSaldo;

        $namaBulanList = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $namaBulan = $namaBulanList[$bulan] ?? 'Bulan '.$bulan;

        $namaToko = session('nama_toko')
            ?? $user?->nama_toko
            ?? ('Toko '.$kodeToko);

        return [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'namaBulan' => $namaBulan,
            'kodeToko' => $kodeToko,
            'namaToko' => $namaToko,
            'dailySummaries' => $dailySummaries,
            'totalPembelianBulan' => $totalPembelianBulan,
            'totalPenjualanBulan' => $totalPenjualanBulan,
            'totalLabaRugiBulan' => $totalLabaRugiBulan,
            'saldoAkhirBulan' => $saldoAkhirBulan,
        ];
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

        $bulanPad = str_pad($bulan, 2, '0', STR_PAD_LEFT);
        $filename = "Laporan_Makelaran_Bulanan_{$tahun}_{$bulanPad}.xlsx";

        return Excel::download(new LaporanMakelaranExport($bulan, $tahun, $kodeToko), $filename);
    }

    /**
     * Export daily report to Excel with 4 sheets and store filtering.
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
