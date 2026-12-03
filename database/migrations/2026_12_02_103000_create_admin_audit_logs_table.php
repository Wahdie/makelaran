<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel audit log aktivitas Dashboard Admin disimpan di db_makelaran (bukan db_wamb).
     */
    protected $connection = 'db_makelaran';

    public function up(): void
    {
        Schema::connection('db_makelaran')->create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_user_id')->nullable()->index();
            $table->string('admin_nip', 32)->nullable()->index();
            $table->string('admin_nama', 120)->nullable();
            $table->string('action', 50)->index();
            $table->string('target_type', 60)->nullable();
            $table->string('target_id', 60)->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['action', 'created_at'], 'admin_audit_action_created_idx');
            $table->index(['admin_user_id', 'created_at'], 'admin_audit_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('db_makelaran')->dropIfExists('admin_audit_logs');
    }
};
