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
        Schema::connection('db_makelaran')->create('nota_penjualan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laporan_harian_id')->constrained('laporan_harian')->onDelete('cascade');
            $table->string('kode_nota', 20)->unique(); // contoh: BJN26001
            $table->enum('status', ['pending', 'approved'])->default('pending');
            $table->string('kasir')->nullable();
            $table->string('sales')->nullable();
            $table->string('kepala_toko')->nullable();
            $table->decimal('bayar_nominal', 15, 2)->default(0);
            $table->decimal('kembalian', 15, 2)->default(0);
            // Referensi lintas database ke db_wamb.user.id (tidak memakai FK karena berbeda database)
            $table->unsignedBigInteger('approved_by')->nullable()->comment('Ref lintas DB: db_wamb.user.id');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('db_makelaran')->dropIfExists('nota_penjualan');
    }
};
