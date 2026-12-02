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
        Schema::connection('db_makelaran')->create('laporan_harian', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal');
            $table->decimal('saldo_awal', 15, 2)->default(0);
            $table->decimal('pinjam_modal_kasir', 15, 2)->default(0);
            $table->decimal('tambahan_modal', 15, 2)->default(0);
            $table->decimal('setor_laba_mkl', 15, 2)->default(0);
            $table->decimal('setor_modal_mkl', 15, 2)->default(0);
            $table->decimal('pembulatan', 15, 2)->default(0);
            $table->string('kode_toko', 20)->nullable();
            // Referensi lintas database ke db_wamb.store.id (tidak memakai FK karena berbeda database)
            $table->unsignedBigInteger('created_by')->nullable()->comment('Ref lintas DB: db_wamb.store.id');
            $table->string('status', 20)->default('open'); // 'open' or 'closed'
            $table->timestamp('kasir_verified_at')->nullable();
            $table->string('kasir_verified_nip', 50)->nullable();
            $table->string('kasir_verified_name', 100)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by_nip', 50)->nullable();
            $table->string('closed_by_name', 100)->nullable();
            $table->text('closing_notes')->nullable();
            $table->timestamps();

            $table->unique(['tanggal', 'kode_toko'], 'laporan_harian_tanggal_toko_unique');
            $table->index(['kode_toko', 'tanggal'], 'laporan_harian_kode_toko_tanggal_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('db_makelaran')->dropIfExists('laporan_harian');
    }
};
