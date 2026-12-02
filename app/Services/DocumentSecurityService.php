<?php

namespace App\Services;

use App\Models\LaporanHarian;

class DocumentSecurityService
{
    /**
     * Ambil kunci rahasia untuk menandatangani dokumen (DOCUMENT_SIGNING_KEY dengan fallback ke APP_KEY).
     */
    public static function getSigningKey(): string
    {
        $key = config('app.document_signing_key') ?: config('app.key');
        if (! $key) {
            throw new \RuntimeException('Document signing key or APP_KEY is not set in application configuration.');
        }

        return $key;
    }

    /**
     * Buat token tanda tangan digital HMAC untuk memvalidasi keaslian dokumen.
     */
    public static function generateVerificationToken(LaporanHarian $laporan): string
    {
        $key = self::getSigningKey();

        $closedTimestamp = $laporan->closed_at ? $laporan->closed_at->timestamp : 0;
        $dateStr = $laporan->tanggal ? $laporan->tanggal->format('Y-m-d') : '';
        $raw = "makelaran_report:{$laporan->id}:{$laporan->kode_toko}:{$dateStr}:{$closedTimestamp}";

        return substr(hash_hmac('sha256', $raw, $key), 0, 32);
    }

    /**
     * Verifikasi keaslian token yang dikirim dari scan QR.
     */
    public static function verifyToken(LaporanHarian $laporan, ?string $token): bool
    {
        if (empty($token)) {
            return false;
        }

        $expected = self::generateVerificationToken($laporan);

        return hash_equals($expected, $token);
    }

    /**
     * Buat kode referensi dokumen singkat untuk barcode / referensi fisik (misal: CBN261126-78A4).
     */
    public static function generateDocumentReference(LaporanHarian $laporan): string
    {
        $kodeTokoStr = preg_replace('/[^A-Za-z0-9]/', '', $laporan->kode_toko);
        $tglStr = $laporan->tanggal ? $laporan->tanggal->format('ymd') : date('ymd');
        $hashSuffix = strtoupper(substr(self::generateVerificationToken($laporan), 0, 4));

        return "{$kodeTokoStr}{$tglStr}-{$hashSuffix}";
    }

    /**
     * Samarkan NIP untuk tampilan publik / struk cetak (misal: 12***89).
     */
    public static function maskNip(?string $nip): string
    {
        if (! $nip || strlen($nip) < 4) {
            return $nip ?: '-';
        }

        return substr($nip, 0, 2).'***'.substr($nip, -2);
    }
}
