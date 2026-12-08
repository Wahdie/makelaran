<?php

namespace App\Services\Admin;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Layanan baca-saja untuk katalog Area dan Toko ritel aktif dari db_wamb.
 *
 * Ketentuan skema (hasil inspeksi db_wamb):
 * - Relasi store -> area menggunakan store.kdarea = area.kode_area.
 * - Toko ritel operasional aktif: status = 1, hapus = 1, deleted_at IS NULL, status_toko = 1
 *   (Opsi A: mengecualikan gudang status_toko = 2 dan kantor status_toko = 3).
 * - Tidak pernah menulis ke db_wamb.
 */
class StoreAreaService
{
    public const CACHE_KEY = 'admin:store_area:catalog:v2';

    /**
     * Ambil seluruh katalog (areas & stores) dari cache singkat (default <= 5 menit).
     *
     * @return array{
     *     areas: array<int, array{kode_area: string, nama_area: string, wilayah: string, store_count: int}>,
     *     stores: array<int, array{kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string, wilayah: string}>,
     *     stores_map: array<string, array{kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string, wilayah: string}>
     * }
     */
    public function getCatalog(): array
    {
        $ttl = (int) config('makelaran.store_area_cache_ttl', 300);

        if ($ttl <= 0) {
            return $this->loadCatalogFromDatabase();
        }

        return Cache::remember(self::CACHE_KEY, now()->addSeconds($ttl), function (): array {
            return $this->loadCatalogFromDatabase();
        });
    }

    /**
     * Daftar Area aktif yang memiliki minimal 1 toko ritel aktif.
     *
     * @return Collection<int, array{kode_area: string, nama_area: string, wilayah: string, store_count: int}>
     */
    public function getActiveAreas(): Collection
    {
        return collect($this->getCatalog()['areas']);
    }

    /**
     * Daftar seluruh toko ritel aktif (Opsi A).
     *
     * @return Collection<int, array{kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string, wilayah: string}>
     */
    public function getActiveRetailStores(): Collection
    {
        return collect($this->getCatalog()['stores']);
    }

    /**
     * Peta kode_toko => metadata toko untuk lookup O(1).
     *
     * @return array<string, array{kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string, wilayah: string}>
     */
    public function getStoresMap(): array
    {
        return $this->getCatalog()['stores_map'];
    }

    /**
     * Cari metadata Area aktif berdasarkan db_wamb.area.id.
     *
     * @return array{id: int, kode_area: string, nama_area: string, wilayah: string, store_count: int}|null
     */
    public function getAreaById(int $areaId): ?array
    {
        return $this->getActiveAreas()->firstWhere('id', $areaId);
    }

    /**
     * Daftar toko ritel aktif pada satu Area berdasarkan db_wamb.area.id.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getStoresByAreaId(int $areaId): Collection
    {
        $area = $this->getAreaById($areaId);
        if (! $area) {
            return collect();
        }

        return $this->getStoresByArea($area['kode_area']);
    }

    /**
     * Cari metadata toko berdasarkan db_wamb.store.id (fallback 1 query read-only bila toko historis).
     *
     * @return array<string, mixed>|null
     */
    public function getStoreById(int $storeId): ?array
    {
        $found = $this->getActiveRetailStores()->firstWhere('id', $storeId);
        if ($found) {
            return $found;
        }

        $row = DB::connection('db_wamb')
            ->table('store')
            ->leftJoin('area', 'store.kdarea', '=', 'area.kode_area')
            ->where('store.id', $storeId)
            ->first([
                'store.id as store_id',
                'store.kode_toko',
                'store.kode_toko_str',
                'store.nama_toko',
                'store.store_call',
                'store.kdarea',
                'store.area as area_fallback',
                'area.id as area_id',
                'area.kode_area',
                'area.nama_area',
                'area.wilayah',
            ]);

        return $row ? $this->formatStoreRow($row) : null;
    }

    /**
     * Normalisasi input area (null, string tunggal, CSV, atau array) menjadi daftar kode area unik huruf besar.
     *
     * @param  string|array<int, string>|null  $kodeAreas
     * @return array<int, string>
     */
    public function normalizeAreaCodes(string|array|null $kodeAreas): array
    {
        if ($kodeAreas === null) {
            return [];
        }

        $items = is_array($kodeAreas) ? $kodeAreas : explode(',', $kodeAreas);
        $normalized = [];

        foreach ($items as $item) {
            foreach (explode(',', (string) $item) as $part) {
                $clean = strtoupper(trim($part));
                if ($clean !== '') {
                    $normalized[] = $clean;
                }
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Daftar toko ritel aktif pada satu/beberapa area tertentu (atau semua toko bila area kosong).
     *
     * @param  string|array<int, string>|null  $kodeAreas
     * @return Collection<int, array{kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string, wilayah: string}>
     */
    public function getStoresByArea(string|array|null $kodeAreas = null): Collection
    {
        $stores = $this->getActiveRetailStores();
        $areaCodes = $this->normalizeAreaCodes($kodeAreas);

        if (empty($areaCodes)) {
            return $stores;
        }

        $lookup = array_flip($areaCodes);

        return $stores
            ->filter(fn (array $store) => isset($lookup[strtoupper($store['kode_area'])]))
            ->values();
    }

    /**
     * Cek apakah satu atau seluruh kode area valid di katalog area aktif.
     *
     * @param  string|array<int, string>|null  $kodeAreas
     */
    public function isValidArea(string|array|null $kodeAreas): bool
    {
        $areaCodes = $this->normalizeAreaCodes($kodeAreas);

        if (empty($areaCodes)) {
            return true;
        }

        $validLookup = array_flip(
            $this->getActiveAreas()
                ->map(fn (array $area) => strtoupper($area['kode_area']))
                ->all()
        );

        foreach ($areaCodes as $code) {
            if (! isset($validLookup[$code])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tentukan daftar kode_toko final hasil irisan filter Area (tunggal/jamak) dan multi-select Store.
     *
     * @param  string|array<int, string>|null  $kodeAreas
     * @param  array<int, string>  $requestedStores
     * @return array<int, string>
     */
    public function resolveFilteredStoreCodes(string|array|null $kodeAreas = null, array $requestedStores = []): array
    {
        $allowedStores = $this->getStoresByArea($kodeAreas);
        $allowedCodes = $allowedStores->pluck('kode_toko')->all();

        $cleanedRequested = array_values(array_unique(array_filter(
            array_map(fn ($code) => trim((string) $code), $requestedStores),
            fn (string $code) => $code !== ''
        )));

        if (empty($cleanedRequested)) {
            return $allowedCodes;
        }

        // Irisan ketat agar parameter stores[] tidak bisa melompati batas Area terpilih
        $allowedLookup = array_flip($allowedCodes);

        return array_values(array_filter(
            $cleanedRequested,
            fn (string $code) => isset($allowedLookup[$code])
        ));
    }

    /**
     * Ambil daftar metadata toko yang sudah difilter Area (tunggal/jamak) & Store.
     *
     * @param  string|array<int, string>|null  $kodeAreas
     * @param  array<int, string>  $requestedStores
     * @return Collection<int, array{kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string, wilayah: string}>
     */
    public function resolveFilteredStores(string|array|null $kodeAreas = null, array $requestedStores = []): Collection
    {
        $codes = $this->resolveFilteredStoreCodes($kodeAreas, $requestedStores);
        $lookup = array_flip($codes);

        return $this->getActiveRetailStores()
            ->filter(fn (array $store) => isset($lookup[$store['kode_toko']]))
            ->values();
    }

    /**
     * Ambil informasi satu toko (fallback query tunggal jika toko historis sudah nonaktif).
     *
     * @return array{kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string, wilayah: string}
     */
    public function getStoreInfo(string $kodeToko): array
    {
        $map = $this->getStoresMap();

        if (isset($map[$kodeToko])) {
            return $map[$kodeToko];
        }

        $extraMap = $this->getStoresMapForCodes([$kodeToko]);

        return $extraMap[$kodeToko] ?? [
            'id' => 0,
            'area_id' => 0,
            'kode_toko' => $kodeToko,
            'kode_toko_str' => $kodeToko,
            'nama_toko' => 'Toko '.$kodeToko,
            'store_call' => 'Toko '.$kodeToko,
            'kode_area' => '-',
            'nama_area' => 'Tanpa Area',
            'wilayah' => '',
        ];
    }

    /**
     * Lengkapi peta toko untuk daftar kode_toko tertentu dalam 1 query batch jika ada toko historis
     * yang sudah tidak masuk daftar aktif (tanpa N+1).
     *
     * @param  array<int, string>  $kodeTokos
     * @return array<string, array{kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string, wilayah: string}>
     */
    public function getStoresMapForCodes(array $kodeTokos): array
    {
        $map = $this->getStoresMap();
        $missing = array_values(array_unique(array_filter(
            $kodeTokos,
            fn ($code) => is_string($code) && $code !== '' && ! isset($map[$code])
        )));

        if (empty($missing)) {
            return $map;
        }

        $rows = DB::connection('db_wamb')
            ->table('store')
            ->leftJoin('area', 'store.kdarea', '=', 'area.kode_area')
            ->whereIn('store.kode_toko', $missing)
            ->get([
                'store.id as store_id',
                'store.kode_toko',
                'store.kode_toko_str',
                'store.nama_toko',
                'store.store_call',
                'store.kdarea',
                'store.area as area_fallback',
                'area.id as area_id',
                'area.kode_area',
                'area.nama_area',
                'area.wilayah',
            ]);

        foreach ($rows as $row) {
            $kode = (string) $row->kode_toko;
            $map[$kode] = $this->formatStoreRow($row);
        }

        return $map;
    }

    /**
     * Hapus cache katalog Area & Store.
     */
    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Query langsung ke db_wamb (read-only) untuk membangun katalog Area & Toko ritel aktif.
     *
     * @return array{areas: array, stores: array, stores_map: array}
     */
    protected function loadCatalogFromDatabase(): array
    {
        $storeRows = DB::connection('db_wamb')
            ->table('store')
            ->leftJoin('area', 'store.kdarea', '=', 'area.kode_area')
            ->where('store.status', 1)
            ->where('store.hapus', 1)
            ->whereNull('store.deleted_at')
            ->where('store.status_toko', 1)
            ->whereNotNull('store.kode_toko')
            ->where('store.kode_toko', '!=', '')
            ->orderByRaw('COALESCE(area.urutan, 255) ASC')
            ->orderBy('area.nama_area')
            ->orderBy('store.store_call')
            ->orderBy('store.nama_toko')
            ->get([
                'store.id as store_id',
                'store.kode_toko',
                'store.kode_toko_str',
                'store.nama_toko',
                'store.store_call',
                'store.kdarea',
                'store.area as area_fallback',
                'area.id as area_id',
                'area.kode_area',
                'area.nama_area',
                'area.wilayah',
                'area.urutan as area_urutan',
            ]);

        $stores = [];
        $storesMap = [];
        $areaCounts = [];

        foreach ($storeRows as $row) {
            $item = $this->formatStoreRow($row);
            $stores[] = $item;
            $storesMap[$item['kode_toko']] = $item;

            $areaCode = $item['kode_area'];
            if ($areaCode !== '') {
                $areaCounts[$areaCode] = ($areaCounts[$areaCode] ?? 0) + 1;
            }
        }

        $areaRows = DB::connection('db_wamb')
            ->table('area')
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->orderByRaw('COALESCE(urutan, 255) ASC')
            ->orderBy('nama_area')
            ->get([
                'id',
                'kode_area',
                'nama_area',
                'wilayah',
            ]);

        $areas = [];
        foreach ($areaRows as $row) {
            $kodeArea = trim((string) $row->kode_area);
            $count = $areaCounts[$kodeArea] ?? 0;

            if ($count <= 0) {
                continue;
            }

            $areas[] = [
                'id' => (int) $row->id,
                'kode_area' => $kodeArea,
                'nama_area' => trim((string) $row->nama_area),
                'wilayah' => trim((string) ($row->wilayah ?? '')),
                'store_count' => $count,
            ];
        }

        return [
            'areas' => $areas,
            'stores' => $stores,
            'stores_map' => $storesMap,
        ];
    }

    /**
     * Normalisasi baris store hasil query db_wamb.
     *
     * @return array{id: int, area_id: int, kode_toko: string, kode_toko_str: string, nama_toko: string, store_call: string, kode_area: string, nama_area: string, wilayah: string}
     */
    protected function formatStoreRow(object $row): array
    {
        $kodeToko = trim((string) $row->kode_toko);
        $namaToko = trim((string) ($row->nama_toko ?? ('Toko '.$kodeToko)));
        $storeCall = trim((string) ($row->store_call ?? ''));
        $kodeArea = trim((string) ($row->kode_area ?? $row->kdarea ?? ''));
        $namaArea = trim((string) ($row->nama_area ?? $row->area_fallback ?? 'Tanpa Area'));

        return [
            'id' => (int) ($row->store_id ?? $row->id ?? 0),
            'area_id' => (int) ($row->area_id ?? 0),
            'kode_toko' => $kodeToko,
            'kode_toko_str' => trim((string) ($row->kode_toko_str ?? '')),
            'nama_toko' => $namaToko,
            'store_call' => $storeCall !== '' ? $storeCall : $namaToko,
            'kode_area' => $kodeArea,
            'nama_area' => $namaArea !== '' ? $namaArea : 'Tanpa Area',
            'wilayah' => trim((string) ($row->wilayah ?? '')),
        ];
    }
}
