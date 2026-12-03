<?php

namespace App\Services\Ai;

use Carbon\Carbon;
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

    /** pemakaian satu karyawan sejak pukul 00.00 hari ini: jumlah pesan yang dikirim dan token (masuk, keluar) */
    public static function pemakaianHariIni(string $employeId): array
    {
        if (!self::aktif()) {
            return ['pesan' => 0, 'masuk' => 0, 'keluar' => 0];
        }
        $r = DB::table('ai_pesan as p')
            ->join('ai_percakapan as c', 'c.id', '=', 'p.id_percakapan')
            ->where('c.employe_id', $employeId)
            ->where('p.created_at', '>=', Carbon::today()->toDateTimeString())
            ->selectRaw("COALESCE(SUM(p.peran = 'user'), 0) as pesan, COALESCE(SUM(p.token_masuk), 0) as masuk, COALESCE(SUM(p.token_keluar), 0) as keluar")
            ->first();

        return ['pesan' => (int) $r->pesan, 'masuk' => (int) $r->masuk, 'keluar' => (int) $r->keluar];
    }

    /**
     * Kuota harian satu karyawan: batas, pemakaian, sisa, saat reset (pukul 00.00 berikutnya), dan apakah sudah habis.
     * Batas 0 = tanpa batas. Batas token bersifat lunak: satu permintaan yang sedang berjalan boleh melewatinya, permintaan berikutnya ditolak.
     */
    public static function kuota(string $employeId): array
    {
        $batasPesan = AiPengaturan::batasPesan();
        $batasToken = AiPengaturan::batasToken();
        $pakai = self::pemakaianHariIni($employeId);
        $token = $pakai['masuk'] + $pakai['keluar'];
        $reset = Carbon::tomorrow();
        $habisPesan = $batasPesan > 0 && $pakai['pesan'] >= $batasPesan;
        $habisToken = $batasToken > 0 && $token >= $batasToken;

        return [
            'batas_pesan' => $batasPesan,
            'batas_token' => $batasToken,
            'pesan' => $pakai['pesan'],
            'token' => $token,
            'token_masuk' => $pakai['masuk'],
            'token_keluar' => $pakai['keluar'],
            'sisa_pesan' => $batasPesan > 0 ? max(0, $batasPesan - $pakai['pesan']) : null,
            'sisa_token' => $batasToken > 0 ? max(0, $batasToken - $token) : null,
            'reset_pada' => $reset->toIso8601String(),
            'reset_dalam_menit' => max(1, (int) ceil(now()->diffInSeconds($reset, false) / 60)),
            'habis' => $habisPesan || $habisToken,
            'sebab' => $habisPesan ? 'pesan' : ($habisToken ? 'token' : null),
        ];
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
