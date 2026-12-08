<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'db_makelaran';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::connection($this->connection)->hasColumn('nota_penjualan', 'print_count')) {
            Schema::connection($this->connection)->table('nota_penjualan', function (Blueprint $table) {
                $table->unsignedInteger('print_count')->default(0)->after('kembalian');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::connection($this->connection)->hasColumn('nota_penjualan', 'print_count')) {
            Schema::connection($this->connection)->table('nota_penjualan', function (Blueprint $table) {
                $table->dropColumn('print_count');
            });
        }
    }
};
