<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use App\Models\LaporanHarian;
use App\Models\SetoranLabaApproval;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Layanan bisnis Approval Setor Laba oleh Admin Area & Monitoring oleh Super Admin.
 *
 * Batasan ketat:
 * - Admin Area TIDAK boleh mengubah nilai keuangan apa pun pada laporan_harian;
 *   hanya menulis baris keputusan di `setoran_laba_approval` + file bukti privat.
 * - Keputusan `approved` bersifat FINAL (tidak ada pembatalan/perubahan).
 * - Penolakan (`rejected`) hanya diizinkan pada bulan berjalan.
 * - Anti-orphan: file bukti yang terlanjur disimpan otomatis dihapus bila insert DB gagal.
 */
class SetoranLabaService
{
    public function __construct(
        protected AdminAreaScopeService $scopeService,
        protected StoreAreaService $storeAreaService,
        protected AdminLaporanHierarchyService $hierarchyService,
        protected AdminAuditLogger $auditLogger
    ) {}

    /**
     * Daftar setoran laba untuk Admin Area (terbatas pada toko ritel aktif dalam cakupan `sub_departemen` `ADMA-*` -> `area.area_admin`).
     *
     * @param  array{bulan?: ?string, areas?: mixed, stores?: mixed, kode_area?: mixed, kode_toko?: mixed, status?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function listForAdminArea(AdminUser $admin, array $filters): array
    {
        $scope = $this->scopeService->resolveScope($admin);
        if (! $scope['allowed']) {
            throw new HttpException(403, $scope['reason'] ?? 'Akses Admin Area ditolak.');
        }

        $month = $this->hierarchyService->resolveMonth($filters['bulan'] ?? null);
        $selectedAreas = $this->normalizeMultiFilter($filters['areas'] ?? ($filters['kode_area'] ?? null), true);
        $selectedStores = $this->normalizeMultiFilter($filters['stores'] ?? ($filters['kode_toko'] ?? null), false);
        $selectedStatus = $this->normalizeStatusFilter($filters['status'] ?? null);

        $scopeStores = collect($scope['stores']);
        $allowedAreaCodes = $scopeStores->pluck('kode_area')
            ->map(fn ($c) => strtoupper(trim((string) $c)))
            ->filter(fn ($c) => $c !== '' && $c !== '-')
            ->unique()
            ->values()
            ->all();
        $allowedStoreCodes = $scope['store_codes'];

        // Validasi ketat cakupan area & toko (anti-IDOR)
        foreach ($selectedAreas as $areaCode) {
            if (! in_array($areaCode, $allowedAreaCodes, true)) {
                throw new HttpException(403, 'Area yang dipilih berada di luar cakupan Anda.');
            }
        }
        foreach ($selectedStores as $storeCode) {
            if (! in_array($storeCode, $allowedStoreCodes, true)) {
                throw new HttpException(403, 'Toko yang dipilih berada di luar cakupan area Anda.');
            }
        }

        $areasInScope = $scopeStores
            ->groupBy(fn (array $s) => strtoupper(trim((string) ($s['kode_area'] ?? ''))))
            ->map(function ($group, $code) {
                $first = $group->first();

                return [
                    'kode_area' => (string) $code,
                    'nama_area' => (string) ($first['nama_area'] ?? $code),
                    'store_count' => $group->count(),
                ];
            })
            ->values();

        $storesInSelectedAreas = ! empty($selectedAreas)
            ? $scopeStores->filter(fn (array $s) => in_array(strtoupper((string) $s['kode_area']), $selectedAreas, true))->values()
            : $scopeStores;

        $filteredStores = $storesInSelectedAreas;
        if (! empty($selectedStores)) {
            $filteredStores = $filteredStores->filter(fn (array $s) => in_array($s['kode_toko'], $selectedStores, true))->values();
        }

        $storeCodes = $filteredStores->pluck('kode_toko')->all();
        $storesMap = $scopeStores->keyBy('kode_toko')->all();
        $rows = empty($storeCodes)
            ? []
            : $this->fetchSetoranRows($storeCodes, $month, $selectedStatus, $storesMap);

        return [
            'scope' => $scope,
            'month' => $month,
            'areas' => $areasInScope,
            'stores' => $storesInSelectedAreas,
            'all_scope_stores' => $scopeStores->values(),
            'selected_areas' => $selectedAreas,
            'selected_stores' => $selectedStores,
            'selected_store' => $selectedStores[0] ?? '',
            'selected_status' => $selectedStatus,
            'rows' => $rows,
            'counts' => $this->countStatuses($rows),
        ];
    }

    /**
     * Daftar monitoring setoran laba lintas seluruh area untuk Super Admin (hanya lihat).
     *
     * @param  array{bulan?: ?string, areas?: mixed, stores?: mixed, kode_area?: mixed, kode_toko?: mixed, status?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function listForMonitoring(array $filters): array
    {
        $month = $this->hierarchyService->resolveMonth($filters['bulan'] ?? null);
        $selectedAreas = $this->normalizeMultiFilter($filters['areas'] ?? ($filters['kode_area'] ?? null), true);
        $selectedStores = $this->normalizeMultiFilter($filters['stores'] ?? ($filters['kode_toko'] ?? null), false);
        $selectedStatus = $this->normalizeStatusFilter($filters['status'] ?? null);

        $areas = $this->storeAreaService->getActiveAreas();
        $allStores = $this->storeAreaService->getActiveRetailStores();

        $storesInSelectedAreas = ! empty($selectedAreas)
            ? $allStores->filter(fn (array $s) => in_array(strtoupper((string) $s['kode_area']), $selectedAreas, true))->values()
            : $allStores;

        $filteredStores = $storesInSelectedAreas;
        if (! empty($selectedStores)) {
            $filteredStores = $filteredStores->filter(fn (array $s) => in_array($s['kode_toko'], $selectedStores, true))->values();
        }

        $storeCodes = $filteredStores->pluck('kode_toko')->all();
        $storesMap = $this->storeAreaService->getStoresMap();
        $rows = empty($storeCodes)
            ? []
            : $this->fetchSetoranRows($storeCodes, $month, $selectedStatus, $storesMap);

        return [
            'month' => $month,
            'areas' => $areas,
            'stores' => $storesInSelectedAreas,
            'all_stores' => $allStores->values(),
            'selected_areas' => $selectedAreas,
            'selected_stores' => $selectedStores,
            'selected_area' => $selectedAreas[0] ?? '',
            'selected_store' => $selectedStores[0] ?? '',
            'selected_status' => $selectedStatus,
            'rows' => $rows,
            'counts' => $this->countStatuses($rows),
        ];
    }

    /**
     * Normalisasi parameter filter multi-select (mendukung array maupun string tunggal/dipisah koma).
     *
     * @return array<int, string>
     */
    protected function normalizeMultiFilter(mixed $raw, bool $uppercase = false): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return [];
        }

        $items = is_array($raw) ? $raw : explode(',', (string) $raw);
        $normalized = [];

        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;
            }
            $val = trim((string) $item);
            if ($val === '') {
                continue;
            }
            $normalized[] = $uppercase ? strtoupper($val) : $val;
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Proses APPROVE setoran laba oleh Admin Area (upload bukti wajib, snapshot nominal, anti-orphan, final).
     */
    public function approve(
        AdminUser $admin,
        int $laporanId,
        float $confirmedNominal,
        UploadedFile $bukti,
        ?string $catatan,
        bool $adaSelisih,
        Request $request
    ): SetoranLabaApproval {
        $scope = $this->scopeService->resolveScope($admin);
        if (! $scope['allowed']) {
            throw new HttpException(403, $scope['reason'] ?? 'Akses Admin Area ditolak.');
        }

        // Cek awal keberadaan & otorisasi area sebelum menyimpan file ke disk
        $preCheck = LaporanHarian::find($laporanId);
        if (! $preCheck) {
            throw new HttpException(404, 'Laporan harian tidak ditemukan.');
        }
        if (! in_array((string) $preCheck->kode_toko, $scope['store_codes'], true)) {
            throw new HttpException(403, 'Akses ditolak: toko ini berada di luar cakupan area Anda.');
        }

        $catatanClean = trim((string) ($catatan ?? ''));
        $lapDatePre = $this->parseTanggal($preCheck);
        $isPastMonth = ! $lapDatePre->isSameMonth(Carbon::today());

        if ($isPastMonth && $adaSelisih && $catatanClean === '') {
            throw ValidationException::withMessages([
                'catatan' => ['Catatan wajib diisi apabila terdapat selisih nominal pada laporan bulan yang sudah lewat.'],
            ]);
        }

        // Simpan file bukti ke disk privat terpartisi: setoran/{kode_toko_safe}/{YYYY}/{MM}/{hash}
        $disk = (string) config('filesystems.attachment_disk', 'local');
        $safeStore = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $preCheck->kode_toko);
        $folder = sprintf('setoran/%s/%s/%s', $safeStore, $lapDatePre->format('Y'), $lapDatePre->format('m'));
        $storedPath = $bukti->store($folder, $disk);

        if (! $storedPath) {
            throw new HttpException(500, 'Gagal menyimpan file bukti setoran. Silakan coba kembali.');
        }

        try {
            $approval = DB::connection('db_makelaran')->transaction(function () use (
                $laporanId,
                $scope,
                $confirmedNominal,
                $storedPath,
                $catatanClean,
                $admin
            ): SetoranLabaApproval {
                /** @var LaporanHarian|null $laporan */
                $laporan = LaporanHarian::where('id', $laporanId)->lockForUpdate()->first();
                if (! $laporan) {
                    throw new HttpException(404, 'Laporan harian tidak ditemukan.');
                }

                if (! in_array((string) $laporan->kode_toko, $scope['store_codes'], true)) {
                    throw new HttpException(403, 'Akses ditolak: toko ini berada di luar cakupan area Anda.');
                }

                if (! $laporan->hasSetorLaba()) {
                    throw ValidationException::withMessages([
                        'confirmed_nominal' => ['Laporan ini tidak memiliki nominal Setor Laba untuk disetujui.'],
                    ]);
                }

                $existing = SetoranLabaApproval::where('laporan_harian_id', $laporan->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    $label = $existing->isApproved() ? 'disetujui' : 'ditolak';

                    throw new HttpException(409, "Setoran laba ini sudah {$label} sebelumnya dan tidak dapat diputuskan ulang.");
                }

                $currentNominal = (float) $laporan->setor_laba_mkl;
                if (abs($currentNominal - $confirmedNominal) > 0.009) {
                    throw ValidationException::withMessages([
                        'confirmed_nominal' => [
                            'Nominal Setor Laba di sisi toko telah berubah (nilai terkini Rp '
                            .number_format($currentNominal, 0, ',', '.')
                            .'). Muat ulang halaman sebelum menyetujui.',
                        ],
                    ]);
                }

                return SetoranLabaApproval::create([
                    'laporan_harian_id' => $laporan->id,
                    'status' => SetoranLabaApproval::STATUS_APPROVED,
                    'nominal' => $currentNominal,
                    'decided_by' => (int) $admin->id,
                    'decided_name' => (string) ($admin->nama ?? $admin->nip),
                    'decided_at' => now(),
                    'bukti_path' => $storedPath,
                    'alasan_tolak' => null,
                    'catatan' => $catatanClean !== '' ? $catatanClean : null,
                ]);
            });
        } catch (\Throwable $e) {
            // Anti-orphan: hapus file bukti bila transaksi/insert gagal untuk alasan apa pun
            try {
                if (Storage::disk($disk)->exists($storedPath)) {
                    Storage::disk($disk)->delete($storedPath);
                }
            } catch (\Throwable $cleanupEx) {
                Log::error('Gagal menghapus file orphan bukti setoran', [
                    'path' => $storedPath,
                    'disk' => $disk,
                    'error' => $cleanupEx->getMessage(),
                ]);
            }

            throw $e;
        }

        $this->auditLogger->log(
            action: 'setoran_laba_approved',
            request: $request,
            admin: $admin,
            targetType: 'laporan_harian',
            targetId: $laporanId,
            metadata: [
                'approval_id' => $approval->id,
                'kode_toko' => $preCheck->kode_toko,
                'tanggal' => $lapDatePre->format('Y-m-d'),
                'nominal' => (float) $approval->nominal,
                'bukti_path' => $storedPath,
                'catatan' => $approval->catatan,
                'is_past_month' => $isPastMonth,
                'ada_selisih' => $adaSelisih,
            ]
        );

        return $approval;
    }

    /**
     * Proses TOLAK setoran laba oleh Admin Area (alasan wajib, HANYA untuk bulan berjalan).
     */
    public function reject(
        AdminUser $admin,
        int $laporanId,
        string $alasanTolak,
        Request $request
    ): SetoranLabaApproval {
        $scope = $this->scopeService->resolveScope($admin);
        if (! $scope['allowed']) {
            throw new HttpException(403, $scope['reason'] ?? 'Akses Admin Area ditolak.');
        }

        $alasanClean = trim($alasanTolak);

        $approval = DB::connection('db_makelaran')->transaction(function () use (
            $laporanId,
            $scope,
            $alasanClean,
            $admin
        ): SetoranLabaApproval {
            /** @var LaporanHarian|null $laporan */
            $laporan = LaporanHarian::where('id', $laporanId)->lockForUpdate()->first();
            if (! $laporan) {
                throw new HttpException(404, 'Laporan harian tidak ditemukan.');
            }

            if (! in_array((string) $laporan->kode_toko, $scope['store_codes'], true)) {
                throw new HttpException(403, 'Akses ditolak: toko ini berada di luar cakupan area Anda.');
            }

            if (! $laporan->hasSetorLaba()) {
                throw ValidationException::withMessages([
                    'alasan_tolak' => ['Laporan ini tidak memiliki nominal Setor Laba untuk ditolak.'],
                ]);
            }

            $lapDate = $this->parseTanggal($laporan);
            if (! $lapDate->isSameMonth(Carbon::today())) {
                throw new HttpException(
                    422,
                    'Penolakan hanya diizinkan untuk laporan pada bulan berjalan. Untuk bulan yang sudah lewat, silakan setujui dengan catatan dan koreksi dilakukan toko di hari ini.'
                );
            }

            $existing = SetoranLabaApproval::where('laporan_harian_id', $laporan->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $label = $existing->isApproved() ? 'disetujui' : 'ditolak';

                throw new HttpException(409, "Setoran laba ini sudah {$label} sebelumnya dan tidak dapat diputuskan ulang.");
            }

            return SetoranLabaApproval::create([
                'laporan_harian_id' => $laporan->id,
                'status' => SetoranLabaApproval::STATUS_REJECTED,
                'nominal' => (float) $laporan->setor_laba_mkl,
                'decided_by' => (int) $admin->id,
                'decided_name' => (string) ($admin->nama ?? $admin->nip),
                'decided_at' => now(),
                'bukti_path' => null,
                'alasan_tolak' => $alasanClean,
                'catatan' => null,
            ]);
        });

        $laporanAfter = LaporanHarian::find($laporanId);

        $this->auditLogger->log(
            action: 'setoran_laba_rejected',
            request: $request,
            admin: $admin,
            targetType: 'laporan_harian',
            targetId: $laporanId,
            metadata: [
                'approval_id' => $approval->id,
                'kode_toko' => $laporanAfter?->kode_toko,
                'tanggal' => $laporanAfter ? $this->parseTanggal($laporanAfter)->format('Y-m-d') : null,
                'nominal' => (float) $approval->nominal,
                'alasan_tolak' => $approval->alasan_tolak,
            ]
        );

        return $approval;
    }

    /**
     * Unduh / tampilkan bukti setoran berotorisasi dengan header `X-Content-Type-Options: nosniff`.
     */
    public function streamBukti(
        AdminUser $admin,
        int $laporanId,
        bool $isSuperAdmin,
        Request $request
    ): Response {
        $approval = SetoranLabaApproval::with('laporanHarian')
            ->where('laporan_harian_id', $laporanId)
            ->first();

        if (! $approval || ! $approval->laporanHarian || ! $approval->bukti_path) {
            throw new HttpException(404, 'Bukti setoran tidak ditemukan.');
        }

        if (! $isSuperAdmin) {
            $scope = $this->scopeService->resolveScope($admin);
            if (! $scope['allowed'] || ! in_array((string) $approval->laporanHarian->kode_toko, $scope['store_codes'], true)) {
                throw new HttpException(403, 'Akses ditolak: bukti setoran ini berada di luar cakupan area Anda.');
            }
        }

        $disk = (string) config('filesystems.attachment_disk', 'local');
        $resolvedDisk = null;
        if (Storage::disk($disk)->exists($approval->bukti_path)) {
            $resolvedDisk = $disk;
        } elseif (Storage::disk('local')->exists($approval->bukti_path)) {
            $resolvedDisk = 'local';
        } elseif (Storage::disk('public')->exists($approval->bukti_path)) {
            $resolvedDisk = 'public';
        }

        if ($resolvedDisk === null) {
            throw new HttpException(404, 'File bukti setoran tidak ditemukan pada server.');
        }

        $this->auditLogger->log(
            action: 'view_setoran_bukti',
            request: $request,
            admin: $admin,
            targetType: 'setoran_laba_approval',
            targetId: $approval->id,
            metadata: [
                'laporan_harian_id' => $laporanId,
                'kode_toko' => $approval->laporanHarian->kode_toko,
                'bukti_path' => $approval->bukti_path,
                'as_super_admin' => $isSuperAdmin,
            ]
        );

        return Storage::disk($resolvedDisk)->response($approval->bukti_path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * Ambil baris setoran laba dalam 1 bulan untuk daftar kode_toko tertentu (tanpa N+1, tanpa join lintas DB).
     *
     * @param  array<int, string>  $storeCodes
     * @param  array<string, mixed>  $month
     * @param  array<string, array<string, mixed>>  $storesMap
     * @return array<int, array<string, mixed>>
     */
    protected function fetchSetoranRows(
        array $storeCodes,
        array $month,
        string $selectedStatus,
        array $storesMap
    ): array {
        $today = Carbon::today();

        $query = LaporanHarian::with('setoranLabaApproval')
            ->whereIn('kode_toko', $storeCodes)
            ->whereBetween('tanggal', [$month['start_date'], $month['max_date']])
            ->where(function ($q) {
                $q->where('setor_laba_mkl', '!=', 0)
                    ->orWhereHas('setoranLabaApproval');
            })
            ->orderByDesc('tanggal')
            ->orderBy('kode_toko');

        if ($selectedStatus === 'pending') {
            $query->where('setor_laba_mkl', '!=', 0)
                ->whereDoesntHave('setoranLabaApproval');
        } elseif ($selectedStatus === SetoranLabaApproval::STATUS_APPROVED) {
            $query->whereHas('setoranLabaApproval', fn ($q) => $q->where('status', SetoranLabaApproval::STATUS_APPROVED));
        } elseif ($selectedStatus === SetoranLabaApproval::STATUS_REJECTED) {
            $query->whereHas('setoranLabaApproval', fn ($q) => $q->where('status', SetoranLabaApproval::STATUS_REJECTED));
        }

        $laporans = $query->get();
        $rows = [];

        foreach ($laporans as $lap) {
            $approval = $lap->setoranLabaApproval;
            $status = $approval ? (string) $approval->status : 'pending';
            $lapDate = $this->parseTanggal($lap);
            $isCurrentMonth = $lapDate->isSameMonth($today);
            $store = $storesMap[(string) $lap->kode_toko] ?? [
                'kode_toko' => (string) $lap->kode_toko,
                'store_call' => 'Toko '.$lap->kode_toko,
                'nama_toko' => 'Toko '.$lap->kode_toko,
                'kode_area' => '-',
                'nama_area' => 'Tanpa Area',
            ];

            $statusLabel = match ($status) {
                SetoranLabaApproval::STATUS_APPROVED => 'Disetujui',
                SetoranLabaApproval::STATUS_REJECTED => 'Ditolak',
                default => 'Menunggu',
            };

            $nominalTampil = $approval ? (float) $approval->nominal : (float) $lap->setor_laba_mkl;

            $rows[] = [
                'laporan_id' => (int) $lap->id,
                'tanggal' => $lapDate->format('Y-m-d'),
                'tanggal_formatted' => $lapDate->format('d/m/Y'),
                'is_current_month' => $isCurrentMonth,
                'is_past_month' => ! $isCurrentMonth,
                'is_closed' => $lap->isClosed(),
                'kode_toko' => (string) $lap->kode_toko,
                'store_call' => (string) ($store['store_call'] ?? $lap->kode_toko),
                'nama_toko' => (string) ($store['nama_toko'] ?? $lap->kode_toko),
                'kode_area' => (string) ($store['kode_area'] ?? '-'),
                'nama_area' => (string) ($store['nama_area'] ?? '-'),
                'nominal' => $nominalTampil,
                'nominal_current' => (float) $lap->setor_laba_mkl,
                'status' => $status,
                'status_label' => $statusLabel,
                'decided_by' => $approval?->decided_by,
                'decided_name' => $approval?->decided_name,
                'decided_at' => $approval?->decided_at,
                'decided_at_formatted' => $approval?->decided_at
                    ? $approval->decided_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i').' WIB'
                    : null,
                'bukti_path' => $approval?->bukti_path,
                'bukti_ext' => $approval?->bukti_path ? strtolower(pathinfo($approval->bukti_path, PATHINFO_EXTENSION)) : null,
                'bukti_url' => $approval?->bukti_path ? route('admin.setoran.bukti', $lap->id) : null,
                'alasan_tolak' => $approval?->alasan_tolak,
                'catatan' => $approval?->catatan,
                'can_approve' => $status === 'pending' && $lap->hasSetorLaba(),
                'can_reject' => $status === 'pending' && $lap->hasSetorLaba() && $isCurrentMonth,
            ];
        }

        return $rows;
    }

    protected function normalizeStatusFilter(?string $status): string
    {
        $val = strtolower(trim((string) ($status ?? '')));

        return in_array($val, ['pending', 'approved', 'rejected'], true) ? $val : '';
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{total: int, pending: int, approved: int, rejected: int}
     */
    protected function countStatuses(array $rows): array
    {
        $counts = ['total' => count($rows), 'pending' => 0, 'approved' => 0, 'rejected' => 0];
        foreach ($rows as $r) {
            if (isset($counts[$r['status']])) {
                $counts[$r['status']]++;
            }
        }

        return $counts;
    }

    protected function parseTanggal(LaporanHarian $laporan): Carbon
    {
        return $laporan->tanggal instanceof Carbon
            ? $laporan->tanggal->copy()->startOfDay()
            : Carbon::parse((string) $laporan->tanggal)->startOfDay();
    }
}
