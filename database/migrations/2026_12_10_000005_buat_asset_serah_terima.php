<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Berita acara serah terima / serah kembali aset saat penanggung jawab berganti. Aman dijalankan ulang.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('asset_serah_terima')) {
            return;
        }
        Schema::create('asset_serah_terima', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_asset')->index();
            $table->string('jenis', 20); // serah_terima | serah_kembali
            $table->date('tanggal');
            $table->string('pihak1_id', 50)->nullable();
            $table->string('pihak1_nama');
            $table->string('pihak1_jabatan')->nullable();
            $table->string('pihak2_id', 50)->nullable();
            $table->string('pihak2_nama');
            $table->string('pihak2_jabatan')->nullable();
            $table->text('unit')->nullable();        // JSON: nomor unit yang diserahkan
            $table->text('kelengkapan')->nullable(); // JSON: [{nama, jumlah, satuan, kondisi}]
            $table->string('kondisi', 100)->default('Baik');
            $table->string('mengetahui_nama')->nullable();
            $table->string('mengetahui_jabatan')->nullable();
            $table->string('berkas')->nullable();    // berkas bertanda tangan (PDF/foto)
            $table->string('dibuat_oleh', 50)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_serah_terima');
    }
};
