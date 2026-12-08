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
        if (Schema::connection($this->connection)->hasColumn('nota_item', 'satuan')) {
            Schema::connection($this->connection)->table('nota_item', function (Blueprint $table) {
                $table->dropColumn('satuan');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::connection($this->connection)->hasColumn('nota_item', 'satuan')) {
            Schema::connection($this->connection)->table('nota_item', function (Blueprint $table) {
                $table->string('satuan', 50)->default('unit')->after('qty');
            });
        }
    }
};
