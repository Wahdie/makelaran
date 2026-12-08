<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Menentukan cakupan toko aktif milik Area Manager berdasarkan kolom `db_wamb.store.kpl_area_jnr = user.nip`.
 *
 * Kebijakan terkonfirmasi (Langkah 0 Paket 3):
 * - Relasi memakai `store.kpl_area_jnr` (terisi 100% di 218 toko ritel aktif, 0 NULL).
 * - Jika user memiliki 0 toko aktif pada `store.kpl_area_jnr` (atau NIP kosong), akses fitur Area Manager DITOLAK (403).
 * - Data di-cache dalam bentuk array murni (aman terhadap `allowed_classes => false` di Laravel 13).
 */
class KepalaAreaScopeService
{
    public const CACHE_PREFIX = 'makelaran:kepala_area_scope:v1:';

    /**
     * Ambil cakupan toko aktif milik Area Manager yang login.
     *
     * @return array{
     *     allowed: bool,
     *     reason: ?string,
     *     nip: string,
     *     stores: array<int, array{id: int, kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string}>,
     *     store_codes: array<int, string>,
     *     area_codes: array<int, string>,
     *     area_labels: array<int, string>
     * }
     */
    public function resolveScope(AdminUser $user, bool $fresh = false): array
    {
        $nip = trim((string) ($user->nip ?? ''));
        if ($nip === '') {
            return $this->deniedScope('', 'Akun tidak memiliki NIP sehingga tidak dapat dipetakan ke area toko.');
        }

        $ttl = max(0, (int) config('makelaran.store_area_cache_ttl', 300));
        $cacheKey = self::CACHE_PREFIX.$nip;

        $loader = function () use ($nip): array {
            $rows = DB::connection('db_wamb')
                ->table('store')
                ->leftJoin('area', 'store.kdarea', '=', 'area.kode_area')
                ->where('store.status', 1)
                ->where('store.hapus', 1)
                ->whereNull('store.deleted_at')
                ->where('store.status_toko', 1)
                ->where('store.kpl_area_jnr', $nip)
                ->orderBy('area.urutan')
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
                return $this->deniedScope($nip, 'Akun Anda tidak terhubung ke toko aktif mana pun sebagai Area Manager (store.kpl_area_jnr).');
            }

            $stores = [];
            $storeCodes = [];
            $areaCodes = [];
            $areaLabels = [];

            foreach ($rows as $row) {
                $kodeToko = (string) $row->kode_toko;
                $kodeArea = (string) ($row->kdarea ?? '-');
                $namaArea = trim((string) ($row->nama_area ?? $kodeArea));
                $storeCall = trim((string) ($row->store_call ?? $row->nama_toko ?? $kodeToko));

                $stores[] = [
                    'id' => (int) $row->store_id,
                    'kode_toko' => $kodeToko,
                    'kode_toko_str' => (string) ($row->kode_toko_str ?? $kodeToko),
                    'nama_toko' => (string) ($row->nama_toko ?? $storeCall),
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

        return Cache::remember($cacheKey, $ttl, $loader);
    }

    /**
     * Cek apakah Area Manager berwenang atas kode_toko tertentu.
     */
    public function ownsStore(AdminUser $user, string $kodeToko): bool
    {
        $scope = $this->resolveScope($user);

        return $scope['allowed'] && in_array($kodeToko, $scope['store_codes'], true);
    }

    /**
     * Hapus cache scope untuk NIP tertentu.
     */
    public function clearCache(string $nip): void
    {
        Cache::forget(self::CACHE_PREFIX.trim($nip));
    }

    /**
     * @return array{
     *     allowed: bool,
     *     reason: ?string,
     *     nip: string,
     *     stores: array<int, mixed>,
     *     store_codes: array<int, string>,
     *     area_codes: array<int, string>,
     *     area_labels: array<int, string>
     * }
     */
    protected function deniedScope(string $nip, string $reason): array
    {
        return [
            'allowed' => false,
            'reason' => $reason,
            'nip' => $nip,
            'stores' => [],
            'store_codes' => [],
            'area_codes' => [],
            'area_labels' => [],
        ];
    }
}
