<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\User;
use App\Services\DocumentSecurityService;
use Tests\TestCase;

class LaporanVerificationTest extends TestCase
{
    protected function getTestUser(): ?User
    {
        return User::first();
    }

    public function test_qrcode_vendor_asset_exists(): void
    {
        $path = public_path('vendor/qrcode/qrcode.min.js');
        $this->assertFileExists($path);
        $this->assertGreaterThan(10000, filesize($path));
    }

    public function test_print_barcode_view_returns_svg_barcode_and_verification_data(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found in database.');
        }

        $tanggal = '2026-11-20';
        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            [
                'saldo_awal' => 1000000,
                'pinjam_modal_kasir' => 0,
                'tambahan_modal' => 0,
                'setor_laba_mkl' => 0,
                'setor_modal_mkl' => 0,
                'pembulatan' => 0,
                'status' => 'closed',
            ]
        );
        $laporan->update(['status' => 'closed']);

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'store_call' => 'Toko Cibinong',
                'kode_toko_str' => 'CBN',
            ])
            ->get(route('harian.printBarcode', ['tanggal' => $tanggal]));

        $response->assertStatus(200);
        $response->assertSee('WARNA ABADI');
        $response->assertSee('BUKTI PENGESAHAN DOKUMEN');
        $response->assertSee('JEJAK OTORISASI DIGITAL');
        $response->assertSee('BARCODE SCAN HP (VERIFIKASI)');
        $response->assertSee('id="qrcode"', false);
        $response->assertSee('vendor/qrcode/qrcode.min.js');

        // Pastikan tidak ada list transaksi pembelian dan penjualan di slip barcode
        $response->assertDontSee('PEMBELIAN (');
        $response->assertDontSee('PENJUALAN (');
    }

    public function test_public_verification_with_valid_token_returns_verified_status(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found in database.');
        }

        $tanggal = '2026-11-20';
        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            [
                'saldo_awal' => 1000000,
                'status' => 'open',
            ]
        );

        $laporan->update([
            'status' => 'closed',
            'kasir_verified_at' => now(),
            'kasir_verified_nip' => '20423',
            'kasir_verified_name' => 'Risha Kasir',
            'closed_at' => now(),
            'closed_by_nip' => '10291',
            'closed_by_name' => 'Pak Budi',
            'closing_notes' => 'Tutup buku shift reguler',
        ]);
        $laporan->refresh();

        $token = DocumentSecurityService::generateVerificationToken($laporan);
        $this->assertSame(32, strlen($token));

        // Akses publik tanpa login
        $response = $this->get(route('harian.verifikasi', [
            'id' => $laporan->id,
            'token' => $token,
        ]));

        $response->assertStatus(200);
        $response->assertSee('PT CAT WARNA ABADI');
        $response->assertSee('Dokumen Sah &amp; Terverifikasi', false);
        $response->assertSee($laporan->kode_toko);
        $response->assertSee('Saldo Akhir Resmi Server');
        $response->assertSee('Risha Kasir');
        $response->assertSee('Pak Budi');
        $response->assertSee('20***23');
        $response->assertSee('10***91');
    }

    public function test_public_verification_with_invalid_token_warns_tampering(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found in database.');
        }

        $tanggal = '2026-11-20';
        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 1000000, 'status' => 'open']
        );

        // Akses publik dengan token palsu -> harus mengembalikan 404 & respon seragam anti-enumerasi
        $response = $this->get(route('harian.verifikasi', [
            'id' => $laporan->id,
            'token' => 'invalid_forged_token',
        ]));

        $response->assertStatus(404);
        $response->assertSee('Peringatan: Tidak Terverifikasi');
        $response->assertSee('Dokumen Tidak Ditemukan atau Token Tidak Valid');
        // Pastikan angka rahasia keuangan server disembunyikan
        $response->assertDontSee('Saldo Akhir Resmi Server');
    }

    public function test_public_verification_with_nonexistent_id_returns_404_and_clean_notice(): void
    {
        $response = $this->get(route('harian.verifikasi', [
            'id' => 999999999,
            'token' => 'dummy',
        ]));

        $response->assertStatus(404);
        $response->assertSee('Peringatan: Tidak Terverifikasi');
        $response->assertSee('Dokumen Tidak Ditemukan atau Token Tidak Valid');
        $response->assertDontSee('Saldo Akhir Resmi Server');
    }
}
