<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan Agen AI yang diisi superuser lewat halaman Setting (tabel ai_pengaturan, skrip db/2026-12-02/ai_pengaturan.sql).
 * Kunci API disimpan terenkripsi (APP_KEY) dan tidak pernah dikembalikan ke browser; hanya empat karakter terakhir yang ditampilkan.
 * Bila belum diisi di tabel, nilai bawaan dibaca dari config/services.php (.env).
 */
class AiPengaturan
{
    public const MODEL_DIDUKUNG = [
        'claude-opus-5-5' => 'Claude Opus 5.5 (paling mampu, bawaan)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (cepat dan hemat)',
        'claude-haiku-5-5' => 'Claude Haiku 5.5 (paling cepat dan murah)',
    ];

    public const EFFORT = ['low', 'medium', 'high', 'xhigh', 'max'];

    /**
     * Klien Anthropic dengan transporter Guzzle yang pasti punya sertifikat CA: PHP di beberapa server (terutama Windows) tidak punya
     * curl.cainfo / openssl.cafile sehingga HTTPS gagal "cURL error 60". Urutan: ANTHROPIC_CA_BUNDLE di .env, pengaturan PHP bila ada,
     * lalu bundel CA bawaan composer/ca-bundle.
     */
    public static function klien(string $kunciApi): Client
    {
        $verify = true;
        $khusus = (string) config('services.anthropic.ca_bundle');
        if ($khusus !== '' && is_file($khusus)) {
            $verify = $khusus;
        } elseif (!ini_get('curl.cainfo') && !ini_get('openssl.cafile') && class_exists(\Composer\CaBundle\CaBundle::class)) {
            $verify = \Composer\CaBundle\CaBundle::getBundledCaBundlePath();
        }

        return new Client(
            apiKey: $kunciApi,
            requestOptions: ['transporter' => new \GuzzleHttp\Client(['verify' => $verify, 'connect_timeout' => 15, 'timeout' => 600, 'http_errors' => false])],
        );
    }

    public static function tabelAda(): bool
    {
        try {
            return Schema::hasTable('ai_pengaturan');
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function ambil(string $kunci): ?string
    {
        if (!self::tabelAda()) {
            return null;
        }
        $nilai = DB::table('ai_pengaturan')->where('kunci', $kunci)->value('nilai');

        return $nilai === null || $nilai === '' ? null : (string) $nilai;
    }

    public static function simpan(string $kunci, ?string $nilai, ?string $oleh = null): void
    {
        DB::table('ai_pengaturan')->updateOrInsert(
            ['kunci' => $kunci],
            ['nilai' => $nilai, 'diubah_oleh' => $oleh, 'updated_at' => now()],
        );
    }

    /** kunci API Anthropic (didekripsi); kosong bila belum diatur */
    public static function kunciApi(): string
    {
        $tersimpan = self::ambil('anthropic_key');
        if ($tersimpan !== null) {
            try {
                return Crypt::decryptString($tersimpan);
            } catch (\Throwable $e) {
                return '';
            }
        }

        return (string) config('services.anthropic.key');
    }

    public static function simpanKunci(?string $kunciApi, ?string $oleh = null): void
    {
        self::simpan('anthropic_key', $kunciApi === null || $kunciApi === '' ? null : Crypt::encryptString($kunciApi), $oleh);
    }

    public static function model(): string
    {
        $m = self::ambil('model') ?? (string) config('services.anthropic.model');

        return array_key_exists($m, self::MODEL_DIDUKUNG) ? $m : 'claude-opus-5-5';
    }

    public static function effort(): string
    {
        $e = self::ambil('effort') ?? (string) config('services.anthropic.effort');

        return in_array($e, self::EFFORT, true) ? $e : '';
    }

    /** batas jumlah pesan per karyawan per hari (0 = tanpa batas) */
    public static function batasPesan(): int
    {
        return max(0, (int) (self::ambil('batas_pesan_harian') ?? config('services.anthropic.batas_pesan_harian')));
    }

    /** batas total token (masuk + keluar) per karyawan per hari (0 = tanpa batas) */
    public static function batasToken(): int
    {
        return max(0, (int) (self::ambil('batas_token_harian') ?? config('services.anthropic.batas_token_harian')));
    }

    /** empat karakter terakhir kunci untuk tampilan (kunci utuh tidak pernah dikirim ke klien) */
    public static function petaKunci(): ?string
    {
        $k = self::kunciApi();

        return $k === '' ? null : '…' . substr($k, -4);
    }

    public static function sumberKunci(): string
    {
        if (self::ambil('anthropic_key') !== null) {
            return 'database';
        }

        return (string) config('services.anthropic.key') !== '' ? 'env' : 'kosong';
    }
}
