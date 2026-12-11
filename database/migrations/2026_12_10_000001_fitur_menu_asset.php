<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Fitur menu Asset: status kondisi, arsip (hapus lunak), penanda barang bernomor turunan,
// stock opname, dan denah kantor. Setara db/2026-12-10/aset_fitur.sql (aman dijalankan ulang).
return new class extends Migration
{
    public function up(): void
    {
        $barangBaru = !Schema::hasColumn('assets', 'has_child');

        Schema::table('assets', function (Blueprint $table) {
            if (!Schema::hasColumn('assets', 'status')) {
                $table->string('status', 20)->default('baik');
            }
            if (!Schema::hasColumn('assets', 'status_catatan')) {
                $table->string('status_catatan')->nullable();
            }
            if (!Schema::hasColumn('assets', 'deleted_at')) {
                $table->timestamp('deleted_at')->nullable();
            }
            if (!Schema::hasColumn('assets', 'alasan_hapus')) {
                $table->string('alasan_hapus')->nullable();
            }
            if (!Schema::hasColumn('assets', 'dihapus_oleh')) {
                $table->string('dihapus_oleh')->nullable();
            }
            if (!Schema::hasColumn('assets', 'has_child')) {
                $table->boolean('has_child')->default(false);
            }
            if (!Schema::hasColumn('assets', 'lokasi_tipe')) {
                // 'kantor' = di kantor (boleh ditandai di denah), 'orang' = melekat pada penanggung jawab
                $table->string('lokasi_tipe', 10)->default('kantor');
            }
        });

        if ($barangBaru) {
            // lebih dari satu unit = barang berjumlah banyak bernomor turunan (mis. kursi)
            DB::statement('UPDATE assets a SET a.has_child = IF((SELECT COUNT(*) FROM asset_children c WHERE c.id_parent = a.id) > 1, 1, 0)');
        }

        if (!Schema::hasTable('asset_opname')) {
            Schema::create('asset_opname', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 150);
                $table->string('keterangan')->nullable();
                $table->string('status', 10)->default('open');
                $table->string('dibuat_oleh');
                $table->timestamp('ditutup_at')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('asset_opname_item')) {
            Schema::create('asset_opname_item', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_opname');
                $table->unsignedBigInteger('id_child');
                $table->string('hasil', 20);
                $table->string('kondisi', 20)->nullable();
                $table->string('catatan')->nullable();
                $table->string('dicek_oleh');
                $table->timestamps();
                $table->unique(['id_opname', 'id_child'], 'uq_opname_child');
            });
        }
        if (!Schema::hasTable('asset_denah')) {
            Schema::create('asset_denah', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 150);
                $table->string('file');
                $table->string('dibuat_oleh');
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('asset_denah_titik')) {
            Schema::create('asset_denah_titik', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_denah')->index('idx_denah');
                $table->unsignedBigInteger('id_child')->unique('uq_denah_child');
                $table->decimal('x', 6, 3);
                $table->decimal('y', 6, 3);
                $table->string('catatan')->nullable();
                $table->string('dipasang_oleh');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_denah_titik');
        Schema::dropIfExists('asset_denah');
        Schema::dropIfExists('asset_opname_item');
        Schema::dropIfExists('asset_opname');
        Schema::table('assets', function (Blueprint $table) {
            $kolom = array_values(array_filter(
                ['status', 'status_catatan', 'deleted_at', 'alasan_hapus', 'dihapus_oleh', 'has_child', 'lokasi_tipe'],
                fn ($k) => Schema::hasColumn('assets', $k)
            ));
            if ($kolom) {
                $table->dropColumn($kolom);
            }
        });
    }
};
