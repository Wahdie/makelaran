<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'db_makelaran';

    public function up(): void
    {
        Schema::connection('db_makelaran')->table('nota_item', function (Blueprint $table) {
            if (! Schema::connection('db_makelaran')->hasColumn('nota_item', 'kode_barang')) {
                $table->string('kode_barang', 50)->nullable()->after('nota_penjualan_id')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::connection('db_makelaran')->table('nota_item', function (Blueprint $table) {
            if (Schema::connection('db_makelaran')->hasColumn('nota_item', 'kode_barang')) {
                $table->dropIndex(['kode_barang']);
                $table->dropColumn('kode_barang');
            }
        });
    }
};
