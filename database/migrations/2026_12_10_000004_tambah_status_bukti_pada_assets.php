<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Berkas bukti (foto / berita acara PDF) saat aset ditandai rusak atau hilang. Aman dijalankan ulang.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('assets', 'status_bukti')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->string('status_bukti')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('assets', 'status_bukti')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->dropColumn('status_bukti');
            });
        }
    }
};
