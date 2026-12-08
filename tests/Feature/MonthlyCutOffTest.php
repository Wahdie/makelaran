<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MonthlyCutOffTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function getTestUser(): ?User
    {
        return User::first();
    }

    public function test_recalculate_cascade_saldo_stops_at_end_of_month(): void
    {
        $kodeToko = 'TEST_CUTOFF';

        // Bersihkan data toko uji jika ada
        LaporanHarian::where('kode_toko', $kodeToko)->delete();

        // 1. April 15 (Open)
        $apr15 = LaporanHarian::create([
            'tanggal' => '2026-04-15',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 1000000,
            'tambahan_modal' => 0,
            'pinjam_modal_kasir' => 0,
            'status' => 'open',
        ]);

        // 2. April 30 (Akhir Bulan April)
        $apr30 = LaporanHarian::create([
            'tanggal' => '2026-04-30',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 1000000,
            'tambahan_modal' => 0,
            'pinjam_modal_kasir' => 0,
            'status' => 'closed',
        ]);

        // 3. Mei 01 (Bulan Berikutnya dengan saldo mandiri/anchor)
        $may01 = LaporanHarian::create([
            'tanggal' => '2026-05-01',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 2000000, // Saldo awal Mei yang mandiri
            'tambahan_modal' => 0,
            'pinjam_modal_kasir' => 0,
            'status' => 'closed',
        ]);

        try {
            // Ubah modal di April 15 sebesar +500.000
            $apr15->update(['tambahan_modal' => 500000]);

            // Jalankan rekalkulasi cascade mulai tanggal 15 April
            LaporanHarian::recalculateCascadeSaldo('2026-04-15', $kodeToko);

            // April 30 (masih dalam bulan April) HARUS ikut terupdate menjadi 1.500.000
            $this->assertEquals(1500000, (float) $apr30->fresh()->saldo_awal);

            // Skema Monthly Cut-Off: Mei 01 (bulan berbeda) TIDAK BOLEH ikut berubah oleh cascade April!
            $this->assertEquals(2000000, (float) $may01->fresh()->saldo_awal);
        } finally {
            LaporanHarian::where('kode_toko', $kodeToko)->delete();
        }
    }

    public function test_closed_reports_in_same_month_can_still_have_saldo_awal_updated(): void
    {
        $kodeToko = 'TEST_CLOSED';

        LaporanHarian::where('kode_toko', $kodeToko)->delete();

        // Hari 1: 10 Juni (Open)
        $day1 = LaporanHarian::create([
            'tanggal' => '2026-06-10',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 500000,
            'tambahan_modal' => 0,
            'pinjam_modal_kasir' => 0,
            'status' => 'open',
        ]);

        // Hari 2: 11 Juni (Closed)
        $day2 = LaporanHarian::create([
            'tanggal' => '2026-06-11',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 500000,
            'tambahan_modal' => 0,
            'pinjam_modal_kasir' => 0,
            'status' => 'closed', // Status closed
        ]);

        try {
            // Sesuai permintaan spesifik: "biarkan saldo awal bisa berubah walaupun laporan sudah closed"
            $day1->update(['tambahan_modal' => 250000]); // Saldo akhir hari 1 menjadi 750.000

            LaporanHarian::recalculateCascadeSaldo('2026-06-10', $kodeToko);

            // Verifikasi bahwa saldo_awal hari 2 yang sudah closed TETAP ikut terupdate menjadi 750.000
            $this->assertEquals(750000, (float) $day2->fresh()->saldo_awal);
            $this->assertSame('closed', $day2->fresh()->status);
        } finally {
            LaporanHarian::where('kode_toko', $kodeToko)->delete();
        }
    }
}
