<?php

namespace App\Console\Commands;

use App\Models\LaporanHarian;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class BackfillKodeLaporan extends Command
{
    protected $signature = 'makelaran:backfill-kode-laporan
        {--dry-run : Simulasikan backfill tanpa menulis perubahan ke database}
        {--chunk=200 : Jumlah baris yang diproses per batch}';

    protected $description = 'Mengisi kolom kode permanen (MKL-{KODE_TOKO_STR}{YYMMDD}) untuk laporan_harian yang belum memiliki kode secara idempoten.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunkSize = max(1, min(1000, (int) $this->option('chunk')));

        $totalTarget = LaporanHarian::query()
            ->where(function ($q): void {
                $q->whereNull('kode')->orWhere('kode', '');
            })
            ->count();

        if ($totalTarget === 0) {
            $this->info('Semua baris laporan_harian sudah memiliki kode. Tidak ada yang perlu diisi.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Ditemukan %d baris laporan_harian tanpa kode%s.',
            $totalTarget,
            $dryRun ? ' [MODE DRY-RUN]' : ''
        ));

        $processed = 0;
        $updated = 0;
        $samples = [];

        LaporanHarian::query()
            ->select(['id', 'tanggal', 'kode_toko', 'kode'])
            ->where(function ($q): void {
                $q->whereNull('kode')->orWhere('kode', '');
            })
            ->orderBy('id')
            ->chunkById($chunkSize, function ($rows) use ($dryRun, &$processed, &$updated, &$samples): void {
                $kodeTokos = $rows->pluck('kode_toko')->filter()->unique()->values()->all();
                LaporanHarian::preloadStorePrefixes($kodeTokos);

                foreach ($rows as $row) {
                    $processed++;
                    $candidate = LaporanHarian::generateKodeFor(
                        (string) $row->kode_toko,
                        $row->tanggal,
                        ignoreId: (int) $row->id
                    );

                    if (count($samples) < 5) {
                        $samples[] = [
                            'id' => $row->id,
                            'kode_toko' => $row->kode_toko,
                            'tanggal' => $row->tanggal instanceof CarbonInterface
                                ? $row->tanggal->format('Y-m-d')
                                : (string) $row->tanggal,
                            'kode' => $candidate,
                        ];
                    }

                    if ($dryRun) {
                        continue;
                    }

                    // Hanya isi kolom `kode` (tanpa mengubah kolom lain termasuk timestamps), retry 1x bila race
                    for ($attempt = 0; $attempt < 2; $attempt++) {
                        try {
                            $affected = DB::connection('db_makelaran')
                                ->table('laporan_harian')
                                ->where('id', $row->id)
                                ->where(function ($q): void {
                                    $q->whereNull('kode')->orWhere('kode', '');
                                })
                                ->update(['kode' => $candidate]);

                            if ($affected > 0) {
                                $updated++;
                            }
                            break;
                        } catch (UniqueConstraintViolationException $e) {
                            if ($attempt === 1) {
                                throw $e;
                            }
                            $candidate = LaporanHarian::generateKodeFor(
                                (string) $row->kode_toko,
                                $row->tanggal,
                                ignoreId: (int) $row->id
                            );
                        }
                    }
                }
            });

        if (! empty($samples)) {
            $this->table(['ID', 'Kode Toko', 'Tanggal', 'Kode Laporan'], $samples);
        }

        if ($dryRun) {
            $this->comment(sprintf('Dry-run selesai: %d baris siap diisi (0 ditulis).', $processed));
        } else {
            $this->info(sprintf('Backfill selesai: %d dari %d baris berhasil diisi.', $updated, $processed));
        }

        return self::SUCCESS;
    }
}
