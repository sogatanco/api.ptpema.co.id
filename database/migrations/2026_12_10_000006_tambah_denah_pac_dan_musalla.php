<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

// Menambah denah Gedung PAC serta Musalla & R. Rapat Internasional ke Asset > Denah Kantor.
// Gambar sumber: database/data/denah/*.png, disalin ke public/inven/denah/. Aman dijalankan ulang.
return new class extends Migration
{
    private const DENAH = [
        ['nama' => 'Gedung PAC', 'berkas' => 'gedung_pac.png'],
        ['nama' => 'Musalla & R. Rapat Internasional', 'berkas' => 'musalla_rapat_internasional.png'],
    ];

    public function up(): void
    {
        File::ensureDirectoryExists(public_path('inven/denah'));

        foreach (self::DENAH as $d) {
            $tujuan = 'denah/pema_' . $d['berkas'];
            File::copy(database_path('data/denah/' . $d['berkas']), public_path('inven/' . $tujuan));

            if (!DB::table('asset_denah')->where('nama', $d['nama'])->exists()) {
                DB::table('asset_denah')->insert([
                    'nama' => $d['nama'], 'file' => $tujuan, 'dibuat_oleh' => 'sistem', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::DENAH as $d) {
            $row = DB::table('asset_denah')->where('nama', $d['nama'])->where('file', 'denah/pema_' . $d['berkas'])->first();
            if ($row) {
                DB::table('asset_denah_titik')->where('id_denah', $row->id)->delete();
                DB::table('asset_denah')->where('id', $row->id)->delete();
            }
            File::delete(public_path('inven/denah/pema_' . $d['berkas']));
        }
    }
};
