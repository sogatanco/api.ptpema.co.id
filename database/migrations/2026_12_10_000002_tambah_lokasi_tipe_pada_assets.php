<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tambahan atas 2026_12_10_000001: tipe lokasi aset ('kantor' = di kantor/boleh ditandai di denah,
// 'orang' = melekat pada penanggung jawab). Aman dijalankan ulang.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('assets', 'lokasi_tipe')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->string('lokasi_tipe', 10)->default('kantor');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('assets', 'lokasi_tipe')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->dropColumn('lokasi_tipe');
            });
        }
    }
};
