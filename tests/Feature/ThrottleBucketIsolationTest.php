<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ThrottleBucketIsolationTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function getActiveStore(): User
    {
        $store = User::query()
            ->where('status', 1)
            ->where('hapus', 1)
            ->whereNull('deleted_at')
            ->where('status_toko', 1)
            ->first();

        $this->assertNotNull($store, 'Minimal 1 toko aktif pada db_wamb diperlukan untuk uji throttle.');

        return $store;
    }

    public function test_store_endpoints_do_not_share_throttle_bucket_with_buka_buku(): void
    {
        Cache::flush();

        $store = $this->getActiveStore();
        $today = now()->format('Y-m-d');

        // Tutup seluruh laporan lampau agar tidak mengganggu A12
        LaporanHarian::where('kode_toko', $store->kode_toko)
            ->where('tanggal', '<', $today)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::updateOrCreate(
            ['tanggal' => $today, 'kode_toko' => $store->kode_toko],
            [
                'saldo_awal' => 500000,
                'status' => 'closed',
                'closed_at' => now(),
                'hq_approved_at' => now(),
                'hq_approved_by' => 1,
                'hq_approved_name' => 'Super Admin Uji',
            ]
        );

        $session = [
            'kode_toko' => $store->kode_toko,
            'nama_toko' => $store->nama_toko,
            'store_call' => $store->store_call ?? $store->nama_toko,
            'kode_toko_str' => $store->kode_toko_str ?? 'TST',
        ];

        $ip = '10.99.1.11';

        // Kirim 12 request lintas endpoint lain dalam 1 menit yang sama:
        // harian.field (5x), harian.verifyKasir (3x), harian.tutupBuku (2x), harian.ajukanUlangSetoran (2x)
        for ($i = 0; $i < 5; $i++) {
            $res = $this->actingAs($store, 'makelaran')
                ->withSession($session)
                ->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(route('harian.field'), [
                    'laporan_harian_id' => $laporan->id,
                    'pembulatan' => 0,
                ]);
            $this->assertNotEquals(429, $res->getStatusCode(), 'harian.field tidak boleh 429 pada request ke-'.($i + 1));
        }

        for ($i = 0; $i < 3; $i++) {
            $res = $this->actingAs($store, 'makelaran')
                ->withSession($session)
                ->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(route('harian.verifyKasir', $laporan->id), [
                    'nip' => '',
                    'password' => '',
                ]);
            $this->assertNotEquals(429, $res->getStatusCode(), 'harian.verifyKasir tidak boleh 429 pada request ke-'.($i + 1));
        }

        for ($i = 0; $i < 2; $i++) {
            $res = $this->actingAs($store, 'makelaran')
                ->withSession($session)
                ->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(route('harian.tutupBuku', $laporan->id), [
                    'nip' => '',
                    'password' => '',
                ]);
            $this->assertNotEquals(429, $res->getStatusCode(), 'harian.tutupBuku tidak boleh 429 pada request ke-'.($i + 1));
        }

        for ($i = 0; $i < 2; $i++) {
            $res = $this->actingAs($store, 'makelaran')
                ->withSession($session)
                ->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(route('harian.ajukanUlangSetoran', $laporan->id));
            $this->assertNotEquals(429, $res->getStatusCode(), 'harian.ajukanUlangSetoran tidak boleh 429 pada request ke-'.($i + 1));
        }

        // Request pertama ke harian.bukaBuku TIDAK boleh terkena 429 dari bucket endpoint lain;
        // harus mencapai guard bisnis (422 karena Laporan Selesai).
        $resBuka = $this->actingAs($store, 'makelaran')
            ->withSession($session)
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(route('harian.bukaBuku', $laporan->id));

        $resBuka->assertStatus(422);
    }

    public function test_individual_endpoint_rate_limit_still_enforces_429_after_quota(): void
    {
        Cache::flush();

        $store = $this->getActiveStore();
        $today = now()->format('Y-m-d');

        $laporan = LaporanHarian::updateOrCreate(
            ['tanggal' => $today, 'kode_toko' => $store->kode_toko],
            [
                'saldo_awal' => 500000,
                'status' => 'closed',
                'closed_at' => now(),
                'hq_approved_at' => now(),
                'hq_approved_by' => 1,
                'hq_approved_name' => 'Super Admin Uji',
            ]
        );

        $session = [
            'kode_toko' => $store->kode_toko,
            'nama_toko' => $store->nama_toko,
            'store_call' => $store->store_call ?? $store->nama_toko,
            'kode_toko_str' => $store->kode_toko_str ?? 'TST',
        ];

        $ip = '10.99.1.22';

        // Batas harian.bukaBuku adalah throttle:10,1,harian_buka_buku
        for ($i = 1; $i <= 10; $i++) {
            $res = $this->actingAs($store, 'makelaran')
                ->withSession($session)
                ->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson(route('harian.bukaBuku', $laporan->id));
            $res->assertStatus(422);
        }

        // Request ke-11 pada endpoint yang sama wajib terkena 429 Too Many Requests
        $res11 = $this->actingAs($store, 'makelaran')
            ->withSession($session)
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(route('harian.bukaBuku', $laporan->id));

        $res11->assertStatus(429);

        // Sementara endpoint lain (misal harian.tutupBuku) tetap memiliki kuota terpisah
        $resOther = $this->actingAs($store, 'makelaran')
            ->withSession($session)
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(route('harian.tutupBuku', $laporan->id), [
                'nip' => '',
                'password' => '',
            ]);

        $this->assertNotEquals(429, $resOther->getStatusCode());

        // Cleanup ekstra bila ada state db
        $this->assertTrue(DB::connection('db_makelaran')->transactionLevel() >= 1);
    }
}
