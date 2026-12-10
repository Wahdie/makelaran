<?php

namespace Tests\Feature;

use App\Exports\LaporanMakelaranExport;
use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PrintAndExportTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    protected function getTestUser(): ?User
    {
        return User::first();
    }

    public function test_daily_print_route_is_removed_and_returns_404(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // A5: Route cetak harian (/harian/print) telah dihapus
        $this->assertFalse(Route::has('harian.print'));

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get('/harian/print?tanggal=2026-11-25');

        $response->assertStatus(404);
    }

    public function test_riwayat_print_and_barcode_routes_remain_available(): void
    {
        $this->assertTrue(Route::has('riwayat.print'));
        $this->assertTrue(Route::has('harian.printBarcode'));

        $response = $this->get(route('riwayat.print', ['bulan' => 11, 'tahun' => 2026]));
        $response->assertRedirect(route('login'));
    }

    public function test_export_excel_returns_download_and_contains_4_sheets(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-11-25';

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('riwayat.export', ['tanggal' => $tanggal]));

        $response->assertStatus(200);
        $response->assertHeader('content-disposition');

        // Verifikasi class export harian memiliki 5 sheet dengan "Laporan Harian" sebagai sheet pertama
        $export = new LaporanMakelaranExport($tanggal, null, $user->kode_toko);
        $sheets = $export->sheets();

        $this->assertCount(5, $sheets);
        $this->assertEquals('Laporan Harian', $sheets[0]->title());
        $this->assertEquals('Rekap Harian', $sheets[1]->title());
        $this->assertEquals('Detail Pembelian', $sheets[2]->title());
        $this->assertEquals('Detail Nota Penjualan', $sheets[3]->title());
        $this->assertEquals('Detail Item Penjualan', $sheets[4]->title());

        // Verifikasi ekspor bulanan tetap 4 sheet (tanpa sheet Laporan Harian)
        $monthlyExport = new LaporanMakelaranExport(11, 2026, $user->kode_toko);
        $this->assertCount(4, $monthlyExport->sheets());

        // Verifikasi struktur data Sheet 1 (Laporan Harian: 1 tabel terpadu dengan detail di bawah Total Pembelian & Total Penjualan)
        $desktopData = $sheets[0]->array();
        $firstColValues = array_map(fn ($r) => $r[0] ?? '', $desktopData);
        $this->assertEquals('LAPORAN MAKELARAN', $desktopData[0][0]);
        $this->assertContains('Tanggal', $firstColValues);
        $this->assertContains('Kode Laporan', $firstColValues);
        $this->assertContains('Toko', $firstColValues);
        $this->assertContains('Saldo Awal', $firstColValues);
        $this->assertContains('Total Pembelian', $firstColValues);
        $this->assertContains('Total Penjualan', $firstColValues);
        $this->assertContains('Saldo Akhir', $firstColValues);
        $this->assertContains('Laba Penjualan Makelaran', $firstColValues);
        $this->assertContains('Rugi Penjualan Makelaran', $firstColValues);
        $this->assertContains('Total Laba/Rugi Bulanan', $firstColValues);
        $this->assertContains('Kasir', $firstColValues);

        // Pastikan layout ringkas 2 kolom: Total Pembelian -> detail pembelian -> Total Penjualan -> detail nota & item -> Kasir
        $idxTotalBeli = array_search('Total Pembelian', $firstColValues, true);
        $idxTotalJual = array_search('Total Penjualan', $firstColValues, true);
        $idxKasir = array_search('Kasir', $firstColValues, true);
        $this->assertCount(2, $desktopData[$idxTotalBeli]);
        $this->assertCount(2, $desktopData[$idxTotalJual]);
        $this->assertGreaterThan($idxTotalBeli, $idxTotalJual);
        $this->assertGreaterThan($idxTotalJual, $idxKasir);

        // Verifikasi struktur data Sheet 2 (Rekap Harian)
        $rekapData = $sheets[1]->array();
        $this->assertGreaterThanOrEqual(6, count($rekapData));
        $this->assertStringContainsString('Laporan Makelaran —', $rekapData[0][0]);
        $this->assertStringContainsString('Toko: '.$user->kode_toko, $rekapData[1][0]);
        $this->assertStringContainsString('Diekspor: ', $rekapData[2][0]);
        $this->assertEquals('Tanggal', $rekapData[4][0]);
        $this->assertEquals('Saldo Awal (Rp)', $rekapData[4][1]);
        $this->assertEquals('Saldo Akhir (Rp)', $rekapData[4][10]);
        $this->assertEquals('Kode Laporan', $rekapData[4][11]);

        // Verifikasi baris terakhir adalah TOTAL
        $lastRow = end($rekapData);
        $this->assertEquals('TOTAL', $lastRow[0]);
    }

    public function test_export_strictly_isolates_data_per_store(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-10-28';
        $tokoA = $user->kode_toko;
        $tokoB = '9999_DUMMY_STORE';

        // Buat laporan untuk Toko A
        $laporanA = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $tokoA],
            ['saldo_awal' => 1000000, 'user_id' => $user->id]
        );
        $pembelianA = Pembelian::create([
            'laporan_harian_id' => $laporanA->id,
            'nama_supplier' => 'SUPPLIER_TOKO_A',
            'harga_total' => 250000,
            'keterangan' => 'Pembelian A',
        ]);
        $notaA = NotaPenjualan::create([
            'laporan_harian_id' => $laporanA->id,
            'kode_nota' => 'NTA-'.substr(uniqid(), 0, 10),
            'sales' => 'Sales A',
            'kasir' => 'Kasir A',
            'status' => 'approved',
        ]);
        $itemA = NotaItem::create([
            'nota_penjualan_id' => $notaA->id,
            'nama_barang' => 'BARANG_TOKO_A',
            'qty' => 2,
            'harga_satuan' => 150000,
            'total' => 300000,
        ]);

        // Buat laporan untuk Toko B (berbeda toko)
        $laporanB = LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $tokoB],
            ['saldo_awal' => 2000000, 'user_id' => $user->id]
        );
        $pembelianB = Pembelian::create([
            'laporan_harian_id' => $laporanB->id,
            'nama_supplier' => 'SUPPLIER_TOKO_B_SECRET',
            'harga_total' => 999999,
            'keterangan' => 'Pembelian B Rahasia',
        ]);
        $notaB = NotaPenjualan::create([
            'laporan_harian_id' => $laporanB->id,
            'kode_nota' => 'NTB-'.substr(uniqid(), 0, 10),
            'sales' => 'Sales B',
            'kasir' => 'Kasir B',
            'status' => 'approved',
        ]);
        $itemB = NotaItem::create([
            'nota_penjualan_id' => $notaB->id,
            'nama_barang' => 'BARANG_TOKO_B_SECRET',
            'qty' => 1,
            'harga_satuan' => 999999,
            'total' => 999999,
        ]);

        // Ekspor menggunakan kredensial Toko A
        $export = new LaporanMakelaranExport($tanggal, null, $tokoA);
        $sheets = $export->sheets();

        // Sheet 1 (Laporan Harian): memuat detail Toko A dan tidak boleh memuat data Toko B
        $desktopFlat = json_encode($sheets[0]->array());
        $this->assertStringContainsString('SUPPLIER_TOKO_A', $desktopFlat);
        $this->assertStringContainsString($notaA->kode_nota, $desktopFlat);
        $this->assertStringContainsString('BARANG_TOKO_A', $desktopFlat);
        $this->assertStringNotContainsString('SUPPLIER_TOKO_B_SECRET', $desktopFlat);
        $this->assertStringNotContainsString('BARANG_TOKO_B_SECRET', $desktopFlat);

        // Sheet 3: Pembelian Toko A tidak boleh memuat SUPPLIER_TOKO_B_SECRET
        $pembelianData = $sheets[2]->array();
        $suppliersInExport = array_column(array_slice($pembelianData, 5, -1), 1);
        $this->assertContains('SUPPLIER_TOKO_A', $suppliersInExport);
        $this->assertNotContains('SUPPLIER_TOKO_B_SECRET', $suppliersInExport);

        // Sheet 4: Nota Toko A tidak boleh memuat NOTA-TOKO-B-SECRET
        $notaData = $sheets[3]->array();
        $notasInExport = array_column(array_slice($notaData, 5, -1), 1);
        $this->assertContains($notaA->kode_nota, $notasInExport);
        $this->assertNotContains('NOTA-TOKO-B-SECRET', $notasInExport);

        // Sheet 5: Item Toko A tidak boleh memuat BARANG_TOKO_B_SECRET (kolom 2 = Kode Barang, kolom 3 = Nama Barang)
        $itemData = $sheets[4]->array();
        $this->assertEquals('Kode Barang', $itemData[4][2]);
        $this->assertEquals('Nama Barang', $itemData[4][3]);
        $itemsInExport = array_column(array_slice($itemData, 5, -1), 3);
        $this->assertContains('BARANG_TOKO_A', $itemsInExport);
        $this->assertNotContains('BARANG_TOKO_B_SECRET', $itemsInExport);

        // Cleanup data dummy toko B & A
        $itemB->delete();
        $notaB->delete();
        $pembelianB->delete();
        $laporanB->delete();

        $itemA->delete();
        $notaA->delete();
        $pembelianA->delete();
    }

    public function test_export_without_kode_toko_aborts(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Akses ditolak: Kode toko tidak ditemukan');

        new LaporanMakelaranExport('2026-11-25', null, '');
    }

    public function test_bulanan_print_view_renders_clean_monthly_table_and_print_script(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        LaporanHarian::firstOrCreate(
            ['tanggal' => '2026-11-25', 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'closed']
        );

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('riwayat.print', ['bulan' => 11, 'tahun' => 2026]));

        $response->assertStatus(200);
        $response->assertSee('Laporan Rekapitulasi Transaksi Makelaran');
        $response->assertSee('Periode:');
        $response->assertSee('NOVEMBER 2026');
        $response->assertSee('TOTAL BULANAN');
        $response->assertSee('window.print()', false);
    }

    public function test_bulanan_export_returns_excel_download_for_entire_month(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $response = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('riwayat.export.bulanan', ['bulan' => 11, 'tahun' => 2026]));

        $response->assertStatus(200);
        $response->assertHeader('content-disposition');
        $this->assertStringContainsString('Laporan_Makelaran_Bulanan_2026_11.xlsx', $response->headers->get('content-disposition'));
    }

    public function test_daily_export_filters_only_single_day_when_date_provided(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $tanggal = '2026-11-25';
        LaporanHarian::firstOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $export = new LaporanMakelaranExport($tanggal, null, $user->kode_toko, $tanggal);
        $sheets = $export->sheets();

        $this->assertCount(5, $sheets);
        $this->assertEquals('Laporan Harian', $sheets[0]->title());

        // Rekap harian (Sheet 2): 5 baris header + 1 baris tanggal + 1 baris total = 7 baris
        $rekapData = $sheets[1]->array();
        $this->assertEquals(7, count($rekapData));
        $this->assertEquals(Carbon::parse($tanggal)->format('d/m/Y'), $rekapData[5][0]);
        $this->assertEquals('TOTAL', $rekapData[6][0]);
    }

    public function test_riwayat_index_and_print_display_empty_days_with_continuous_balance(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $laporan = LaporanHarian::firstOrCreate(
            ['tanggal' => '2026-11-25', 'kode_toko' => $user->kode_toko],
            ['saldo_awal' => 0, 'status' => 'closed']
        );
        $kodeLaporan = $laporan->ensureKode();

        // Test harian.index menampilkan kode laporan
        $responseHarian = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('harian.index', ['tanggal' => '2026-11-25']));

        $responseHarian->assertStatus(200);
        $responseHarian->assertSee($kodeLaporan);

        // Test riwayat.index
        $responseIndex = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('riwayat.index', ['bulan' => 11, 'tahun' => 2026]));

        $responseIndex->assertStatus(200);
        $responseIndex->assertSee('(Tanpa Transaksi)');
        $responseIndex->assertSee('KODE LAPORAN');
        $responseIndex->assertSee($kodeLaporan);

        // Test riwayat.print
        $responsePrint = $this->actingAs($user, 'makelaran')
            ->withSession([
                'kode_toko' => $user->kode_toko,
                'nama_toko' => $user->nama_toko,
                'kode_toko_str' => $user->kode_toko_str,
            ])
            ->get(route('riwayat.print', ['bulan' => 11, 'tahun' => 2026]));

        $responsePrint->assertStatus(200);
        $responsePrint->assertSee('(Tanpa Transaksi)');
        $responsePrint->assertSee('badge-none');
        $responsePrint->assertSee('Kode Laporan');
        $responsePrint->assertSee($kodeLaporan);
    }

    public function test_monthly_rekap_harian_sheet_includes_all_calendar_days(): void
    {
        $user = $this->getTestUser();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        // Bulan Oktober 2026 memiliki 31 hari
        $export = new LaporanMakelaranExport(10, 2026, $user->kode_toko);
        $sheets = $export->sheets();

        $rekapData = $sheets[0]->array();
        // 5 baris header info/kolom + 31 hari + 1 baris TOTAL = 37 baris
        $this->assertCount(37, $rekapData);
        $this->assertEquals('Kode Laporan', $rekapData[4][11]);

        // Periksa hari pertama (01/10/2026) dan hari terakhir (31/10/2026)
        $this->assertEquals('01/10/2026', $rekapData[5][0]);
        $this->assertEquals('31/10/2026', $rekapData[35][0]);
        $this->assertEquals('TOTAL', $rekapData[36][0]);
    }
}
