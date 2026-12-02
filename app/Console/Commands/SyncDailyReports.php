<?php

namespace App\Console\Commands;

use App\Services\LaporanSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncDailyReports extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'makelaran:sync-days {--month= : Bulan (1-12)} {--year= : Tahun (4 digit)} {--store= : Kode Toko spesifik}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi dan buat otomatis record laporan harian untuk toko dari awal bulan hingga hari ini';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $bulan = (int) ($this->option('month') ?: date('m'));
        $tahun = (int) ($this->option('year') ?: date('Y'));
        $storeOption = $this->option('store');

        $this->info("Memulai sinkronisasi laporan harian periode {$bulan}/{$tahun}...");

        $stores = collect();
        if ($storeOption) {
            $stores->push((object) ['kode_toko' => $storeOption]);
        } else {
            try {
                $stores = DB::connection('db_wamb')->table('store')
                    ->where('status', 'A')
                    ->select('kode_toko', 'nama')
                    ->get();
            } catch (\Exception $e) {
                // Fallback dari laporan harian yang sudah ada
                $stores = DB::connection('db_makelaran')->table('laporan_harian')
                    ->select('kode_toko')
                    ->distinct()
                    ->get();
            }
        }

        if ($stores->isEmpty()) {
            $this->warn('Tidak ada toko yang ditemukan untuk disinkronkan.');

            return 0;
        }

        $bar = $this->output->createProgressBar($stores->count());
        $bar->start();

        foreach ($stores as $store) {
            if (! empty($store->kode_toko)) {
                LaporanSyncService::syncMonthlyRecords($tahun, $bulan, $store->kode_toko);
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Sinkronisasi laporan harian periode {$bulan}/{$tahun} selesai!");

        return 0;
    }
}
