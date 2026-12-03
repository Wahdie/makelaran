<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\LaporanController;
use App\Http\Controllers\Admin\RekapController;
use App\Http\Controllers\Admin\TutupBukuController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HarianController;
use App\Http\Controllers\NotaController;
use App\Http\Controllers\PembelianController;
use App\Http\Controllers\ProdukController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RiwayatController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [LoginController::class, 'showLogin'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::middleware(['auth.makelaran'])->group(function () {
    Route::get('/', fn () => redirect()->route('harian.index'));

    // Tab Harian
    Route::get('/harian', [HarianController::class, 'index'])->name('harian.index');
    Route::get('/harian/print', [HarianController::class, 'print'])->name('harian.print');
    Route::get('/harian/print-barcode', [HarianController::class, 'printBarcode'])->name('harian.printBarcode');
    Route::get('/harian/{tanggal}/detail', [HarianController::class, 'detail'])->name('harian.detail');
    Route::post('/harian/field', [HarianController::class, 'updateField'])->middleware('throttle:60,1')->name('harian.field');
    Route::post('/harian/{id}/verify-kasir', [HarianController::class, 'verifyKasir'])->middleware('throttle:20,1')->name('harian.verifyKasir');
    Route::post('/harian/{id}/tutup-buku', [HarianController::class, 'tutupBuku'])->middleware('throttle:10,1')->name('harian.tutupBuku');
    Route::post('/harian/{id}/buka-buku', [HarianController::class, 'bukaBuku'])->middleware('throttle:10,1')->name('harian.bukaBuku');

    // Pembelian
    Route::post('/pembelian', [PembelianController::class, 'store'])->name('pembelian.store');
    Route::delete('/pembelian/{id}', [PembelianController::class, 'destroy'])->name('pembelian.destroy');
    Route::get('/pembelian/{id}/attachment', [PembelianController::class, 'attachment'])->name('pembelian.attachment');

    // Nota Penjualan
    Route::post('/nota', [NotaController::class, 'store'])->name('nota.store');
    Route::get('/nota/{id}', [NotaController::class, 'show'])->name('nota.show');
    Route::post('/nota/{id}/approve', [NotaController::class, 'approve'])->middleware('throttle:10,1')->name('nota.approve');

    // Produk autocomplete
    Route::get('/produk/search', [ProdukController::class, 'search'])->name('produk.search');

    // Tab Rekap & Riwayat (Disatukan ke RiwayatController)
    Route::get('/riwayat', [RiwayatController::class, 'index'])->name('riwayat.index');
    Route::get('/riwayat/export', [RiwayatController::class, 'exportBulanan'])->name('riwayat.export.bulanan');
    Route::get('/riwayat/print', [RiwayatController::class, 'print'])->name('riwayat.print');
    Route::get('/riwayat/{tanggal}/export', [RiwayatController::class, 'exportHarian'])->name('riwayat.export');

    // Profil
    Route::get('/profil', [ProfileController::class, 'index'])->name('profil.index');
});

// Verifikasi Keaslian Dokumen Cetak (Akses Publik via Scan QR Code)
Route::get('/verifikasi/laporan/{id}', [HarianController::class, 'verifikasiDokumen'])
    ->middleware('throttle:60,1')
    ->name('harian.verifikasi');

// =========================================================================
// DASHBOARD ADMIN (Accounting — Read-Only, Guard `admin` + RBAC db_wamb)
// =========================================================================
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.submit');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

    Route::middleware(['auth.admin', 'admin.access'])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
        Route::get('/laporan/data', [LaporanController::class, 'data'])->name('laporan.data');
        Route::get('/laporan/{id}', [LaporanController::class, 'show'])->whereNumber('id')->name('laporan.show');
        Route::get('/laporan/{id}/print', [LaporanController::class, 'print'])->whereNumber('id')->name('laporan.print');
        Route::get('/laporan/{id}/export-harian', [LaporanController::class, 'exportHarian'])
            ->whereNumber('id')
            ->middleware('throttle:20,1')
            ->name('laporan.exportHarian');
        Route::get('/pembelian/{id}/attachment', [LaporanController::class, 'attachment'])
            ->whereNumber('id')
            ->name('pembelian.attachment');
        Route::get('/tutup-buku', [TutupBukuController::class, 'index'])->name('tutup-buku.index');
        Route::get('/tutup-buku/data', [TutupBukuController::class, 'data'])->name('tutup-buku.data');
        Route::get('/rekap', [RekapController::class, 'index'])->name('rekap.index');
        Route::get('/export', [ExportController::class, 'export'])
            ->middleware('throttle:20,1')
            ->name('export');
        Route::get('/export/bulanan', [ExportController::class, 'exportBulanan'])
            ->middleware('throttle:20,1')
            ->name('export.bulanan');
    });
});
