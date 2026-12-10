<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\User;
use App\Services\LaporanSyncService;
use App\Services\SupervisorAuthService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TutupBukuAndDetailTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function getTestUser(): ?User
    {
        return User::first();
    }

    public function test_detail_page_can_be_accessed(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = date('Y-m-d');

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('harian.detail', ['tanggal' => $tanggal]));

        $response->assertStatus(200);
        $response->assertSee('Detail Transaksi Harian');
        $response->assertSee('Kembali ke Rekap &amp; Riwayat', false);
        $response->assertSee('Saldo Akhir Laporan Harian');
        $response->assertSee('Rincian Pembelian');
        $response->assertSee('Daftar Nota Penjualan');
    }

    public function test_tutup_buku_automatically_approves_pending_notas(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-11-20';

        // Pastikan seluruh hari sebelumnya sudah closed agar lolos validasi urutan
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open']);

        // Tambah nota pending
        $nota = NotaPenjualan::create([
            'laporan_harian_id' => $laporan->id,
            'kode_nota' => 'TEST'.rand(100, 999),
            'status' => 'pending',
            'kasir' => 'Kasir',
            'sales' => 'Sales Budi',
        ]);

        // Mock supervisorAuth agar lolos
        $this->mock(SupervisorAuthService::class, function ($mock) {
            $mock->shouldReceive('verify')
                ->andReturn([
                    'success' => true,
                    'message' => 'Verifikasi berhasil sebagai Kepala Toko.',
                    'user' => (object) ['id' => 1, 'nip' => '20144', 'nama' => 'Budi Santoso'],
                    'role' => 'Kepala Toko',
                ]);
        });

        // Set kasir sudah terverifikasi terlebih dahulu (syarat A3)
        $laporan->update([
            'kasir_verified_at' => now(),
            'kasir_verified_nip' => '20999',
            'kasir_verified_name' => 'Kasir Siti',
        ]);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.tutupBuku', $laporan->id), [
                'nip' => '20144',
                'password' => 'secret',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $nota->refresh();
        $this->assertEquals('approved', $nota->status, 'Nota pending harus otomatis di-approve saat tutup buku.');
        $this->assertEquals(1, $nota->approved_by);

        $laporan->refresh();
        $this->assertEquals('closed', $laporan->status);

        $nota->delete();
    }

    public function test_tutup_buku_ditolak_jika_kasir_belum_verifikasi(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = now()->format('Y-m-d');

        // Pastikan seluruh hari sebelumnya closed agar pengujian fokus pada kasir belum verifikasi
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 500000, 'status' => 'open']
        );
        $laporan->update([
            'status' => 'open',
            'kasir_verified_at' => null,
            'kasir_verified_nip' => null,
            'kasir_verified_name' => null,
        ]);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.tutupBuku', $laporan->id), [
                'nip' => '20144',
                'password' => 'secret',
            ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Kasir bertugas harus melakukan verifikasi terlebih dahulu sebelum tutup laporan.',
            ]);
    }

    public function test_tutup_buku_ditolak_jika_hari_sebelumnya_belum_ditutup(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-11-20';
        $kemarin = '2026-11-19';

        // Buat hari kemarin berstatus open dengan aktivitas transaksi
        $laporanKemarin = LaporanHarian::firstOrCreate(
            ['tanggal' => $kemarin, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporanKemarin->update([
            'status' => 'open',
            'tambahan_modal' => 50000,
        ]);

        // Buat hari target
        $laporanTarget = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporanTarget->update([
            'status' => 'open',
            'kasir_verified_at' => now(),
            'kasir_verified_nip' => '20999',
            'kasir_verified_name' => 'Kasir Siti',
        ]);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.tutupBuku', $laporanTarget->id), [
                'nip' => '20144',
                'password' => 'secret',
            ]);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
        $this->assertStringContainsString('belum ditutup laporan', $response->json('message'));
        $this->assertStringContainsString('19/11/2026', $response->json('message'));

        $laporanTarget->refresh();
        $this->assertEquals('open', $laporanTarget->status, 'Status hari target harus tetap open.');

        // Clean up: tutup hari kemarin agar tidak mempengaruhi tes lain
        $laporanKemarin->update(['status' => 'closed']);
    }

    public function test_tutup_buku_berhasil_jika_seluruh_hari_sebelumnya_sudah_ditutup(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-11-20';

        // Pastikan seluruh hari sebelumnya sudah berstatus closed
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);

        $laporanTarget = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporanTarget->update([
            'status' => 'open',
            'kasir_verified_at' => now(),
            'kasir_verified_nip' => '20999',
            'kasir_verified_name' => 'Kasir Siti',
        ]);

        // Mock supervisorAuth agar lolos
        $this->mock(SupervisorAuthService::class, function ($mock) {
            $mock->shouldReceive('verify')
                ->andReturn([
                    'success' => true,
                    'message' => 'Verifikasi berhasil sebagai Kepala Toko.',
                    'user' => (object) ['id' => 1, 'nip' => '20144', 'nama' => 'Budi Santoso'],
                    'role' => 'Kepala Toko',
                ]);
        });

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.tutupBuku', $laporanTarget->id), [
                'nip' => '20144',
                'password' => 'secret',
            ]);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));

        $laporanTarget->refresh();
        $this->assertEquals('closed', $laporanTarget->status);
    }

    public function test_tutup_buku_diblokir_bila_ada_hari_open_nihil_sebelumnya_dan_diizinkan_setelah_ditutup(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-10-20';
        $libur = '2026-10-15';

        // Pastikan seluruh hari sebelumnya sudah closed
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);

        // Buat satu hari kosong (libur / 0 transaksi) berstatus open -> sesuai SOP ketat wajib tutup buku berurutan
        $laporanLibur = LaporanHarian::firstOrCreate(
            ['tanggal' => $libur, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporanLibur->notaPenjualan()->delete();
        $laporanLibur->pembelian()->delete();
        $laporanLibur->update([
            'status' => 'open',
            'pinjam_modal_kasir' => 0,
            'tambahan_modal' => 0,
            'setor_laba_mkl' => 0,
            'setor_modal_mkl' => 0,
            'pembulatan' => 0,
            'kasir_verified_at' => null,
        ]);

        $laporanTarget = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporanTarget->update([
            'status' => 'open',
            'kasir_verified_at' => now(),
            'kasir_verified_nip' => '20999',
            'kasir_verified_name' => 'Kasir Siti',
        ]);

        $this->mock(SupervisorAuthService::class, function ($mock) {
            $mock->shouldReceive('verify')
                ->andReturn([
                    'success' => true,
                    'message' => 'Verifikasi berhasil sebagai Kepala Toko.',
                    'user' => (object) ['id' => 1, 'nip' => '20144', 'nama' => 'Budi Santoso'],
                    'role' => 'Kepala Toko',
                ]);
        });

        // 1. Saat hari libur nihil masih open -> tutup buku hari berikutnya DITOLAK (422)
        $resBlocked = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.tutupBuku', $laporanTarget->id), [
                'nip' => '20144',
                'password' => 'secret',
            ]);
        $resBlocked->assertStatus(422);
        $this->assertStringContainsString('15/10/2026', (string) $resBlocked->json('message'));

        // 2. Setelah hari nihil tersebut ditutup buku -> tutup buku target DIIZINKAN (200)
        $laporanLibur->update(['status' => 'closed']);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.tutupBuku', $laporanTarget->id), [
                'nip' => '20144',
                'password' => 'secret',
            ]);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));

        $laporanTarget->refresh();
        $this->assertEquals('closed', $laporanTarget->status);
    }

    public function test_viewing_past_date_before_system_start_does_not_create_record_and_shows_notice(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $pastDate = '2002-01-01';
        $pastMonthEnd = '2002-01-31';

        // Pastikan tidak ada data pada tahun 2002 dan toko punya tanggal awal lebih baru
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', '2026-01-01')
            ->delete();

        $firstStartDate = now()->subDays(2)->format('Y-m-d');
        LaporanHarian::firstOrCreate(
            ['kode_toko' => $user->kode_toko, 'tanggal' => $firstStartDate],
            ['saldo_awal' => 0, 'status' => 'closed']
        );

        // 1. Buka /harian pada tanggal 01/01/2002 (sebelum awal penggunaan sistem)
        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('harian.index', ['tanggal' => $pastDate]));

        $response->assertStatus(200);
        $response->assertSee('ARSIP KOSONG');
        $response->assertSee('sebelum awal penggunaan sistem');
        $response->assertDontSee('id="btnTutupBukuHarian"', false);

        // TIDAK boleh membuat record laporan baik di 2002-01-01 maupun 2002-01-31
        $this->assertDatabaseMissing('laporan_harian', [
            'kode_toko' => $user->kode_toko,
            'tanggal' => $pastDate,
        ], 'db_makelaran');
        $this->assertDatabaseMissing('laporan_harian', [
            'kode_toko' => $user->kode_toko,
            'tanggal' => $pastMonthEnd,
        ], 'db_makelaran');

        // 2. Filter /riwayat pada bulan/tahun lampau (Januari 2024) TIDAK boleh membuat record baru apa pun
        $countBefore = LaporanHarian::where('kode_toko', $user->kode_toko)->count();

        $riwayatRes = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('riwayat.index', ['bulan' => 1, 'tahun' => 2024]));

        $riwayatRes->assertStatus(200);
        $riwayatRes->assertSee('Belum ada laporan harian pada periode');
        $this->assertSame($countBefore, LaporanHarian::where('kode_toko', $user->kode_toko)->count());
        $this->assertDatabaseMissing('laporan_harian', [
            'kode_toko' => $user->kode_toko,
            'tanggal' => '2024-01-31',
        ], 'db_makelaran');

        // 3. Tanggal lampau SETELAH awal penggunaan sistem (kemarin, yang berada setelah $firstStartDate)
        //    tetap dibuatkan record open saat dibuka di /harian agar SOP tutup buku berurutan tetap berjalan
        $missedOperationalDate = now()->subDay()->format('Y-m-d');
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', $missedOperationalDate)
            ->delete();

        $afterStartRes = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('harian.index', ['tanggal' => $missedOperationalDate]));

        $afterStartRes->assertStatus(200);
        $afterStartRes->assertDontSee('ARSIP KOSONG');
        $this->assertDatabaseHas('laporan_harian', [
            'kode_toko' => $user->kode_toko,
            'tanggal' => $missedOperationalDate,
            'status' => 'open',
        ], 'db_makelaran');
    }

    public function test_brand_new_store_never_creates_past_records_on_harian_riwayat_sync_or_export(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // Simulasikan toko baru yang belum pernah memiliki record laporan sama sekali
        LaporanHarian::where('kode_toko', $user->kode_toko)->delete();

        $session = [
            'kode_toko' => $user->kode_toko,
            'nama_toko' => $user->nama_toko,
            'kode_toko_str' => $user->kode_toko_str,
        ];

        // 1. Buka /harian tanggal lampau (01/01/2002) -> 0 record terbuat
        $this->actingAs($user, 'makelaran')
            ->withSession($session)
            ->get(route('harian.index', ['tanggal' => '2002-01-01']))
            ->assertStatus(200)
            ->assertSee('ARSIP KOSONG')
            ->assertDontSee('id="btnTutupBukuHarian"', false);

        $this->assertSame(0, LaporanHarian::where('kode_toko', $user->kode_toko)->count());

        // 2. Filter /riwayat bulan lampau & bulan berjalan -> 0 record terbuat (strictly read-only)
        $this->actingAs($user, 'makelaran')
            ->withSession($session)
            ->get(route('riwayat.index', ['bulan' => 1, 'tahun' => 2025]))
            ->assertStatus(200)
            ->assertSee('Belum ada laporan harian pada periode');

        $this->actingAs($user, 'makelaran')
            ->withSession($session)
            ->get(route('riwayat.index', ['bulan' => (int) date('m'), 'tahun' => (int) date('Y')]))
            ->assertStatus(200);

        $this->assertSame(0, LaporanHarian::where('kode_toko', $user->kode_toko)->count());

        // 3. LaporanSyncService::syncMonthlyRecords untuk bulan lampau -> 0 record terbuat
        LaporanSyncService::syncMonthlyRecords(2025, 1, $user->kode_toko, $user->id);
        $this->assertSame(0, LaporanHarian::where('kode_toko', $user->kode_toko)->count());

        // 4. Buka /harian HARI INI -> hanya membuat 1 record perdana untuk HARI INI saja
        $todayStr = now()->format('Y-m-d');
        $this->actingAs($user, 'makelaran')
            ->withSession($session)
            ->get(route('harian.index'))
            ->assertStatus(200)
            ->assertDontSee('ARSIP KOSONG');

        $this->assertSame(1, LaporanHarian::where('kode_toko', $user->kode_toko)->count());
        $this->assertDatabaseHas('laporan_harian', [
            'kode_toko' => $user->kode_toko,
            'tanggal' => $todayStr,
            'status' => 'open',
        ], 'db_makelaran');
    }

    public function test_buka_buku_only_allowed_for_today(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // 1. Hari lampau (kemarin) harus ditolak
        $pastDate = now()->subDays(2)->format('Y-m-d');
        $laporanPast = LaporanHarian::firstOrCreate(
            ['tanggal' => $pastDate, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $laporanPast->update(['status' => 'closed']);

        $resPast = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.bukaBuku', $laporanPast->id));

        $resPast->assertStatus(422);
        $this->assertStringContainsString('hari ini', $resPast->json('message'));

        // 2. Hari ini diizinkan tanpa NIP/password
        $todayDate = now()->format('Y-m-d');
        $laporanToday = LaporanHarian::firstOrCreate(
            ['tanggal' => $todayDate, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $laporanToday->update(['status' => 'closed']);

        $resToday = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.bukaBuku', $laporanToday->id));

        $resToday->assertStatus(200);
        $laporanToday->refresh();
        $this->assertEquals('open', $laporanToday->status);
    }

    public function test_closed_day_rejects_new_pembelian(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-11-15';
        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $laporan->update(['status' => 'closed']);

        $response = $this->actingAs($user, 'makelaran')
            ->postJson(route('pembelian.store'), [
                'laporan_harian_id' => $laporan->id,
                'nama_supplier' => 'Supplier X',
                'harga_total' => 50000,
            ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Tutup Laporan', $response->json('message'));
    }

    public function test_closed_day_rejects_financial_field_updates(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-11-15';
        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $laporan->update(['status' => 'closed']);

        $response = $this->actingAs($user, 'makelaran')
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $laporan->id,
                'pinjam_modal_kasir' => 10000,
            ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Tutup Laporan', $response->json('message'));
    }

    public function test_setor_laba_and_modal_allowed_on_non_end_of_month_day(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // A7 & A8: Tanggal bukan akhir bulan (tanggal 10) kini diizinkan untuk Setor Laba & Setor Modal pada hari ini
        $tanggal = '2026-11-10';
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);
        // Bersihkan setor_laba_mkl lain pada bulan November 2026 agar tidak terblokir batas 1x/bulan
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->whereBetween('tanggal', ['2026-11-01', '2026-11-30'])
            ->update(['setor_laba_mkl' => 0]);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 500000, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        $this->travelTo(Carbon::parse($tanggal.' 10:00:00'));

        try {
            $response = $this->actingAs($user, 'makelaran')
                ->withSession(['kode_toko' => $user->kode_toko])
                ->postJson(route('harian.field'), [
                    'laporan_harian_id' => $laporan->id,
                    'setor_laba_mkl' => 50000,
                    'setor_modal_mkl' => 100000,
                ]);

            $response->assertStatus(200)
                ->assertJson(['success' => true]);

            $laporan->refresh();
            $this->assertEquals(50000.0, (float) $laporan->setor_laba_mkl);
            $this->assertEquals(100000.0, (float) $laporan->setor_modal_mkl);
        } finally {
            $this->travelBack();
        }
    }

    public function test_pembelian_requires_attachment(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-11-25';
        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open']);

        // Kirim tanpa attachment
        $response = $this->actingAs($user, 'makelaran')
            ->postJson(route('pembelian.store'), [
                'laporan_harian_id' => $laporan->id,
                'nama_supplier' => 'Supplier Test',
                'harga_total' => 75000,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['attachment']);
    }

    public function test_nota_requires_user_sales(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-11-25';
        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open']);

        // Kirim tanpa sales
        $response = $this->actingAs($user, 'makelaran')
            ->postJson(route('nota.store'), [
                'laporan_harian_id' => $laporan->id,
                'kasir' => 'Kasir Cibinong',
                'items' => [
                    [
                        'nama_barang' => 'Barang A',
                        'qty' => 1,
                        'harga_satuan' => 10000,
                    ],
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['sales']);
    }

    public function test_verify_kasir_endpoint(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = now()->format('Y-m-d');

        // Pastikan seluruh hari sebelumnya closed agar pengujian fokus pada kasir belum verifikasi
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );

        $this->mock(SupervisorAuthService::class, function ($mock) {
            $mock->shouldReceive('verifyKasir')
                ->andReturn([
                    'success' => true,
                    'message' => 'Kasir berhasil diverifikasi.',
                    'user' => (object) ['nip' => '20324', 'nama' => 'Kasir Siti'],
                ]);
        });

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.verifyKasir', $laporan->id), [
                'nip' => '20324',
                'password' => 'secret',
            ]);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));
        $this->assertEquals('Kasir Siti', $response->json('kasir.nama'));

        $laporan->refresh();
        $this->assertTrue($laporan->isKasirVerified(), 'Laporan harian harus mencatat verifikasi kasir.');
        $this->assertEquals('20324', $laporan->kasir_verified_nip);
        $this->assertEquals('Kasir Siti', $laporan->kasir_verified_name);
        $this->assertNotNull($laporan->kasir_verified_at);
    }

    public function test_buka_buku_resets_kasir_verification(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = now()->format('Y-m-d');

        // Pastikan seluruh hari sebelumnya closed agar pengujian fokus pada kasir belum verifikasi
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $laporan->update([
            'status' => 'closed',
            'kasir_verified_at' => now(),
            'kasir_verified_nip' => '20324',
            'kasir_verified_name' => 'Kasir Siti',
            'closed_at' => now(),
            'closed_by_nip' => '20144',
            'closed_by_name' => 'Kepala Toko',
        ]);

        // Buat nota penjualan berstatus approved dengan data approval
        $nota = NotaPenjualan::updateOrCreate(
            ['kode_nota' => 'NOTA-TEST-BUKABUKU'],
            [
                'laporan_harian_id' => $laporan->id,
                'status' => 'approved',
                'kasir' => 'Kasir Siti',
                'sales' => 'Sales Budi',
                'kepala_toko' => 'Kepala Toko',
                'approved_by' => $user->id,
                'approved_at' => now(),
                'bayar_nominal' => 100000,
                'kembalian' => 0,
            ]
        );
        $nota->update([
            'laporan_harian_id' => $laporan->id,
            'status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
            'kepala_toko' => 'Kepala Toko',
        ]);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.bukaBuku', $laporan->id));

        $response->assertStatus(200);
        $laporan->refresh();
        $this->assertEquals('open', $laporan->status);
        $this->assertFalse($laporan->isKasirVerified());
        $this->assertNull($laporan->kasir_verified_at);
        $this->assertNull($laporan->kasir_verified_nip);

        // Pastikan nota_penjualan direset ke pending dan approval info di-null-kan
        $nota->refresh();
        $this->assertEquals('pending', $nota->status);
        $this->assertNull($nota->approved_by);
        $this->assertNull($nota->approved_at);
        $this->assertNull($nota->kepala_toko);
    }

    public function test_index_page_contains_keterangan_column_and_no_two_decimal_currency(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = now()->format('Y-m-d');
        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('harian.index', ['tanggal' => $tanggal]));

        $response->assertStatus(200);
        $response->assertSee('KETERANGAN');
        // Pastikan tidak ada format ,00 pada halaman
        $this->assertStringNotContainsString(',00', $response->getContent());
    }

    public function test_attachment_download_returns_successful_stream(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        Storage::fake('local');
        $fakePath = 'pembelian/dummy.pdf';
        Storage::disk('local')->put($fakePath, 'PDF content test');

        $tanggal = now()->format('Y-m-d');

        // Pastikan seluruh hari sebelumnya closed agar pengujian fokus pada kasir belum verifikasi
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );

        $pembelian = Pembelian::create([
            'laporan_harian_id' => $laporan->id,
            'nama_supplier' => 'Supplier Dummy',
            'harga_total' => 50000,
            'attachment_path' => $fakePath,
        ]);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('pembelian.attachment', $pembelian->id));

        $response->assertStatus(200);

        $pembelian->delete();
    }

    public function test_setor_laba_positif_limited_to_once_per_month_while_same_day_edit_and_negative_correction_allowed(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // Gunakan hari ini dan kemarin (jika tanggal 1, gunakan bulan berjalan aman dengan hari ini & 2 hari lalu? Cek tanggal >= 2)
        $today = now();
        $firstDate = $today->day >= 2
            ? $today->copy()->subDay()->format('Y-m-d')
            : $today->copy()->startOfMonth()->format('Y-m-d');
        $secondDate = $today->day >= 2
            ? $today->format('Y-m-d')
            : $today->copy()->addDay()->format('Y-m-d');

        // Pastikan tidak ada tanggal sebelumnya yang masih open agar tidak kena guard hari belum ditutup
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $secondDate)
            ->update(['status' => 'closed']);

        // Bersihkan setor_laba_mkl lain di bulan yang sama agar test deterministik
        $monthStart = $today->copy()->startOfMonth()->format('Y-m-d');
        $monthEnd = $today->copy()->endOfMonth()->format('Y-m-d');
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->whereBetween('tanggal', [$monthStart, $monthEnd])
            ->update(['setor_laba_mkl' => 0]);

        $laporanPertama = LaporanHarian::firstOrCreate(
            ['tanggal' => $firstDate, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $laporanPertama->update([
            'setor_laba_mkl' => 250000,
            'status' => 'closed',
        ]);

        $laporanKedua = LaporanHarian::firstOrCreate(
            ['tanggal' => $secondDate, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporanKedua->update([
            'setor_laba_mkl' => 0,
            'status' => 'open',
        ]);

        $session = [
            'kode_toko' => $user->kode_toko,
            'nama_toko' => $user->nama_toko,
            'kode_toko_str' => $user->kode_toko_str,
        ];

        // 1. Input setor_laba_mkl positif kedua di tanggal lain dalam bulan yang sama harus DITOLAK (422)
        $resReject = $this->actingAs($user, 'makelaran')
            ->withSession($session)
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $laporanKedua->id,
                'setor_laba_mkl' => 100000,
            ]);

        $resReject->assertStatus(422);
        $this->assertStringContainsString('1 kali dalam sebulan', (string) $resReject->json('message'));

        // 2. Koreksi negatif (< 0) di tanggal lain tetap DIIZINKAN (200)
        $resNegative = $this->actingAs($user, 'makelaran')
            ->withSession($session)
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $laporanKedua->id,
                'setor_laba_mkl' => -50000,
            ]);
        $resNegative->assertStatus(200);

        // 3. Reset nilai ke 0 tetap DIIZINKAN (200)
        $resZero = $this->actingAs($user, 'makelaran')
            ->withSession($session)
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $laporanKedua->id,
                'setor_laba_mkl' => 0,
            ]);
        $resZero->assertStatus(200);

        // 4. Mengedit setor_laba_mkl positif pada tanggal YANG SAMA (hari ini) tetap DIIZINKAN (200)
        $laporanPertama->update(['setor_laba_mkl' => 0]);

        $resFirstToday = $this->actingAs($user, 'makelaran')
            ->withSession($session)
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $laporanKedua->id,
                'setor_laba_mkl' => 250000,
            ]);
        $resFirstToday->assertStatus(200);

        $resSameDay = $this->actingAs($user, 'makelaran')
            ->withSession($session)
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $laporanKedua->id,
                'setor_laba_mkl' => 300000,
            ]);
        $resSameDay->assertStatus(200);
        $this->assertEquals(300000.0, (float) $laporanKedua->fresh()->setor_laba_mkl);
    }
}
