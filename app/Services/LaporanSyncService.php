<?php

namespace App\Services;

use App\Models\LaporanHarian;
use App\Models\Pembelian;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LaporanSyncService
{
    /**
     * Sinkronisasi otomatis record laporan harian dalam satu bulan hingga hari ini (rolling balance).
     *
     * Hari-hari dalam bulan yang belum dibuka web-nya oleh toko tetap dibuatkan record `open`
     * dengan saldo awal berjalan yang akurat agar kasir/kepala toko dapat melakukan Tutup Buku
     * pada tanggal tersebut.
     *
     * Menggunakan agregasi batch SQL GROUP BY (jumlah query konstan, bebas N+1) dan rumus tunggal
     * hitungRingkasanDenganTotal() di model LaporanHarian.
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

        // Ambil semua laporan yang sudah ada pada rentang bulan ini sekaligus (urut tanggal ASC)
        $existingLaporans = LaporanHarian::where('kode_toko', $kodeToko)
            ->whereBetween('tanggal', [$monthStart->format('Y-m-d'), $maxDate->format('Y-m-d')])
            ->orderBy('tanggal', 'asc')
            ->get()
            ->keyBy(fn (LaporanHarian $lap) => $lap->tanggal instanceof Carbon ? $lap->tanggal->format('Y-m-d') : Carbon::parse((string) $lap->tanggal)->format('Y-m-d'));

        // Cari saldo akhir sebelum bulan ini (dari laporan terakhir sebelum tanggal 1)
        $lastPrevLaporan = LaporanHarian::where('tanggal', '<', $monthStart->format('Y-m-d'))
            ->where('kode_toko', $kodeToko)
            ->orderByDesc('tanggal')
            ->first();

        $allLapIds = $existingLaporans->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($lastPrevLaporan) {
            $allLapIds[] = (int) $lastPrevLaporan->id;
        }
        $allLapIds = array_values(array_unique($allLapIds));

        // Hitung total pembelian (non-soft-delete) & penjualan untuk seluruh laporan bulan ini dalam 2 query batch
        $pembelianSums = [];
        $penjualanSums = [];

        if (! empty($allLapIds)) {
            $pembelianSums = Pembelian::whereIn('laporan_harian_id', $allLapIds)
                ->groupBy('laporan_harian_id')
                ->selectRaw('laporan_harian_id, COALESCE(SUM(harga_total), 0) as total')
                ->pluck('total', 'laporan_harian_id')
                ->map(fn ($v) => (float) $v)
                ->all();

            $penjualanSums = DB::connection('db_makelaran')
                ->table('nota_item')
                ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
                ->whereIn('nota_penjualan.laporan_harian_id', $allLapIds)
                ->groupBy('nota_penjualan.laporan_harian_id')
                ->selectRaw('nota_penjualan.laporan_harian_id, COALESCE(SUM(nota_item.total), 0) as total')
                ->pluck('total', 'laporan_harian_id')
                ->map(fn ($v) => (float) $v)
                ->all();
        }

        $runningSaldo = 0.0;
        if ($lastPrevLaporan) {
            $prevId = (int) $lastPrevLaporan->id;
            $runningSaldo = $lastPrevLaporan->hitungRingkasanDenganTotal(
                (float) ($pembelianSums[$prevId] ?? 0.0),
                (float) ($penjualanSums[$prevId] ?? 0.0)
            )['saldo_akhir'];
        } elseif ($existingLaporans->isNotEmpty()) {
            $firstExisting = $existingLaporans->first();
            $runningSaldo = (float) $firstExisting->saldo_awal;
        }

        // Tentukan tanggal mulai backfill agar toko yang baru pertama kali aktif di tengah bulan
        // tidak dipaksa menutup tanggal-tanggal sebelum hari pertamanya memakai aplikasi:
        // - Sudah punya riwayat bulan sebelumnya -> mulai dari tanggal 1 bulan ini.
        // - Baru mulai aktif di bulan ini -> mulai dari tanggal record pertamanya di bulan ini.
        // - Belum pernah punya record sama sekali -> hanya buat record untuk $maxDate (hari ini / akhir bulan).
        if ($lastPrevLaporan) {
            $cursor = $monthStart->copy();
        } elseif ($existingLaporans->isNotEmpty()) {
            $firstDateKey = (string) $existingLaporans->keys()->first();
            $cursor = Carbon::parse($firstDateKey)->startOfDay();
        } else {
            $cursor = $maxDate->copy()->startOfDay();
        }

        // Iterasi setiap hari dari $cursor sampai $maxDate:
        // - Bila record belum ada (hari yang belum dibuka web-nya), buat record `open` agar bisa ditutup buku.
        // - Bila sudah ada, sinkronkan saldo_awal berjalan agar tetap runtut.
        $missingRows = [];
        $now = now();

        while ($cursor->lte($maxDate)) {
            $tglStr = $cursor->format('Y-m-d');
            /** @var LaporanHarian|null $laporan */
            $laporan = $existingLaporans->get($tglStr);

            if (! $laporan) {
                $missingRows[] = [
                    'tanggal' => $tglStr,
                    'kode_toko' => $kodeToko,
                    'saldo_awal' => $runningSaldo,
                    'pinjam_modal_kasir' => 0,
                    'tambahan_modal' => 0,
                    'setor_laba_mkl' => 0,
                    'setor_modal_mkl' => 0,
                    'pembulatan' => 0,
                    'created_by' => $userId,
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            } else {
                if (abs((float) $laporan->saldo_awal - (float) $runningSaldo) > 0.0001) {
                    $laporan->update(['saldo_awal' => $runningSaldo]);
                    $laporan->saldo_awal = $runningSaldo;
                }

                $lapId = (int) $laporan->id;
                $runningSaldo = $laporan->hitungRingkasanDenganTotal(
                    (float) ($pembelianSums[$lapId] ?? 0.0),
                    (float) ($penjualanSums[$lapId] ?? 0.0)
                )['saldo_akhir'];
            }

            $cursor->addDay();
        }

        if (! empty($missingRows)) {
            // insertOrIgnore aman terhadap race condition (unique key tanggal + kode_toko)
            DB::connection('db_makelaran')
                ->table('laporan_harian')
                ->insertOrIgnore($missingRows);
        }
    }
}
