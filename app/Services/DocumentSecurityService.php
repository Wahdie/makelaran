<?php

namespace App\Services;

use App\Models\LaporanHarian;

class DocumentSecurityService
{
    public const QR_PAYLOAD_PREFIX = 'MKLR1';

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
     * Buat token tanda tangan digital HMAC 128-bit (32 hex) yang mengikat ID, kode_toko, tanggal, dan closed_at.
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
     * Verifikasi keaslian token yang dikirim dari scan QR memakai perbandingan timing-safe `hash_equals`.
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
     * Buat payload QR ringkas non-URL (tidak bergantung APP_URL) untuk Scanner HO: `MKLR1|{id}|{token}`.
     */
    public static function generateQrPayload(LaporanHarian $laporan): string
    {
        return self::QR_PAYLOAD_PREFIX.'|'.$laporan->id.'|'.self::generateVerificationToken($laporan);
    }

    /**
     * Parse payload QR hasil scan kamera / scanner USB / input manual.
     *
     * Mendukung:
     * 1. Format baru ringkas non-URL: `MKLR1|{id}|{token}`
     * 2. Format URL lama cetakan masa UAT: `https://.../verifikasi/laporan/{id}?token={token}` atau `/verifikasi/laporan/{id}?token={token}`
     *
     * @return array{id: int, token: string, format: 'compact'|'legacy_url'}|null
     */
    public static function parseQrPayload(?string $rawPayload): ?array
    {
        $raw = trim((string) ($rawPayload ?? ''));
        if ($raw === '' || strlen($raw) > 512) {
            return null;
        }

        // 1. Format ringkas baru: MKLR1|{id}|{token}
        if (preg_match('/^MKLR1\|(\d+)\|([a-fA-F0-9]{16,64})$/', $raw, $matches)) {
            $id = (int) $matches[1];
            if ($id > 0) {
                return [
                    'id' => $id,
                    'token' => strtolower($matches[2]),
                    'format' => 'compact',
                ];
            }
        }

        // 2. Format URL lama (kompatibilitas cetakan masa UAT): .../verifikasi/laporan/{id}?token={token}
        $parsedUrl = parse_url($raw);
        if (is_array($parsedUrl) && ! empty($parsedUrl['path']) && ! empty($parsedUrl['query'])) {
            if (preg_match('#/verifikasi/laporan/(\d+)/?$#', (string) $parsedUrl['path'], $pathMatches)) {
                parse_str((string) $parsedUrl['query'], $queryParams);
                $token = isset($queryParams['token']) && is_string($queryParams['token'])
                    ? trim($queryParams['token'])
                    : '';

                $id = (int) $pathMatches[1];
                if ($id > 0 && preg_match('/^[a-fA-F0-9]{16,64}$/', $token)) {
                    return [
                        'id' => $id,
                        'token' => strtolower($token),
                        'format' => 'legacy_url',
                    ];
                }
            }
        }

        return null;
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
     * Samarkan NIP untuk tampilan admin / log (misal: 12***89).
     */
    public static function maskNip(?string $nip): string
    {
        if (! $nip || strlen($nip) < 4) {
            return $nip ?: '-';
        }

        return substr($nip, 0, 2).'***'.substr($nip, -2);
    }
}
