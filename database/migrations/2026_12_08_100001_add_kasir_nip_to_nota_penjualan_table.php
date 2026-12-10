<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'db_makelaran';

    public function up(): void
    {
        Schema::connection('db_makelaran')->table('nota_penjualan', function (Blueprint $table) {
            if (! Schema::connection('db_makelaran')->hasColumn('nota_penjualan', 'kasir_nip')) {
                $table->string('kasir_nip', 20)->nullable()->after('kasir');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('db_makelaran')->table('nota_penjualan', function (Blueprint $table) {
            if (Schema::connection('db_makelaran')->hasColumn('nota_penjualan', 'kasir_nip')) {
                $table->dropColumn('kasir_nip');
            }
        });
    }
};
