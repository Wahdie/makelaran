<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'db_makelaran';

    /**
     * Tambah kolom permanen `kode` (MKL-{KODE_TOKO_STR}{YYMMDD}) pada laporan_harian.
     */
    public function up(): void
    {
        Schema::connection('db_makelaran')->table('laporan_harian', function (Blueprint $table) {
            if (! Schema::connection('db_makelaran')->hasColumn('laporan_harian', 'kode')) {
                $table->string('kode', 40)->nullable()->unique('laporan_harian_kode_unique')->after('kode_toko');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('db_makelaran')->table('laporan_harian', function (Blueprint $table) {
            if (Schema::connection('db_makelaran')->hasColumn('laporan_harian', 'kode')) {
                $table->dropUnique('laporan_harian_kode_unique');
                $table->dropColumn('kode');
            }
        });
    }
};
