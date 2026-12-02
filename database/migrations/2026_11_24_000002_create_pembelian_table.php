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
        Schema::connection('db_makelaran')->create('pembelian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laporan_harian_id')->constrained('laporan_harian')->onDelete('cascade');
            $table->string('nama_supplier', 255);
            $table->decimal('harga_total', 15, 2);
            $table->string('attachment_path', 500)->nullable(); // path file di storage
            $table->string('keterangan', 255)->nullable();
            // Referensi lintas database ke db_wamb.store.id (tidak memakai FK karena berbeda database)
            $table->unsignedBigInteger('deleted_by')->nullable()->comment('Ref lintas DB: db_wamb.store.id');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('db_makelaran')->dropIfExists('pembelian');
    }
};
