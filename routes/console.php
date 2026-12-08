<?php

use Illuminate\Support\Facades\Schedule;

// Pastikan setiap hari seluruh toko aktif memiliki record laporan_harian hari berjalan
// walaupun web belum dibuka oleh kasir, sehingga dapat ditutup buku & dipantau di Monitoring Tutup Buku.
Schedule::command('makelaran:sync-days')
    ->dailyAt('00:05')
    ->name('makelaran-sync-daily-reports')
    ->withoutOverlapping();
