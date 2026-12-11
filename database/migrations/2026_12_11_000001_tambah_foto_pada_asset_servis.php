<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Foto bukti kerusakan pada pengajuan servis (JSON daftar path, maksimal 3). Aman dijalankan ulang.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('asset_servis', 'foto')) {
            Schema::table('asset_servis', function (Blueprint $table) {
                $table->text('foto')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('asset_servis', 'foto')) {
            Schema::table('asset_servis', function (Blueprint $table) {
                $table->dropColumn('foto');
            });
        }
    }
};
