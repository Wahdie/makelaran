<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class SupervisorAuthService
{
    /**
     * Verifikasi kredensial supervisor (Kepala Toko / Deputi) dan wewenang untuk toko terkait.
     *
     * @return array{success: bool, message: string, user?: object, role?: string}
     */
    public function verify(string $nip, string $password, string $kodeToko): array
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

        $user = DB::connection('db_wamb')->table('user')
            ->where('nip', $nip)
            ->where('status', '!=', 'Resign')
            ->first();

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
        $isStoreStaff = ($user->tkkd === $kodeToko || ($user->tkkd_asli ?? '') === $kodeToko);
        $hasApproveLap = ((int) ($user->approve_lap ?? 0) === 1);

        // 1. Kepala Toko terdaftar di tabel store untuk toko ini
        $isKepalaTokoToko = (! empty($store->nip_kpltoko) && $store->nip_kpltoko === $user->nip);

        // 2. Kepala Toko berdasarkan id_jabatan = 13 di toko ini
        $isKepalaTokoJabatan = ($userJabatan === 13 && $isStoreStaff);

        // 3. Deputy cabang ini (id_jabatan = 11 atau 13) yang memiliki approve_lap = 1 dan bertugas di toko ini
        $isDeputyToko = (in_array($userJabatan, [11, 13], true) && $isStoreStaff && $hasApproveLap);

        // 4. Kepala Area (id_jabatan = 3) dinonaktifkan sementara supervisi lintas toko sesuai kebijakan terkini
        $isKepalaArea = false;

        if (! $isKepalaTokoToko && ! $isKepalaTokoJabatan && ! $isDeputyToko && ! $isKepalaArea) {
            // Berikan pesan kesalahan yang spesifik jika Deputy belum diberikan izin approve_lap
            if ($userJabatan === 11) {
                if (! $isStoreStaff) {
                    return [
                        'success' => false,
                        'message' => 'Deputy bukan petugas yang terdaftar di cabang toko ini.',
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
                'message' => 'Hanya Kepala Toko atau Deputy berwenang untuk cabang toko ini yang dapat menyetujui tutup buku.',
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

        $user = DB::connection('db_wamb')->table('user')
            ->where('nip', $nip)
            ->where('status', '!=', 'Resign')
            ->first();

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

        $isStoreStaff = ($user->tkkd === $kodeToko || ($user->tkkd_asli ?? '') === $kodeToko);
        if (! $isStoreStaff) {
            return [
                'success' => false,
                'message' => 'Kasir tersebut bukan karyawan yang terdaftar di cabang toko ini.',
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
        if ($userPassword === '') {
            return false;
        }

        if (str_starts_with($userPassword, '$2y$') || str_starts_with($userPassword, '$2a$') || str_starts_with($userPassword, '$2b$')) {
            return Hash::check($inputPassword, $userPassword);
        }

        if (strlen($userPassword) === 32) {
            return hash_equals(strtolower($userPassword), md5($inputPassword));
        }

        if (strlen($userPassword) === 40) {
            return hash_equals(strtolower($userPassword), sha1($inputPassword));
        }

        return hash_equals($userPassword, $inputPassword);
    }
}
