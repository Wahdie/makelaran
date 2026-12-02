<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\User;
use App\Services\SupervisorAuthService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TutupBukuAndDetailTest extends TestCase
{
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
                'message' => 'Kasir bertugas harus melakukan verifikasi terlebih dahulu sebelum tutup buku.',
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
        $this->assertStringContainsString('belum ditutup buku', $response->json('message'));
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

    public function test_tutup_buku_diizinkan_meski_ada_hari_libur_kosong_sebelumnya(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-10-20';
        $libur = '2026-10-15';

        // Pastikan seluruh hari sebelumnya yang ada transaksi sudah closed
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', '<', $tanggal)
            ->update(['status' => 'closed']);

        // Buat satu hari kosong (libur / 0 transaksi) berstatus open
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

    public function test_viewing_past_date_without_activity_does_not_create_database_record(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $pastDate = '2022-03-15';

        // Pastikan tidak ada data awal
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->where('tanggal', $pastDate)
            ->delete();

        $this->assertDatabaseMissing('laporan_harian', [
            'kode_toko' => $user->kode_toko,
            'tanggal' => $pastDate,
        ], 'db_makelaran');

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('harian.index', ['tanggal' => $pastDate]));

        $response->assertStatus(200);
        $response->assertSee('ARSIP KOSONG');

        // Pastikan record tetap TIDAK dibuat di database setelah GET request
        $this->assertDatabaseMissing('laporan_harian', [
            'kode_toko' => $user->kode_toko,
            'tanggal' => $pastDate,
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
        $this->assertStringContainsString('Tutup Buku', $response->json('message'));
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
        $this->assertStringContainsString('Tutup Buku', $response->json('message'));
    }

    public function test_setor_laba_only_allowed_on_end_of_month(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // Tanggal bukan akhir bulan (contoh tanggal 10)
        $tanggal = '2026-11-10';
        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open']);

        $response = $this->actingAs($user, 'makelaran')
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $laporan->id,
                'setor_laba_mkl' => 50000,
            ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('akhir bulan', $response->json('message'));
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
}
