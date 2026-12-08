<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'db_makelaran';

    public function up(): void
    {
        Schema::connection('db_makelaran')->table('laporan_harian', function (Blueprint $table) {
            if (! Schema::connection('db_makelaran')->hasColumn('laporan_harian', 'hq_approved_at')) {
                $table->timestamp('hq_approved_at')->nullable()->after('closing_notes')->index();
            }
            if (! Schema::connection('db_makelaran')->hasColumn('laporan_harian', 'hq_approved_by')) {
                $table->unsignedBigInteger('hq_approved_by')->nullable()->after('hq_approved_at');
            }
            if (! Schema::connection('db_makelaran')->hasColumn('laporan_harian', 'hq_approved_name')) {
                $table->string('hq_approved_name', 100)->nullable()->after('hq_approved_by');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('db_makelaran')->table('laporan_harian', function (Blueprint $table) {
            if (Schema::connection('db_makelaran')->hasColumn('laporan_harian', 'hq_approved_name')) {
                $table->dropColumn('hq_approved_name');
            }
            if (Schema::connection('db_makelaran')->hasColumn('laporan_harian', 'hq_approved_by')) {
                $table->dropColumn('hq_approved_by');
            }
            if (Schema::connection('db_makelaran')->hasColumn('laporan_harian', 'hq_approved_at')) {
                $table->dropIndex(['hq_approved_at']);
                $table->dropColumn('hq_approved_at');
            }
        });
    }
};
