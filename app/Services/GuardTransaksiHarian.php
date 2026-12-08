<?php

namespace App\Services;

use App\Models\LaporanHarian;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Guard tunggal untuk seluruh aksi tulis transaksi harian toko (A6, A7, A8, A12).
 *
 * Aturan bisnis:
 * 1. Aksi tulis transaksi (tambah/hapus pembelian, buat/bayar nota, edit field finansial)
 *    HANYA diizinkan pada tanggal HARI INI dan saat laporan belum closed.
 * 2. Pada tanggal lampau, semua aksi tulis transaksi DITOLAK server (422), kecuali:
 *    (a) Alur penutupan (verifikasi kasir, centang CEK, approval nota satuan, tutup buku) -> ditangani endpoint masing-masing.
 *    (b) Pengecualian koreksi Setor Laba yang ditolak HQ (titik ekstensi Paket 3: isAllowedSetorLabaCorrection).
 * 3. Hari ini JUGA diblokir bila ada tanggal sebelumnya untuk kode_toko yang belum closed
 *    (termasuk record open nihil transaksi, sesuai SOP wajib tutup buku setiap hari). Menggunakan 1 query indeks.
 * 4. Titik ekstensi Paket 3 untuk penguncian Setor Laba oleh keputusan HQ (approved/rejected).
 */
class GuardTransaksiHarian
{
    /**
     * Periksa apakah aksi tulis transaksi diizinkan pada laporan harian ini.
     *
     * @param  string|null  $field  Nama field finansial bila aksi adalah edit_field (mis. 'setor_laba_mkl')
     * @param  float|null  $newValue  Nilai baru yang akan disimpan (dipakai untuk cek batas 1x/bulan setor laba positif)
     * @return array{
     *     allowed: bool,
     *     status: int,
     *     message: ?string,
     *     blocking_date: ?array{raw: string, formatted_dash: string, formatted_slash: string}
     * }
     */
    public function checkWriteAllowed(
        LaporanHarian $laporan,
        string $action = 'transaksi',
        ?string $field = null,
        ?float $newValue = null
    ): array {
        // Penguncian khusus Setor Laba bila sudah disetujui Area Manager atau Pusat
        if ($field === 'setor_laba_mkl' && $this->isSetorLabaLockedByHq($laporan)) {
            $msg = $laporan->isSetorLabaApproved()
                ? 'Setor Laba Makelar tanggal ini sudah disetujui Area Manager dan terkunci permanen.'
                : 'Setor Laba Makelar sudah dikunci oleh Pusat dan tidak dapat diubah.';

            return [
                'allowed' => false,
                'status' => 422,
                'message' => $msg,
                'blocking_date' => null,
            ];
        }

        // Batas sistem: Setor Laba positif (> 0) hanya boleh diinput 1 kali dalam sebulan per toko
        // (mengubah tanggal yang sama, mengembalikan ke 0, atau koreksi negatif < 0 tetap diizinkan).
        if ($field === 'setor_laba_mkl' && $newValue !== null && $newValue > 0.0001) {
            $existingMonthly = $this->findExistingMonthlySetorLaba($laporan);
            if ($existingMonthly !== null) {
                return [
                    'allowed' => false,
                    'status' => 422,
                    'message' => "Setor Laba Makelar hanya dapat diinput 1 kali dalam sebulan. Toko Anda sudah menginput Setor Laba bulan ini pada tanggal {$existingMonthly['tanggal_formatted']} (Rp "
                        .number_format($existingMonthly['nominal'], 0, ',', '.')
                        .'). Untuk koreksi selisih bulan lalu, gunakan nilai negatif.',
                    'blocking_date' => null,
                ];
            }
        }

        // Titik ekstensi Paket 3: pengecualian koreksi Setor Laba yang ditolak HQ (bahkan pada tanggal lampau/closed)
        if ($field === 'setor_laba_mkl' && $this->isAllowedSetorLabaCorrection($laporan)) {
            return [
                'allowed' => true,
                'status' => 200,
                'message' => null,
                'blocking_date' => null,
            ];
        }

        // 1. Tolak jika laporan sudah Tutup Buku / Laporan Selesai
        if ($laporan->isClosed()) {
            $statusText = $laporan->isHqApproved() ? 'Laporan Selesai' : 'Tutup Laporan';

            return [
                'allowed' => false,
                'status' => 422,
                'message' => "Laporan harian tanggal ini sudah berstatus {$statusText}. Perubahan transaksi dikunci.",
                'blocking_date' => null,
            ];
        }

        // 2. Tolak seluruh aksi tulis transaksi pada tanggal lampau (hanya boleh tanggal HARI INI)
        $lapDate = $laporan->tanggal instanceof Carbon
            ? $laporan->tanggal->copy()->startOfDay()
            : Carbon::parse((string) $laporan->tanggal)->startOfDay();

        if (! $lapDate->isToday()) {
            return [
                'allowed' => false,
                'status' => 422,
                'message' => 'Transaksi hanya dapat diinput atau diubah pada tanggal hari ini. Pada tanggal lampau hanya alur tutup laporan yang diizinkan.',
                'blocking_date' => null,
            ];
        }

        // 3. Blokir transaksi hari ini bila ada tanggal sebelumnya belum closed dan memiliki pembelian aktif / nota
        $blocking = $this->findOldestUnclosedTransactionalDate(
            (string) $laporan->kode_toko,
            $lapDate->format('Y-m-d')
        );

        if ($blocking !== null) {
            return [
                'allowed' => false,
                'status' => 422,
                'message' => "Transaksi hari ini diblokir karena laporan tanggal {$blocking['formatted_dash']} belum ditutup laporan. Silakan buka tanggal tersebut dan selesaikan tutup laporan terlebih dahulu.",
                'blocking_date' => $blocking,
            ];
        }

        return [
            'allowed' => true,
            'status' => 200,
            'message' => null,
            'blocking_date' => null,
        ];
    }

    /**
     * Cari tanggal tertua sebelum $beforeDate untuk $kodeToko yang belum closed
     * (termasuk hari open nihil transaksi sesuai SOP toko wajib tutup buku setiap hari).
     *
     * Menggunakan 1 query SQL terindeks `(kode_toko, tanggal)` tanpa N+1.
     *
     * @return array{raw: string, formatted_dash: string, formatted_slash: string}|null
     */
    public function findOldestUnclosedTransactionalDate(string $kodeToko, string $beforeDate): ?array
    {
        $row = DB::connection('db_makelaran')
            ->table('laporan_harian as lh')
            ->where('lh.kode_toko', $kodeToko)
            ->where('lh.tanggal', '<', $beforeDate)
            ->where('lh.status', '!=', 'closed')
            ->orderBy('lh.tanggal', 'asc')
            ->first(['lh.tanggal']);

        if (! $row || empty($row->tanggal)) {
            return null;
        }

        $carbon = Carbon::parse((string) $row->tanggal);

        return [
            'raw' => $carbon->format('Y-m-d'),
            'formatted_dash' => $carbon->format('d-m-Y'),
            'formatted_slash' => $carbon->format('d/m/Y'),
        ];
    }

    /**
     * Cek apakah ada tanggal sebelumnya yang belum tutup buku & memiliki transaksi aktif (EXISTS, 1 query).
     */
    public function hasUnclosedPreviousTransaction(string $kodeToko, string $beforeDate): bool
    {
        return $this->findOldestUnclosedTransactionalDate($kodeToko, $beforeDate) !== null;
    }

    /**
     * Cari apakah sudah ada tanggal LAIN dalam bulan yang sama untuk toko ini yang sudah memiliki
     * Setor Laba Makelar positif (> 0). Dipakai untuk membatasi input Setor Laba maksimal 1x per bulan.
     *
     * @return array{id: int, tanggal_raw: string, tanggal_formatted: string, nominal: float}|null
     */
    public function findExistingMonthlySetorLaba(LaporanHarian $laporan): ?array
    {
        $lapDate = $laporan->tanggal instanceof Carbon
            ? $laporan->tanggal->copy()->startOfDay()
            : Carbon::parse((string) $laporan->tanggal)->startOfDay();

        $query = DB::connection('db_makelaran')
            ->table('laporan_harian')
            ->where('kode_toko', (string) $laporan->kode_toko)
            ->whereBetween('tanggal', [
                $lapDate->copy()->startOfMonth()->format('Y-m-d'),
                $lapDate->copy()->endOfMonth()->format('Y-m-d'),
            ])
            ->where('setor_laba_mkl', '>', 0);

        if ($laporan->exists && $laporan->id) {
            $query->where('id', '!=', (int) $laporan->id);
        }

        $row = $query->orderBy('tanggal', 'asc')->first(['id', 'tanggal', 'setor_laba_mkl']);
        if (! $row) {
            return null;
        }

        $dt = Carbon::parse((string) $row->tanggal);

        return [
            'id' => (int) $row->id,
            'tanggal_raw' => $dt->format('Y-m-d'),
            'tanggal_formatted' => $dt->format('d/m/Y'),
            'nominal' => (float) $row->setor_laba_mkl,
        ];
    }

    /**
     * Paket 3: Setor Laba dikunci permanen bila laporan sudah hq_approved_at ATAU
     * keputusan Setor Laba sudah disetujui (`approved`) oleh Area Manager.
     */
    public function isSetorLabaLockedByHq(LaporanHarian $laporan): bool
    {
        return $laporan->isHqApproved() || $laporan->isSetorLabaApproved();
    }

    /**
     * Paket 3: SATU-SATUNYA pengecualian aturan "transaksi hanya hari ini" (A12).
     * Mengizinkan koreksi HANYA field `setor_laba_mkl` pada hari yang sudah closed/lampau
     * di BULAN BERJALAN ketika pengajuan Setor Laba ditolak (`rejected`) oleh Area Manager.
     */
    public function isAllowedSetorLabaCorrection(LaporanHarian $laporan): bool
    {
        if ($laporan->isHqApproved() || ! $laporan->isSetorLabaRejected()) {
            return false;
        }

        $lapDate = $laporan->tanggal instanceof Carbon
            ? $laporan->tanggal->copy()->startOfDay()
            : Carbon::parse((string) $laporan->tanggal)->startOfDay();

        return $lapDate->isSameMonth(Carbon::today());
    }
}
