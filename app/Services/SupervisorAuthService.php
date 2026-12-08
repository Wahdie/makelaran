<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Support\LegacyPasswordVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class SupervisorAuthService
{
    public function __construct(
        protected ?StoreStaffAreaService $staffAreaService = null
    ) {}

    /**
     * Verifikasi kredensial supervisor (Kepala Toko / Deputy) dan wewenang untuk toko terkait.
     *
     * Aturan persetujuan:
     * - Hari dengan transaksi (`$allowDeputy = false`): WAJIB Kepala Toko cabang ini.
     * - Hari tanpa transaksi / nihil (`$allowDeputy = true`): Kepala Toko ATAU Deputy cabang ini dengan `approve_lap = 1`.
     *
     * @return array{success: bool, message: string, user?: object, role?: string}
     */
    public function verify(string $nip, string $password, string $kodeToko, bool $allowDeputy = true): array
    {
        $nip = trim($nip);
        $password = (string) $password;

        if ($nip === '' || $password === '') {
            return [
                'success' => false,
                'message' => 'NIP dan password wajib diisi.',
            ];
        }

        $throttleKey = 'supervisor_auth:'.$nip;
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $minutes = ceil($seconds / 60);

            return [
                'success' => false,
                'message' => "Terlalu banyak percobaan otentikasi. Akun NIP {$nip} terkunci sementara selama {$minutes} menit.",
            ];
        }

        $store = DB::connection('db_wamb')->table('store')
            ->where('kode_toko', $kodeToko)
            ->first();

        if (! $store) {
            return [
                'success' => false,
                'message' => 'Data cabang toko tidak ditemukan di database.',
            ];
        }

        $user = AdminUser::applyActiveConstraint(
            DB::connection('db_wamb')->table('user')->where('nip', $nip)
        )->first();

        if (! $user) {
            RateLimiter::hit($throttleKey, 300);

            return [
                'success' => false,
                'message' => 'NIP atau password yang Anda masukkan tidak sesuai.',
            ];
        }

        $userPassword = (string) ($user->password ?? '');
        if ($userPassword === '') {
            RateLimiter::hit($throttleKey, 300);

            return [
                'success' => false,
                'message' => 'NIP atau password yang Anda masukkan tidak sesuai.',
            ];
        }

        // Verifikasi kecocokan password secara ketat (tidak menerima raw hash bypass)
        if (! $this->checkPassword($password, $userPassword)) {
            RateLimiter::hit($throttleKey, 300);

            return [
                'success' => false,
                'message' => 'NIP atau password yang Anda masukkan tidak sesuai.',
            ];
        }

        // Kredensial benar, bersihkan percobaan rate limit
        RateLimiter::clear($throttleKey);

        // Cek wewenang role & yurisdiksi toko
        $userJabatan = (int) $user->id_jabatan;
        $kodeTokoClean = trim($kodeToko);
        $isStoreStaff = (trim((string) ($user->tkkd ?? '')) === $kodeTokoClean
            || trim((string) ($user->tkkd_asli ?? '')) === $kodeTokoClean);
        $hasApproveLap = ((int) ($user->approve_lap ?? 0) === 1);

        // 1. Kepala Toko terdaftar di tabel store untuk toko ini
        $isKepalaTokoToko = (! empty($store->nip_kpltoko) && trim((string) $store->nip_kpltoko) === trim((string) $user->nip));

        // 2. Kepala Toko berdasarkan id_jabatan = 13 di toko ini
        $isKepalaTokoJabatan = ($userJabatan === 13 && $isStoreStaff);

        // 3. Deputy cabang ini (id_jabatan = 11) dengan approve_lap = 1 — HANYA diizinkan saat hari tanpa transaksi ($allowDeputy = true)
        $isDeputyToko = $allowDeputy && ($userJabatan === 11 && $isStoreStaff && $hasApproveLap);

        // 4. Kepala Area (id_jabatan = 3) dinonaktifkan sementara supervisi lintas toko sesuai kebijakan terkini
        $isKepalaArea = false;

        if (! $isKepalaTokoToko && ! $isKepalaTokoJabatan && ! $isDeputyToko && ! $isKepalaArea) {
            if ($userJabatan === 11) {
                if (! $isStoreStaff) {
                    return [
                        'success' => false,
                        'message' => 'Deputy bukan petugas yang terdaftar di cabang toko ini.',
                    ];
                }
                if (! $allowDeputy) {
                    return [
                        'success' => false,
                        'message' => 'Pada hari yang memiliki transaksi, persetujuan Tutup Laporan wajib dilakukan oleh Kepala Toko (Deputy hanya diizinkan pada hari tanpa transaksi).',
                    ];
                }
                if (! $hasApproveLap) {
                    return [
                        'success' => false,
                        'message' => 'Deputy tidak memiliki hak approval laporan (approve_lap belum diaktifkan).',
                    ];
                }
            }

            return [
                'success' => false,
                'message' => $allowDeputy
                    ? 'Hanya Kepala Toko atau Deputy berwenang (approve_lap = 1) untuk cabang toko ini yang dapat menyetujui tutup laporan.'
                    : 'Pada hari yang memiliki transaksi, hanya Kepala Toko cabang toko ini yang dapat menyetujui tutup laporan.',
            ];
        }

        $roleName = 'Supervisor';
        if ($isKepalaTokoToko || $isKepalaTokoJabatan) {
            $roleName = 'Kepala Toko';
        } elseif ($userJabatan === 11) {
            $roleName = 'Deputy';
        } elseif ($isKepalaArea) {
            $roleName = 'Kepala Area';
        }

        return [
            'success' => true,
            'message' => "Verifikasi berhasil sebagai {$roleName}.",
            'user' => $user,
            'role' => $roleName,
        ];
    }

    /**
     * Verifikasi kredensial kasir untuk toko terkait sebelum proses penutupan buku.
     *
     * Mengizinkan karyawan cabang toko ini ATAU kasir/kepala kasir (`id_jabatan` 9 / 5)
     * yang bertugas di area kecil yang sama (`StoreStaffAreaService::getAreaStoreCodes`,
     * selaras dengan daftar Kasir pada form Tambah Penjualan).
     *
     * @return array{success: bool, message: string, user?: object}
     */
    public function verifyKasir(string $nip, string $password, string $kodeToko): array
    {
        $nip = trim($nip);
        $password = (string) $password;

        if ($nip === '' || $password === '') {
            return [
                'success' => false,
                'message' => 'NIP dan password kasir wajib diisi.',
            ];
        }

        $throttleKey = 'kasir_auth:'.$nip;
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $minutes = ceil($seconds / 60);

            return [
                'success' => false,
                'message' => "Terlalu banyak percobaan otentikasi. Akun NIP {$nip} terkunci sementara selama {$minutes} menit.",
            ];
        }

        $user = AdminUser::applyActiveConstraint(
            DB::connection('db_wamb')->table('user')->where('nip', $nip)
        )->first();

        if (! $user) {
            RateLimiter::hit($throttleKey, 300);

            return [
                'success' => false,
                'message' => 'NIP atau password kasir yang Anda masukkan tidak sesuai.',
            ];
        }

        $userPassword = (string) ($user->password ?? '');
        if ($userPassword === '' || ! $this->checkPassword($password, $userPassword)) {
            RateLimiter::hit($throttleKey, 300);

            return [
                'success' => false,
                'message' => 'NIP atau password kasir yang Anda masukkan tidak sesuai.',
            ];
        }

        RateLimiter::clear($throttleKey);

        $isStoreStaff = (trim((string) ($user->tkkd ?? '')) === trim($kodeToko)
            || trim((string) ($user->tkkd_asli ?? '')) === trim($kodeToko));
        $staffAreaService = $this->staffAreaService ?? app(StoreStaffAreaService::class);
        $areaStoreCodes = array_map(fn ($c) => trim((string) $c), $staffAreaService->getAreaStoreCodes($kodeToko));
        $isAreaKasir = in_array((int) ($user->id_jabatan ?? 0), StoreStaffAreaService::KASIR_JABATAN_IDS, true)
            && in_array(trim((string) ($user->tkkd ?? '')), $areaStoreCodes, true);

        if (! $isStoreStaff && ! $isAreaKasir) {
            return [
                'success' => false,
                'message' => 'Kasir tersebut bukan petugas dari cabang toko ini maupun kasir dalam area yang sama.',
            ];
        }

        return [
            'success' => true,
            'message' => 'Kasir berhasil diverifikasi.',
            'user' => $user,
        ];
    }

    /**
     * Helper cek password (BCrypt, MD5, SHA1, plaintext).
     */
    public function checkPassword(string $inputPassword, string $userPassword): bool
    {
        return LegacyPasswordVerifier::verify($inputPassword, $userPassword);
    }
}
