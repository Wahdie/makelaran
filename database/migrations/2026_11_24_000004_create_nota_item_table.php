<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('db_makelaran')->create('nota_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nota_penjualan_id')->constrained('nota_penjualan')->onDelete('cascade');
            $table->string('nama_barang', 255);
            $table->decimal('qty', 10, 2)->default(1);
            $table->string('satuan', 50)->default('unit');
            $table->decimal('harga_satuan', 15, 2);
            $table->decimal('total', 15, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('db_makelaran')->dropIfExists('nota_item');
    }
};
