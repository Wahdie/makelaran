<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'db_makelaran';

    public function up(): void
    {
        Schema::connection('db_makelaran')->create('setoran_laba_approval', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('laporan_harian_id')->unique();
            $table->enum('status', ['approved', 'rejected'])->index();
            $table->decimal('nominal', 15, 2);
            $table->unsignedBigInteger('decided_by')->index();
            $table->string('decided_name', 120);
            $table->timestamp('decided_at')->index();
            $table->string('bukti_path', 500)->nullable();
            $table->text('alasan_tolak')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->foreign('laporan_harian_id', 'setoran_laba_approval_laporan_fk')
                ->references('id')
                ->on('laporan_harian')
                ->onDelete('cascade');

            $table->index(['status', 'decided_at'], 'setoran_laba_status_decided_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('db_makelaran')->dropIfExists('setoran_laba_approval');
    }
};
