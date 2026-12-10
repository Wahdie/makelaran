<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\SetoranLabaApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Layanan Scanner Persetujuan HO & Pembatalan Persetujuan HO menggunakan Kode Laporan permanen.
 *
 * Aturan ketat:
 * - Persetujuan hanya sah bila: status `closed`, `hq_approved_at` null, DAN `setor_laba_mkl == 0` atau sudah `approved` oleh Admin Area.
 * - Idempotent: scan/submit ulang pada laporan yang sudah disetujui mengembalikan `already_approved` beserta nama & waktu penyetuju.
 * - Anti-enumerasi: format kode tidak valid maupun kode tidak ditemukan mengembalikan respons `invalid` yang SERAGAM.
 * - Lookup manual bersifat read-only dan tidak mengubah status laporan maupun approval apa pun.
 * - Pembatalan persetujuan hanya Super Admin, wajib alasan, mengosongkan `hq_approved_*`, dan dicatat ke `admin_audit_logs`.
 */
class HqApprovalScannerService
{
    public const UNIFORM_INVALID_MESSAGE = 'Kode laporan tidak valid atau dokumen laporan tidak ditemukan.';

    public function __construct(
        protected StoreAreaService $storeAreaService,
        protected AdminAuditLogger $auditLogger
    ) {}

    /**
     * Pencarian baca-saja laporan harian berdasarkan Kode Laporan untuk pratinjau input manual.
     *
     * @return array{
     *     http_status: int,
     *     body: array{
     *         success: bool,
     *         status: 'found'|'invalid',
     *         message: string,
     *         report: ?array<string, mixed>
     *     }
     * }
     */
    public function lookupByKode(AdminUser $admin, string $rawKode, Request $request): array
    {
        $normalized = LaporanHarian::normalizeInputKode($rawKode);

        if ($normalized === null) {
            $this->auditLogger->log(
                action: 'hq_scan_lookup_invalid',
                request: $request,
                admin: $admin,
                targetType: 'scanner',
                targetId: null,
                metadata: [
                    'reason' => 'malformed_kode',
                    'kode_input_sha256' => hash('sha256', trim($rawKode)),
                ]
            );

            return $this->uniformInvalidResponse();
        }

        /** @var LaporanHarian|null $laporan */
        $laporan = LaporanHarian::with('setoranLabaApproval')
            ->where('kode', $normalized)
            ->first();

        if (! $laporan) {
            $this->auditLogger->log(
                action: 'hq_scan_lookup_invalid',
                request: $request,
                admin: $admin,
                targetType: 'scanner',
                targetId: null,
                metadata: [
                    'reason' => 'not_found',
                    'kode' => $normalized,
                ]
            );

            return $this->uniformInvalidResponse();
        }

        return [
            'http_status' => 200,
            'body' => [
                'success' => true,
                'status' => 'found',
                'message' => 'Dokumen laporan ditemukan. Periksa ringkasan sebelum menyetujui.',
                'report' => $this->buildLookupSummary($laporan),
            ],
        ];
    }

    /**
     * Proses Kode Laporan (kamera / USB / manual) untuk menyetujui laporan harian.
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
    public function approveByKode(AdminUser $admin, string $rawKode, string $source, Request $request): array
    {
        $normalized = LaporanHarian::normalizeInputKode($rawKode);

        if ($normalized === null) {
            $this->auditLogger->log(
                action: 'hq_scan_invalid',
                request: $request,
                admin: $admin,
                targetType: 'scanner',
                targetId: null,
                metadata: [
                    'source' => $source,
                    'reason' => 'malformed_kode',
                    'kode_input_sha256' => hash('sha256', trim($rawKode)),
                ]
            );

            return $this->uniformInvalidResponse();
        }

        $outcome = DB::connection('db_makelaran')->transaction(function () use ($normalized, $admin): array {
            /** @var LaporanHarian|null $laporan */
            $laporan = LaporanHarian::where('kode', $normalized)
                ->lockForUpdate()
                ->first();

            if (! $laporan) {
                return [
                    'status' => 'invalid',
                    'reason' => 'not_found',
                    'laporan' => null,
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

            // Alur Kasir -> Admin Area -> HO: bila ada Setor Laba (!= 0), wajib sudah disetujui Admin Area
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
                targetType: 'scanner',
                targetId: null,
                metadata: [
                    'source' => $source,
                    'kode' => $normalized,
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
                    'kode' => $laporan->kode,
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
                    'kode' => $laporan->kode,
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
                    'kode' => $laporan->kode,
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
                    'message' => 'Setor Laba pada laporan ini belum disetujui Admin Area. Selesaikan persetujuan Admin Area terlebih dahulu.',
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
                'kode' => $laporan->kode,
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
                'kode' => $lap->kode,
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
            'kode' => (string) $laporan->kode,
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

    /**
     * Ringkasan lengkap khusus endpoint lookup sebelum persetujuan manual.
     *
     * @return array<string, mixed>
     */
    protected function buildLookupSummary(LaporanHarian $laporan): array
    {
        $base = $this->buildReportSummary($laporan);
        $hasSetor = $laporan->hasSetorLaba();
        $approvalStatus = $laporan->setorLabaApprovalStatus();

        $approvalLabel = match (true) {
            ! $hasSetor => 'Tidak Ada Setoran Laba',
            $approvalStatus === SetoranLabaApproval::STATUS_APPROVED => 'Disetujui Admin Area',
            $approvalStatus === SetoranLabaApproval::STATUS_REJECTED => 'Ditolak Admin Area',
            default => 'Menunggu Persetujuan Admin Area',
        };

        $isClosed = $laporan->isClosed();
        $isHqApproved = $laporan->isHqApproved();
        $canApprove = $isClosed && ! $isHqApproved && (! $hasSetor || $laporan->isSetorLabaApproved());

        return array_merge($base, [
            'status_tutup' => $isClosed ? 'closed' : 'open',
            'status_tutup_label' => $isClosed ? 'Sudah Tutup Laporan' : 'Belum Tutup Laporan',
            'has_setor_laba' => $hasSetor,
            'setor_laba_mkl' => (float) $laporan->setor_laba_mkl,
            'setor_laba_approval_status' => $approvalStatus,
            'setor_laba_approval_label' => $approvalLabel,
            'is_hq_approved' => $isHqApproved,
            'status_label' => $laporan->statusLabel(),
            'can_approve' => $canApprove,
        ]);
    }
}
