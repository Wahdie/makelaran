<?php

namespace App\Services;

use App\Models\LaporanHarian;
use Carbon\Carbon;

class LaporanSyncService
{
    /**
     * Sinkronisasi otomatis record laporan harian dalam satu bulan hingga hari ini (rolling balance).
     * Rumus saldo akhir sepenuhnya mengacu pada method hitungSaldoAkhir() di model LaporanHarian.
     */
    public static function syncMonthlyRecords(int $tahun, int $bulan, string $kodeToko, ?int $userId = null): void
    {
        $today = Carbon::today();
        $monthStart = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth();
        $monthEnd = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth();

        // Jika bulan ini berada di masa depan, jangan sinkronkan
        if ($monthStart->gt($today)) {
            return;
        }

        // Sinkronkan maksimal sampai hari ini jika bulan berjalan, atau sampai akhir bulan jika bulan lampau
        $maxDate = $monthEnd->gt($today) ? $today : $monthEnd;

        // Cari saldo akhir sebelum bulan ini (dari laporan terakhir sebelum tanggal 1)
        $lastPrevLaporan = LaporanHarian::where('tanggal', '<', $monthStart->format('Y-m-d'))
            ->where('kode_toko', $kodeToko)
            ->orderByDesc('tanggal')
            ->first();

        $runningSaldo = $lastPrevLaporan ? $lastPrevLaporan->hitungSaldoAkhir() : 0;

        // Ambil semua laporan yang sudah ada pada rentang bulan ini sekaligus
        $existingLaporans = LaporanHarian::where('kode_toko', $kodeToko)
            ->whereBetween('tanggal', [$monthStart->format('Y-m-d'), $maxDate->format('Y-m-d')])
            ->get();

        // Jika tidak ada laporan yang tersimpan pada bulan ini, jangan buat record kosong
        if ($existingLaporans->isEmpty()) {
            return;
        }

        // Sinkronkan saldo awal secara berurutan hanya untuk record yang memang ada (sparse)
        // dan perbarui runningSaldo murni menggunakan rumus pada model ($laporan->hitungSaldoAkhir())
        foreach ($existingLaporans->sortBy('tanggal') as $laporan) {
            if ((float) $laporan->saldo_awal !== (float) $runningSaldo) {
                $laporan->update(['saldo_awal' => $runningSaldo]);
                $laporan->saldo_awal = $runningSaldo;
            }

            $runningSaldo = $laporan->hitungSaldoAkhir();
        }
    }
}
