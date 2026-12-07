<?php

namespace App\Services\Sppd;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Kurs transaksi BI (USD) untuk voucher uang muka SPPD luar negeri.
 * Sumber: https://www.bi.go.id/id/statistik/informasi-kurs/transaksi-bi/Default.aspx (tabel Kurs Jual dan Kurs Beli per tanggal).
 * Kurs yang dipakai = kurs tengah = (kurs jual + kurs beli) / 2 pada tanggal cetak voucher; bila BI tidak punya kurs tanggal itu
 * (akhir pekan/libur) dipakai kurs hari kerja terakhir sebelumnya. Hasil disimpan di kurs_bi_sppds (db/2026-12-07) agar voucher yang
 * sama selalu menghasilkan angka yang sama dan halaman BI (lambat) tidak diakses berulang.
 */
class KursBi
{
    private const URL = 'https://www.bi.go.id/id/statistik/informasi-kurs/transaksi-bi/Default.aspx';

    private const PREFIKS = 'ctl00$ctl51$g_6c89d4ad_107f_437d_bd54_8fda17b556bf$ctl00$';

    private const ID_TOMBOL = 'ctl00_ctl51_g_6c89d4ad_107f_437d_bd54_8fda17b556bf_ctl00_btnSearch2';

    /** berapa hari ke belakang dicari bila tanggal diminta tidak punya kurs (libur panjang) */
    private const MAKS_MUNDUR = 10;

    public static function tersedia(): bool
    {
        return Schema::connection('mysql4')->hasTable('kurs_bi_sppds');
    }

    /** kurs tersimpan terakhir; hanya cadangan di untukTanggal bila BI tidak dapat dihubungi saat voucher diunduh */
    private static function terakhirTersimpan(): ?array
    {
        if (!self::tersedia()) {
            return null;
        }
        $r = DB::connection('mysql4')->table('kurs_bi_sppds')->where('mata_uang', 'USD')->orderByDesc('tanggal_kurs')->orderByDesc('id')->first();

        return $r ? self::format($r, 'tersimpan') : null;
    }

    /** kurs yang dipakai pada voucher SPPD ini (tabel sppd_kurs_voucher); null bila voucher belum pernah dicetak */
    public static function untukSppd(int $idSppd): ?array
    {
        if (!$idSppd || !Schema::connection('mysql4')->hasTable('sppd_kurs_voucher')) {
            return null;
        }
        $r = DB::connection('mysql4')->table('sppd_kurs_voucher')->where('id_sppd', $idSppd)->first();

        return $r ? self::format($r, 'voucher') + ['final' => true] : null;
    }

    /** catat kurs yang dipakai pada voucher SPPD ini (menimpa catatan sebelumnya bila voucher dicetak ulang) */
    public static function simpanUntukSppd(int $idSppd, array $kurs, ?string $oleh = null): void
    {
        DB::connection('mysql4')->table('sppd_kurs_voucher')->updateOrInsert(['id_sppd' => $idSppd], [
            'tanggal' => $kurs['tanggal'], 'tanggal_kurs' => $kurs['tanggal_kurs'], 'mata_uang' => 'USD',
            'kurs_jual' => $kurs['jual'], 'kurs_beli' => $kurs['beli'], 'kurs_tengah' => $kurs['tengah'],
            'dicetak_oleh' => $oleh, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Kurs untuk tanggal cetak voucher (Y-m-d): dari tabel bila sudah pernah diambil, selain itu dari BI.
     * $segarkan: abaikan yang tersimpan dan ambil ulang dari BI (tombol refresh di lembar proses Keuangan); hasilnya menimpa simpanan.
     * Bila BI tidak dapat dihubungi, dipakai kurs tersimpan (tanggal itu, atau terakhir) dengan penanda `cadangan`.
     *
     * @throws \RuntimeException bila tidak ada kurs sama sekali
     */
    public static function untukTanggal(string $tanggal, bool $segarkan = false): array
    {
        $tgl = date('Y-m-d', strtotime($tanggal));
        $db = DB::connection('mysql4');
        $tersimpan = self::tersedia() ? $db->table('kurs_bi_sppds')->where('tanggal', $tgl)->where('mata_uang', 'USD')->first() : null;
        if ($tersimpan && !$segarkan) {
            return self::format($tersimpan, 'tersimpan');
        }

        try {
            $hasil = self::ambilDariBi($tgl);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Kurs BI gagal diambil', ['tanggal' => $tgl, 'error' => $e->getMessage()]);
            $cadangan = $tersimpan ? self::format($tersimpan, 'tersimpan') : self::terakhirTersimpan();
            if ($cadangan) {
                return $cadangan + ['cadangan' => true, 'tanggal_diminta' => $tgl, 'alasan' => self::alasan($e)];
            }
            throw new \RuntimeException('Kurs BI tidak dapat diambil (' . self::alasan($e) . ') dan belum ada kurs tersimpan.');
        }

        if (self::tersedia()) {
            $db->table('kurs_bi_sppds')->updateOrInsert(['tanggal' => $tgl, 'mata_uang' => 'USD'], [
                'tanggal_kurs' => $hasil['tanggal_kurs'], 'kurs_jual' => $hasil['jual'], 'kurs_beli' => $hasil['beli'],
                'kurs_tengah' => $hasil['tengah'], 'sumber' => 'BI Kurs Transaksi ' . date('d/m/Y', strtotime($hasil['tanggal_kurs'])),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return ['tanggal' => $tgl] + $hasil + ['sumber' => 'bi'];
    }

    /** alasan singkat yang bisa dimengerti Keuangan/IT dari galat pengambilan kurs */
    private static function alasan(\Throwable $e): string
    {
        $m = $e->getMessage();
        if (str_contains($m, 'cURL error 60') || str_contains($m, 'cURL error 77') || stripos($m, 'SSL certificate') !== false) {
            return 'PHP di server belum punya sertifikat CA untuk memverifikasi situs BI; atur curl.cainfo dan openssl.cafile di php.ini, atau isi KURS_BI_CA_BUNDLE di .env';
        }
        if (str_contains($m, 'cURL error 56') || stripos($m, 'reset') !== false) {
            return 'BI memutus koneksi sesaat, coba refresh lagi beberapa saat';
        }
        if (str_contains($m, 'cURL error 28') || stripos($m, 'timed out') !== false) {
            return 'situs BI terlalu lama merespons';
        }
        if (str_contains($m, 'cURL error 6') || str_contains($m, 'cURL error 7')) {
            return 'server tidak dapat menjangkau situs BI (jaringan/DNS)';
        }

        return mb_substr($m, 0, 160);
    }

    /**
     * Berkas CA untuk memverifikasi situs BI: KURS_BI_CA_BUNDLE di .env; atau storage/app/cacert.pem bila PHP belum punya curl.cainfo/openssl.cafile;
     * selain itu pengaturan PHP bawaan (true). Verifikasi SSL tidak pernah dimatikan.
     */
    private static function verifikasi()
    {
        $env = (string) env('KURS_BI_CA_BUNDLE', '');
        if ($env !== '' && is_file($env)) {
            return $env;
        }
        $lokal = storage_path('app/cacert.pem');
        if (!ini_get('curl.cainfo') && !ini_get('openssl.cafile') && is_file($lokal)) {
            return $lokal;
        }

        return true;
    }

    private static function format($r, string $sumber): array
    {
        return [
            'tanggal' => (string) $r->tanggal, 'tanggal_kurs' => (string) $r->tanggal_kurs, 'mata_uang' => 'USD',
            'jual' => (float) $r->kurs_jual, 'beli' => (float) $r->kurs_beli, 'tengah' => (float) $r->kurs_tengah, 'sumber' => $sumber,
        ];
    }

    /** "18.509,08" -> 18509.08 */
    private static function angka(string $teks): float
    {
        return (float) str_replace(',', '.', str_replace('.', '', trim($teks)));
    }

    private static function nilaiHidden(string $html, string $nama): string
    {
        return preg_match('/name="' . preg_quote($nama, '/') . '"[^>]*value="([^"]*)"/', $html, $m) ? html_entity_decode($m[1]) : '';
    }

    /** baris USD pada tabel kurs: [jual, beli] atau null bila tanggal itu tidak punya data */
    private static function barisUsd(string $html): ?array
    {
        if (!preg_match('#<td[^>]*>\s*USD\s*</td>\s*<td[^>]*>[^<]*</td>\s*<td[^>]*>([^<]*)</td>\s*<td[^>]*>([^<]*)</td>#i', $html, $m)) {
            return null;
        }
        $jual = self::angka($m[1]);
        $beli = self::angka($m[2]);

        return $jual > 0 && $beli > 0 ? [$jual, $beli] : null;
    }

    /** buka halaman BI (lambat, bisa satu menit lebih) lalu cari kurs tanggal itu, mundur satu hari bila kosong */
    private static function ambilDariBi(string $tgl): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(420);
        }
        $http = Http::withOptions(['cookies' => new CookieJar(), 'verify' => self::verifikasi()])
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36', 'Accept-Language' => 'id-ID,id;q=0.9'])
            ->timeout(180)
            ->retry(3, 5000); // BI kadang memutus koneksi sesaat; coba ulang sebelum menyerah
        $awal = $http->get(self::URL)->throw()->body();
        // status form dari halaman awal dipakai di setiap percobaan: halaman hasil tanpa data (akhir pekan/libur) tidak membawa status yang sah untuk POST berikutnya
        $dasar = [
            '__VIEWSTATE' => self::nilaiHidden($awal, '__VIEWSTATE'),
            '__VIEWSTATEGENERATOR' => self::nilaiHidden($awal, '__VIEWSTATEGENERATOR'),
            '__EVENTVALIDATION' => self::nilaiHidden($awal, '__EVENTVALIDATION'),
            '__EVENTTARGET' => '',
            '__EVENTARGUMENT' => '',
            self::PREFIKS . 'btnSearch2' => 'Cari',
            self::PREFIKS . 'hidSourceID' => self::ID_TOMBOL,
        ];

        for ($i = 0; $i <= self::MAKS_MUNDUR; $i++) {
            $coba = date('Y-m-d', strtotime($tgl . ' -' . $i . ' days'));
            $form = $dasar + [self::PREFIKS . 'txtTanggal' => date('d/m/Y', strtotime($coba))];
            $html = $http->asForm()->withHeaders(['Referer' => self::URL])->post(self::URL, $form)->throw()->body();
            if ($usd = self::barisUsd($html)) {
                return ['tanggal_kurs' => $coba, 'mata_uang' => 'USD', 'jual' => $usd[0], 'beli' => $usd[1], 'tengah' => round(($usd[0] + $usd[1]) / 2, 2)];
            }
        }

        throw new \RuntimeException('BI tidak memuat kurs USD untuk ' . $tgl . ' dan ' . self::MAKS_MUNDUR . ' hari sebelumnya');
    }
}
