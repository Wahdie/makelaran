<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Menentukan kelayakan & cakupan toko ritel aktif milik Admin Area secara otomatis
 * dari struktur organisasi di `db_wamb`:
 *   - `user.id_departemen = 21` (Departemen Area)
 *   - `user.id_jabatan` IN `[6, 18]` (Staff / Kepala Admin)
 *   - `user.id_sub_departemen` mengacu ke `sub_departemen` milik departemen Area (`departemenId = 21`)
 *     dengan `kd_sub_srt` berawalan `ADMA-` (contoh: `ADMA-JGJ`, `ADMA-SLO`, `ADMA-JTG`, `ADMA-JKT`, `ADMA-BLI`, `ADMA-PLG`, dst.)
 *
 * Perluasan cakupan area via `db_wamb.area.area_admin`:
 * - `ADMA-JGJ` (Area Jogja)      -> JGJ, JLK
 * - `ADMA-SLO` (Area Solo)       -> SLO, SLK, JBR
 * - `ADMA-JTG` (Area Jating)     -> JTM, JTG (mengikuti induk `area_admin = 'JTM'`)
 * - `ADMA-JKT` (Area Jakarta)    -> JKT
 * - `ADMA-BLI` (Area Bali)       -> BLI, LPG, LBK, PLG, MKS, SMD, BPP, MDN
 * - Sub-area spesifik (`ADMA-PLG`, `ADMA-LPG`, `ADMA-SMD`, `ADMA-MKS`, `ADMA-LBK`, `ADMA-BPP`, `ADMA-MDN`)
 *   -> hanya mencakup area masing-masing (`PLG`, `LPG`, dst.).
 *
 * Data di-cache dalam bentuk array murni (aman terhadap `allowed_classes => false` di Laravel 13).
 */
class AdminAreaScopeService
{
    public const CACHE_PREFIX = 'makelaran:admin_area_scope:v2:';

    public const SUB_DEPT_CODE_PREFIX = 'ADMA-';

    /**
     * Peta khusus kode `kd_sub_srt` (setelah `ADMA-`) ke kode `area.area_admin` induk
     * untuk sub-departemen gabungan yang kodenya berbeda dengan `area.area_admin`.
     *
     * @var array<string, string>
     */
    public const AREA_ADMIN_ALIAS = [
        'JTG' => 'JTM',
    ];

    /**
     * Ambil cakupan toko ritel aktif milik Admin Area yang login.
     *
     * @return array{
     *     allowed: bool,
     *     reason: ?string,
     *     nip: string,
     *     sub_departemen_id: ?int,
     *     sub_departemen_nama: ?string,
     *     induk_area: ?string,
     *     stores: array<int, array{id: int, kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string}>,
     *     store_codes: array<int, string>,
     *     area_codes: array<int, string>,
     *     area_labels: array<int, string>
     * }
     */
    public function resolveScope(AdminUser $user, bool $fresh = false): array
    {
        $nip = trim((string) ($user->nip ?? ''));
        $expectedDeptId = (int) config('makelaran.admin_area_departemen_id', 21);
        $allowedJabatanIds = $this->allowedJabatanIds();

        if (! $user->isActive()) {
            return $this->deniedScope($nip, null, 'Akun pengguna tidak aktif.');
        }

        if ((int) ($user->id_departemen ?? 0) !== $expectedDeptId) {
            return $this->deniedScope($nip, null, 'Akses Setoran Laba khusus untuk Staff / Kepala Admin pada Departemen Area.');
        }

        if (! in_array((int) ($user->id_jabatan ?? 0), $allowedJabatanIds, true)) {
            return $this->deniedScope($nip, null, 'Akses Setoran Laba khusus untuk jabatan Staff atau Kepala Admin pada Departemen Area.');
        }

        $subDeptId = (int) ($user->id_sub_departemen ?? 0);
        if ($subDeptId <= 0) {
            return $this->deniedScope($nip, null, 'Akun Admin Area belum memiliki Sub Departemen Area yang valid.');
        }

        $ttl = max(0, (int) config('makelaran.store_area_cache_ttl', 300));
        $cacheKey = $this->cacheKey($expectedDeptId, $subDeptId);

        $loader = function () use ($nip, $expectedDeptId, $subDeptId): array {
            $db = DB::connection('db_wamb');

            $subDept = $db->table('sub_departemen')
                ->where('id', $subDeptId)
                ->first(['id', 'nama', 'departemenId', 'kd_sub_srt']);

            if (! $subDept || (int) ($subDept->departemenId ?? 0) !== $expectedDeptId) {
                return $this->deniedScope(
                    $nip,
                    $subDeptId,
                    'Sub Departemen Anda tidak termasuk dalam Departemen Area.'
                );
            }

            $kdSubSrt = strtoupper(trim((string) ($subDept->kd_sub_srt ?? '')));
            if (! str_starts_with($kdSubSrt, self::SUB_DEPT_CODE_PREFIX)) {
                return $this->deniedScope(
                    $nip,
                    $subDeptId,
                    'Kode Sub Departemen Area (kd_sub_srt) tidak valid untuk cakupan Admin Area.'
                );
            }

            $baseAreaCode = trim(substr($kdSubSrt, strlen(self::SUB_DEPT_CODE_PREFIX)));
            if ($baseAreaCode === '' || $baseAreaCode === 'HO') {
                return $this->deniedScope(
                    $nip,
                    $subDeptId,
                    'Kode area pada Sub Departemen tidak valid untuk Admin Area.'
                );
            }

            $areaAdminKey = self::AREA_ADMIN_ALIAS[$baseAreaCode] ?? $baseAreaCode;

            $bawahanAreas = $db->table('area')
                ->where('area_admin', $areaAdminKey)
                ->whereNull('deleted_at')
                ->pluck('kode_area')
                ->map(fn ($code) => strtoupper(trim((string) $code)))
                ->filter(fn (string $code) => $code !== '')
                ->all();

            $targetAreaCodes = array_values(array_unique(array_merge([$baseAreaCode], $bawahanAreas)));

            $rows = $db->table('store')
                ->leftJoin('area', 'store.kdarea', '=', 'area.kode_area')
                ->where('store.status', 1)
                ->where('store.hapus', 1)
                ->whereNull('store.deleted_at')
                ->where('store.status_toko', 1)
                ->whereIn('store.kdarea', $targetAreaCodes)
                ->whereNotNull('store.kode_toko')
                ->where('store.kode_toko', '!=', '')
                ->orderByRaw('COALESCE(area.urutan, 255) ASC')
                ->orderBy('area.nama_area')
                ->orderBy('store.store_call')
                ->get([
                    'store.id as store_id',
                    'store.kode_toko',
                    'store.kode_toko_str',
                    'store.nama_toko',
                    'store.store_call',
                    'store.kdarea',
                    'area.nama_area',
                ]);

            if ($rows->isEmpty()) {
                return $this->deniedScope(
                    $nip,
                    $subDeptId,
                    "Tidak ditemukan toko ritel aktif pada cakupan Sub Departemen {$subDept->nama} ({$baseAreaCode})."
                );
            }

            $stores = [];
            $storeCodes = [];
            $areaCodes = [];
            $areaLabels = [];

            foreach ($rows as $row) {
                $kodeToko = trim((string) $row->kode_toko);
                $kodeArea = strtoupper(trim((string) ($row->kdarea ?? '-')));
                $namaArea = trim((string) ($row->nama_area ?? $kodeArea));
                $storeCall = trim((string) ($row->store_call ?? $row->nama_toko ?? $kodeToko));

                $stores[] = [
                    'id' => (int) $row->store_id,
                    'kode_toko' => $kodeToko,
                    'kode_toko_str' => trim((string) ($row->kode_toko_str ?? $kodeToko)),
                    'nama_toko' => trim((string) ($row->nama_toko ?? $storeCall)),
                    'store_call' => $storeCall,
                    'kode_area' => $kodeArea,
                    'nama_area' => $namaArea !== '' ? $namaArea : $kodeArea,
                ];
                $storeCodes[] = $kodeToko;
                if ($kodeArea !== '' && $kodeArea !== '-') {
                    $areaCodes[$kodeArea] = true;
                }
                if ($namaArea !== '') {
                    $areaLabels[$namaArea] = true;
                }
            }

            return [
                'allowed' => true,
                'reason' => null,
                'nip' => $nip,
                'sub_departemen_id' => (int) $subDept->id,
                'sub_departemen_nama' => trim((string) $subDept->nama),
                'induk_area' => $areaAdminKey,
                'stores' => $stores,
                'store_codes' => $storeCodes,
                'area_codes' => array_keys($areaCodes),
                'area_labels' => array_keys($areaLabels),
            ];
        };

        if ($fresh || $ttl === 0) {
            $scope = $loader();
            if ($ttl > 0) {
                Cache::put($cacheKey, $scope, $ttl);
            }

            return $scope;
        }

        $cached = Cache::remember($cacheKey, $ttl, $loader);
        $cached['nip'] = $nip;

        return $cached;
    }

    /**
     * Cek apakah Admin Area berwenang atas kode_toko tertentu.
     */
    public function ownsStore(AdminUser $user, string $kodeToko): bool
    {
        $scope = $this->resolveScope($user);

        return $scope['allowed'] && in_array($kodeToko, $scope['store_codes'], true);
    }

    /**
     * Hapus cache scope untuk sub_departemen tertentu.
     */
    public function clearCache(int $subDepartemenId, ?int $departemenId = null): void
    {
        $deptId = $departemenId ?? (int) config('makelaran.admin_area_departemen_id', 21);
        Cache::forget($this->cacheKey($deptId, $subDepartemenId));
    }

    protected function cacheKey(int $departemenId, int $subDepartemenId): string
    {
        return self::CACHE_PREFIX."{$departemenId}:{$subDepartemenId}";
    }

    /**
     * Daftar ID jabatan yang diizinkan sebagai Admin Area (default: 6 = Staff, 18 = Kepala Admin).
     *
     * @return array<int, int>
     */
    protected function allowedJabatanIds(): array
    {
        $configured = config('makelaran.admin_area_jabatan_ids', [6, 18]);

        if (is_string($configured)) {
            $configured = explode(',', $configured);
        }

        if (! is_array($configured)) {
            $configured = [(int) $configured];
        }

        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) trim((string) $id), $configured),
            static fn (int $id): bool => $id > 0
        )));

        return $ids !== [] ? $ids : [6, 18];
    }

    /**
     * @return array{
     *     allowed: bool,
     *     reason: ?string,
     *     nip: string,
     *     sub_departemen_id: ?int,
     *     sub_departemen_nama: ?string,
     *     induk_area: ?string,
     *     stores: array<int, mixed>,
     *     store_codes: array<int, string>,
     *     area_codes: array<int, string>,
     *     area_labels: array<int, string>
     * }
     */
    protected function deniedScope(string $nip, ?int $subDepartemenId, string $reason): array
    {
        return [
            'allowed' => false,
            'reason' => $reason,
            'nip' => $nip,
            'sub_departemen_id' => $subDepartemenId,
            'sub_departemen_nama' => null,
            'induk_area' => null,
            'stores' => [],
            'store_codes' => [],
            'area_codes' => [],
            'area_labels' => [],
        ];
    }
}
