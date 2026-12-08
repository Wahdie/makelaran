<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BalanceIntegrityAndPerformanceTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function getTestUser(): ?User
    {
        return User::first();
    }

    public function test_cascade_recalculation_updates_subsequent_days_saldo_awal(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $kodeToko = $user->kode_toko;

        // Bersihkan dulu tanggal pengujian jika ada
        LaporanHarian::where('kode_toko', $kodeToko)
            ->whereIn('tanggal', ['2026-09-01', '2026-09-02', '2026-09-03'])
            ->delete();

        // Pastikan tidak ada laporan sebelumnya yang memblokir tanggal uji (A12)
        LaporanHarian::where('kode_toko', $kodeToko)
            ->where('tanggal', '<', '2026-09-01')
            ->update(['status' => 'closed']);

        // Hari 1: Saldo awal 100.000, tambahan modal 0 -> Saldo akhir 100.000
        $day1 = LaporanHarian::create([
            'tanggal' => '2026-09-01',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 100000,
            'tambahan_modal' => 0,
            'pinjam_modal_kasir' => 0,
            'status' => 'open',
        ]);

        // Hari 2: Saldo awal 100.000 -> Saldo akhir 100.000
        $day2 = LaporanHarian::create([
            'tanggal' => '2026-09-02',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 100000,
            'tambahan_modal' => 0,
            'pinjam_modal_kasir' => 0,
            'status' => 'open',
        ]);

        // Hari 3: Saldo awal 100.000
        $day3 = LaporanHarian::create([
            'tanggal' => '2026-09-03',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 100000,
            'tambahan_modal' => 0,
            'pinjam_modal_kasir' => 0,
            'status' => 'open',
        ]);

        $this->travelTo(Carbon::parse('2026-09-01 10:00:00'));

        try {
            // Ubah modal di Hari 1 (hari ini dalam konteks uji): Tambahkan modal 50.000
            $response = $this->actingAs($user, 'makelaran')
                ->withSession(['kode_toko' => $kodeToko])
                ->postJson(route('harian.field'), [
                    'laporan_harian_id' => $day1->id,
                    'tambahan_modal' => 50000,
                ]);

            $response->assertStatus(200);

            // Verifikasi Hari 1: Saldo akhir sekarang 150.000
            $this->assertEquals(150000, $day1->fresh()->hitungSaldoAkhir());

            // Verifikasi Saldo Berantai: Hari 2 & Hari 3 saldo_awal harus otomatis menjadi 150.000
            $this->assertEquals(150000, (float) $day2->fresh()->saldo_awal);
            $this->assertEquals(150000, (float) $day3->fresh()->saldo_awal);
        } finally {
            $this->travelBack();
            $day1->delete();
            $day2->delete();
            $day3->delete();
        }
    }

    public function test_future_dates_are_rejected_and_not_created_in_database(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $futureDate = '2030-01-01';
        LaporanHarian::where('tanggal', $futureDate)->delete();

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
            ])
            ->get(route('harian.index', ['tanggal' => $futureDate]));

        // Harus dialihkan kembali ke hari ini dengan flash message warning
        $response->assertRedirect(route('harian.index', ['tanggal' => date('Y-m-d')]));
        $response->assertSessionHas('warning');

        // Pastikan tidak ada record 2030-01-01 yang terbuat di database
        $this->assertDatabaseMissing('laporan_harian', [
            'tanggal' => $futureDate,
        ], 'db_makelaran');
    }

    public function test_riwayat_clamps_invalid_and_future_months(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // Permintaan bulan tidak valid (15) dan tahun masa depan (2099)
        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
            ])
            ->get(route('riwayat.index', ['bulan' => 15, 'tahun' => 2099]));

        $response->assertStatus(200);

        // Harus dibatasi ke tahun dan bulan saat ini
        $currentMonth = (int) Carbon::now()->month;
        $currentYear = (int) Carbon::now()->year;
        $response->assertViewHas('bulan', $currentMonth);
        $response->assertViewHas('tahun', $currentYear);
    }

    public function test_optimized_aggregation_calculates_monthly_summaries(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
            ])
            ->get(route('riwayat.index', ['bulan' => 11, 'tahun' => 2026]));

        $response->assertStatus(200);
        $response->assertViewHas('dailySummaries');
        $response->assertViewHas('totalPembelianBulan');
        $response->assertViewHas('totalPenjualanBulan');
        $response->assertViewHas('totalLabaRugiBulan');
    }

    public function test_update_field_via_form_post_returns_redirect_response(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = now()->format('Y-m-d');
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 500000, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->post(route('harian.field'), [
                'laporan_harian_id' => $laporan->id,
                'pinjam_modal_kasir' => 150000,
            ]);

        $response->assertRedirect(route('harian.index', ['tanggal' => $tanggal]));
        $response->assertSessionHas('success');

        $laporan->refresh();
        $this->assertEquals(150000, (float) $laporan->pinjam_modal_kasir);
    }
}
