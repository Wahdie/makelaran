<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Kode Link Penanda Akses Super Admin & Kriteria Admin Area (db_wamb)
    |--------------------------------------------------------------------------
    | 2 peran pada panel `/admin` (selain akun Toko di `db_wamb.store`):
    | - Super Admin HO : RBAC link `makelaran_super_admin` (akses penuh seluruh panel `/admin`)
    | - Admin Area     : Otomatis dari struktur organisasi `db_wamb.user`:
    |                    `id_departemen = 21` (Area) + `id_jabatan` IN `[6, 18]` (Staff / Kepala Admin)
    |                    + `sub_departemen` milik departemen Area (`kd_sub_srt` berawalan `ADMA-`).
    |                    Hanya mengakses halaman Approval Setoran Laba (`/admin/setoran`).
    */
    'super_admin_link' => env('MAKELARAN_SUPER_ADMIN_LINK', 'makelaran_super_admin'),
    'admin_area_departemen_id' => (int) env('MAKELARAN_ADMIN_AREA_DEPARTEMEN_ID', 21),
    'admin_area_jabatan_ids' => array_values(array_unique(array_filter(
        array_map(
            static fn (string $id): int => (int) trim($id),
            explode(',', (string) env('MAKELARAN_ADMIN_AREA_JABATAN_IDS', '6,18'))
        ),
        static fn (int $id): bool => $id > 0
    ))),

    /*
    |--------------------------------------------------------------------------
    | TTL Cache Pengecekan Izin Admin (detik, maksimal 300 detik / 5 menit)
    |--------------------------------------------------------------------------
    */
    'admin_access_cache_ttl' => min(300, max(0, (int) env('MAKELARAN_ADMIN_ACCESS_CACHE_TTL', 300))),

    /*
    |--------------------------------------------------------------------------
    | TTL Cache Master Store & Area dari db_wamb (detik)
    |--------------------------------------------------------------------------
    */
    'store_area_cache_ttl' => max(0, (int) env('MAKELARAN_STORE_AREA_CACHE_TTL', 300)),
];
