<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Services\DocumentSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Layanan Scanner Persetujuan HO & Pembatalan Persetujuan HO (Paket 4).
 *
 * Aturan ketat:
 * - Persetujuan hanya sah bila: status `closed`, `hq_approved_at` null, DAN `setor_laba_mkl == 0` atau sudah `approved` oleh Area Manager.
 * - Idempotent: scan ulang pada laporan yang sudah disetujui mengembalikan `already_approved` beserta nama & waktu penyetuju.
 * - Anti-enumerasi: payload tidak valid, ID tidak ada, atau token salah mengembalikan respons `invalid` yang SERAGAM.
 * - Pembatalan persetujuan hanya Super Admin, wajib alasan, mengosongkan `hq_approved_*`, dan dicatat ke `admin_audit_logs`.
 */
class HqApprovalScannerService
{
    public const UNIFORM_INVALID_MESSAGE = 'QR tidak valid atau dokumen laporan tidak ditemukan.';

    public function __construct(
        protected StoreAreaService $storeAreaService,
        protected AdminAuditLogger $auditLogger
    ) {}

    /**
     * Proses payload QR hasil scan (kamera / USB / manual) untuk menyetujui laporan harian.
     *
     * @return array{
     *     http_status: int,
     *     body: array{
     *         success: bool,
     *         status: 'success'|'already_approved'|'invalid'|'not_closed'|'setoran_belum_disetujui',
     *         message: string,
     *         report: ?array<string, mixed>
     *     }
     * }
     */
    public function approveFromQr(AdminUser $admin, string $rawPayload, string $source, Request $request): array
    {
        $parsed = DocumentSecurityService::parseQrPayload($rawPayload);

        if ($parsed === null) {
            $this->auditLogger->log(
                action: 'hq_scan_invalid',
                request: $request,
                admin: $admin,
                targetType: 'scanner',
                targetId: null,
                metadata: [
                    'source' => $source,
                    'reason' => 'malformed_payload',
                    'payload_sha256' => hash('sha256', trim($rawPayload)),
                ]
            );

            return $this->uniformInvalidResponse();
        }

        $outcome = DB::connection('db_makelaran')->transaction(function () use ($parsed, $admin): array {
            /** @var LaporanHarian|null $laporan */
            $laporan = LaporanHarian::where('id', $parsed['id'])
                ->lockForUpdate()
                ->first();

            // Token salah dan laporan tidak ditemukan WAJIB memberi respons seragam (anti-enumerasi)
            if (! $laporan || ! DocumentSecurityService::verifyToken($laporan, $parsed['token'])) {
                return [
                    'status' => 'invalid',
                    'reason' => $laporan ? 'token_mismatch' : 'not_found',
                    'laporan' => $laporan,
                ];
            }

            if (! $laporan->isClosed()) {
                return [
                    'status' => 'not_closed',
                    'laporan' => $laporan,
                ];
            }

            if ($laporan->isHqApproved()) {
                return [
                    'status' => 'already_approved',
                    'laporan' => $laporan,
                ];
            }

            // Alur Kasir -> Area Manager -> HO: bila ada Setor Laba (!= 0), wajib sudah disetujui Area Manager
            if ($laporan->hasSetorLaba() && ! $laporan->isSetorLabaApproved()) {
                return [
                    'status' => 'setoran_belum_disetujui',
                    'setoran_status' => $laporan->setorLabaApprovalStatus(),
                    'laporan' => $laporan,
                ];
            }

            $laporan->update([
                'hq_approved_at' => now(),
                'hq_approved_by' => (int) $admin->id,
                'hq_approved_name' => mb_substr((string) ($admin->nama ?? $admin->nip), 0, 100),
            ]);

            return [
                'status' => 'success',
                'laporan' => $laporan->fresh(),
            ];
        });

        if ($outcome['status'] === 'invalid') {
            $this->auditLogger->log(
                action: 'hq_scan_invalid',
                request: $request,
                admin: $admin,
                targetType: 'laporan_harian',
                targetId: $parsed['id'],
                metadata: [
                    'source' => $source,
                    'format' => $parsed['format'],
                    'reason' => $outcome['reason'],
                ]
            );

            return $this->uniformInvalidResponse();
        }

        /** @var LaporanHarian $laporan */
        $laporan = $outcome['laporan'];
        $reportSummary = $this->buildReportSummary($laporan);

        if ($outcome['status'] === 'not_closed') {
            $this->auditLogger->log(
                action: 'hq_scan_not_closed',
                request: $request,
                admin: $admin,
                targetType: 'laporan_harian',
                targetId: $laporan->id,
                metadata: [
                    'source' => $source,
                    'format' => $parsed['format'],
                    'kode_toko' => $laporan->kode_toko,
                    'tanggal' => $laporan->tanggal->format('Y-m-d'),
                ]
            );

            return [
                'http_status' => 422,
                'body' => [
                    'success' => false,
                    'status' => 'not_closed',
                    'message' => 'Laporan harian ini belum berstatus Tutup Laporan sehingga belum dapat disetujui HO.',
                    'report' => $reportSummary,
                ],
            ];
        }

        if ($outcome['status'] === 'already_approved') {
            $this->auditLogger->log(
                action: 'hq_scan_already_approved',
                request: $request,
                admin: $admin,
                targetType: 'laporan_harian',
                targetId: $laporan->id,
                metadata: [
                    'source' => $source,
                    'format' => $parsed['format'],
                    'kode_toko' => $laporan->kode_toko,
                    'tanggal' => $laporan->tanggal->format('Y-m-d'),
                    'hq_approved_by' => $laporan->hq_approved_by,
                    'hq_approved_name' => $laporan->hq_approved_name,
                ]
            );

            $approver = $laporan->hq_approved_name ?: 'Akunting HO';
            $approvedAt = $reportSummary['hq_approved_at_formatted'] ?? '-';

            return [
                'http_status' => 200,
                'body' => [
                    'success' => true,
                    'status' => 'already_approved',
                    'message' => "Laporan sudah disetujui oleh {$approver} pada {$approvedAt}.",
                    'report' => $reportSummary,
                ],
            ];
        }

        if ($outcome['status'] === 'setoran_belum_disetujui') {
            $this->auditLogger->log(
                action: 'hq_scan_setoran_unapproved',
                request: $request,
                admin: $admin,
                targetType: 'laporan_harian',
                targetId: $laporan->id,
                metadata: [
                    'source' => $source,
                    'format' => $parsed['format'],
                    'kode_toko' => $laporan->kode_toko,
                    'tanggal' => $laporan->tanggal->format('Y-m-d'),
                    'setor_laba_mkl' => (float) $laporan->setor_laba_mkl,
                    'setoran_status' => $outcome['setoran_status'] ?? 'pending',
                ]
            );

            return [
                'http_status' => 422,
                'body' => [
                    'success' => false,
                    'status' => 'setoran_belum_disetujui',
                    'message' => 'Setor Laba pada laporan ini belum disetujui Area Manager. Selesaikan persetujuan Area Manager terlebih dahulu.',
                    'report' => $reportSummary,
                ],
            ];
        }

        // Sukses disetujui HO!
        $this->auditLogger->log(
            action: 'hq_scan_approved',
            request: $request,
            admin: $admin,
            targetType: 'laporan_harian',
            targetId: $laporan->id,
            metadata: [
                'source' => $source,
                'format' => $parsed['format'],
                'kode_toko' => $laporan->kode_toko,
                'tanggal' => $laporan->tanggal->format('Y-m-d'),
                'saldo_akhir' => $reportSummary['saldo_akhir'],
            ]
        );

        return [
            'http_status' => 200,
            'body' => [
                'success' => true,
                'status' => 'success',
                'message' => 'Laporan harian berhasil disetujui HO (Laporan Selesai).',
                'report' => $reportSummary,
            ],
        ];
    }

    /**
     * Pembatalan persetujuan HO oleh Super Admin (wajib alasan, mengosongkan hq_approved_*, tercatat di audit log).
     */
    public function revokeApproval(AdminUser $admin, int $laporanId, string $alasan, Request $request): LaporanHarian
    {
        $alasanClean = trim($alasan);
        $previousMeta = [];

        $laporan = DB::connection('db_makelaran')->transaction(function () use ($laporanId, &$previousMeta): LaporanHarian {
            /** @var LaporanHarian|null $lap */
            $lap = LaporanHarian::where('id', $laporanId)->lockForUpdate()->first();
            if (! $lap) {
                throw new HttpException(404, 'Laporan harian tidak ditemukan.');
            }

            if (! $lap->isHqApproved()) {
                throw new HttpException(422, 'Laporan ini belum berstatus disetujui HO (Laporan Selesai).');
            }

            $previousMeta = [
                'kode_toko' => $lap->kode_toko,
                'tanggal' => $lap->tanggal->format('Y-m-d'),
                'previous_hq_approved_by' => $lap->hq_approved_by,
                'previous_hq_approved_name' => $lap->hq_approved_name,
                'previous_hq_approved_at' => $lap->hq_approved_at?->toIso8601String(),
            ];

            $lap->update([
                'hq_approved_at' => null,
                'hq_approved_by' => null,
                'hq_approved_name' => null,
            ]);

            return $lap->fresh();
        });

        $this->auditLogger->log(
            action: 'hq_approval_revoked',
            request: $request,
            admin: $admin,
            targetType: 'laporan_harian',
            targetId: $laporan->id,
            metadata: array_merge($previousMeta, [
                'alasan' => $alasanClean,
            ])
        );

        return $laporan;
    }

    /**
     * @return array{
     *     http_status: int,
     *     body: array{success: bool, status: 'invalid', message: string, report: null}
     * }
     */
    protected function uniformInvalidResponse(): array
    {
        return [
            'http_status' => 422,
            'body' => [
                'success' => false,
                'status' => 'invalid',
                'message' => self::UNIFORM_INVALID_MESSAGE,
                'report' => null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildReportSummary(LaporanHarian $laporan): array
    {
        $store = $this->storeAreaService->getStoreInfo((string) $laporan->kode_toko);
        $tz = config('app.timezone', 'Asia/Jakarta');

        return [
            'id' => (int) $laporan->id,
            'kode_toko' => (string) $laporan->kode_toko,
            'store_call' => (string) ($store['store_call'] ?? $laporan->kode_toko),
            'nama_area' => (string) ($store['nama_area'] ?? '-'),
            'tanggal' => $laporan->tanggal->format('Y-m-d'),
            'tanggal_formatted' => $laporan->tanggal->format('d/m/Y'),
            'saldo_akhir' => $laporan->hitungSaldoAkhir(),
            'hq_approved_name' => $laporan->hq_approved_name,
            'hq_approved_at_formatted' => $laporan->hq_approved_at
                ? $laporan->hq_approved_at->copy()->timezone($tz)->format('d/m/Y H:i').' WIB'
                : null,
            'detail_url' => route('admin.laporan.show', $laporan->id),
        ];
    }
}
