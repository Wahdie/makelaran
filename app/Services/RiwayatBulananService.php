<?php

namespace App\Services;

use App\Models\LaporanHarian;
use App\Models\Pembelian;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Layanan bersama untuk menyusun ringkasan harian lengkap satu bulan per toko
 * (seluruh hari dalam bulan, saldo berjalan, label "Tanpa Transaksi", agregasi 2 query GROUP BY).
 *
 * Dipakai bersama oleh:
 * - Halaman Riwayat & Cetak Bulanan Toko (RiwayatController, strictly read-only / sync = false)
 * - Dashboard Admin Level 3 /admin/laporan/toko/{storeId} (AdminLaporanHierarchyService, mode sync = false / read-only)
 */
class RiwayatBulananService
{
    public const NAMA_BULAN = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Ambil seluruh data ringkasan harian untuk 1 toko pada bulan & tahun tertentu.
     *
     * @return array{
     *     bulan: int,
     *     tahun: int,
     *     namaBulan: string,
     *     kodeToko: string,
     *     namaToko: string,
     *     dailySummaries: array<int, array<string, mixed>>,
     *     totalPembelianBulan: float,
     *     totalPenjualanBulan: float,
     *     totalLabaRugiBulan: float,
     *     saldoAkhirBulan: float,
     *     firstReportDate: ?string,
     *     firstReportDateRaw: ?string,
     *     isBeforeSystemStart: bool
     * }
     */
    public function getMonthlyData(
        int $tahun,
        int $bulan,
        string $kodeToko,
        ?string $namaToko = null,
        ?int $syncUserId = null,
        bool $sync = false,
        bool $hideBeforeSystemStart = false
    ): array {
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

        // Auto-sync hanya dijalankan untuk halaman operasional toko (Admin strictly read-only)
        if ($sync) {
            LaporanSyncService::syncMonthlyRecords($tahun, $bulan, $kodeToko, $syncUserId);
        }

        $startDate = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth();
        $endDate = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth();

        $today = Carbon::today();
        // Batasi hingga hari ini jika bulan berjalan, atau sampai akhir bulan jika bulan lampau
        $maxDate = ($tahun === (int) $today->year && $bulan === (int) $today->month)
            ? $today->copy()
            : $endDate->copy();

        $earliestRaw = LaporanHarian::where('kode_toko', $kodeToko)->min('tanggal');
        $earliestDate = $earliestRaw ? Carbon::parse((string) $earliestRaw)->startOfDay() : null;
        $firstReportDate = $earliestDate ? $earliestDate->format('d/m/Y') : null;
        $firstReportDateRaw = $earliestDate ? $earliestDate->format('Y-m-d') : null;
        $isBeforeSystemStart = $earliestDate === null || $maxDate->lt($earliestDate);

        if ($hideBeforeSystemStart && $isBeforeSystemStart) {
            $namaBulan = self::NAMA_BULAN[$bulan] ?? ('Bulan '.$bulan);

            return [
                'bulan' => $bulan,
                'tahun' => $tahun,
                'namaBulan' => $namaBulan,
                'kodeToko' => $kodeToko,
                'namaToko' => $namaToko ?: ('Toko '.$kodeToko),
                'dailySummaries' => [],
                'totalPembelianBulan' => 0.0,
                'totalPenjualanBulan' => 0.0,
                'totalLabaRugiBulan' => 0.0,
                'totalSetorLabaBulan' => 0.0,
                'totalSetorModalBulan' => 0.0,
                'totalPembulatanBulan' => 0.0,
                'saldoAkhirBulan' => 0.0,
                'firstReportDate' => $firstReportDate,
                'firstReportDateRaw' => $firstReportDateRaw,
                'isBeforeSystemStart' => true,
            ];
        }

        $laporanList = LaporanHarian::with('setoranLabaApproval')
            ->whereBetween('tanggal', [$startDate->format('Y-m-d'), $maxDate->format('Y-m-d')])
            ->where('kode_toko', $kodeToko)
            ->get()
            ->keyBy(fn ($item) => is_string($item->tanggal) ? $item->tanggal : $item->tanggal->format('Y-m-d'));

        // Saldo awal dari laporan aktif terakhir sebelum bulan ini
        $lastPrevLaporan = LaporanHarian::where('tanggal', '<', $startDate->format('Y-m-d'))
            ->where('kode_toko', $kodeToko)
            ->orderByDesc('tanggal')
            ->first();

        $runningSaldo = $lastPrevLaporan ? $lastPrevLaporan->hitungSaldoAkhir() : 0.0;
        if (! $lastPrevLaporan && $laporanList->isNotEmpty()) {
            $runningSaldo = (float) $laporanList->sortBy('tanggal')->first()->saldo_awal;
        }

        $laporanIds = $laporanList->pluck('id')->filter()->all();

        // Agregasi efisien 2 query GROUP BY untuk seluruh bulan (bebas N+1)
        $pembelianAgg = [];
        $penjualanAgg = [];

        if (! empty($laporanIds)) {
            $beliRows = Pembelian::whereIn('laporan_harian_id', $laporanIds)
                ->groupBy('laporan_harian_id')
                ->selectRaw('laporan_harian_id, COALESCE(SUM(harga_total), 0) as total, COUNT(id) as cnt')
                ->get();

            foreach ($beliRows as $row) {
                $pembelianAgg[(int) $row->laporan_harian_id] = [
                    'total' => (float) $row->total,
                    'count' => (int) $row->cnt,
                ];
            }

            $jualRows = DB::connection('db_makelaran')
                ->table('nota_penjualan')
                ->leftJoin('nota_item', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
                ->whereIn('nota_penjualan.laporan_harian_id', $laporanIds)
                ->groupBy('nota_penjualan.laporan_harian_id')
                ->selectRaw('nota_penjualan.laporan_harian_id, COALESCE(SUM(nota_item.total), 0) as total, COUNT(DISTINCT nota_penjualan.id) as cnt')
                ->get();

            foreach ($jualRows as $row) {
                $penjualanAgg[(int) $row->laporan_harian_id] = [
                    'total' => (float) $row->total,
                    'count' => (int) $row->cnt,
                ];
            }
        }

        $currentDate = $startDate->copy();
        $dailySummaries = [];
        $totalPembelianBulan = 0.0;
        $totalPenjualanBulan = 0.0;
        $totalLabaRugiBulan = 0.0;
        $totalSetorLabaBulan = 0.0;
        $totalSetorModalBulan = 0.0;
        $totalPembulatanBulan = 0.0;

        while ($currentDate->lte($maxDate)) {
            $tglStr = $currentDate->format('Y-m-d');
            /** @var LaporanHarian|null $lap */
            $lap = $laporanList->get($tglStr);

            if ($lap) {
                $lapId = (int) $lap->id;
                $totalBeli = (float) ($pembelianAgg[$lapId]['total'] ?? 0.0);
                $beliCount = (int) ($pembelianAgg[$lapId]['count'] ?? 0);
                $totalJual = (float) ($penjualanAgg[$lapId]['total'] ?? 0.0);
                $notaCount = (int) ($penjualanAgg[$lapId]['count'] ?? 0);

                $ringkasan = $lap->hitungRingkasanDenganTotal($totalBeli, $totalJual);
                $labaRugi = $ringkasan['laba_rugi'];
                $saldoAwal = (float) $lap->saldo_awal;
                $saldoAkhir = $ringkasan['saldo_akhir'];

                $runningSaldo = $saldoAkhir;

                $totalPembelianBulan += $totalBeli;
                $totalPenjualanBulan += $totalJual;
                $totalLabaRugiBulan += $labaRugi;
                $totalSetorLabaBulan += (float) $lap->setor_laba_mkl;
                $totalSetorModalBulan += (float) $lap->setor_modal_mkl;
                $totalPembulatanBulan += (float) $lap->pembulatan;

                $hasRealTx = $beliCount > 0
                    || $notaCount > 0
                    || (float) $lap->pinjam_modal_kasir > 0
                    || (float) $lap->tambahan_modal > 0
                    || abs((float) $lap->setor_laba_mkl) > 0.0001
                    || (float) $lap->setor_modal_mkl > 0;

                $dailySummaries[] = [
                    'id' => $lapId,
                    'kode' => $lap->kode ?: null,
                    'tanggal' => $lap->tanggal instanceof Carbon ? $lap->tanggal->copy() : Carbon::parse($lap->tanggal),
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
                    'status' => (string) $lap->status,
                    'kasir_verified_name' => $lap->kasir_verified_name,
                    'kasir_verified_at' => $lap->kasir_verified_at,
                    'closed_at' => $lap->closed_at,
                    'closed_by_name' => $lap->closed_by_name,
                    'hq_approved_at' => $lap->hq_approved_at,
                    'hq_approved_name' => $lap->hq_approved_name,
                    'setor_laba_approval_status' => $lap->setorLabaApprovalStatus(),
                    'setor_laba_decided_name' => $lap->setoranLabaApproval?->decided_name,
                    'setor_laba_decided_at' => $lap->setoranLabaApproval?->decided_at,
                    'pembelian_count' => $beliCount,
                    'nota_count' => $notaCount,
                    'has_activity' => $hasRealTx,
                    'has_real_transaction' => $hasRealTx,
                ];
            } else {
                // Hari tanpa transaksi / libur: tetap ditampilkan dengan saldo awal & saldo akhir mengalir
                $dailySummaries[] = [
                    'id' => null,
                    'kode' => null,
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
                    'kasir_verified_name' => null,
                    'kasir_verified_at' => null,
                    'closed_at' => null,
                    'closed_by_name' => null,
                    'hq_approved_at' => null,
                    'hq_approved_name' => null,
                    'setor_laba_approval_status' => null,
                    'setor_laba_decided_name' => null,
                    'setor_laba_decided_at' => null,
                    'pembelian_count' => 0,
                    'nota_count' => 0,
                    'has_activity' => false,
                    'has_real_transaction' => false,
                ];
            }

            $currentDate->addDay();
        }

        $saldoAkhirBulan = $runningSaldo;
        $namaBulan = self::NAMA_BULAN[$bulan] ?? ('Bulan '.$bulan);

        return [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'namaBulan' => $namaBulan,
            'kodeToko' => $kodeToko,
            'namaToko' => $namaToko ?: ('Toko '.$kodeToko),
            'dailySummaries' => $dailySummaries,
            'totalPembelianBulan' => $totalPembelianBulan,
            'totalPenjualanBulan' => $totalPenjualanBulan,
            'totalLabaRugiBulan' => $totalLabaRugiBulan,
            'totalSetorLabaBulan' => $totalSetorLabaBulan,
            'totalSetorModalBulan' => $totalSetorModalBulan,
            'totalPembulatanBulan' => $totalPembulatanBulan,
            'saldoAkhirBulan' => $saldoAkhirBulan,
            'firstReportDate' => $firstReportDate,
            'firstReportDateRaw' => $firstReportDateRaw,
            'isBeforeSystemStart' => $isBeforeSystemStart,
        ];
    }
}
