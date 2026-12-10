<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\Product;
use App\Models\SetoranLabaApproval;
use App\Services\Admin\StoreAreaService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class Transaksi2026Seeder extends Seeder
{
    /**
     * Seed data transaksi realistis untuk seluruh toko ritel aktif
     * periode 1 Desember s/d 10 Desember 2026 (tidak semua hari bertransaksi).
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Transaksi2026Seeder tidak boleh dijalankan di environment production!');
        }

        $startDate = Carbon::create(2026, 12, 1)->startOfDay();
        $endDate = Carbon::create(2026, 12, 10)->startOfDay();

        $this->command?->info('Memulai seeding transaksi seluruh toko aktif (1 s/d 10 Desember 2026)...');

        // 1. Siapkan direktori penyimpanan bukti pembelian dan gambar sample
        $storageDir = storage_path('app/private/pembelian');
        if (! File::isDirectory($storageDir)) {
            File::makeDirectory($storageDir, 0755, true, true);
        }
        $this->prepareSampleReceipts($storageDir);

        // 2. Ambil seluruh toko ritel aktif dari db_wamb (strictly read-only)
        $activeStores = app(StoreAreaService::class)->getActiveRetailStores()->values();
        if ($activeStores->isEmpty()) {
            $this->command?->warn('Tidak ditemukan toko ritel aktif di db_wamb.');

            return;
        }

        // 3. Ambil daftar petugas aktif per toko & sample Admin/HO dalam 2 query batch (tanpa N+1)
        $staffByStore = $this->loadStaffByStore();
        $adminApprovers = $this->loadSampleAdminApprovers();
        $hqApprover = $adminApprovers['hq'];
        $areaApprover = $adminApprovers['area'];

        // 4. Master katalog produk cat/material realistis (campuran berkode tmabrg & free text)
        $catalog = $this->buildCatalog();

        $suppliers = [
            'Toko Cat Sejahtera Mandiri',
            'Mitra 10 Depo Bangunan',
            'TB Sumber Jaya Makmur',
            'Distributor Cat Propan',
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

        $db = DB::connection('db_makelaran');
        $now = now();

        // 5. Bersihkan seluruh data transaksi lama di db_makelaran agar awal sistem seragam mulai 1 Des 2026
        $this->command?->info('Membersihkan data transaksi lama di db_makelaran...');
        $db->transaction(function () use ($db): void {
            $db->table('barkos_sync_logs')->delete();
            $db->table('setoran_laba_approval')->delete();
            $db->table('nota_item')->delete();
            $db->table('nota_penjualan')->delete();
            $db->table('pembelian')->delete();
            $db->table('laporan_harian')->delete();
        });

        // 6. Generate data untuk seluruh toko (1 - 10 Desember 2026) memakai bulk insert per batch
        $usedNotaPrefixes = [];
        $receiptCounter = 1;
        $totalLaporan = 0;
        $totalHariTransaksi = 0;
        $totalHariNihil = 0;
        $totalPembelian = 0;
        $totalNota = 0;
        $totalItems = 0;
        $totalSetorLaba = 0;

        $storeChunks = $activeStores->chunk(25);
        foreach ($storeChunks as $chunkIndex => $storeChunk) {
            $db->transaction(function () use (
                $db,
                $storeChunk,
                $chunkIndex,
                $startDate,
                $endDate,
                $staffByStore,
                $hqApprover,
                $areaApprover,
                $catalog,
                $suppliers,
                $keteranganList,
                $now,
                &$usedNotaPrefixes,
                &$receiptCounter,
                &$totalLaporan,
                &$totalHariTransaksi,
                &$totalHariNihil,
                &$totalPembelian,
                &$totalNota,
                &$totalItems,
                &$totalSetorLaba
            ): void {
                $pembelianBatch = [];
                $notaItemBatch = [];
                $setoranApprovalBatch = [];

                foreach ($storeChunk as $localIdx => $store) {
                    $storeIndex = ($chunkIndex * 25) + $localIdx;
                    $kodeToko = trim((string) $store['kode_toko']);
                    $storeId = (int) ($store['id'] ?? ($storeIndex + 1));

                    $notaPrefix = $this->resolveUniqueNotaPrefix(
                        (string) ($store['kode_toko_str'] ?? ''),
                        $kodeToko,
                        $storeId,
                        $usedNotaPrefixes
                    );

                    $staff = $staffByStore[$kodeToko] ?? null;
                    $kepalaTokoNama = $staff['kepala_toko_nama'] ?? ('Kepala Toko '.$store['store_call']);
                    $kepalaTokoNip = $staff['kepala_toko_nip'] ?? sprintf('90%03d', $storeId % 1000);
                    $approverId = $staff['kepala_toko_id'] ?? null;
                    $kasirList = ! empty($staff['kasir'])
                        ? $staff['kasir']
                        : [['nama' => 'Kasir '.$store['store_call'], 'nip' => sprintf('80%03d', $storeId % 1000)]];
                    $salesList = ! empty($staff['sales'])
                        ? $staff['sales']
                        : ['Sales '.$store['store_call']];

                    // Variasi saldo awal antara Rp 1.000.000 s/d Rp 2.500.000
                    $runningSaldo = 1000000 + (($storeIndex % 4) * 500000);
                    $notaSequence = 1;

                    // Sekitar 12% toko masih belum tutup laporan di tgl 9 Des (agar Monitoring Tutup Buku variatif)
                    $leaveDay9Open = ($storeIndex % 8 === 3);
                    // Sekitar 25% toko memiliki 1x Setor Laba di awal bulan (tgl 5/7/8 Des)
                    $setorLabaTargetDay = ($storeIndex % 4 === 0) ? (5 + (($storeIndex / 4) % 4 === 1 ? 2 : (($storeIndex / 4) % 4 === 2 ? 3 : 0))) : null;
                    $setorLabaDone = false;

                    $cursor = $startDate->copy();
                    while ($cursor->lte($endDate)) {
                        $day = (int) $cursor->day; // 1..10
                        $tglStr = $cursor->format('Y-m-d');
                        $isToday = $cursor->isSameDay($endDate); // 10 Des 2026

                        // Tentukan apakah hari ini nihil transaksi (~35-40% hari tanpa transaksi, bervariasi per toko):
                        // - Minggu 6 Des: mayoritas (~75%) toko libur/nihil
                        // - Hari 1..9 lainnya: ~30-35% hari nihil tersebar berbeda-beda tiap toko
                        // - Hari ini (10 Des): ~35% toko belum ada transaksi hari ini
                        $hash = ($storeIndex * 31 + $day * 17) % 10;
                        if ($isToday) {
                            $hasTransaction = ($storeIndex % 3 !== 0);
                        } elseif ($day === 6) {
                            $hasTransaction = ($storeIndex % 4 === 0);
                        } else {
                            $hasTransaction = $hash >= 3; // 70% hari aktif, 30% hari nihil
                        }

                        // Tentukan status tutup laporan & pengesahan HO
                        $isOpen = $isToday || ($leaveDay9Open && $day === 9);
                        $isHqApproved = ! $isOpen && $day <= 7 && ($storeIndex % 5 !== 4);

                        $kasirPick = $kasirList[($storeIndex + $day) % count($kasirList)];
                        $salesPick = $salesList[($storeIndex + $day) % count($salesList)];

                        $pinjamModal = (! $isToday && $hasTransaction && (($storeIndex + $day) % 11 === 0)) ? 250000 : 0;
                        $tambahanModal = (! $isToday && $hasTransaction && (($storeIndex + $day) % 13 === 0)) ? 200000 : 0;

                        $verifiedAt = $isOpen ? null : Carbon::create(2026, 12, $day, 20, 45, 0);
                        $closedAt = $isOpen ? null : Carbon::create(2026, 12, $day, 21, 10, 0);
                        $hqApprovedAt = $isHqApproved ? Carbon::create(2026, 12, min(10, $day + 1), 10, 30, 0) : null;

                        $laporanKode = LaporanHarian::formatKodeFromPrefix(
                            LaporanHarian::normalizeStorePrefix(
                                (string) ($store['kode_toko_str'] ?? ''),
                                (string) ($store['store_call'] ?? ''),
                                $kodeToko
                            ),
                            $tglStr
                        );

                        $laporanId = (int) $db->table('laporan_harian')->insertGetId([
                            'tanggal' => $tglStr,
                            'kode_toko' => $kodeToko,
                            'kode' => $laporanKode,
                            'saldo_awal' => $runningSaldo,
                            'pinjam_modal_kasir' => $pinjamModal,
                            'tambahan_modal' => $tambahanModal,
                            'setor_laba_mkl' => 0,
                            'setor_modal_mkl' => 0,
                            'pembulatan' => 0,
                            'created_by' => $storeId,
                            'status' => $isOpen ? 'open' : 'closed',
                            'kasir_verified_at' => $verifiedAt,
                            'kasir_verified_nip' => $isOpen ? null : $kasirPick['nip'],
                            'kasir_verified_name' => $isOpen ? null : $kasirPick['nama'],
                            'closed_at' => $closedAt,
                            'closed_by_nip' => $isOpen ? null : $kepalaTokoNip,
                            'closed_by_name' => $isOpen ? null : $kepalaTokoNama,
                            'closing_notes' => $isOpen
                                ? null
                                : ($hasTransaction
                                    ? 'Tutup laporan harian regular.'
                                    : ($day === 6 ? 'Hari libur / nihil transaksi makelar.' : 'Hari sepi / nihil transaksi makelar.')),
                            'hq_approved_at' => $hqApprovedAt,
                            'hq_approved_by' => $isHqApproved ? $hqApprover['id'] : null,
                            'hq_approved_name' => $isHqApproved ? $hqApprover['nama'] : null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $totalLaporan++;

                        if (! $hasTransaction) {
                            $totalHariNihil++;
                            $cursor->addDay();

                            continue;
                        }

                        $totalHariTransaksi++;
                        $totalBeliHariIni = 0.0;
                        $totalJualHariIni = 0.0;

                        // Pembelian: 1 - 2 entri per hari bertransaksi
                        $pembelianCount = $isToday ? 1 : (1 + (($storeIndex + $day) % 2));
                        for ($p = 0; $p < $pembelianCount; $p++) {
                            $supIdx = ($storeIndex + $day + $p) % count($suppliers);
                            $ketIdx = ($storeIndex + $day + $p) % count($keteranganList);
                            $catIdx = ($storeIndex * 5 + $day * 3 + $p) % count($catalog);
                            $prod = $catalog[$catIdx];
                            $qtyBeli = 1 + (($day + $p) % 2);
                            $hargaTotal = $prod['buy'] * $qtyBeli;
                            $sampleImgNumber = (($receiptCounter++) % 5) + 1;

                            $pembelianBatch[] = [
                                'laporan_harian_id' => $laporanId,
                                'nama_supplier' => $suppliers[$supIdx],
                                'harga_total' => $hargaTotal,
                                'keterangan' => $keteranganList[$ketIdx].' - '.$prod['name'],
                                'attachment_path' => "pembelian/sample_receipt_{$sampleImgNumber}.jpg",
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];

                            $totalBeliHariIni += $hargaTotal;
                            $totalPembelian++;
                        }

                        // Penjualan: 1 - 3 nota per hari bertransaksi (1 - 2 nota pada hari ini)
                        $notaCount = $isToday
                            ? (1 + ($storeIndex % 2))
                            : (1 + (($storeIndex + $day) % 3));

                        for ($n = 0; $n < $notaCount; $n++) {
                            $kodeNota = sprintf('%s26%03d', $notaPrefix, $notaSequence++);
                            $itemsInNota = 1 + (($storeIndex + $day + $n) % 3); // 1 - 3 item

                            $itemsBuffer = [];
                            $notaGrandTotal = 0.0;

                            for ($it = 0; $it < $itemsInNota; $it++) {
                                $cIdx = ($storeIndex * 7 + $day * 3 + $n * 2 + $it) % count($catalog);
                                $prod = $catalog[$cIdx];
                                $iQty = 1 + (($n + $it) % 2);
                                $lineTotal = $prod['sell'] * $iQty;
                                $notaGrandTotal += $lineTotal;

                                $itemsBuffer[] = [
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

                            $notaStatus = $isOpen ? 'pending' : 'approved';
                            $notaId = (int) $db->table('nota_penjualan')->insertGetId([
                                'laporan_harian_id' => $laporanId,
                                'kode_nota' => $kodeNota,
                                'status' => $notaStatus,
                                'kasir' => $kasirPick['nama'],
                                'kasir_nip' => $kasirPick['nip'],
                                'sales' => $salesPick,
                                'kepala_toko' => $isOpen ? null : $kepalaTokoNama,
                                'bayar_nominal' => $bayarNominal,
                                'kembalian' => $kembalian,
                                'approved_by' => $isOpen ? null : $approverId,
                                'approved_at' => $isOpen ? null : Carbon::create(2026, 12, $day, 16, 30, 0),
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                            $totalNota++;

                            foreach ($itemsBuffer as $itemRow) {
                                $notaItemBatch[] = [
                                    'nota_penjualan_id' => $notaId,
                                    'kode_barang' => $itemRow['kode_barang'],
                                    'nama_barang' => $itemRow['nama_barang'],
                                    'qty' => $itemRow['qty'],
                                    'harga_satuan' => $itemRow['harga_satuan'],
                                    'total' => $itemRow['total'],
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ];
                                $totalItems++;
                            }

                            $totalJualHariIni += $notaGrandTotal;
                        }

                        // Hitung saldo berjalan harian
                        $labaHariIni = $totalJualHariIni - $totalBeliHariIni;
                        $runningSaldo = $runningSaldo + $pinjamModal + $tambahanModal + $labaHariIni;

                        // Opsional 1x Setor Laba untuk sebagian toko (status variatif: pending / approved / rejected)
                        if (
                            ! $setorLabaDone
                            && $setorLabaTargetDay !== null
                            && $day >= $setorLabaTargetDay
                            && ! $isOpen
                            && $runningSaldo > 800000
                        ) {
                            $setorLaba = 300000.0;
                            $setorLabaDone = true;
                            $totalSetorLaba++;
                            $runningSaldo -= $setorLaba;

                            $approvalVariant = ($storeIndex / 4) % 3; // 0 = pending, 1 = approved, 2 = rejected
                            $db->table('laporan_harian')
                                ->where('id', $laporanId)
                                ->update([
                                    'setor_laba_mkl' => $setorLaba,
                                    // Jika belum disetujui Admin Area, jangan langsung hq_approved
                                    'hq_approved_at' => $approvalVariant === 1 ? $hqApprovedAt : null,
                                    'hq_approved_by' => $approvalVariant === 1 ? ($isHqApproved ? $hqApprover['id'] : null) : null,
                                    'hq_approved_name' => $approvalVariant === 1 ? ($isHqApproved ? $hqApprover['nama'] : null) : null,
                                ]);

                            if ($approvalVariant === 1) {
                                $setoranApprovalBatch[] = [
                                    'laporan_harian_id' => $laporanId,
                                    'status' => SetoranLabaApproval::STATUS_APPROVED,
                                    'nominal' => $setorLaba,
                                    'decided_by' => $areaApprover['id'],
                                    'decided_name' => $areaApprover['nama'],
                                    'decided_at' => Carbon::create(2026, 12, min(10, $day + 1), 9, 15, 0),
                                    'bukti_path' => 'pembelian/sample_receipt_1.jpg',
                                    'alasan_tolak' => null,
                                    'catatan' => 'Sesuai mutasi setoran area.',
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ];
                            } elseif ($approvalVariant === 2) {
                                $setoranApprovalBatch[] = [
                                    'laporan_harian_id' => $laporanId,
                                    'status' => SetoranLabaApproval::STATUS_REJECTED,
                                    'nominal' => $setorLaba,
                                    'decided_by' => $areaApprover['id'],
                                    'decided_name' => $areaApprover['nama'],
                                    'decided_at' => Carbon::create(2026, 12, min(10, $day + 1), 9, 30, 0),
                                    'bukti_path' => null,
                                    'alasan_tolak' => 'Nominal setoran belum sesuai mutasi, mohon cek ulang.',
                                    'catatan' => null,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ];
                            }
                        }

                        $cursor->addDay();
                    }
                }

                // Flush bulk inserts per chunk
                foreach (array_chunk($pembelianBatch, 500) as $rows) {
                    $db->table('pembelian')->insert($rows);
                }
                foreach (array_chunk($notaItemBatch, 500) as $rows) {
                    $db->table('nota_item')->insert($rows);
                }
                foreach (array_chunk($setoranApprovalBatch, 500) as $rows) {
                    $db->table('setoran_laba_approval')->insert($rows);
                }
            });
        }

        $this->command?->info(sprintf(
            'Selesai seeding %d toko (1–10 Des 2026): %d laporan (%d hari bertransaksi, %d hari nihil), %d pembelian, %d nota (%d item), %d setoran laba.',
            $activeStores->count(),
            $totalLaporan,
            $totalHariTransaksi,
            $totalHariNihil,
            $totalPembelian,
            $totalNota,
            $totalItems,
            $totalSetorLaba
        ));
    }

    /**
     * Ambil seluruh petugas aktif dari db_wamb.user (read-only) lalu kelompokkan per kode toko (tkkd).
     *
     * @return array<string, array{kepala_toko_id: ?int, kepala_toko_nama: ?string, kepala_toko_nip: ?string, kasir: array<int, array{nama: string, nip: string}>, sales: array<int, string>}>
     */
    protected function loadStaffByStore(): array
    {
        $map = [];

        try {
            $users = AdminUser::applyActiveConstraint(
                DB::connection('db_wamb')->table('user')
            )
                ->whereNotNull('tkkd')
                ->where('tkkd', '!=', '')
                ->orderBy('id')
                ->get(['id', 'nip', 'nama', 'tkkd', 'id_jabatan']);

            foreach ($users as $u) {
                $tkkd = trim((string) $u->tkkd);
                $nama = trim((string) ($u->nama ?? ''));
                $nip = trim((string) ($u->nip ?? ''));
                $jabatan = (int) ($u->id_jabatan ?? 0);

                if ($tkkd === '' || $nama === '') {
                    continue;
                }

                if (! isset($map[$tkkd])) {
                    $map[$tkkd] = [
                        'kepala_toko_id' => null,
                        'kepala_toko_nama' => null,
                        'kepala_toko_nip' => null,
                        'kasir' => [],
                        'sales' => [],
                    ];
                }

                // Kepala Toko (13) / Deputy (11)
                if ($jabatan === 13 && $map[$tkkd]['kepala_toko_nama'] === null) {
                    $map[$tkkd]['kepala_toko_id'] = (int) $u->id;
                    $map[$tkkd]['kepala_toko_nama'] = $nama;
                    $map[$tkkd]['kepala_toko_nip'] = $nip !== '' ? $nip : null;
                } elseif ($jabatan === 11 && $map[$tkkd]['kepala_toko_nama'] === null) {
                    $map[$tkkd]['kepala_toko_id'] = (int) $u->id;
                    $map[$tkkd]['kepala_toko_nama'] = $nama;
                    $map[$tkkd]['kepala_toko_nip'] = $nip !== '' ? $nip : null;
                }

                // Kasir (9) / Kepala Kasir (5)
                if (in_array($jabatan, [9, 5], true)) {
                    $map[$tkkd]['kasir'][] = ['nama' => $nama, 'nip' => $nip];
                }

                // Sales / Shopkeeper (8) / Staff (6) / Rekanan (14) / Teknisi (15)
                if (in_array($jabatan, [8, 6, 14, 15, 9], true)) {
                    $map[$tkkd]['sales'][] = $nama;
                }
            }
        } catch (\Throwable) {
            // Fallback ke nama default bila query staff gagal
        }

        return $map;
    }

    /**
     * Ambil 1 sampel user HO & 1 sampel Admin Area nyata dari db_wamb untuk metadata approval seeder.
     *
     * @return array{hq: array{id: int, nama: string}, area: array{id: int, nama: string}}
     */
    protected function loadSampleAdminApprovers(): array
    {
        $hq = ['id' => 1, 'nama' => 'Akunting HO'];
        $area = ['id' => 1, 'nama' => 'Admin Area'];

        try {
            $deptId = (int) config('makelaran.admin_area_departemen_id', 21);
            $jabatanIds = (array) config('makelaran.admin_area_jabatan_ids', [6, 18]);

            $areaUser = AdminUser::active()
                ->where('id_departemen', $deptId)
                ->whereIn('id_jabatan', $jabatanIds)
                ->whereNotNull('id_sub_departemen')
                ->first(['id', 'nama']);

            if ($areaUser) {
                $area = ['id' => (int) $areaUser->id, 'nama' => trim((string) $areaUser->nama)];
            }

            $hqUser = AdminUser::active()
                ->where('nip', '10139')
                ->first(['id', 'nama']);

            if ($hqUser) {
                $hq = ['id' => (int) $hqUser->id, 'nama' => trim((string) $hqUser->nama)];
            }
        } catch (\Throwable) {
            // Gunakan fallback default
        }

        return ['hq' => $hq, 'area' => $area];
    }

    /**
     * Bangun katalog produk realistis beserta lookup kode_barang (BrKd) dari db_wamb.tmabrg.
     *
     * @return array<int, array{name: string, buy: int, sell: int, kode_barang: ?string}>
     */
    protected function buildCatalog(): array
    {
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

        return $catalog;
    }

    /**
     * Pastikan prefix kode nota unik per toko agar tidak pernah bentrok pada unique index kode_nota.
     *
     * @param  array<string, bool>  $usedPrefixes
     */
    protected function resolveUniqueNotaPrefix(string $kodeTokoStr, string $kodeToko, int $storeId, array &$usedPrefixes): string
    {
        $base = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($kodeTokoStr)));
        if ($base === '') {
            $base = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($kodeToko)));
        }
        if ($base === '') {
            $base = 'TK'.$storeId;
        }
        $base = substr($base, 0, 6);

        $candidate = $base;
        if (isset($usedPrefixes[$candidate])) {
            $candidate = substr($base, 0, 4).$storeId;
        }
        $usedPrefixes[$candidate] = true;

        return $candidate;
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
