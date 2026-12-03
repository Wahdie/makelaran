<?php

namespace App\Support;

use Illuminate\Support\Facades\Hash;

class LegacyPasswordVerifier
{
    /**
     * Verifikasi password lintas format hash legacy (BCrypt, MD5, SHA1, plaintext).
     */
    public static function verify(string $inputPassword, string $storedPassword): bool
    {
        if ($storedPassword === '') {
            return false;
        }

        if (
            str_starts_with($storedPassword, '$2y$')
            || str_starts_with($storedPassword, '$2a$')
            || str_starts_with($storedPassword, '$2b$')
        ) {
            return Hash::check($inputPassword, $storedPassword);
        }

        if (strlen($storedPassword) === 32 && ctype_xdigit($storedPassword)) {
            return hash_equals(strtolower($storedPassword), md5($inputPassword));
        }

        if (strlen($storedPassword) === 40 && ctype_xdigit($storedPassword)) {
            return hash_equals(strtolower($storedPassword), sha1($inputPassword));
        }

        return hash_equals($storedPassword, $inputPassword);
    }
}
