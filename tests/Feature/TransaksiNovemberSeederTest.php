<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TransaksiNovemberSeederTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 11, 25));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_transaksi_november_seeder_covers_day_1_to_25(): void
    {
        $kodeToko = '25/21'; // Cibinong

        for ($day = 1; $day <= 25; $day++) {
            $tanggal = sprintf('2026-11-%02d', $day);

            $laporan = LaporanHarian::where('kode_toko', $kodeToko)
                ->where('tanggal', $tanggal)
                ->first();

            $this->assertNotNull($laporan, "Laporan harian untuk {$tanggal} harus ada.");

            // Pembelian minimal 1 per hari
            $pembelianCount = $laporan->pembelian()->count();
            $this->assertGreaterThanOrEqual(1, $pembelianCount, "Hari {$tanggal} harus memiliki pembelian.");

            // Periksa file lampiran bukti pembelian
            foreach ($laporan->pembelian as $pembelian) {
                $this->assertNotEmpty($pembelian->attachment_path, "Pembelian id {$pembelian->id} harus memiliki attachment_path.");
                $exists = Storage::disk('local')->exists($pembelian->attachment_path)
                    || Storage::disk('public')->exists($pembelian->attachment_path);
                $this->assertTrue($exists, "File lampiran {$pembelian->attachment_path} harus fisik ada di storage.");
            }

            // Nota Penjualan minimal 1 per hari
            $notaCount = $laporan->notaPenjualan()->count();
            $this->assertGreaterThanOrEqual(1, $notaCount, "Hari {$tanggal} harus memiliki nota penjualan.");

            // Total item yang dijual di hari tersebut minimal 5 item
            $notaIds = $laporan->notaPenjualan()->pluck('id');
            $totalItemsSold = NotaItem::whereIn('nota_penjualan_id', $notaIds)->count();
            $this->assertGreaterThanOrEqual(5, $totalItemsSold, "Hari {$tanggal} harus memiliki minimal 5 item yang dijual (tercatat {$totalItemsSold}).");
        }
    }

    public function test_no_transactions_after_november_25(): void
    {
        Carbon::setTestNow();
        $kodeToko = '25/21';

        $today = Carbon::today();
        $futureDates = [];
        for ($d = 28; $d <= 30; $d++) {
            $dateStr = sprintf('2026-11-%02d', $d);
            if (Carbon::parse($dateStr)->gt($today)) {
                $futureDates[] = $dateStr;
            }
        }

        if (empty($futureDates)) {
            $this->assertTrue(true);

            return;
        }

        $laporansWithTransaksi = LaporanHarian::where('kode_toko', $kodeToko)
            ->whereIn('tanggal', $futureDates)
            ->where(function ($q) {
                $q->has('pembelian')->orHas('notaPenjualan');
            })
            ->get();

        $this->assertCount(0, $laporansWithTransaksi, 'Tidak boleh ada laporan harian bertransaksi di tanggal mendatang.');

        $pembelianFuture = Pembelian::whereHas('laporanHarian', function ($q) use ($kodeToko, $futureDates) {
            $q->where('kode_toko', $kodeToko)->whereIn('tanggal', $futureDates);
        })->count();
        $this->assertEquals(0, $pembelianFuture, 'Tidak boleh ada pembelian di tanggal mendatang.');

        $notaFuture = NotaPenjualan::whereHas('laporanHarian', function ($q) use ($kodeToko, $futureDates) {
            $q->where('kode_toko', $kodeToko)->whereIn('tanggal', $futureDates);
        })->count();
        $this->assertEquals(0, $notaFuture, 'Tidak boleh ada nota penjualan di tanggal mendatang.');
    }
}
