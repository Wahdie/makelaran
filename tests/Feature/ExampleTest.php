<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\NotaPenjualan;
use App\Models\User;
use App\Services\StoreStaffAreaService;
use Database\Seeders\LaporanHarianSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/');
        $response->assertRedirect('/login');

        $responseHarian = $this->get('/harian');
        $responseHarian->assertRedirect('/login');
    }

    public function test_login_page_renders_successfully(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        $response->assertSee('Sistem Makelaran Web');
    }

    public function test_authenticated_user_can_access_harian(): void
    {
        // Ambil store dari db_wamb
        $user = User::first();
        if (! $user) {
            $this->markTestSkipped('Tidak ada user store di db_wamb.');
        }

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get('/harian');

        $response->assertStatus(200);
        $response->assertSee('Laporan Makelaran');
        $response->assertSee('Tabel Pembelian');
        $response->assertSee('Tabel Penjualan');
        $response->assertSee('Saldo Akhir Laporan Harian');
    }

    public function test_financial_calculation_logic(): void
    {
        $this->seed(LaporanHarianSeeder::class);
        $laporan = LaporanHarian::where('tanggal', date('Y-m-d'))->where('kode_toko', '12/20')->first();
        $this->assertNotNull($laporan, 'Laporan harian seeder harus ada.');

        $totalBeli = (float) $laporan->pembelian()->sum('harga_total');
        $totalJual = (float) DB::connection('db_makelaran')
            ->table('nota_item')
            ->join('nota_penjualan', 'nota_item.nota_penjualan_id', '=', 'nota_penjualan.id')
            ->where('nota_penjualan.laporan_harian_id', $laporan->id)
            ->sum('nota_item.total');

        $this->assertGreaterThan(0, $totalBeli);
        $this->assertGreaterThan(0, $totalJual);

        $labaRugi = $totalJual - $totalBeli;
        $labaPenjualan = max(0, $labaRugi);
        $rugiPenjualan = max(0, -$labaRugi);

        $saldoAkhir = (float) $laporan->saldo_awal
            + (float) $laporan->tambahan_modal
            + (float) $laporan->pinjam_modal_kasir
            + $labaPenjualan
            - $rugiPenjualan
            - (float) $laporan->setor_laba_mkl
            - (float) $laporan->setor_modal_mkl
            + (float) $laporan->pembulatan;

        $this->assertIsFloat($saldoAkhir);

        // Test export download
        $user = User::first();
        $exportResponse = $this->actingAs($user, 'makelaran')
            ->get('/riwayat/'.date('Y-m-d').'/export');
        $exportResponse->assertStatus(200);
        $exportResponse->assertHeader('content-disposition');
    }

    public function test_nota_approval_handles_non_bcrypt_passwords(): void
    {
        $user = User::first();
        if (! $user) {
            $this->markTestSkipped('Data user tidak ditemukan.');
        }

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => date('Y-m-d'), 'kode_toko' => '12/20'],
            ['created_by' => $user->id]
        );

        $nota = NotaPenjualan::firstOrCreate(
            ['kode_nota' => 'TESTPENDING01'],
            [
                'laporan_harian_id' => $laporan->id,
                'status' => 'pending',
            ]
        );
        $nota->update(['status' => 'pending']); // Pastikan status pending sebelum test

        // 1. Test dengan password salah tanpa menimbulkan error Bcrypt exception
        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => '12/20'])
            ->postJson("/nota/{$nota->id}/approve", [
                'nip' => '20144',
                'password' => 'wrongpassword',
            ]);

        $response->assertStatus(403);
        $response->assertJson(['success' => false]);

        // 2. Test approval berhasil dengan password MD5 '123456'
        $responseSuccess = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => '12/20'])
            ->postJson("/nota/{$nota->id}/approve", [
                'nip' => '20144',
                'password' => '123456',
            ]);

        $responseSuccess->assertStatus(200);
        $responseSuccess->assertJson(['success' => true]);
        $this->assertEquals('approved', $nota->fresh()->status);
    }

    public function test_rekap_bulanan_and_riwayat_unified(): void
    {
        $user = User::first();
        if (! $user) {
            $this->markTestSkipped('Data user tidak ditemukan.');
        }

        // Pastikan minimal ada 1 aktivitas pada bulan berjalan agar tombol aksi harian tampil
        $lapAktif = LaporanHarian::firstOrCreate(
            ['tanggal' => now()->format('Y-m-d'), 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $lapAktif->update(['tambahan_modal' => max(10000, (float) $lapAktif->tambahan_modal)]);

        // Test /riwayat renders with all requested columns matching screenshot
        $responseRiwayat = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get('/riwayat');
        $responseRiwayat->assertStatus(200);
        $responseRiwayat->assertSee('Rincian Per Hari');
        $responseRiwayat->assertSee('SALDO AWAL');
        $responseRiwayat->assertSee('PINJAM KASIR');
        $responseRiwayat->assertSee('TAMBAH MODAL');
        $responseRiwayat->assertSee('TOTAL BELI');
        $responseRiwayat->assertSee('TOTAL JUAL');
        $responseRiwayat->assertSee('LABA/RUGI');
        $responseRiwayat->assertSee('SETOR LABA');
        $responseRiwayat->assertSee('SETOR MODAL');
        $responseRiwayat->assertSee('PEMBULATAN');
        $responseRiwayat->assertSee('SALDO AKHIR');
        $responseRiwayat->assertSee('hari tercatat');
        $responseRiwayat->assertSee('title="Lihat detail"', false);
        $responseRiwayat->assertSee('title="Export Excel Harian', false);
        // Cetak harian dihapus (A5); cetak rekap bulanan tetap ada
        $responseRiwayat->assertDontSee('title="Print Laporan"', false);
        $responseRiwayat->assertSee('Print rekap');
        $responseRiwayat->assertDontSee('>Lihat<', false);
        $responseRiwayat->assertDontSee('>Excel<', false);
        $responseRiwayat->assertDontSee('>Print<', false);
    }

    public function test_harian_contains_attachment_modal_and_clean_nota_table(): void
    {
        $user = User::first();
        if (! $user) {
            $this->markTestSkipped('Data user tidak ditemukan.');
        }

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get('/harian');

        $response->assertStatus(200);
        $response->assertSee('modalAttachment');
        $response->assertSee('openAttachmentModal');
        $response->assertSee('zoomAttachment');
        $response->assertDontSee('(klik item)');
        $response->assertSee('modalPembayaranKasir');
        $response->assertSee('nota_kasir');
        $response->assertSee('nota_sales');
        $response->assertDontSee('id="nota_kepala_toko"', false);
        $response->assertSee('select2-petugas');
        $response->assertSee('select2.min.js');
        $response->assertSee('input_bayar_nominal');
        $response->assertSee('openPaymentModal');
    }

    public function test_nota_store_and_show_with_personnel_and_payment(): void
    {
        $user = User::first();
        if (! $user) {
            $this->markTestSkipped('Data user tidak ditemukan.');
        }

        $today = now()->format('Y-m-d');
        $kodeToko = $user->kode_toko ?? 'MKL';

        LaporanHarian::where('kode_toko', $kodeToko)
            ->where('tanggal', '<', $today)
            ->update(['status' => 'closed']);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $today, 'kode_toko' => $kodeToko],
            ['created_by' => $user->id, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        // Ambil petugas Kasir & Sales valid dari area kecil toko login (A2, A3)
        $staffData = app(StoreStaffAreaService::class)->getStaffForStore($kodeToko, $user->nip_kpltoko);
        if (empty($staffData['kasir_names']) || empty($staffData['sales_names'])) {
            $this->markTestSkipped('Data petugas area kecil tidak tersedia di db_wamb.');
        }

        $validKasir = $staffData['kasir_names'][0];
        $validSales = $staffData['sales_names'][0];

        $payload = [
            'laporan_harian_id' => $laporan->id,
            'kasir' => $validKasir,
            'sales' => $validSales,
            'kepala_toko' => 'Ka.Toko Agus',
            'bayar_nominal' => 150000,
            'kembalian' => 25000,
            'items' => [
                [
                    'kode_barang' => 'BRG-001',
                    'nama_barang' => 'Cat Tembok Avitex 5KG',
                    'qty' => 1,
                    'harga_satuan' => 125000,
                ],
            ],
        ];

        $response = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $kodeToko])
            ->postJson(route('nota.store'), $payload);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $notaId = $response->json('nota_id');
        $this->assertNotNull($notaId);

        $showResponse = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $kodeToko])
            ->getJson("/nota/{$notaId}");

        $showResponse->assertStatus(200)
            ->assertJson([
                'kasir' => $validKasir,
                'sales' => $validSales,
                'kepala_toko' => 'Ka.Toko Agus',
                'bayar_nominal' => 150000,
                'kembalian' => 25000,
            ]);
    }

    public function test_select2_barang_search_and_view_rendering(): void
    {
        $user = User::first();
        if (! $user) {
            $this->markTestSkipped('Data user tidak ditemukan.');
        }

        // Test search endpoint
        $searchResponse = $this->actingAs($user, 'makelaran')
            ->getJson(route('produk.search', ['q' => 'TAPE']));

        $searchResponse->assertStatus(200);
        $this->assertIsArray($searchResponse->json());
        if (! empty($searchResponse->json())) {
            $firstItem = $searchResponse->json()[0];
            $this->assertArrayHasKey('kode_barang', $firstItem);
            $this->assertArrayHasKey('nama_barang', $firstItem);
        }

        // Test rendering select_nama_barang in harian page
        $harianResponse = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get('/harian');

        $harianResponse->assertStatus(200);
        $harianResponse->assertSee('select_nama_barang');
        $harianResponse->assertSee('initSelect2Barang');
        $harianResponse->assertSee('Barang (Max: 50 Karakter)');
    }
}
