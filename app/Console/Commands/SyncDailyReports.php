<?php

namespace App\Console\Commands;

use App\Services\Admin\StoreAreaService;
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
    protected $description = 'Sinkronisasi dan buat otomatis record laporan harian untuk seluruh toko aktif dari awal bulan hingga hari ini';

    /**
     * Execute the console command.
     */
    public function handle(StoreAreaService $storeAreaService): int
    {
        $bulan = (int) ($this->option('month') ?: date('m'));
        $tahun = (int) ($this->option('year') ?: date('Y'));
        $storeOption = $this->option('store');

        $this->info("Memulai sinkronisasi laporan harian periode {$bulan}/{$tahun}...");

        $storeCodes = [];
        if ($storeOption) {
            $storeCodes = [trim((string) $storeOption)];
        } else {
            try {
                $storeCodes = $storeAreaService->getActiveRetailStores()
                    ->pluck('kode_toko')
                    ->filter()
                    ->values()
                    ->all();
            } catch (\Throwable $e) {
                $storeCodes = DB::connection('db_makelaran')->table('laporan_harian')
                    ->distinct()
                    ->pluck('kode_toko')
                    ->filter()
                    ->values()
                    ->all();
            }
        }

        if (empty($storeCodes)) {
            $this->warn('Tidak ada toko aktif yang ditemukan untuk disinkronkan.');

            return 0;
        }

        $bar = $this->output->createProgressBar(count($storeCodes));
        $bar->start();

        foreach ($storeCodes as $kodeToko) {
            LaporanSyncService::syncMonthlyRecords($tahun, $bulan, (string) $kodeToko);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Sinkronisasi laporan harian periode {$bulan}/{$tahun} untuk ".count($storeCodes).' toko selesai!');

        return 0;
    }
}
