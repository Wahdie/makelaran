<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Kode Link Penanda Akses Dashboard Admin (db_wamb.link.nama)
    |--------------------------------------------------------------------------
    */
    'admin_access_link' => env('MAKELARAN_ADMIN_ACCESS_LINK', 'makelaran_admin'),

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
