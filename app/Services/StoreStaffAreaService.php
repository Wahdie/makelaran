<?php

namespace App\Services;

use App\Models\AdminUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Layanan baca-saja untuk daftar & validasi petugas (Kasir, Sales, Kepala Toko)
 * berdasarkan "area kecil" toko login (store.kpl_area_jnr + store.kdarea pada db_wamb).
 *
 * Ketentuan terkonfirmasi (docs/REVISI_NOTES.md):
 * - Sumber area kecil: store.kpl_area_jnr (NIP Area Manager) + store.kdarea sama.
 * - Relasi karyawan -> toko: hanya user.tkkd (penempatan berjalan saat ini).
 * - Filter karyawan aktif: user.status = 2, (user.hapus IS NULL OR user.hapus = 1), user.deleted_at IS NULL.
 * - Urutan opsi Kasir & Sales: toko login paling atas, lalu toko lain dalam area kecil dikelompokkan per toko.
 * - Tidak pernah menulis ke db_wamb.
 */
class StoreStaffAreaService
{
    public const KASIR_JABATAN_IDS = [9, 5];

    public const SALES_JABATAN_IDS = [8, 6, 14, 15, 9];

    public const KEPALA_TOKO_JABATAN_IDS = [13, 11, 7, 3];

    public const CACHE_TTL_SECONDS = 300;

    /**
     * Ambil seluruh data petugas (dikelompokkan per toko & flat list) untuk halaman Harian dan validasi server.
     *
     * @return array{
     *     area_store_codes: array<int, string>,
     *     kasir_groups: array<int, array{kode_toko: string, label: string, store_call: string, is_own_store: bool, users: array<int, array<string, mixed>>}>,
     *     sales_groups: array<int, array{kode_toko: string, label: string, store_call: string, is_own_store: bool, users: array<int, array<string, mixed>>}>,
     *     kasir_names: array<int, string>,
     *     sales_names: array<int, string>,
     *     kepala_toko_users: array<int, array<string, mixed>>,
     *     default_kasir: ?string,
     *     default_kepala_toko: ?string
     * }
     */
    public function getStaffForStore(string $kodeToko, ?string $nipKplToko = null, bool $fresh = false): array
    {
        $kodeToko = trim($kodeToko);
        $nipKplToko = trim((string) ($nipKplToko ?? ''));
        $cacheKey = $this->cacheKey($kodeToko, $nipKplToko);

        if ($fresh) {
            Cache::forget($cacheKey);
        }

        try {
            return Cache::remember($cacheKey, now()->addSeconds(self::CACHE_TTL_SECONDS), function () use ($kodeToko, $nipKplToko): array {
                return $this->loadFromDatabase($kodeToko, $nipKplToko);
            });
        } catch (\Throwable) {
            return $this->emptyPayload($kodeToko);
        }
    }

    /**
     * Validasi server-side apakah nama Kasir termasuk dalam himpunan area kecil toko login.
     */
    public function isValidKasir(string $kodeToko, string $kasirName, ?string $nipKplToko = null): bool
    {
        $normalized = $this->normalizeName($kasirName);
        if ($normalized === '') {
            return false;
        }

        $data = $this->getStaffForStore($kodeToko, $nipKplToko);
        $allowed = array_map(fn (string $n) => $this->normalizeName($n), $data['kasir_names']);

        return in_array($normalized, $allowed, true);
    }

    /**
     * Validasi server-side apakah nama Sales termasuk dalam himpunan area kecil toko login.
     */
    public function isValidSales(string $kodeToko, string $salesName, ?string $nipKplToko = null): bool
    {
        $normalized = $this->normalizeName($salesName);
        if ($normalized === '') {
            return false;
        }

        $data = $this->getStaffForStore($kodeToko, $nipKplToko);
        $allowed = array_map(fn (string $n) => $this->normalizeName($n), $data['sales_names']);

        return in_array($normalized, $allowed, true);
    }

    /**
     * Cari NIP kasir berdasarkan nama (dan opsional preferred NIP dari dropdown UI)
     * pada daftar petugas area kecil toko (prioritas toko sendiri).
     */
    public function resolveKasirNip(
        string $kodeToko,
        string $kasirName,
        ?string $preferredNip = null,
        ?string $nipKplToko = null,
    ): ?string {
        $normalizedName = $this->normalizeName($kasirName);
        $preferredNip = trim((string) ($preferredNip ?? ''));
        $data = $this->getStaffForStore($kodeToko, $nipKplToko);

        $fallbackByName = null;
        foreach ($data['kasir_groups'] ?? [] as $group) {
            foreach ($group['users'] ?? [] as $user) {
                $userNip = trim((string) ($user['nip'] ?? ''));
                $userName = $this->normalizeName((string) ($user['nama'] ?? ''));
                if ($userNip === '') {
                    continue;
                }

                if ($preferredNip !== '' && $userNip === $preferredNip && ($normalizedName === '' || $userName === $normalizedName)) {
                    return $userNip;
                }

                if ($fallbackByName === null && $normalizedName !== '' && $userName === $normalizedName) {
                    $fallbackByName = $userNip;
                }
            }
        }

        return $fallbackByName;
    }

    /**
     * Ambil daftar kode_toko dalam area kecil toko login (toko sendiri di indeks pertama).
     *
     * @return array<int, string>
     */
    public function getAreaStoreCodes(string $kodeToko): array
    {
        return array_values(array_map(
            fn ($c) => trim((string) $c),
            $this->getStaffForStore($kodeToko)['area_store_codes']
        ));
    }

    public function clearCache(string $kodeToko, ?string $nipKplToko = null): void
    {
        Cache::forget($this->cacheKey(trim($kodeToko), trim((string) ($nipKplToko ?? ''))));
    }

    protected function cacheKey(string $kodeToko, string $nipKplToko): string
    {
        return 'makelaran:store_area_staff:v1:'.md5($kodeToko.'|'.$nipKplToko);
    }

    protected function normalizeName(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? trim($name));
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptyPayload(string $kodeToko): array
    {
        return [
            'area_store_codes' => $kodeToko !== '' ? [$kodeToko] : [],
            'kasir_groups' => [],
            'sales_groups' => [],
            'kasir_names' => [],
            'sales_names' => [],
            'kepala_toko_users' => [],
            'default_kasir' => null,
            'default_kepala_toko' => null,
        ];
    }

    /**
     * Query read-only ke db_wamb.store + db_wamb.user + db_wamb.jabatan.
     * Semua data dikembalikan sebagai array murni (aman dari Laravel 13 cache serializable_classes).
     *
     * @return array<string, mixed>
     */
    protected function loadFromDatabase(string $kodeToko, string $nipKplToko): array
    {
        if ($kodeToko === '') {
            return $this->emptyPayload($kodeToko);
        }

        $conn = DB::connection('db_wamb');

        $currentStore = $conn->table('store')
            ->where('kode_toko', $kodeToko)
            ->first(['kode_toko', 'store_call', 'nama_toko', 'kdarea', 'kpl_area_jnr']);

        $kplAreaJnr = trim((string) ($currentStore->kpl_area_jnr ?? ''));
        $kdArea = trim((string) ($currentStore->kdarea ?? ''));

        $areaStoresQuery = $conn->table('store')
            ->where('status', 1)
            ->where('hapus', 1)
            ->whereNull('deleted_at')
            ->where('status_toko', 1)
            ->whereNotNull('kode_toko')
            ->where('kode_toko', '!=', '');

        if ($kplAreaJnr !== '' && $kdArea !== '') {
            $areaStoresQuery->where('kpl_area_jnr', $kplAreaJnr)
                ->where('kdarea', $kdArea);
        } elseif ($kplAreaJnr !== '') {
            $areaStoresQuery->where('kpl_area_jnr', $kplAreaJnr);
        } elseif ($kdArea !== '') {
            $areaStoresQuery->where('kdarea', $kdArea);
        } else {
            $areaStoresQuery->where('kode_toko', $kodeToko);
        }

        $areaStoreRows = $areaStoresQuery
            ->orderBy('store_call')
            ->orderBy('nama_toko')
            ->get(['kode_toko', 'store_call', 'nama_toko']);

        // Bangun peta metadata toko dalam area kecil, pastikan toko sendiri selalu ada di paling atas
        $storesOrdered = [];
        $ownCall = trim((string) ($currentStore->store_call ?? $currentStore->nama_toko ?? ('Toko '.$kodeToko)));
        $storesOrdered[$kodeToko] = [
            'kode_toko' => $kodeToko,
            'store_call' => $ownCall !== '' ? $ownCall : ('Toko '.$kodeToko),
            'is_own_store' => true,
        ];

        foreach ($areaStoreRows as $sRow) {
            $sCode = trim((string) $sRow->kode_toko);
            if ($sCode === '' || $sCode === $kodeToko) {
                continue;
            }
            $sCall = trim((string) ($sRow->store_call ?? $sRow->nama_toko ?? ('Toko '.$sCode)));
            $storesOrdered[$sCode] = [
                'kode_toko' => $sCode,
                'store_call' => $sCall !== '' ? $sCall : ('Toko '.$sCode),
                'is_own_store' => false,
            ];
        }

        $areaStoreCodes = array_keys($storesOrdered);

        // 1 query batch karyawan aktif (status=2, hapus IS NULL/1, deleted_at IS NULL) hanya berdasarkan user.tkkd
        $userRows = AdminUser::applyActiveConstraint(
            $conn->table('user')
                ->leftJoin('jabatan', 'user.id_jabatan', '=', 'jabatan.id_jabatan')
                ->whereIn('user.tkkd', $areaStoreCodes),
            'user'
        )
            ->orderBy('user.nama')
            ->get([
                'user.nip',
                'user.nama',
                'user.panggilan',
                'user.tkkd',
                'user.id_jabatan',
                'jabatan.nama as nama_jabatan',
                'jabatan.kode_jabatan',
            ]);

        $allUsers = $userRows->map(function ($u): array {
            return [
                'nip' => trim((string) ($u->nip ?? '')),
                'nama' => trim((string) ($u->nama ?? '')),
                'panggilan' => trim((string) ($u->panggilan ?? '')),
                'tkkd' => trim((string) ($u->tkkd ?? '')),
                'id_jabatan' => (int) ($u->id_jabatan ?? 0),
                'nama_jabatan' => trim((string) ($u->nama_jabatan ?? '')),
                'kode_jabatan' => trim((string) ($u->kode_jabatan ?? '')),
            ];
        })->filter(fn (array $u) => $u['nama'] !== '')->values();

        // Filter Kasir & Sales sesuai jabatan (fallback ke seluruh karyawan aktif area bila kosong)
        $kasirList = $allUsers->filter(fn (array $u) => in_array($u['id_jabatan'], self::KASIR_JABATAN_IDS, true))->values();
        if ($kasirList->isEmpty()) {
            $kasirList = $allUsers;
        }

        $salesList = $allUsers->filter(fn (array $u) => in_array($u['id_jabatan'], self::SALES_JABATAN_IDS, true))->values();
        if ($salesList->isEmpty()) {
            $salesList = $allUsers;
        }

        $kasirGroups = $this->buildStoreGroups($storesOrdered, $kasirList->all());
        $salesGroups = $this->buildStoreGroups($storesOrdered, $salesList->all());

        // Daftar nama valid (untuk validasi server-side StoreNotaRequest)
        $kasirNames = $kasirList->pluck('nama')->unique()->values()->all();
        $salesNames = $salesList->pluck('nama')->unique()->values()->all();

        // Default kasir: kasir pertama dari toko sendiri (jika ada), atau pertama di area
        $defaultKasir = null;
        if (! empty($kasirGroups)) {
            $defaultKasir = $kasirGroups[0]['users'][0]['nama'] ?? null;
        }

        // Kepala Toko untuk toko sendiri
        $ownUsers = $allUsers->filter(fn (array $u) => $u['tkkd'] === $kodeToko)->values();
        $kepalaTokoUsers = $ownUsers->filter(function (array $u) use ($nipKplToko): bool {
            return in_array($u['id_jabatan'], self::KEPALA_TOKO_JABATAN_IDS, true)
                || ($nipKplToko !== '' && $u['nip'] === $nipKplToko);
        })->values();

        if ($kepalaTokoUsers->isEmpty()) {
            $kepalaTokoUsers = $ownUsers;
        }

        $defaultKepalaToko = null;
        if ($nipKplToko !== '') {
            $kpl = $allUsers->firstWhere('nip', $nipKplToko);
            if ($kpl) {
                $defaultKepalaToko = $kpl['nama'];
                if (! $kepalaTokoUsers->contains('nip', $kpl['nip'])) {
                    $kepalaTokoUsers->prepend($kpl);
                }
            } else {
                $kplDb = AdminUser::applyActiveConstraint(
                    $conn->table('user')
                        ->leftJoin('jabatan', 'user.id_jabatan', '=', 'jabatan.id_jabatan')
                        ->where('user.nip', $nipKplToko),
                    'user'
                )
                    ->first([
                        'user.nip',
                        'user.nama',
                        'user.panggilan',
                        'user.tkkd',
                        'user.id_jabatan',
                        'jabatan.nama as nama_jabatan',
                        'jabatan.kode_jabatan',
                    ]);
                if ($kplDb && trim((string) $kplDb->nama) !== '') {
                    $kplArr = [
                        'nip' => trim((string) ($kplDb->nip ?? '')),
                        'nama' => trim((string) $kplDb->nama),
                        'panggilan' => trim((string) ($kplDb->panggilan ?? '')),
                        'tkkd' => trim((string) ($kplDb->tkkd ?? '')),
                        'id_jabatan' => (int) ($kplDb->id_jabatan ?? 0),
                        'nama_jabatan' => trim((string) ($kplDb->nama_jabatan ?? '')),
                        'kode_jabatan' => trim((string) ($kplDb->kode_jabatan ?? '')),
                    ];
                    $defaultKepalaToko = $kplArr['nama'];
                    if (! $kepalaTokoUsers->contains('nip', $kplArr['nip'])) {
                        $kepalaTokoUsers->prepend($kplArr);
                    }
                }
            }
        }

        if (! $defaultKepalaToko) {
            $defaultKepalaToko = $kepalaTokoUsers->first()['nama'] ?? null;
        }

        return [
            'area_store_codes' => $areaStoreCodes,
            'kasir_groups' => $kasirGroups,
            'sales_groups' => $salesGroups,
            'kasir_names' => $kasirNames,
            'sales_names' => $salesNames,
            'kepala_toko_users' => $kepalaTokoUsers->values()->all(),
            'default_kasir' => $defaultKasir,
            'default_kepala_toko' => $defaultKepalaToko,
        ];
    }

    /**
     * Kelompokkan daftar karyawan per toko dengan toko sendiri di grup pertama.
     *
     * @param  array<string, array{kode_toko: string, store_call: string, is_own_store: bool}>  $storesOrdered
     * @param  array<int, array<string, mixed>>  $users
     * @return array<int, array{kode_toko: string, label: string, store_call: string, is_own_store: bool, users: array<int, array<string, mixed>>}>
     */
    protected function buildStoreGroups(array $storesOrdered, array $users): array
    {
        $byStore = [];
        foreach ($users as $u) {
            $tkkd = (string) ($u['tkkd'] ?? '');
            if ($tkkd !== '') {
                $byStore[$tkkd][] = $u;
            }
        }

        $groups = [];
        foreach ($storesOrdered as $sCode => $meta) {
            $storeUsers = $byStore[$sCode] ?? [];
            if (empty($storeUsers)) {
                continue;
            }

            $label = $meta['is_own_store']
                ? "Toko Ini — {$meta['store_call']} ({$sCode})"
                : "{$meta['store_call']} ({$sCode})";

            $groups[] = [
                'kode_toko' => $sCode,
                'label' => $label,
                'store_call' => $meta['store_call'],
                'is_own_store' => $meta['is_own_store'],
                'users' => $storeUsers,
            ];
        }

        return $groups;
    }
}
