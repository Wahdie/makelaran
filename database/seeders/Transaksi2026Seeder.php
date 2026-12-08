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

class Transaksi2026Seeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Transaksi2026Seeder tidak boleh dijalankan di environment production!');
        }

        $this->command->info('Memulai seeding data transaksi 1 Januari s/d 7 Desember 2026...');

        // 1. Siapkan direktori penyimpanan bukti pembelian dan gambar sample
        $storageDir = storage_path('app/private/pembelian');
        if (! File::isDirectory($storageDir)) {
            File::makeDirectory($storageDir, 0755, true, true);
        }

        $this->prepareSampleReceipts($storageDir);

        // 2. Daftar Toko yang di-seed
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
                'initial_saldo' => 1500000,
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
                'initial_saldo' => 2000000,
            ],
        ];

        // 3. Master katalog produk cat/material realistis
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

        $today = Carbon::create(2026, 12, 7);

        foreach ($stores as $store) {
            $kodeToko = $store['kode_toko'];
            $kodeTokoStr = $store['kode_toko_str'];
            $this->command->info("Seeding data untuk toko {$store['nama_toko']} ({$kodeToko})...");

            DB::connection('db_makelaran')->transaction(function () use (
                $store,
                $kodeToko,
                $kodeTokoStr,
                $catalog,
                $suppliers,
                $keteranganList,
                $today
            ) {
                // Bersihkan data tahun 2026 lama untuk toko ini agar bersih dan sequence mulai dari 1
                $allLaporanIds = LaporanHarian::where('kode_toko', $kodeToko)
                    ->whereYear('tanggal', 2026)
                    ->pluck('id');

                $allNotaIds = NotaPenjualan::whereIn('laporan_harian_id', $allLaporanIds)
                    ->orWhere('kode_nota', 'like', $kodeTokoStr.'26%')
                    ->pluck('id');

                NotaItem::whereIn('nota_penjualan_id', $allNotaIds)->delete();
                NotaPenjualan::whereIn('id', $allNotaIds)->delete();
                Pembelian::withTrashed()->whereIn('laporan_harian_id', $allLaporanIds)->forceDelete();
                LaporanHarian::whereIn('id', $allLaporanIds)->delete();

                $runningSaldo = $store['initial_saldo'];
                $notaSequence = 1;
                $receiptCounter = 1;

                $currentDate = Carbon::create(2026, 1, 1);
                $endDate = Carbon::create(2026, 12, 7);

                while ($currentDate->lte($endDate)) {
                    $tanggalStr = $currentDate->format('Y-m-d');
                    $dayOfWeek = $currentDate->dayOfWeek; // 0 = Sunday
                    $dayOfMonth = $currentDate->day;
                    $weekOfMonth = (int) ceil($dayOfMonth / 7);
                    $isToday = $currentDate->isSameDay($today);
                    $isLastDayOfMonth = $currentDate->copy()->endOfMonth()->isSameDay($currentDate);

                    // =========================================================================
                    // KATEGORI 1 & 2: Hari Tanpa Transaksi (Hari Libur / Hari Sepi)
                    // Tetap dibuatkan record laporan_harian & ditutup buku agar realistis
                    // mengikuti alur lapangan yang mengharuskan tutup buku setiap hari:
                    // - 1 Januari (Tahun Baru), 17 Agustus (HUT RI)
                    // - Minggu ke-2 & ke-4 tiap bulan, 26-29 Nov, 6 Des (Minggu)
                    // - Tanggal 13 & Rabu minggu ke-3 (hari buka tapi nihil transaksi)
                    // =========================================================================
                    $isHolidayNoTx = ($currentDate->month === 1 && $dayOfMonth === 1)
                        || ($currentDate->month === 8 && $dayOfMonth === 17)
                        || ($currentDate->month !== 11 && $currentDate->month !== 12 && $dayOfWeek === Carbon::SUNDAY && ($weekOfMonth === 2 || $weekOfMonth === 4))
                        || ($currentDate->month === 11 && $dayOfMonth >= 26 && $dayOfMonth <= 29)
                        || ($currentDate->month === 12 && $dayOfMonth === 6);

                    $isEmptyTransactionDay = ($currentDate->month !== 11 && $currentDate->month !== 12)
                        && (($dayOfMonth === 13) || ($dayOfWeek === Carbon::WEDNESDAY && $weekOfMonth === 3));

                    if (($isHolidayNoTx || $isEmptyTransactionDay) && ! $isToday) {
                        LaporanHarian::create([
                            'tanggal' => $tanggalStr,
                            'kode_toko' => $kodeToko,
                            'saldo_awal' => $runningSaldo,
                            'pinjam_modal_kasir' => 0,
                            'tambahan_modal' => 0,
                            'setor_laba_mkl' => 0,
                            'setor_modal_mkl' => 0,
                            'pembulatan' => 0,
                            'created_by' => $store['created_by'],
                            'status' => 'closed',
                            'closed_at' => Carbon::create($currentDate->year, $currentDate->month, $dayOfMonth, 21, 0, 0),
                            'closed_by_nip' => $store['kepala_toko_nip'],
                            'closed_by_name' => $store['kepala_toko'],
                            'closing_notes' => $isHolidayNoTx
                                ? 'Hari libur / toko tutup (nihil transaksi makelar).'
                                : 'Hari sepi / nihil transaksi makelar.',
                        ]);

                        // Saldo tidak bertambah/berkurang, mengalir utuh ke hari berikutnya
                        $currentDate->addDay();

                        continue;
                    }

                    // =========================================================================
                    // KATEGORI 3: Hari Normal dengan Transaksi
                    // =========================================================================
                    $pinjamModal = ($dayOfMonth % 7 === 1 && ! $isToday) ? 300000 : 0;
                    $tambahanModal = ($dayOfMonth % 10 === 0 && ! $isToday) ? 200000 : 0;

                    $laporan = LaporanHarian::create([
                        'tanggal' => $tanggalStr,
                        'kode_toko' => $kodeToko,
                        'saldo_awal' => $runningSaldo,
                        'pinjam_modal_kasir' => $pinjamModal,
                        'tambahan_modal' => $tambahanModal,
                        'setor_laba_mkl' => 0,
                        'setor_modal_mkl' => 0,
                        'pembulatan' => 0,
                        'created_by' => $store['created_by'],
                        'status' => $isToday ? 'open' : 'closed',
                        'closed_at' => $isToday ? null : Carbon::create($currentDate->year, $currentDate->month, $dayOfMonth, 21, 15, 0),
                        'closed_by_nip' => $isToday ? null : $store['kepala_toko_nip'],
                        'closed_by_name' => $isToday ? null : $store['kepala_toko'],
                        'closing_notes' => $isToday ? null : 'Tutup buku harian regular kasir & sales.',
                    ]);

                    // Generate Pembelian (1 - 2 transaksi pembelian)
                    $pembelianCount = $isToday ? 1 : (1 + ($dayOfMonth % 2));
                    $totalBeliHariIni = 0;

                    for ($p = 0; $p < $pembelianCount; $p++) {
                        $supIdx = ($dayOfMonth + $p) % count($suppliers);
                        $ketIdx = ($dayOfMonth + $p) % count($keteranganList);
                        $catIdx = ($currentDate->dayOfYear * 2 + $p) % count($catalog);
                        $product = $catalog[$catIdx];
                        $qty = 1 + (($dayOfMonth + $p) % 3);
                        $hargaTotal = $product['buy'] * $qty;

                        $sampleImgNumber = (($receiptCounter++) % 5) + 1;
                        $attachmentPath = "pembelian/sample_receipt_{$sampleImgNumber}.jpg";

                        Pembelian::create([
                            'laporan_harian_id' => $laporan->id,
                            'nama_supplier' => $suppliers[$supIdx],
                            'harga_total' => $hargaTotal,
                            'keterangan' => $keteranganList[$ketIdx].' - '.$product['name'],
                            'attachment_path' => $attachmentPath,
                        ]);

                        $totalBeliHariIni += $hargaTotal;
                    }

                    // Generate Penjualan (2 - 4 nota per hari aktif)
                    $kasirNama = $store['kasir_list'][$dayOfMonth % count($store['kasir_list'])];
                    $salesNama = $store['sales_list'][$dayOfMonth % count($store['sales_list'])];
                    $totalJualHariIni = 0;

                    if (! $isToday) {
                        // Hari lampau (1 Januari - 6 Desember 2026): semua nota approved
                        // Variasi 3 s/d 5 nota per hari aktif agar sequence menembus 1000+ di akhir tahun
                        $notaCount = 3 + ($dayOfMonth % 3);

                        for ($n = 0; $n < $notaCount; $n++) {
                            $kodeNota = sprintf('%s26%03d', $kodeTokoStr, $notaSequence++);

                            // Tiap nota berisi 2 - 4 items
                            $itemsInNota = 2 + (($dayOfMonth + $n) % 3);
                            $notaItemsData = [];
                            $notaGrandTotal = 0;

                            for ($it = 0; $it < $itemsInNota; $it++) {
                                $cIdx = ($currentDate->dayOfYear * 3 + $n * 2 + $it) % count($catalog);
                                $prod = $catalog[$cIdx];
                                $iQty = 1 + (($n + $it) % 2);
                                $lineTotal = $prod['sell'] * $iQty;
                                $notaGrandTotal += $lineTotal;

                                $notaItemsData[] = [
                                    'kode_barang' => $prod['kode_barang'],
                                    'nama_barang' => $prod['name'],
                                    'qty' => $iQty,
                                    'harga_satuan' => $prod['sell'],
                                    'total' => $lineTotal,
                                ];
                            }

                            $bayarNominal = ceil($notaGrandTotal / 50000) * 50000;
                            if ($bayarNominal < $notaGrandTotal) {
                                $bayarNominal += 50000;
                            }
                            $kembalian = $bayarNominal - $notaGrandTotal;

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
                                'approved_at' => Carbon::create($currentDate->year, $currentDate->month, $dayOfMonth, 16, 30, 0),
                            ]);

                            foreach ($notaItemsData as $itemRow) {
                                NotaItem::create([
                                    'nota_penjualan_id' => $nota->id,
                                    'kode_barang' => $itemRow['kode_barang'],
                                    'nama_barang' => $itemRow['nama_barang'],
                                    'qty' => $itemRow['qty'],
                                    'harga_satuan' => $itemRow['harga_satuan'],
                                    'total' => $itemRow['total'],
                                ]);
                            }

                            $totalJualHariIni += $notaGrandTotal;
                        }
                    } else {
                        // Hari ini (7 Desember 2026): 2 nota Pending untuk pengujian kasir
                        // Nota 1 (Pending)
                        $kodeNota1 = sprintf('%s26%03d', $kodeTokoStr, $notaSequence++);
                        $prod1 = $catalog[14]; // 3M DOUBLE TAPE 1BH WHITE (tmabrg)
                        $prod2 = $catalog[1];
                        $totalNota1 = ($prod1['sell'] * 2) + ($prod2['sell'] * 1);
                        $bayar1 = ceil($totalNota1 / 50000) * 50000;

                        $nota1 = NotaPenjualan::create([
                            'laporan_harian_id' => $laporan->id,
                            'kode_nota' => $kodeNota1,
                            'status' => 'pending',
                            'kasir' => $kasirNama,
                            'sales' => $salesNama,
                            'kepala_toko' => $store['kepala_toko'],
                            'bayar_nominal' => $bayar1,
                            'kembalian' => $bayar1 - $totalNota1,
                        ]);

                        NotaItem::create([
                            'nota_penjualan_id' => $nota1->id,
                            'kode_barang' => $prod1['kode_barang'],
                            'nama_barang' => $prod1['name'],
                            'qty' => 2,
                            'harga_satuan' => $prod1['sell'],
                            'total' => $prod1['sell'] * 2,
                        ]);
                        NotaItem::create([
                            'nota_penjualan_id' => $nota1->id,
                            'kode_barang' => $prod2['kode_barang'],
                            'nama_barang' => $prod2['name'],
                            'qty' => 1,
                            'harga_satuan' => $prod2['sell'],
                            'total' => $prod2['sell'] * 1,
                        ]);

                        // Nota 2 (Pending - untuk uji tombol approval kasir)
                        $kodeNota2 = sprintf('%s26%03d', $kodeTokoStr, $notaSequence++);
                        $prod3 = $catalog[2];
                        $totalNota2 = $prod3['sell'] * 3;
                        $bayar2 = ceil($totalNota2 / 50000) * 50000;

                        $nota2 = NotaPenjualan::create([
                            'laporan_harian_id' => $laporan->id,
                            'kode_nota' => $kodeNota2,
                            'status' => 'pending',
                            'kasir' => $kasirNama,
                            'sales' => $salesNama,
                            'kepala_toko' => $store['kepala_toko'],
                            'bayar_nominal' => $bayar2,
                            'kembalian' => $bayar2 - $totalNota2,
                            'approved_by' => null,
                            'approved_at' => null,
                        ]);

                        NotaItem::create([
                            'nota_penjualan_id' => $nota2->id,
                            'kode_barang' => $prod3['kode_barang'],
                            'nama_barang' => $prod3['name'],
                            'qty' => 3,
                            'harga_satuan' => $prod3['sell'],
                            'total' => $totalNota2,
                        ]);

                        $totalJualHariIni += ($totalNota1 + $totalNota2);
                    }

                    // Hitung Laba/Rugi hari ini
                    $labaHariIni = $totalJualHariIni - $totalBeliHariIni;
                    $runningSaldo = $runningSaldo + $pinjamModal + $tambahanModal + $labaHariIni;

                    // Setor Laba di akhir bulan jika saldo kas melebihi 2.500.000 (agar modal bulan baru kembali normal)
                    if ($isLastDayOfMonth && ! $isToday && $runningSaldo > 2500000) {
                        $setorLaba = floor(($runningSaldo - 1500000) / 100000) * 100000;
                        $laporan->update(['setor_laba_mkl' => $setorLaba]);
                        $runningSaldo -= $setorLaba;
                    }

                    $currentDate->addDay();
                }
            });

            $this->command->info("Selesai seeding untuk toko {$store['nama_toko']}!");
        }

        $this->command->info('Seeding transaksi 1 Januari s/d 7 Desember 2026 selesai dengan sukses!');
    }

    /**
     * Buat 5 template struk sampel realistis berukuran hemat di storage privat.
     */
    protected function prepareSampleReceipts(string $storageDir): void
    {
        if (! extension_loaded('gd')) {
            return;
        }

        for ($i = 1; $i <= 5; $i++) {
            $filePath = $storageDir.DIRECTORY_SEPARATOR."sample_receipt_{$i}.jpg";
            if (File::exists($filePath)) {
                continue;
            }

            $width = 500;
            $height = 280;

            $img = imagecreatetruecolor($width, $height);
            $bgColor = imagecolorallocate($img, 252, 253, 254);
            $borderColor = imagecolorallocate($img, 203, 213, 225);
            $textColor = imagecolorallocate($img, 30, 41, 59);
            $mutedColor = imagecolorallocate($img, 100, 116, 139);
            $tealColor = imagecolorallocate($img, 15, 110, 86);
            $grayBg = imagecolorallocate($img, 241, 245, 249);

            imagefilledrectangle($img, 0, 0, $width, $height, $bgColor);
            imagerectangle($img, 6, 6, $width - 7, $height - 7, $borderColor);

            imagestring($img, 4, 20, 20, 'BUKTI NOTA PEMBELIAN BARANG MAKELAR #'.$i, $tealColor);
            imagestring($img, 2, 20, 45, 'PT / TOKO SUPPLIER MATERIAL & CAT RESMI', $textColor);
            imagestring($img, 2, 20, 65, 'Dokumen Bukti Transaksi Pengadaan Toko', $mutedColor);

            imagefilledrectangle($img, 15, 95, $width - 15, 120, $grayBg);
            imagestring($img, 2, 25, 100, 'KETERANGAN', $textColor);
            imagestring($img, 2, $width - 120, 100, 'STATUS', $textColor);

            imagestring($img, 2, 25, 135, 'Pengadaan cat dan perlengkapan makelar toko', $textColor);
            imagestring($img, 2, 25, 155, 'Terverifikasi fisik dan administrasi kasir', $mutedColor);

            imagerectangle($img, 20, 195, 140, 230, $tealColor);
            imagerectangle($img, 22, 197, 138, 228, $tealColor);
            imagestring($img, 4, 38, 205, '[ L U N A S ]', $tealColor);

            imagestring($img, 2, 155, 205, 'Status Dokumen: Sah & Terverifikasi', $mutedColor);

            imagejpeg($img, $filePath, 85);
            imagedestroy($img);
        }
    }
}
