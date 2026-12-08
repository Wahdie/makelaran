<?php

namespace Tests\Feature;

use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CetakNotaTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $connectionsToTransact = ['db_makelaran'];

    /**
     * Ambil 2 user toko yang berbeda kode_toko dari db_wamb (read-only).
     *
     * @return array{0: User, 1: User}|null
     */
    protected function getTwoDistinctStoreUsers(): ?array
    {
        $users = User::whereNotNull('kode_toko')
            ->where('kode_toko', '!=', '')
            ->get()
            ->unique('kode_toko')
            ->values();

        if ($users->count() < 2) {
            return null;
        }

        return [$users[0], $users[1]];
    }

    public function test_unauthenticated_user_cannot_print_nota(): void
    {
        $response = $this->post(route('nota.print', 1));
        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_print_nota_with_reprint_counter_and_clean_thermal_layout(): void
    {
        $pair = $this->getTwoDistinctStoreUsers();
        if (! $pair) {
            $this->markTestSkipped('Butuh minimal 2 toko berbeda di db_wamb.store.');
        }

        [$owner, $otherStore] = $pair;

        // Pilih tanggal lampau bersih untuk sekaligus membuktikan cetak nota tidak terkena blokir A12
        $pastDate = '2024-01-15';
        LaporanHarian::where('kode_toko', $owner->kode_toko)
            ->where('tanggal', $pastDate)
            ->delete();

        $laporan = LaporanHarian::create([
            'tanggal' => $pastDate,
            'kode_toko' => $owner->kode_toko,
            'saldo_awal' => 0,
            'status' => 'closed',
        ]);

        $nota = NotaPenjualan::create([
            'laporan_harian_id' => $laporan->id,
            'kode_nota' => 'NT-PRT-'.$laporan->id,
            'kasir' => 'Apriadi',
            'sales' => 'Budi Sales',
            'status' => 'approved',
            'bayar_nominal' => 700000,
            'kembalian' => 77000,
            'print_count' => 0,
        ]);

        // Item 1: dengan kode_barang
        NotaItem::create([
            'nota_penjualan_id' => $nota->id,
            'kode_barang' => 'CKB01',
            'nama_barang' => 'DANALAC 8722',
            'qty' => 7,
            'harga_satuan' => 89000,
            'total' => 623000,
        ]);

        // Item 2: ketik bebas tanpa kode_barang
        NotaItem::create([
            'nota_penjualan_id' => $nota->id,
            'kode_barang' => null,
            'nama_barang' => 'KUAS SERBAGUNA',
            'qty' => 1,
            'harga_satuan' => 0,
            'total' => 0,
        ]);

        // Cetak ke-1: berhasil, TIDAK menampilkan "** REPRINT **", print_count 0 -> 1
        $firstRes = $this->actingAs($owner)
            ->post(route('nota.print', $nota->id));

        $firstRes->assertStatus(200);
        $firstHtml = (string) $firstRes->getContent();

        $firstRes->assertSee('NOTA PENJUALAN');
        $firstRes->assertDontSee('** REPRINT **');
        $firstRes->assertSee('NT-PRT-'.$laporan->id);
        $firstRes->assertSee(Carbon::parse($pastDate)->format('d-m-Y'));
        $firstRes->assertSee('Apriadi');
        $firstRes->assertSee('Budi Sales');
        $firstRes->assertSee('CKB01 DANALAC 8722');
        $firstRes->assertSee('7 x 89.000');
        $firstRes->assertSee('623.000');
        $firstRes->assertSee('KUAS SERBAGUNA');
        $firstRes->assertSee('700.000');
        $firstRes->assertSee('77.000');
        $firstRes->assertSee('--receipt-width: 80mm');

        // Header toko UPPERCASE dari db_wamb.store
        $storeRow = DB::connection('db_wamb')
            ->table('store')
            ->where('kode_toko', $owner->kode_toko)
            ->first(['nama_toko', 'telp', 'whatsapp']);
        if ($storeRow && trim((string) $storeRow->nama_toko) !== '') {
            $firstRes->assertSee(mb_strtoupper(trim((string) $storeRow->nama_toko)));
        }

        // DILARANG mengandung kata "makelaran", catatan PPN, footer Kritik & Saran / NPWP / QR
        $this->assertFalse(stripos($firstHtml, 'makelaran') !== false, 'Struk thermal tidak boleh memuat kata makelaran.');
        $firstRes->assertDontSee('HARGA TERMASUK PPN');
        $firstRes->assertDontSee('Kritik & Saran');
        $firstRes->assertDontSee('HEAD OFFICE');
        $firstRes->assertDontSee('NPWP');

        $this->assertSame(1, (int) $nota->fresh()->print_count);

        // Cetak ke-2: WAJIB menampilkan "** REPRINT **", print_count 1 -> 2
        $secondRes = $this->actingAs($owner)
            ->post(route('nota.print', $nota->id));

        $secondRes->assertStatus(200);
        $secondRes->assertSee('** REPRINT **');
        $this->assertSame(2, (int) $nota->fresh()->print_count);

        // Anti-IDOR: toko lain ditolak 403 dan print_count tidak berubah
        $idorRes = $this->actingAs($otherStore)
            ->post(route('nota.print', $nota->id));
        $idorRes->assertStatus(403);
        $this->assertSame(2, (int) $nota->fresh()->print_count);

        // Nota tidak ada -> 404
        $notFoundRes = $this->actingAs($owner)
            ->post(route('nota.print', 999999999));
        $notFoundRes->assertStatus(404);
    }

    public function test_print_view_renders_conditional_diskon_row_and_items_with_or_without_code(): void
    {
        $nota = new NotaPenjualan([
            'kode_nota' => 'NT-VIEW-001',
            'kasir' => 'Kasir Uji',
            'sales' => 'Sales Uji',
            'bayar_nominal' => 200000,
            'kembalian' => 15000,
        ]);
        $nota->created_at = Carbon::parse('2026-11-25 14:29:07');

        $itemWithCodeAndDiscount = new NotaItem([
            'kode_barang' => 'BRG-01',
            'nama_barang' => 'CAT TEMBOK PUTIH',
            'qty' => 2,
            'harga_satuan' => 100000,
            'total' => 185000,
        ]);
        $itemWithCodeAndDiscount->setAttribute('diskon', 15000);

        $itemFreeText = new NotaItem([
            'kode_barang' => null,
            'nama_barang' => 'AMPLAS HALUS',
            'qty' => 1,
            'harga_satuan' => 0,
            'total' => 0,
        ]);

        $nota->setRelation('items', collect([$itemWithCodeAndDiscount, $itemFreeText]));

        $html = view('nota.print', [
            'nota' => $nota,
            'storeHeader' => [
                'nama_toko' => 'TOKO CAT WARNA ABADI UJI',
                'alamat_line1' => 'JL. PERCOBAAN NO. 10',
                'alamat_line2' => 'SUKABUMI, BANDAR LAMPUNG',
                'phone' => '081234567890',
                'wa' => '081234567891',
            ],
            'tanggalFormatted' => '25-11-2026',
            'jamFormatted' => '14:29:07',
            'totalNota' => 185000.0,
            'isReprint' => true,
        ])->render();

        $this->assertStringContainsString('TOKO CAT WARNA ABADI UJI', $html);
        $this->assertStringContainsString('Phone: 081234567890', $html);
        $this->assertStringContainsString('WA: 081234567891', $html);
        $this->assertStringContainsString('** REPRINT **', $html);
        $this->assertStringContainsString('BRG-01 CAT TEMBOK PUTIH', $html);
        $this->assertStringContainsString('Diskon', $html);
        $this->assertStringContainsString('-15.000', $html);
        $this->assertStringContainsString('AMPLAS HALUS', $html);
        $this->assertFalse(stripos($html, 'makelaran') !== false);
    }
}
