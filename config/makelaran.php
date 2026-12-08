<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Kode Link Penanda Akses Panel Admin & Area Manager (db_wamb.link.nama)
    |--------------------------------------------------------------------------
    | 2 role pada panel `/admin` (selain akun Toko di `db_wamb.store`):
    | - `makelaran_super_admin`  : Super Admin HO (akses penuh seluruh panel `/admin`)
    | - `makelaran_area_manager` : Area Manager (khusus halaman Approval Setoran Laba `/admin/setoran`)
    */
    'super_admin_link' => env('MAKELARAN_SUPER_ADMIN_LINK', 'makelaran_super_admin'),
    'area_manager_link' => env('MAKELARAN_AREA_MANAGER_LINK', 'makelaran_area_manager'),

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
