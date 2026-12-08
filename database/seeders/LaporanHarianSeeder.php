<?php

namespace Database\Seeders;

use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LaporanHarianSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Tanggal seeder: hari ini
        $tanggal = date('Y-m-d');

        // Lookup kode barang dari db_wamb.tmabrg (read-only) untuk item yang terdaftar
        $tmabrgCodes = [];
        try {
            $rows = DB::connection('db_wamb')->table('tmabrg')
                ->whereIn('BrNm', [
                    '3M DOUBLE TAPE 1BH WHITE',
                    'AQUAPROOF PUTIH 20KG',
                    'KUAS ROLL ACE OLDFIELDS 9 INCH',
                    'DULUX PENTALITE BRILLIANT WHITE 2.5LT',
                ])
                ->get(['BrKd', 'BrNm']);

            foreach ($rows as $row) {
                $tmabrgCodes[strtoupper(trim((string) $row->BrNm))] = trim((string) $row->BrKd);
            }
        } catch (\Throwable) {
            // Abaikan jika db_wamb tidak tersedia
        }

        $laporan = LaporanHarian::updateOrCreate(
            ['tanggal' => $tanggal, 'kode_toko' => '12/20'],
            [
                'saldo_awal' => 1500000,
                'pinjam_modal_kasir' => 500000,
                'tambahan_modal' => 250000,
                'setor_laba_mkl' => 100000,
                'setor_modal_mkl' => 50000,
                'pembulatan' => 0,
                'created_by' => 13,
            ]
        );

        // 2 Record Pembelian
        Pembelian::updateOrCreate(
            ['laporan_harian_id' => $laporan->id, 'nama_supplier' => 'Toko Bangunan Sejahtera'],
            [
                'harga_total' => 350000,
                'keterangan' => 'Pembelian Kuas Roll & Thinner Makelar',
                'attachment_path' => null,
            ]
        );

        Pembelian::updateOrCreate(
            ['laporan_harian_id' => $laporan->id, 'nama_supplier' => 'CV Sumber Makmur'],
            [
                'harga_total' => 450000,
                'keterangan' => 'Pembelian Cat Tembok Dasar 20kg',
                'attachment_path' => null,
            ]
        );

        // 2 Record Nota Penjualan
        // Nota 1
        $kodeNota1 = 'CLD'.substr(date('Y'), -2).'001';
        $nota1 = NotaPenjualan::updateOrCreate(
            ['kode_nota' => $kodeNota1],
            [
                'laporan_harian_id' => $laporan->id,
                'status' => 'approved',
                'approved_by' => 6, // Rizal Rahardian
                'approved_at' => now(),
            ]
        );

        NotaItem::updateOrCreate(
            ['nota_penjualan_id' => $nota1->id, 'nama_barang' => 'AQUAPROOF PUTIH 20KG'],
            [
                'kode_barang' => $tmabrgCodes['AQUAPROOF PUTIH 20KG'] ?? null,
                'qty' => 1,
                'harga_satuan' => 650000,
                'total' => 650000,
            ]
        );

        NotaItem::updateOrCreate(
            ['nota_penjualan_id' => $nota1->id, 'nama_barang' => '3M DOUBLE TAPE 1BH WHITE'],
            [
                'kode_barang' => $tmabrgCodes['3M DOUBLE TAPE 1BH WHITE'] ?? null,
                'qty' => 2,
                'harga_satuan' => 30000,
                'total' => 60000,
            ]
        );

        // Nota 2 (Pending approval)
        $kodeNota2 = 'CLD'.substr(date('Y'), -2).'002';
        $nota2 = NotaPenjualan::updateOrCreate(
            ['kode_nota' => $kodeNota2],
            [
                'laporan_harian_id' => $laporan->id,
                'status' => 'pending',
                'approved_by' => null,
                'approved_at' => null,
            ]
        );

        NotaItem::updateOrCreate(
            ['nota_penjualan_id' => $nota2->id, 'nama_barang' => 'DULUX PENTALITE BRILLIANT WHITE 2.5LT'],
            [
                'kode_barang' => $tmabrgCodes['DULUX PENTALITE BRILLIANT WHITE 2.5LT'] ?? null,
                'qty' => 2,
                'harga_satuan' => 245000,
                'total' => 490000,
            ]
        );

        // Fallback simpan ke master produk lokal
        Product::firstOrCreate(['nama_barang' => 'AQUAPROOF PUTIH 20KG']);
        Product::firstOrCreate(['nama_barang' => 'KUAS ROLL ACE OLDFIELDS 9 INCH']);
        Product::firstOrCreate(['nama_barang' => 'DULUX PENTALITE BRILLIANT WHITE 2.5LT']);
        Product::firstOrCreate(['nama_barang' => 'NO DROP CAT PELAPIS ANTI BOCOR 4KG']);
        Product::firstOrCreate(['nama_barang' => 'AVIAN CAT KAYU & BESI HITAM 1LT']);
    }
}
