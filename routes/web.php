<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\BarkosSyncController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\LaporanController;
use App\Http\Controllers\Admin\RekapController;
use App\Http\Controllers\Admin\ScannerController;
use App\Http\Controllers\Admin\SetoranLabaController;
use App\Http\Controllers\Admin\TutupBukuController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DetailItemController;
use App\Http\Controllers\HarianController;
use App\Http\Controllers\NotaController;
use App\Http\Controllers\PembelianController;
use App\Http\Controllers\ProdukController;
use App\Http\Controllers\RiwayatController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [LoginController::class, 'showLogin'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1,login_submit');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::middleware(['auth.makelaran'])->group(function () {
    Route::get('/', fn () => redirect()->route('harian.index'));

    // Tab Harian
    Route::get('/harian', [HarianController::class, 'index'])->name('harian.index');
    Route::get('/harian/print-barcode', [HarianController::class, 'printBarcode'])->name('harian.printBarcode');
    Route::get('/harian/{tanggal}/detail', [HarianController::class, 'detail'])->name('harian.detail');
    Route::post('/harian/field', [HarianController::class, 'updateField'])->middleware('throttle:60,1,harian_field')->name('harian.field');
    Route::post('/harian/{id}/ajukan-ulang-setoran', [HarianController::class, 'ajukanUlangSetoran'])
        ->whereNumber('id')
        ->middleware('throttle:20,1,harian_ajukan_ulang_setoran')
        ->name('harian.ajukanUlangSetoran');
    Route::post('/harian/{id}/verify-kasir', [HarianController::class, 'verifyKasir'])->middleware('throttle:20,1,harian_verify_kasir')->name('harian.verifyKasir');
    Route::post('/harian/{id}/tutup-buku', [HarianController::class, 'tutupBuku'])->middleware('throttle:10,1,harian_tutup_buku')->name('harian.tutupBuku');
    Route::post('/harian/{id}/buka-buku', [HarianController::class, 'bukaBuku'])->middleware('throttle:10,1,harian_buka_buku')->name('harian.bukaBuku');

    // Pembelian
    Route::post('/pembelian', [PembelianController::class, 'store'])->name('pembelian.store');
    Route::delete('/pembelian/{id}', [PembelianController::class, 'destroy'])->name('pembelian.destroy');
    Route::get('/pembelian/{id}/attachment', [PembelianController::class, 'attachment'])->name('pembelian.attachment');

    // Nota Penjualan
    Route::post('/nota', [NotaController::class, 'store'])->name('nota.store');
    Route::get('/nota/{id}', [NotaController::class, 'show'])->whereNumber('id')->name('nota.show');
    Route::delete('/nota/{id}', [NotaController::class, 'destroy'])->whereNumber('id')->name('nota.destroy');
    Route::post('/nota/{id}/print', [NotaController::class, 'print'])->whereNumber('id')->middleware('throttle:30,1,nota_print')->name('nota.print');
    Route::post('/nota/{id}/approve', [NotaController::class, 'approve'])->whereNumber('id')->middleware('throttle:10,1,nota_approve')->name('nota.approve');

    // Produk autocomplete
    Route::get('/produk/search', [ProdukController::class, 'search'])->name('produk.search');

    // Tab Rekap & Riwayat (Disatukan ke RiwayatController)
    Route::get('/riwayat', [RiwayatController::class, 'index'])->name('riwayat.index');
    Route::get('/riwayat/export', [RiwayatController::class, 'exportBulanan'])->name('riwayat.export.bulanan');
    Route::get('/riwayat/print', [RiwayatController::class, 'print'])->name('riwayat.print');
    Route::get('/riwayat/{tanggal}/export', [RiwayatController::class, 'exportHarian'])->name('riwayat.export');

    // Tab Detail Item Penjualan (A11)
    Route::get('/detail-item', [DetailItemController::class, 'index'])->name('detail-item.index');
});

// =========================================================================
// DASHBOARD ADMIN (Accounting — Guard `admin` + RBAC db_wamb)
// =========================================================================
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:10,1,admin_login_submit')
        ->name('login.submit');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

    Route::middleware(['auth.admin', 'admin.access'])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
        Route::get('/laporan/area/{areaId}', [LaporanController::class, 'area'])->whereNumber('areaId')->name('laporan.area');
        Route::get('/laporan/toko/{storeId}', [LaporanController::class, 'toko'])->whereNumber('storeId')->name('laporan.toko');
        Route::get('/laporan/{id}', [LaporanController::class, 'show'])->whereNumber('id')->name('laporan.show');
        Route::get('/laporan/{id}/export-harian', [LaporanController::class, 'exportHarian'])
            ->whereNumber('id')
            ->middleware('throttle:20,1,admin_export_harian')
            ->name('laporan.exportHarian');
        Route::get('/pembelian/{id}/attachment', [LaporanController::class, 'attachment'])
            ->whereNumber('id')
            ->name('pembelian.attachment');
        Route::get('/tutup-buku', [TutupBukuController::class, 'index'])->name('tutup-buku.index');
        Route::get('/tutup-buku/data', [TutupBukuController::class, 'data'])->name('tutup-buku.data');
        Route::get('/rekap', [RekapController::class, 'index'])->name('rekap.index');
        Route::get('/export', [ExportController::class, 'export'])
            ->middleware('throttle:20,1,admin_export')
            ->name('export');
        Route::get('/export/bulanan', [ExportController::class, 'exportBulanan'])
            ->middleware('throttle:20,1,admin_export_bulanan')
            ->name('export.bulanan');
    });

    // Admin Area: Approval Setoran Laba (otomatis Staff / Kepala Admin Departemen Area id_dept=21, id_jabatan IN [6,18], sub_departemen ADMA-*; Super Admin ditolak 403)
    Route::middleware(['auth.admin', 'admin.capability:admin_area'])->group(function () {
        Route::get('/setoran', [SetoranLabaController::class, 'index'])->name('setoran.index');
        Route::post('/setoran/{laporanId}/approve', [SetoranLabaController::class, 'approve'])
            ->whereNumber('laporanId')
            ->middleware('throttle:20,1,admin_setoran_approve')
            ->name('setoran.approve');
        Route::post('/setoran/{laporanId}/reject', [SetoranLabaController::class, 'reject'])
            ->whereNumber('laporanId')
            ->middleware('throttle:20,1,admin_setoran_reject')
            ->name('setoran.reject');
    });

    // Super Admin: Monitoring Setoran Laba lintas semua area (hanya baca) + Scanner Persetujuan HO + Pembatalan HO
    Route::middleware(['auth.admin', 'admin.capability:super_admin'])->group(function () {
        Route::get('/setoran/monitoring', [SetoranLabaController::class, 'monitoring'])->name('setoran.monitoring');
        Route::get('/scanner', [ScannerController::class, 'index'])->name('scanner.index');
        Route::post('/scanner/lookup', [ScannerController::class, 'lookup'])
            ->middleware('throttle:30,1,hq_scanner_lookup')
            ->name('scanner.lookup');
        Route::post('/scanner/approve', [ScannerController::class, 'approve'])
            ->middleware('throttle:30,1,hq_scanner')
            ->name('scanner.approve');
        Route::post('/laporan/{id}/revoke-hq', [ScannerController::class, 'revoke'])
            ->whereNumber('id')
            ->middleware('throttle:10,1,hq_revoke')
            ->name('laporan.revokeHq');

        Route::get('/barkos-sync', [BarkosSyncController::class, 'index'])->name('barkos-sync.index');
        Route::post('/barkos-sync/{id}/retry', [BarkosSyncController::class, 'retry'])
            ->whereNumber('id')
            ->middleware('throttle:30,1,barkos_retry')
            ->name('barkos-sync.retry');
        Route::post('/barkos-sync/retry-failed', [BarkosSyncController::class, 'retryFailed'])
            ->middleware('throttle:10,1,barkos_retry_failed')
            ->name('barkos-sync.retry-failed');
    });

    // Unduh / lihat bukti setoran laba (Admin Area untuk areanya, Super Admin untuk semua area)
    Route::middleware(['auth.admin', 'admin.capability:setoran_bukti'])->group(function () {
        Route::get('/setoran/{laporanId}/bukti', [SetoranLabaController::class, 'bukti'])
            ->whereNumber('laporanId')
            ->name('setoran.bukti');
    });
});
