<?php

namespace Tests\Feature;

use App\Exports\Sheets\DetailItemPenjualanSheet;
use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\User;
use App\Services\StoreStaffAreaService;
use App\Services\SupervisorAuthService;
use App\Support\LegacyPasswordVerifier;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KasirRevisiPaket1Test extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function getTestUser(): ?User
    {
        return User::whereNotNull('kode_toko')
            ->where('kode_toko', '!=', '')
            ->first();
    }

    /**
     * Tutup seluruh laporan harian sebelum tanggal tertentu untuk toko uji agar guard A12 terkendali.
     */
    protected function closeAllPreviousDays(string $kodeToko, string $beforeDate): void
    {
        LaporanHarian::where('kode_toko', $kodeToko)
            ->where('tanggal', '<', $beforeDate)
            ->update(['status' => 'closed']);
    }

    /**
     * Ambil pasangan valid Kasir & Sales dari area kecil toko login.
     *
     * @return array{kasir: string, sales: string, data: array<string, mixed>}
     */
    protected function getValidAreaStaff(User $user): array
    {
        $service = app(StoreStaffAreaService::class);
        $data = $service->getStaffForStore($user->kode_toko, $user->nip_kpltoko, true);

        if (empty($data['kasir_names']) || empty($data['sales_names'])) {
            $this->markTestSkipped('Data petugas area kecil pada db_wamb kosong untuk toko uji.');
        }

        return [
            'kasir' => $data['kasir_names'][0],
            'sales' => $data['sales_names'][0],
            'data' => $data,
        ];
    }

    public function test_a2_a3_petugas_area_kecil_ordering_and_server_validation(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $service = app(StoreStaffAreaService::class);
        $staffData = $service->getStaffForStore($user->kode_toko, $user->nip_kpltoko, true);

        if (empty($staffData['kasir_groups']) || empty($staffData['sales_groups'])) {
            $this->markTestSkipped('Data petugas area kecil tidak tersedia.');
        }

        // 1. Jika toko sendiri punya petugas, grup pertama WAJIB toko sendiri untuk KEDUANYA (Kasir & Sales)
        $ownKasirGroup = collect($staffData['kasir_groups'])->firstWhere('kode_toko', $user->kode_toko);
        if ($ownKasirGroup) {
            $this->assertTrue($staffData['kasir_groups'][0]['is_own_store']);
            $this->assertEquals($user->kode_toko, $staffData['kasir_groups'][0]['kode_toko']);
        }

        $ownSalesGroup = collect($staffData['sales_groups'])->firstWhere('kode_toko', $user->kode_toko);
        if ($ownSalesGroup) {
            $this->assertTrue($staffData['sales_groups'][0]['is_own_store']);
            $this->assertEquals($user->kode_toko, $staffData['sales_groups'][0]['kode_toko']);
        }

        // 2. Halaman Harian merender <optgroup> untuk Kasir & Sales dengan toko sendiri di atas
        $today = now()->format('Y-m-d');
        $this->closeAllPreviousDays($user->kode_toko, $today);

        $pageRes = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('harian.index'));

        $pageRes->assertStatus(200);
        $pageRes->assertSee('<optgroup', false);
        $pageRes->assertSee('Laba bulan ini belum disetor:');
        if ($ownKasirGroup) {
            $pageRes->assertSee('Toko Ini —', false);
        }

        // 3. Validasi server: nama Kasir/Sales di luar area kecil WAJIB ditolak (422)
        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $today, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        // Cari karyawan aktif dari toko di luar area kecil toko ini (jika ada di db_wamb)
        $outsideStaff = DB::connection('db_wamb')->table('user')
            ->where('status', 2)
            ->whereNotIn('tkkd', $staffData['area_store_codes'])
            ->whereNotNull('nama')
            ->where('nama', '!=', '')
            ->first(['nama']);

        $invalidKasir = ($outsideStaff && ! in_array($outsideStaff->nama, $staffData['kasir_names'], true))
            ? trim((string) $outsideStaff->nama)
            : 'KASIR_LUAR_AREA_INVALID_XYZ';

        $invalidSales = ($outsideStaff && ! in_array($outsideStaff->nama, $staffData['sales_names'], true))
            ? trim((string) $outsideStaff->nama)
            : 'SALES_LUAR_AREA_INVALID_XYZ';

        $rejectRes = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('nota.store'), [
                'laporan_harian_id' => $laporan->id,
                'kasir' => $invalidKasir,
                'sales' => $invalidSales,
                'items' => [
                    ['nama_barang' => 'Cat Uji Area', 'qty' => 1, 'harga_satuan' => 50000],
                ],
            ]);

        $rejectRes->assertStatus(422)
            ->assertJsonValidationErrors(['kasir', 'sales']);

        // 4. Validasi server: petugas dari toko lain DALAM area kecil yang sama HARUS diterima (200)
        $otherStoreKasirGroup = collect($staffData['kasir_groups'])->firstWhere('is_own_store', false);
        $otherStoreSalesGroup = collect($staffData['sales_groups'])->firstWhere('is_own_store', false);

        $chosenKasir = $otherStoreKasirGroup['users'][0]['nama'] ?? $staffData['kasir_names'][0];
        $chosenSales = $otherStoreSalesGroup['users'][0]['nama'] ?? $staffData['sales_names'][0];

        $okRes = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('nota.store'), [
                'laporan_harian_id' => $laporan->id,
                'kasir' => $chosenKasir,
                'sales' => $chosenSales,
                'bayar_nominal' => 50000,
                'items' => [
                    ['nama_barang' => 'Cat Area Valid', 'qty' => 1, 'harga_satuan' => 50000],
                ],
            ]);

        $okRes->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['nota_id', 'kode_nota', 'print_url']);
    }

    public function test_a1_kode_barang_autocomplete_save_freetext_display_and_excel(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // 1. ProdukController::search mengembalikan kode_barang + nama_barang
        $searchRes = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->getJson(route('produk.search'));

        $searchRes->assertStatus(200);
        $products = $searchRes->json();
        if (! empty($products)) {
            $this->assertArrayHasKey('kode_barang', $products[0]);
            $this->assertArrayHasKey('nama_barang', $products[0]);
        }

        // 2. Simpan nota dengan item berkode & item ketik bebas (tanpa kode)
        $today = now()->format('Y-m-d');
        $this->closeAllPreviousDays($user->kode_toko, $today);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $today, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        $staff = $this->getValidAreaStaff($user);

        $storeRes = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('nota.store'), [
                'laporan_harian_id' => $laporan->id,
                'kasir' => $staff['kasir'],
                'sales' => $staff['sales'],
                'bayar_nominal' => 200000,
                'items' => [
                    [
                        'kode_barang' => 'CAT-AV-001',
                        'nama_barang' => 'Avitex Putih 5Kg',
                        'qty' => 1,
                        'harga_satuan' => 125000,
                    ],
                    [
                        'kode_barang' => null,
                        'nama_barang' => 'Barang Ketik Bebas Custom',
                        'qty' => 2,
                        'harga_satuan' => 25000,
                    ],
                ],
            ]);

        $storeRes->assertStatus(200)->assertJson(['success' => true]);
        $notaId = $storeRes->json('nota_id');

        // 3. Detail nota JSON mengembalikan kode_barang dan display_nama ("KODE - Nama")
        $showRes = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->getJson(route('nota.show', $notaId));

        $showRes->assertStatus(200);
        $items = $showRes->json('items');
        $this->assertCount(2, $items);
        $this->assertEquals('CAT-AV-001', $items[0]['kode_barang']);
        $this->assertEquals('CAT-AV-001 - Avitex Putih 5Kg', $items[0]['display_nama']);
        $this->assertNull($items[1]['kode_barang']);
        $this->assertEquals('Barang Ketik Bebas Custom', $items[1]['display_nama']);

        // 4. Halaman Harian menampilkan format "KODE - Nama"
        $harianRes = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('harian.index'));

        $harianRes->assertStatus(200);
        $harianRes->assertSee('CAT-AV-001 - Avitex Putih 5Kg');
        $harianRes->assertSee('Barang Ketik Bebas Custom');

        // 5. Sheet Detail Item Penjualan (Excel harian & bulanan) memuat kolom "Kode Barang"
        $dt = Carbon::parse($today);
        $sheetDaily = new DetailItemPenjualanSheet($dt->month, $dt->year, $user->kode_toko, 'Toko Uji', $today);
        $rows = $sheetDaily->array();
        $this->assertEquals('Kode Barang', $rows[4][2]);
        $this->assertEquals('Nama Barang', $rows[4][3]);

        $codesInSheet = array_column(array_slice($rows, 5, -1), 2);
        $namesInSheet = array_column(array_slice($rows, 5, -1), 3);
        $this->assertContains('CAT-AV-001', $codesInSheet);
        $this->assertContains('-', $codesInSheet);
        $this->assertContains('Avitex Putih 5Kg', $namesInSheet);
        $this->assertContains('Barang Ketik Bebas Custom', $namesInSheet);
    }

    public function test_a6_hide_per_nota_badges_and_reject_buka_buku_when_hq_approved(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $today = now()->format('Y-m-d');
        $this->closeAllPreviousDays($user->kode_toko, $today);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $today, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update([
            'status' => 'open',
            'hq_approved_at' => null,
            'hq_approved_by' => null,
            'hq_approved_name' => null,
        ]);

        NotaPenjualan::create([
            'laporan_harian_id' => $laporan->id,
            'kode_nota' => 'A6TEST'.rand(100, 999),
            'status' => 'pending',
            'kasir' => 'Kasir Uji',
            'sales' => 'Sales Uji',
        ]);

        // Badge Pending / Approved per nota TIDAK tampil di UI kasir (Harian & Detail)
        $harianOpen = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('harian.index'));

        $harianOpen->assertStatus(200);
        $harianOpen->assertDontSee('>Pending<', false);
        $harianOpen->assertDontSee('>Approved<', false);
        $harianOpen->assertDontSee('khusus akhir bulan');
        $harianOpen->assertDontSee('approval_notes');

        // Set laporan menjadi closed + hq_approved_at terisi ("Laporan Selesai")
        $laporan->update([
            'status' => 'closed',
            'closed_at' => now(),
            'closed_by_nip' => '20144',
            'closed_by_name' => 'Kepala Toko Uji',
            'hq_approved_at' => now(),
            'hq_approved_by' => 999,
            'hq_approved_name' => 'Akunting Pusat Uji',
        ]);

        // Tampil status "Laporan Selesai" & tombol "Buka kembali buku" disembunyikan
        $harianApproved = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('harian.index'));

        $harianApproved->assertStatus(200);
        $harianApproved->assertSee('Laporan Selesai');
        $harianApproved->assertDontSee('Buka kembali buku');

        // Endpoint bukaBuku DITOLAK (422) meskipun tanggal = hari ini
        $bukaRes = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.bukaBuku', $laporan->id));

        $bukaRes->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertStringContainsString('Laporan Selesai', $bukaRes->json('message'));

        $laporan->refresh();
        $this->assertEquals('closed', $laporan->status);
    }

    public function test_a7_a8_setor_bebas_hari_cascades_saldo_and_locks_when_closed(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // Uji tanggal 10 (bukan akhir bulan) dengan cascade ke tanggal 11 & 12 dalam bulan yang sama
        $kodeToko = $user->kode_toko;
        LaporanHarian::where('kode_toko', $kodeToko)
            ->whereBetween('tanggal', ['2026-08-10', '2026-08-12'])
            ->delete();
        $this->closeAllPreviousDays($kodeToko, '2026-08-10');

        $day10 = LaporanHarian::create([
            'tanggal' => '2026-08-10',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 1000000,
            'status' => 'open',
        ]);
        $day11 = LaporanHarian::create([
            'tanggal' => '2026-08-11',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 1000000,
            'status' => 'open',
        ]);
        $day12 = LaporanHarian::create([
            'tanggal' => '2026-08-12',
            'kode_toko' => $kodeToko,
            'saldo_awal' => 1000000,
            'status' => 'open',
        ]);

        $this->travelTo(Carbon::parse('2026-08-10 10:00:00'));

        try {
            $res = $this->actingAs($user, 'makelaran')
                ->withSession(['kode_toko' => $kodeToko])
                ->postJson(route('harian.field'), [
                    'laporan_harian_id' => $day10->id,
                    'setor_laba_mkl' => 150000,
                    'setor_modal_mkl' => 250000,
                ]);

            $res->assertStatus(200)->assertJson(['success' => true]);

            // Saldo akhir hari 10 = 1.000.000 - 150.000 - 250.000 = 600.000 -> cascade ke hari 11 & 12
            $this->assertEquals(600000.0, $day10->fresh()->hitungSaldoAkhir());
            $this->assertEquals(600000.0, (float) $day11->fresh()->saldo_awal);
            $this->assertEquals(600000.0, (float) $day12->fresh()->saldo_awal);

            // Tetap terkunci jika laporan berstatus closed
            $day10->update(['status' => 'closed']);
            $lockedRes = $this->actingAs($user, 'makelaran')
                ->withSession(['kode_toko' => $kodeToko])
                ->postJson(route('harian.field'), [
                    'laporan_harian_id' => $day10->id,
                    'setor_laba_mkl' => 10000,
                ]);

            $lockedRes->assertStatus(422)->assertJson(['success' => false]);
        } finally {
            $this->travelBack();
        }
    }

    public function test_a13_pembulatan_range_validation_minus_99_to_99(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $today = now()->format('Y-m-d');
        $this->closeAllPreviousDays($user->kode_toko, $today);

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => $today, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $laporan->update(['status' => 'open', 'hq_approved_at' => null]);

        // Nilai valid: -99, 0, 99
        foreach ([-99, 0, 99] as $validVal) {
            $res = $this->actingAs($user, 'makelaran')
                ->withSession(['kode_toko' => $user->kode_toko])
                ->postJson(route('harian.field'), [
                    'laporan_harian_id' => $laporan->id,
                    'pembulatan' => $validVal,
                ]);

            $res->assertStatus(200);
            $this->assertEquals((float) $validVal, (float) $laporan->fresh()->pembulatan);
        }

        // Nilai tidak valid: -100, 100, 12.5
        foreach ([-100, 100, 12.5] as $invalidVal) {
            $res = $this->actingAs($user, 'makelaran')
                ->withSession(['kode_toko' => $user->kode_toko])
                ->postJson(route('harian.field'), [
                    'laporan_harian_id' => $laporan->id,
                    'pembulatan' => $invalidVal,
                ]);

            $res->assertStatus(422)
                ->assertJsonValidationErrors(['pembulatan']);
        }
    }

    public function test_a11_tab_detail_item_filter_search_pagination_and_store_isolation(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-07-15';
        $tokoA = $user->kode_toko;
        $tokoB = '98/98';

        $lapA = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $tokoA],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $notaA = NotaPenjualan::create([
            'laporan_harian_id' => $lapA->id,
            'kode_nota' => 'DTL-A-001',
            'kasir' => 'Kasir A',
            'sales' => 'Sales A',
            'status' => 'approved',
        ]);
        NotaItem::create([
            'nota_penjualan_id' => $notaA->id,
            'kode_barang' => 'KD-UNIK-A11',
            'nama_barang' => 'CAT_A11_TOKO_SENDIRI',
            'qty' => 3,
            'harga_satuan' => 45000,
            'total' => 135000,
        ]);

        // Buat item milik toko lain di bulan & tahun yang sama -> TIDAK boleh bocor!
        $lapB = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $tokoB],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $notaB = NotaPenjualan::create([
            'laporan_harian_id' => $lapB->id,
            'kode_nota' => 'DTL-B-999',
            'kasir' => 'Kasir B',
            'sales' => 'Sales B',
            'status' => 'approved',
        ]);
        NotaItem::create([
            'nota_penjualan_id' => $notaB->id,
            'kode_barang' => 'KD-RAHASIA-B',
            'nama_barang' => 'BARANG_RAHASIA_TOKO_LAIN_A11',
            'qty' => 1,
            'harga_satuan' => 999000,
            'total' => 999000,
        ]);

        // Akses tab Detail Item dengan filter bulan/tahun + pencarian
        $res = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $tokoA])
            ->get(route('detail-item.index', [
                'bulan' => 7,
                'tahun' => 2026,
                'q' => 'KD-UNIK-A11',
            ]));

        $res->assertStatus(200);
        $res->assertSee('Detail Item Penjualan');
        $res->assertSee('Kode Barang');
        $res->assertSee('DTL-A-001');
        $res->assertSee('KD-UNIK-A11');
        $res->assertSee('CAT_A11_TOKO_SENDIRI');
        $res->assertDontSee('BARANG_RAHASIA_TOKO_LAIN_A11');
        $res->assertDontSee('DTL-B-999');

        // Tanpa search pun data toko lain tetap tidak boleh muncul
        $resAll = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $tokoA])
            ->get(route('detail-item.index', ['bulan' => 7, 'tahun' => 2026]));

        $resAll->assertStatus(200);
        $resAll->assertSee('CAT_A11_TOKO_SENDIRI');
        $resAll->assertDontSee('BARANG_RAHASIA_TOKO_LAIN_A11');
    }

    public function test_a11_tab_detail_item_defaults_to_today_and_supports_daily_and_date_range_filters(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tokoA = $user->kode_toko;
        $tokoB = '98/98';

        $today = Carbon::today();
        $tglToday = $today->format('Y-m-d');
        $tglYesterday = $today->copy()->subDay()->format('Y-m-d');
        $tglThreeDaysAgo = $today->copy()->subDays(3)->format('Y-m-d');

        $createItem = function (string $kodeToko, string $tanggal, string $kodeNota, string $namaBarang, float $total): void {
            $lap = LaporanHarian::firstOrCreate(
                ['tanggal' => $tanggal, 'kode_toko' => $kodeToko],
                ['saldo_awal' => 0, 'status' => 'closed']
            );
            $nota = NotaPenjualan::create([
                'laporan_harian_id' => $lap->id,
                'kode_nota' => $kodeNota,
                'kasir' => 'Kasir Uji',
                'sales' => 'Sales Uji',
                'status' => 'approved',
            ]);
            NotaItem::create([
                'nota_penjualan_id' => $nota->id,
                'kode_barang' => 'KD-'.substr($kodeNota, -4),
                'nama_barang' => $namaBarang,
                'qty' => 1,
                'harga_satuan' => $total,
                'total' => $total,
            ]);
        };

        $createItem($tokoA, $tglToday, 'DTL-HARI-001', 'ITEM_DETAIL_HARI_INI', 10000);
        $createItem($tokoA, $tglYesterday, 'DTL-KMRN-002', 'ITEM_DETAIL_KEMARIN', 20000);
        $createItem($tokoA, $tglThreeDaysAgo, 'DTL-3HR-003', 'ITEM_DETAIL_TIGA_HARI_LALU', 30000);
        $createItem($tokoB, $tglToday, 'DTL-LAIN-999', 'ITEM_DETAIL_TOKO_LAIN_HARI_INI', 99000);

        // 1. Default (tanpa parameter) -> hanya tampilkan item HARI INI milik toko sendiri
        $resDefault = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $tokoA])
            ->get(route('detail-item.index'));

        $resDefault->assertStatus(200);
        $resDefault->assertSee('ITEM_DETAIL_HARI_INI');
        $resDefault->assertDontSee('ITEM_DETAIL_KEMARIN');
        $resDefault->assertDontSee('ITEM_DETAIL_TIGA_HARI_LALU');
        $resDefault->assertDontSee('ITEM_DETAIL_TOKO_LAIN_HARI_INI');

        // 2. Filter harian tanggal kemarin -> hanya item kemarin
        $resHarian = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $tokoA])
            ->get(route('detail-item.index', [
                'mode' => 'harian',
                'tanggal' => $tglYesterday,
            ]));

        $resHarian->assertStatus(200);
        $resHarian->assertSee('ITEM_DETAIL_KEMARIN');
        $resHarian->assertDontSee('ITEM_DETAIL_HARI_INI');
        $resHarian->assertDontSee('ITEM_DETAIL_TIGA_HARI_LALU');

        // 3. Filter rentang waktu (kemarin s/d hari ini) -> item kemarin + hari ini, tanpa 3 hari lalu & tanpa toko lain
        $resRentang = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $tokoA])
            ->get(route('detail-item.index', [
                'mode' => 'rentang',
                'tanggal_mulai' => $tglYesterday,
                'tanggal_selesai' => $tglToday,
            ]));

        $resRentang->assertStatus(200);
        $resRentang->assertSee('ITEM_DETAIL_HARI_INI');
        $resRentang->assertSee('ITEM_DETAIL_KEMARIN');
        $resRentang->assertDontSee('ITEM_DETAIL_TIGA_HARI_LALU');
        $resRentang->assertDontSee('ITEM_DETAIL_TOKO_LAIN_HARI_INI');

        // 4. Filter rentang waktu terbalik (mulai > selesai) otomatis dinormalisasi agar tetap menampilkan rentang valid
        $resReversed = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $tokoA])
            ->get(route('detail-item.index', [
                'mode' => 'rentang',
                'tanggal_mulai' => $tglToday,
                'tanggal_selesai' => $tglThreeDaysAgo,
            ]));

        $resReversed->assertStatus(200);
        $resReversed->assertSee('ITEM_DETAIL_HARI_INI');
        $resReversed->assertSee('ITEM_DETAIL_KEMARIN');
        $resReversed->assertSee('ITEM_DETAIL_TIGA_HARI_LALU');
    }

    public function test_a12_past_date_writes_rejected_while_closing_flow_allowed(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        Storage::fake(config('filesystems.attachment_disk', 'local'));

        $pastDate = now()->subDays(2)->format('Y-m-d');
        $this->closeAllPreviousDays($user->kode_toko, $pastDate);

        $laporanPast = LaporanHarian::firstOrCreate(
            ['tanggal' => $pastDate, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 100000, 'status' => 'open']
        );
        $laporanPast->update([
            'status' => 'open',
            'kasir_verified_at' => null,
            'hq_approved_at' => null,
        ]);

        $pembelianPast = Pembelian::create([
            'laporan_harian_id' => $laporanPast->id,
            'nama_supplier' => 'Supplier Lampau',
            'harga_total' => 50000,
        ]);

        $notaPast = NotaPenjualan::create([
            'laporan_harian_id' => $laporanPast->id,
            'kode_nota' => 'PAST'.rand(100, 999),
            'kasir' => 'Kasir Lampau',
            'sales' => 'Sales Lampau',
            'status' => 'pending',
        ]);

        $staff = $this->getValidAreaStaff($user);

        // 1. Tambah pembelian pada tanggal lampau -> DITOLAK 422
        $resAddBeli = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('pembelian.store'), [
                'laporan_harian_id' => $laporanPast->id,
                'nama_supplier' => 'Supplier Baru Lampau',
                'harga_total' => 20000,
                'attachment' => UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf'),
            ]);
        $resAddBeli->assertStatus(422);

        // 2. Hapus pembelian pada tanggal lampau -> DITOLAK 422
        $resDelBeli = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->deleteJson(route('pembelian.destroy', $pembelianPast->id));
        $resDelBeli->assertStatus(422);

        // 3. Buat nota pada tanggal lampau -> DITOLAK 422
        $resNota = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('nota.store'), [
                'laporan_harian_id' => $laporanPast->id,
                'kasir' => $staff['kasir'],
                'sales' => $staff['sales'],
                'items' => [
                    ['nama_barang' => 'Barang Lampau', 'qty' => 1, 'harga_satuan' => 10000],
                ],
            ]);
        $resNota->assertStatus(422);

        // 4. Edit field finansial pada tanggal lampau -> DITOLAK 422
        $resField = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $laporanPast->id,
                'tambahan_modal' => 25000,
            ]);
        $resField->assertStatus(422);

        // 5. UI pada tanggal lampau menyembunyikan tombol transaksi dan tetap menampilkan Tutup buku harian
        $resPastUi = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('harian.index', ['tanggal' => $pastDate]));

        $resPastUi->assertStatus(200);
        $resPastUi->assertDontSee('+ Tambah pembelian');
        $resPastUi->assertDontSee('+ Tambah penjualan');
        $resPastUi->assertSee('Tutup laporan harian');

        // 6. Alur penutupan (verifyKasir, nota.approve, tutupBuku) pada tanggal lampau TETAP BOLEH (200)
        $this->mock(SupervisorAuthService::class, function ($mock) {
            $mock->shouldReceive('verifyKasir')->andReturn([
                'success' => true,
                'message' => 'OK',
                'user' => (object) ['id' => 10, 'nip' => '20999', 'nama' => 'Kasir Verif'],
            ]);
            $mock->shouldReceive('verify')->andReturn([
                'success' => true,
                'message' => 'OK',
                'user' => (object) ['id' => 11, 'nip' => '20144', 'nama' => 'Kepala Toko Verif'],
                'role' => 'Kepala Toko',
            ]);
        });

        $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.verifyKasir', $laporanPast->id), [
                'nip' => '20999',
                'password' => 'secret',
            ])
            ->assertStatus(200);

        $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('nota.approve', $notaPast->id), [
                'nip' => '20144',
                'password' => 'secret',
            ])
            ->assertStatus(200);

        $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.tutupBuku', $laporanPast->id), [
                'nip' => '20144',
                'password' => 'secret',
            ])
            ->assertStatus(200);

        $this->assertEquals('closed', $laporanPast->fresh()->status);
    }

    public function test_a12_today_blocked_by_unclosed_previous_day_ignores_sparse_and_unblocks_after_close(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $today = now()->format('Y-m-d');
        $dayMinus4 = now()->subDays(4)->format('Y-m-d');
        $dayMinus3 = now()->subDays(3)->format('Y-m-d');
        $dayMinus2 = now()->subDays(2)->format('Y-m-d');
        $dayMinus1 = now()->subDays(1)->format('Y-m-d');

        // Bersihkan range uji & tutup hari-hari lebih tua
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->whereBetween('tanggal', [$dayMinus4, $dayMinus1])
            ->delete();
        $this->closeAllPreviousDays($user->kode_toko, $dayMinus4);

        // Hari -4: open TANPA transaksi (atau hanya pembelian soft-deleted) -> KINI MEMBLOKIR (SOP wajib tutup buku tiap hari)
        $lapEmpty = LaporanHarian::create([
            'tanggal' => $dayMinus4,
            'kode_toko' => $user->kode_toko,
            'saldo_awal' => 0,
            'status' => 'open',
        ]);
        $softDelBeli = Pembelian::create([
            'laporan_harian_id' => $lapEmpty->id,
            'nama_supplier' => 'Supplier Dihapus',
            'harga_total' => 10000,
        ]);
        $softDelBeli->delete();

        // Hari -3: SPARSE (tidak ada record di DB) -> tidak memblokir

        // Hari ini: saat ada record open nihil di Hari -4, transaksi hari ini HARUS DIBLOKIR (422)
        $lapToday = LaporanHarian::firstOrCreate(
            ['tanggal' => $today, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'open']
        );
        $lapToday->update(['status' => 'open', 'hq_approved_at' => null]);

        $resBlockedEmpty = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapToday->id,
                'tambahan_modal' => 10000,
            ]);
        $resBlockedEmpty->assertStatus(422);
        $this->assertStringContainsString(
            Carbon::parse($dayMinus4)->format('d-m-Y'),
            (string) $resBlockedEmpty->json('message')
        );

        // Setelah Hari -4 ditutup buku, hanya tersisa Hari -3 yang sparse (tanpa record) -> transaksi hari ini DIIZINKAN (200)
        $lapEmpty->update(['status' => 'closed']);

        $resAllowedSparse = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapToday->id,
                'tambahan_modal' => 10000,
            ]);
        $resAllowedSparse->assertStatus(200);

        // Sekarang buat Hari -2 (tertua bermasalah) & Hari -1 sama-sama open dengan transaksi aktif
        $lapOldestUnclosed = LaporanHarian::create([
            'tanggal' => $dayMinus2,
            'kode_toko' => $user->kode_toko,
            'saldo_awal' => 0,
            'status' => 'open',
        ]);
        Pembelian::create([
            'laporan_harian_id' => $lapOldestUnclosed->id,
            'nama_supplier' => 'Supplier Belum Tutup',
            'harga_total' => 75000,
        ]);

        $lapNewerUnclosed = LaporanHarian::create([
            'tanggal' => $dayMinus1,
            'kode_toko' => $user->kode_toko,
            'saldo_awal' => 0,
            'status' => 'open',
        ]);
        NotaPenjualan::create([
            'laporan_harian_id' => $lapNewerUnclosed->id,
            'kode_nota' => 'BLK'.rand(100, 999),
            'kasir' => 'Kasir',
            'sales' => 'Sales',
            'status' => 'pending',
        ]);

        $expectedDash = Carbon::parse($dayMinus2)->format('d-m-Y');

        // 1. Transaksi hari ini DITOLAK (422) dan menunjuk tanggal tertua (Hari -2)
        $resBlocked = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapToday->id,
                'tambahan_modal' => 20000,
            ]);
        $resBlocked->assertStatus(422)
            ->assertJsonPath('blocking_date.raw', $dayMinus2)
            ->assertJsonPath('blocking_date.formatted_dash', $expectedDash);

        // 2. UI hari ini: GET /harian menjalankan syncMonthlyRecords() yang otomatis membuat record `open`
        //    untuk Hari -3 yang terlewat di bulan berjalan, sehingga banner menunjuk tanggal tertua belum ditutup
        $expectedUiDate = Carbon::parse($dayMinus3)->month === now()->month ? $dayMinus3 : $dayMinus2;
        $expectedUiDash = Carbon::parse($expectedUiDate)->format('d-m-Y');

        $uiBlocked = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('harian.index'));

        $uiBlocked->assertStatus(200);
        $uiBlocked->assertSee('Transaksi hari ini diblokir');
        $uiBlocked->assertSee('Buka Tanggal '.$expectedUiDash);
        $uiBlocked->assertSee(route('harian.index', ['tanggal' => $expectedUiDate]), false);

        // 3. Setelah seluruh hari sebelumnya (termasuk Hari -3 yang otomatis terbuat, Hari -2, dan Hari -1) ditutup, transaksi hari ini BOLEH LAGI (200)
        LaporanHarian::where('kode_toko', $user->kode_toko)
            ->whereBetween('tanggal', [$dayMinus4, $dayMinus1])
            ->update(['status' => 'closed']);

        $resUnblocked = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->postJson(route('harian.field'), [
                'laporan_harian_id' => $lapToday->id,
                'tambahan_modal' => 30000,
            ]);
        $resUnblocked->assertStatus(200)->assertJson(['success' => true]);
    }

    public function test_penyesuaian_satuan_diskon_kasir_kosong_pembayaran_ringkas_pembulatan_dan_hapus_profil(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // 1. Kolom satuan sudah dihapus dari tabel nota_item
        $this->assertFalse(Schema::connection('db_makelaran')->hasColumn('nota_item', 'satuan'));

        // 2. Route & halaman /profil sudah dihapus (404)
        $this->assertFalse(Route::has('profil.index'));
        $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get('/profil')
            ->assertStatus(404);

        // 3. Halaman Harian: tanpa input satuan/diskon, tanpa kalkulator quick-cash, tanpa tab Profil,
        //    kasir tidak langsung terpilih (selected), dan input pembulatan dibatasi langsung (handleEditFieldInput)
        $today = now()->format('Y-m-d');
        $this->closeAllPreviousDays($user->kode_toko, $today);

        $harianRes = $this->actingAs($user, 'makelaran')
            ->withSession(['kode_toko' => $user->kode_toko])
            ->get(route('harian.index'));

        $harianRes->assertStatus(200);
        $harianRes->assertDontSee('id="input_satuan"', false);
        $harianRes->assertDontSee('id="input_diskon"', false);
        $harianRes->assertDontSee('setQuickCash', false);
        $harianRes->assertDontSee('Pilihan Cepat Nominal', false);
        $harianRes->assertDontSee('Profil akun toko');
        $harianRes->assertSee('handleEditFieldInput');

        // Pastikan <select id="nota_kasir"> tidak memiliki option ber-atribut selected
        $html = $harianRes->getContent();
        if (preg_match('/<select[^>]*id="nota_kasir"[^>]*>(.*?)<\/select>/s', (string) $html, $m)) {
            $this->assertStringNotContainsString(' selected', $m[1]);
        }

        // 4. Sheet Detail Item Penjualan tidak memiliki kolom Satuan
        $dt = Carbon::parse($today);
        $sheet = new DetailItemPenjualanSheet($dt->month, $dt->year, $user->kode_toko, 'Toko Uji', $today);
        $headers = $sheet->array()[4];
        $this->assertNotContains('Satuan', $headers);
        $this->assertEquals(['Tanggal', 'Kode Nota', 'Kode Barang', 'Nama Barang', 'Qty', 'Harga Satuan (Rp)', 'Total (Rp)'], $headers);
    }

    public function test_verify_kasir_allows_kasir_from_same_small_area_and_rejects_outside_area(): void
    {
        $user = User::where('kode_toko', '25/21')->first()
            ?? User::where('status', 1)->where('hapus', 1)->where('status_toko', 1)->whereNotNull('kode_toko')->first();
        if (! $user) {
            $this->markTestSkipped('No active retail store user found.');
        }

        $staffAreaService = app(StoreStaffAreaService::class);
        $areaStoreCodes = $staffAreaService->getAreaStoreCodes($user->kode_toko);
        $otherAreaStores = array_values(array_diff($areaStoreCodes, [trim((string) $user->kode_toko)]));

        if (empty($otherAreaStores)) {
            $this->markTestSkipped('Toko uji tidak memiliki toko lain dalam area kecil yang sama.');
        }

        // Cari kasir aktif di toko lain DALAM area kecil yang sama dengan password lokal '123456'
        $sameAreaKasir = DB::connection('db_wamb')->table('user')
            ->whereIn('tkkd', $otherAreaStores)
            ->whereIn('id_jabatan', StoreStaffAreaService::KASIR_JABATAN_IDS)
            ->where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->whereNotNull('nip')
            ->get(['nip', 'password', 'tkkd'])
            ->first(fn ($u) => LegacyPasswordVerifier::verify('123456', (string) $u->password));

        // Cari kasir aktif di LUAR area kecil dengan password lokal '123456'
        $outsideAreaKasir = DB::connection('db_wamb')->table('user')
            ->whereNotIn('tkkd', $areaStoreCodes)
            ->where(function ($q) use ($user) {
                $q->whereNull('tkkd_asli')->orWhere('tkkd_asli', '!=', $user->kode_toko);
            })
            ->whereIn('id_jabatan', StoreStaffAreaService::KASIR_JABATAN_IDS)
            ->where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->whereNotNull('nip')
            ->get(['nip', 'password', 'tkkd'])
            ->first(fn ($u) => LegacyPasswordVerifier::verify('123456', (string) $u->password));

        if (! $sameAreaKasir || ! $outsideAreaKasir) {
            $this->markTestSkipped('Tidak ditemukan kasir lokal berpassword 123456 di dalam & luar area untuk uji.');
        }

        $authService = app(SupervisorAuthService::class);

        // 1. Kasir dari toko lain dalam area kecil yang sama -> DITERIMA
        RateLimiter::clear('kasir_auth:'.trim((string) $sameAreaKasir->nip));
        $ok = $authService->verifyKasir((string) $sameAreaKasir->nip, '123456', $user->kode_toko);
        $this->assertTrue($ok['success'], $ok['message'] ?? '');

        // 2. Kasir dari LUAR area kecil -> DITOLAK
        RateLimiter::clear('kasir_auth:'.trim((string) $outsideAreaKasir->nip));
        $denied = $authService->verifyKasir((string) $outsideAreaKasir->nip, '123456', $user->kode_toko);
        $this->assertFalse($denied['success']);
        $this->assertStringContainsString('area yang sama', (string) $denied['message']);
    }

    public function test_tutup_laporan_requires_kepala_toko_when_has_transaction_and_allows_deputy_when_nihil(): void
    {
        // Cari Deputy aktif (id_jabatan = 11, approve_lap = 1) dengan password lokal '123456' di toko ritel aktif
        $deputy = DB::connection('db_wamb')->table('user')
            ->where('id_jabatan', 11)
            ->where('approve_lap', 1)
            ->where('status', 2)
            ->where(fn ($q) => $q->whereNull('hapus')->orWhere('hapus', 1))
            ->whereNull('deleted_at')
            ->whereNotNull('nip')
            ->whereNotNull('tkkd')
            ->get(['nip', 'password', 'tkkd'])
            ->first(fn ($u) => LegacyPasswordVerifier::verify('123456', (string) $u->password));

        if (! $deputy) {
            $this->markTestSkipped('Tidak ditemukan Deputy (id_jabatan=11, approve_lap=1) berpassword 123456 di db_wamb.');
        }

        $storeUser = User::where('kode_toko', $deputy->tkkd)->first();
        if (! $storeUser) {
            $this->markTestSkipped('Store untuk Deputy uji tidak ditemukan.');
        }

        $tglTx = '2026-09-10';
        $tglNihil = '2026-09-11';

        LaporanHarian::where('kode_toko', $storeUser->kode_toko)
            ->where('tanggal', '<', $tglTx)
            ->update(['status' => 'closed']);

        // 1. Hari dengan transaksi (tambahan_modal > 0) -> Deputy HARUS DITOLAK (403)
        $lapTx = LaporanHarian::updateOrCreate(
            ['tanggal' => $tglTx, 'kode_toko' => $storeUser->kode_toko],
            [
                'saldo_awal' => 0,
                'tambahan_modal' => 100000,
                'status' => 'open',
                'kasir_verified_at' => now(),
                'kasir_verified_nip' => '20999',
                'kasir_verified_name' => 'Kasir Uji',
            ]
        );
        $this->assertTrue($lapTx->hasAnyTransaction());

        RateLimiter::clear('supervisor_auth:'.trim((string) $deputy->nip));
        $resDenyDeputy = $this->actingAs($storeUser, 'makelaran')
            ->withSession(['kode_toko' => $storeUser->kode_toko])
            ->postJson(route('harian.tutupBuku', $lapTx->id), [
                'nip' => (string) $deputy->nip,
                'password' => '123456',
            ]);
        $resDenyDeputy->assertStatus(403);
        $this->assertStringContainsString('Kepala Toko', (string) $resDenyDeputy->json('message'));

        // Tutup hari bertransaksi agar hari nihil berikutnya bisa diuji
        $lapTx->update(['status' => 'closed']);

        // 2. Hari nihil (0 pembelian, 0 nota, semua field finansial 0) -> Deputy dengan approve_lap = 1 DIIZINKAN (200)
        $lapNihil = LaporanHarian::updateOrCreate(
            ['tanggal' => $tglNihil, 'kode_toko' => $storeUser->kode_toko],
            [
                'saldo_awal' => 100000,
                'pinjam_modal_kasir' => 0,
                'tambahan_modal' => 0,
                'setor_laba_mkl' => 0,
                'setor_modal_mkl' => 0,
                'pembulatan' => 0,
                'status' => 'open',
                'kasir_verified_at' => now(),
                'kasir_verified_nip' => '20999',
                'kasir_verified_name' => 'Kasir Uji',
            ]
        );
        $lapNihil->pembelian()->forceDelete();
        $lapNihil->notaPenjualan()->delete();
        $this->assertFalse($lapNihil->fresh()->hasAnyTransaction());

        RateLimiter::clear('supervisor_auth:'.trim((string) $deputy->nip));
        $resAllowDeputy = $this->actingAs($storeUser, 'makelaran')
            ->withSession(['kode_toko' => $storeUser->kode_toko])
            ->postJson(route('harian.tutupBuku', $lapNihil->id), [
                'nip' => (string) $deputy->nip,
                'password' => '123456',
            ]);
        $resAllowDeputy->assertStatus(200)->assertJson(['success' => true]);
        $this->assertSame('closed', $lapNihil->fresh()->status);
    }
}
