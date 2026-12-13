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
        Schema::table('jadwals', function (Blueprint $table) {
            $table->index(['pasien_id', 'tanggal'], 'jadwals_pasien_tanggal_index');
            $table->index(['ruangan', 'tanggal'], 'jadwals_ruangan_tanggal_index');
            $table->index('jenis_terapi', 'jadwals_jenis_terapi_index');
        });

        Schema::table('pasiens', function (Blueprint $table) {
            $table->index('nama', 'pasiens_nama_index');
            $table->index('status', 'pasiens_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('jadwals', function (Blueprint $table) {
            $table->dropIndex('jadwals_pasien_tanggal_index');
            $table->dropIndex('jadwals_ruangan_tanggal_index');
            $table->dropIndex('jadwals_jenis_terapi_index');
        });

        Schema::table('pasiens', function (Blueprint $table) {
            $table->dropIndex('pasiens_nama_index');
            $table->dropIndex('pasiens_status_index');
        });
    }
};
