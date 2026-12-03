<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat dan pemakaian Agen AI per karyawan (tabel ai_percakapan dan ai_pesan, skrip db/2026-12-02/ai_riwayat.sql).
 * Yang disimpan: teks pesan dan jawaban, nama / jenis / ukuran lampiran (isinya tidak), model, token, dan status.
 */
class AiRiwayat
{
    /** perkiraan harga per 1 juta token (USD): [masuk, keluar] untuk prompt sampai 100 ribu token */
    public const HARGA = [
        'claude-opus-5-5' => [4.0, 20.0],
        'claude-sonnet-5-5' => [2.0, 10.0],
        'claude-haiku-5-5' => [0.10, 0.50],
    ];

    public static function aktif(): bool
    {
        try {
            return Schema::hasTable('ai_percakapan') && Schema::hasTable('ai_pesan');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function biaya(?string $model, int $masuk, int $keluar): float
    {
        [$hm, $hk] = self::HARGA[$model] ?? [0.0, 0.0];

        return ($masuk * $hm + $keluar * $hk) / 1_000_000;
    }

    /** percakapan milik akun ini bila id valid, jika tidak percakapan baru; mengembalikan id */
    public static function percakapan(?int $idMinta, int $userId, string $employeId, string $judulCalon): int
    {
        if ($idMinta) {
            $ada = DB::table('ai_percakapan')->where('id', $idMinta)->where('user_id', $userId)->value('id');
            if ($ada) {
                return (int) $ada;
            }
        }

        return (int) DB::table('ai_percakapan')->insertGetId([
            'user_id' => $userId,
            'employe_id' => $employeId,
            'judul' => mb_substr(trim($judulCalon) !== '' ? trim(preg_replace('/\s+/', ' ', $judulCalon)) : 'Percakapan baru', 0, 160),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function simpanPesan(int $idPercakapan, string $peran, string $isi, array $lampiran = [], ?string $model = null, ?int $masuk = null, ?int $keluar = null, ?string $status = null): void
    {
        DB::table('ai_pesan')->insert([
            'id_percakapan' => $idPercakapan,
            'peran' => $peran,
            'isi' => $isi,
            'lampiran' => $lampiran ? json_encode($lampiran, JSON_UNESCAPED_UNICODE) : null,
            'model' => $model,
            'token_masuk' => $masuk,
            'token_keluar' => $keluar,
            'status' => $status,
            'created_at' => now(),
        ]);
        DB::table('ai_percakapan')->where('id', $idPercakapan)->update([
            'jumlah_pesan' => DB::raw('jumlah_pesan + 1'),
            'token_masuk' => DB::raw('token_masuk + ' . (int) $masuk),
            'token_keluar' => DB::raw('token_keluar + ' . (int) $keluar),
            'updated_at' => now(),
        ]);
    }
}
