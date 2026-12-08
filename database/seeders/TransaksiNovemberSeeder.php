<?php

namespace Database\Seeders;

use App\Models\LaporanHarian;
use App\Models\NotaItem;
use App\Models\NotaPenjualan;
use App\Models\Pembelian;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class TransaksiNovemberSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('TransaksiNovemberSeeder tidak boleh dijalankan di environment production!');
        }

        $this->command->info('Memulai seeding transaksi 1 s/d 25 November 2026...');

        // Pastikan folder storage pembelian ada
        $storageDir = storage_path('app/private/pembelian');
        if (! File::isDirectory($storageDir)) {
            File::makeDirectory($storageDir, 0755, true, true);
        }

        // Toko yang akan di-seed: Cibinong (25/21) sebagai utama, dan Ciledug (12/20)
        $stores = [
            [
                'kode_toko' => '25/21',
                'kode_toko_str' => 'CBN',
                'nama_toko' => 'TOKO CAT WARNA ABADI CIBINONG',
                'created_by' => 237,
                'approver_id' => 605,
                'kepala_toko' => 'Sumarwan',
                'kepala_toko_nip' => '20324',
                'kasir_list' => ['Siti Sinta Nujuliah Putri', 'Aprisha Mursani Lubis'],
                'sales_list' => ['Muhamad Wahyudin', 'M Rifqi Fahril'],
            ],
            [
                'kode_toko' => '12/20',
                'kode_toko_str' => 'CLD',
                'nama_toko' => 'TOKO CAT WARNA ABADI CILEDUG',
                'created_by' => 13,
                'approver_id' => 241,
                'kepala_toko' => 'Era Mahardhika Syatria Amorra',
                'kepala_toko_nip' => '20144',
                'kasir_list' => ['Khusnul Khotimah', 'Nabila Khoirunnisa'],
                'sales_list' => ['Nurdin', 'Sumanto', 'MUHAMMAD IRFAN '],
            ],
        ];

        // Master katalog produk cat/bahan bangunan realistis (disinkronkan dengan wamb.tmabrg)
        $catalog = [
            ['name' => 'AQUAPROOF PUTIH 20KG', 'buy' => 580000, 'sell' => 650000],
            ['name' => 'AQUAPROOF ABU-ABU 4KG', 'buy' => 135000, 'sell' => 155000],
            ['name' => 'NO DROP CAT PELAPIS ANTI BOCOR 4KG', 'buy' => 140000, 'sell' => 165000],
            ['name' => 'NO DROP CAT PELAPIS ANTI BOCOR 20KG', 'buy' => 640000, 'sell' => 720000],
            ['name' => 'DULUX PENTALITE BRILLIANT WHITE 2.5LT', 'buy' => 210000, 'sell' => 245000],
            ['name' => 'DULUX CATYLAC PUTIH 25KG', 'buy' => 560000, 'sell' => 635000],
            ['name' => 'NIPPON WEATHERBOND BRILLIANT WHITE 20LT', 'buy' => 1250000, 'sell' => 1420000],
            ['name' => 'NIPPON VINILEX WHITE 1000 25KG', 'buy' => 590000, 'sell' => 670000],
            ['name' => 'AVIAN CAT KAYU & BESI HITAM 1LT', 'buy' => 65000, 'sell' => 78000],
            ['name' => 'AVIAN CAT KAYU & BESI PUTIH 1LT', 'buy' => 65000, 'sell' => 78000],
            ['name' => 'KUAS ROLL ACE OLDFIELDS 9 INCH', 'buy' => 38000, 'sell' => 45000],
            ['name' => 'KUAS CAT ETERNA 633 3 INCH', 'buy' => 15000, 'sell' => 20000],
            ['name' => 'THIN 3RING MERAH 1GLN', 'buy' => 72000, 'sell' => 88000],
            ['name' => 'THIN 3RING HIJAU 5LT', 'buy' => 85000, 'sell' => 105000],
            ['name' => '3M DOUBLE TAPE 1BH WHITE', 'buy' => 22000, 'sell' => 30000],
            ['name' => '3M PE FOAM 1BH GREY 5M', 'buy' => 35000, 'sell' => 45000],
            ['name' => 'CAT GENTENG ABSOLUTE 2.5L 35', 'buy' => 110000, 'sell' => 135000],
            ['name' => 'AQUA ACRYLX 955 0.9K WHITE', 'buy' => 70000, 'sell' => 85000],
            ['name' => 'JOTUN JOTAPLAST CAT TEMBOK 18LT', 'buy' => 480000, 'sell' => 550000],
            ['name' => 'PROPAN ECO EMULSION EE-4010 25KG', 'buy' => 520000, 'sell' => 595000],
            ['name' => 'AM 110 PELAPIS ANTI BOCOR 4KG', 'buy' => 130000, 'sell' => 155000],
            ['name' => 'MOWILEX EMULSION WHITE E-1000 2.5LT', 'buy' => 215000, 'sell' => 250000],
            ['name' => 'CAT DUCO DANAGLOSS HITAM 1LT', 'buy' => 85000, 'sell' => 105000],
            ['name' => 'KERTAS AMPLAS NORTON WATERPROOF NO. 400', 'buy' => 6000, 'sell' => 9000],
            ['name' => 'LAKBAN KERTAS DAIMARU 1 INCH', 'buy' => 10000, 'sell' => 14000],
        ];

        // Lookup kode_barang (BrKd) dari db_wamb.tmabrg (read-only) untuk barang yang terdaftar
        $tmabrgMap = [];
        try {
            $catalogNames = array_column($catalog, 'name');
            $tmabrgRows = DB::connection('db_wamb')->table('tmabrg')
                ->whereIn('BrNm', $catalogNames)
                ->get(['BrKd', 'BrNm']);
            foreach ($tmabrgRows as $row) {
                $tmabrgMap[strtoupper(trim((string) $row->BrNm))] = trim((string) $row->BrKd);
            }
        } catch (\Throwable) {
            // Fallback jika db_wamb tidak tersedia
        }

        // Simpan juga ke model Product lokal untuk autocomplete fallback
        foreach ($catalog as &$item) {
            $item['kode_barang'] = $tmabrgMap[strtoupper($item['name'])] ?? null;
            Product::firstOrCreate(['nama_barang' => $item['name']]);
        }
        unset($item);

        $suppliers = [
            'Toko Cat Sejahtera Mandiri',
            'Mitra 10 Cibinong Depo',
            'TB Sumber Jaya Makmur',
            'Distributor Cat Propan Bogor',
            'UD Cahaya Abadi Cat & Thinner',
            'PT Danapaint Sentosa',
            'TB Aneka Bangunan Sukses',
            'Depo Cat Megah Perkasa',
        ];

        $keteranganList = [
            'Pembelian cat pelapis pesanan proyek & kuas',
            'Belanja thinner super & kuas roll makelar',
            'Pembelian cat genteng dan waterproofing makelar',
            'Belanja cat duco & amplas kebutuhan pelanggan',
            'Pembelian cat tembok interior & lakban kertas',
            'Belanja cat kayu/besi & pelarut thinner pesanan khusus',
        ];

        foreach ($stores as $store) {
            $kodeToko = $store['kode_toko'];
            $kodeTokoStr = $store['kode_toko_str'];
            $this->command->info("Seeding transaksi untuk toko: {$store['nama_toko']} ({$kodeToko})...");

            // Bersihkan data lama November 2026 untuk toko ini agar bersih dan kode nota berurutan
            $allNovLaporanIds = LaporanHarian::where('kode_toko', $kodeToko)
                ->whereYear('tanggal', 2026)
                ->whereMonth('tanggal', 11)
                ->pluck('id');

            $existingNotaIds = NotaPenjualan::whereIn('laporan_harian_id', $allNovLaporanIds)
                ->orWhere('kode_nota', 'like', $kodeTokoStr.'26%')
                ->pluck('id');

            NotaItem::whereIn('nota_penjualan_id', $existingNotaIds)->delete();
            NotaPenjualan::whereIn('id', $existingNotaIds)->delete();
            Pembelian::whereIn('laporan_harian_id', $allNovLaporanIds)->delete();

            $runningSaldo = 1500000; // Modal awal tanggal 1 November 2026
            $notaSequence = 1;

            for ($day = 1; $day <= 25; $day++) {
                $tanggalStr = sprintf('2026-11-%02d', $day);
                $isLastDay = ($day === 25);

                // Variasi modal kasir / tambahan modal di beberapa tanggal
                $pinjamModal = ($day % 7 === 1) ? 500000 : 0;
                $tambahanModal = ($day % 10 === 0) ? 250000 : 0;

                // 1. Laporan Harian
                $laporan = LaporanHarian::updateOrCreate(
                    [
                        'tanggal' => $tanggalStr,
                        'kode_toko' => $kodeToko,
                    ],
                    [
                        'saldo_awal' => $runningSaldo,
                        'pinjam_modal_kasir' => $pinjamModal,
                        'tambahan_modal' => $tambahanModal,
                        'setor_laba_mkl' => 0,
                        'setor_modal_mkl' => 0,
                        'pembulatan' => 0,
                        'created_by' => $store['created_by'],
                        'status' => $isLastDay ? 'open' : 'closed',
                        'closed_at' => $isLastDay ? null : Carbon::create(2026, 11, $day, 21, 15, 0),
                        'closed_by_nip' => $isLastDay ? null : $store['kepala_toko_nip'],
                        'closed_by_name' => $isLastDay ? null : $store['kepala_toko'],
                        'closing_notes' => $isLastDay ? null : 'Tutup buku harian regular kasir & sales.',
                    ]
                );

                // Bersihkan transaksi lama di tanggal ini agar tidak duplikat bila di-reseed
                $oldNotaIds = $laporan->notaPenjualan()->pluck('id');
                NotaItem::whereIn('nota_penjualan_id', $oldNotaIds)->delete();
                $laporan->notaPenjualan()->delete();
                $laporan->pembelian()->delete();

                // 2. Tentukan item yang dibeli & dijual hari ini (Minimal 5 item yang dijual)
                // Rotasi index katalog berdasarkan tanggal agar bervariasi setiap hari
                $itemCount = 5 + (($day % 3)); // 5, 6, atau 7 item per hari
                $dayItems = [];
                $totalBeli = 0;
                $totalJual = 0;

                for ($i = 0; $i < $itemCount; $i++) {
                    $catIdx = ($day * 3 + $i) % count($catalog);
                    $product = $catalog[$catIdx];
                    $qty = 1 + (($day + $i) % 3); // qty 1, 2, atau 3

                    $lineBeli = $product['buy'] * $qty;
                    $lineJual = $product['sell'] * $qty;

                    $totalBeli += $lineBeli;
                    $totalJual += $lineJual;

                    $dayItems[] = [
                        'kode_barang' => $product['kode_barang'],
                        'name' => $product['name'],
                        'qty' => $qty,
                        'buy_price' => $product['buy'],
                        'sell_price' => $product['sell'],
                        'line_beli' => $lineBeli,
                        'line_jual' => $lineJual,
                    ];
                }

                // 3. Tambahkan Pembelian
                $supplier = $suppliers[($day - 1) % count($suppliers)];
                $ketBeli = $keteranganList[($day - 1) % count($keteranganList)];
                $filename = "bukti_pembelian_{$kodeTokoStr}_202611".sprintf('%02d', $day).'.jpg';
                $filePath = $storageDir.DIRECTORY_SEPARATOR.$filename;
                $relPath = 'pembelian/'.$filename;

                // Buat struk/gambar nota pembelian autentik via GD
                $this->createReceiptImage($filePath, $supplier, $tanggalStr, $dayItems, $totalBeli);

                Pembelian::create([
                    'laporan_harian_id' => $laporan->id,
                    'nama_supplier' => $supplier,
                    'harga_total' => $totalBeli,
                    'keterangan' => $ketBeli,
                    'attachment_path' => $relPath,
                ]);

                // 4. Tambahkan Penjualan (Nota Penjualan & Minimal 5 Item yang Dijual)
                $kasirNama = $store['kasir_list'][$day % count($store['kasir_list'])];
                $salesNama = $store['sales_list'][$day % count($store['sales_list'])];

                if (! $isLastDay) {
                    // Hari 1..24: 1 Nota Approved yang mencakup seluruh 5+ item yang dijual
                    $kodeNota = sprintf('%s26%03d', $kodeTokoStr, $notaSequence++);
                    $bayarNominal = ceil($totalJual / 50000) * 50000;
                    if ($bayarNominal < $totalJual) {
                        $bayarNominal += 50000;
                    }
                    $kembalian = $bayarNominal - $totalJual;

                    $nota = NotaPenjualan::create([
                        'laporan_harian_id' => $laporan->id,
                        'kode_nota' => $kodeNota,
                        'status' => 'approved',
                        'kasir' => $kasirNama,
                        'sales' => $salesNama,
                        'kepala_toko' => $store['kepala_toko'],
                        'bayar_nominal' => $bayarNominal,
                        'kembalian' => $kembalian,
                        'approved_by' => $store['approver_id'],
                        'approved_at' => Carbon::create(2026, 11, $day, 16, 45, 0),
                    ]);

                    foreach ($dayItems as $item) {
                        NotaItem::create([
                            'nota_penjualan_id' => $nota->id,
                            'kode_barang' => $item['kode_barang'],
                            'nama_barang' => $item['name'],
                            'qty' => $item['qty'],
                            'harga_satuan' => $item['sell_price'],
                            'total' => $item['line_jual'],
                        ]);
                    }
                } else {
                    // Hari 25 (Hari Berjalan): Buat 2 Nota
                    // Nota 1: 4 item (Approved)
                    // Nota 2: 2 item (Pending Approval untuk simulasi tombol approval di dashboard)
                    $slice1 = array_slice($dayItems, 0, 4);
                    $slice2 = array_slice($dayItems, 4);
                    if (empty($slice2)) {
                        $slice2 = [$dayItems[0]];
                    }

                    // Nota 1 (Approved)
                    $totalJual1 = array_sum(array_column($slice1, 'line_jual'));
                    $bayar1 = ceil($totalJual1 / 50000) * 50000;
                    $kembalian1 = $bayar1 - $totalJual1;
                    $kodeNota1 = sprintf('%s26%03d', $kodeTokoStr, $notaSequence++);

                    $nota1 = NotaPenjualan::create([
                        'laporan_harian_id' => $laporan->id,
                        'kode_nota' => $kodeNota1,
                        'status' => 'approved',
                        'kasir' => $kasirNama,
                        'sales' => $salesNama,
                        'kepala_toko' => $store['kepala_toko'],
                        'bayar_nominal' => $bayar1,
                        'kembalian' => $kembalian1,
                        'approved_by' => $store['approver_id'],
                        'approved_at' => Carbon::create(2026, 11, 25, 11, 30, 0),
                    ]);

                    foreach ($slice1 as $item) {
                        NotaItem::create([
                            'nota_penjualan_id' => $nota1->id,
                            'kode_barang' => $item['kode_barang'],
                            'nama_barang' => $item['name'],
                            'qty' => $item['qty'],
                            'harga_satuan' => $item['sell_price'],
                            'total' => $item['line_jual'],
                        ]);
                    }

                    // Nota 2 (Pending)
                    $totalJual2 = array_sum(array_column($slice2, 'line_jual'));
                    $bayar2 = ceil($totalJual2 / 50000) * 50000;
                    $kembalian2 = $bayar2 - $totalJual2;
                    $kodeNota2 = sprintf('%s26%03d', $kodeTokoStr, $notaSequence++);

                    $nota2 = NotaPenjualan::create([
                        'laporan_harian_id' => $laporan->id,
                        'kode_nota' => $kodeNota2,
                        'status' => 'pending',
                        'kasir' => $kasirNama,
                        'sales' => $salesNama,
                        'kepala_toko' => $store['kepala_toko'],
                        'bayar_nominal' => $bayar2,
                        'kembalian' => $kembalian2,
                        'approved_by' => null,
                        'approved_at' => null,
                    ]);

                    foreach ($slice2 as $item) {
                        NotaItem::create([
                            'nota_penjualan_id' => $nota2->id,
                            'kode_barang' => $item['kode_barang'],
                            'nama_barang' => $item['name'],
                            'qty' => $item['qty'],
                            'harga_satuan' => $item['sell_price'],
                            'total' => $item['line_jual'],
                        ]);
                    }
                }

                // 5. Update Rolling Saldo Akhir untuk hari berikutnya
                $labaHariIni = $totalJual - $totalBeli;
                $runningSaldo = $runningSaldo + $pinjamModal + $tambahanModal + $labaHariIni;
            }

            // Pastikan tanggal 26..30 November tidak ada transaksi
            $post25Dates = [];
            for ($d = 26; $d <= 30; $d++) {
                $post25Dates[] = sprintf('2026-11-%02d', $d);
            }
            $postLaporans = LaporanHarian::whereIn('tanggal', $post25Dates)
                ->where('kode_toko', $kodeToko)
                ->get();

            foreach ($postLaporans as $pl) {
                $pNotaIds = $pl->notaPenjualan()->pluck('id');
                NotaItem::whereIn('nota_penjualan_id', $pNotaIds)->delete();
                $pl->notaPenjualan()->delete();
                $pl->pembelian()->delete();
                $pl->delete();
            }
        }

        $this->command->info('Seeder transaksi 1 s/d 25 November 2026 berhasil diselesaikan!');
    }

    /**
     * Buat gambar struk nota pembelian autentik menggunakan GD.
     */
    protected function createReceiptImage(string $filePath, string $supplier, string $tanggalStr, array $items, float $total): void
    {
        if (! extension_loaded('gd')) {
            return;
        }

        $width = 540;
        $height = 230 + (count($items) * 36);

        $img = imagecreatetruecolor($width, $height);
        $bgColor = imagecolorallocate($img, 252, 253, 254);
        $borderColor = imagecolorallocate($img, 203, 213, 225);
        $textColor = imagecolorallocate($img, 30, 41, 59);
        $mutedColor = imagecolorallocate($img, 100, 116, 139);
        $tealColor = imagecolorallocate($img, 15, 110, 86);
        $grayBg = imagecolorallocate($img, 241, 245, 249);

        imagefilledrectangle($img, 0, 0, $width, $height, $bgColor);
        imagerectangle($img, 8, 8, $width - 9, $height - 9, $borderColor);

        // Header
        imagestring($img, 5, 25, 22, strtoupper($supplier), $tealColor);
        imagestring($img, 3, 25, 45, 'BUKTI NOTA PEMBELIAN MAKELAR', $textColor);
        imagestring($img, 2, 25, 65, 'Tgl Transaksi: '.Carbon::parse($tanggalStr)->format('d F Y').' | Ref: MKL-'.date('Ymd', strtotime($tanggalStr)), $mutedColor);

        // Header Baris Tabel
        imagefilledrectangle($img, 20, 90, $width - 20, 114, $grayBg);
        imagestring($img, 2, 28, 95, 'NAMA BARANG', $textColor);
        imagestring($img, 2, 290, 95, 'QTY', $textColor);
        imagestring($img, 2, 360, 95, 'HARGA', $textColor);
        imagestring($img, 2, $width - 95, 95, 'SUBTOTAL', $textColor);

        $y = 125;
        foreach ($items as $item) {
            $name = strlen($item['name']) > 32 ? substr($item['name'], 0, 30).'..' : $item['name'];
            imagestring($img, 2, 28, $y, $name, $textColor);
            imagestring($img, 2, 290, $y, (string) $item['qty'], $mutedColor);
            imagestring($img, 2, 360, $y, number_format($item['buy_price'], 0, ',', '.'), $mutedColor);
            imagestring($img, 2, $width - 100, $y, number_format($item['line_beli'], 0, ',', '.'), $textColor);
            $y += 34;
        }

        // Garis Pembatas
        imageline($img, 20, $y, $width - 20, $y, $borderColor);
        $y += 12;

        // Total
        imagestring($img, 4, 28, $y, 'TOTAL PEMBELIAN:', $textColor);
        imagestring($img, 5, $width - 150, $y, 'Rp '.number_format($total, 0, ',', '.'), $tealColor);

        // Stamp LUNAS
        $stampY = $y + 35;
        imagerectangle($img, 25, $stampY, 155, $stampY + 34, $tealColor);
        imagerectangle($img, 27, $stampY + 2, 153, $stampY + 32, $tealColor);
        imagestring($img, 4, 40, $stampY + 9, '[ L U N A S ]', $tealColor);

        imagestring($img, 2, 175, $stampY + 10, 'Status: Terverifikasi Kasir & Kepala Toko', $mutedColor);

        imagejpeg($img, $filePath, 90);
        imagedestroy($img);
    }
}
