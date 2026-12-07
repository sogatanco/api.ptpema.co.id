<?php

namespace App\Services\Sppd;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uang muka SPPD luar negeri (skrip db/2026-12-07/sppd_luar_negeri.sql).
 *  - Admin memilih negara tujuan di form pengajuan (tujuan_sppds.id_negara); tarif uang harian dalam USD per negara (negara_sppds)
 *    menurut Tabel Satuan Biaya Uang Harian Perjalanan Dinas Luar Negeri (PD PEMA 002-20240801).
 *  - Uang harian USD mencakup uang makan, uang saku, transport lokal, dan biaya lain selain tiket dan hotel; hotel dihitung seperti SPPD luar provinsi
 *    (rate rupiah per malam menurut golongan). Uang muka dibayar 100% sekaligus (tanpa termin); selisihnya disesuaikan saat realisasi.
 *  - Nilai rupiah memakai kurs tengah BI ((kurs jual + kurs beli) / 2) pada tanggal voucher yang diset Keuangan (lihat KursBi).
 *    Selama voucher belum diunduh Keuangan, hanya nilai USD yang ditampilkan (rupiah 0, kurs null).
 */
class LuarNegeri
{
    /** golongan_sppds.id -> kolom tarif: Direksi/Komisaris dan Golongan 1; Manajer/Komite dan Golongan 2; selebihnya (Supervisor ke bawah, Golongan 3) tarif Staf */
    public const KOLOM_GOLONGAN = [1 => 'usd_direksi', 2 => 'usd_manajer', 3 => 'usd_staf', 4 => 'usd_staf', 5 => 'usd_staf', 6 => 'usd_direksi', 7 => 'usd_manajer', 8 => 'usd_staf'];

    private static array $cacheNegara = [];

    /** tabel negara_sppds dan kolom tujuan_sppds.id_negara sudah ada di database */
    public static function tersedia(): bool
    {
        return Cache::remember('luar_negeri_tersedia', 300, fn () => Schema::connection('mysql4')->hasTable('negara_sppds')
            && Schema::connection('mysql4')->hasColumn('tujuan_sppds', 'id_negara'));
    }

    /** daftar negara dikelompokkan per benua (untuk pilihan di form pengajuan) */
    public static function daftarPerBenua(): array
    {
        if (!self::tersedia()) {
            return [];
        }
        $baris = DB::connection('mysql4')->table('negara_sppds')->orderBy('urut')->get(['id', 'benua', 'negara', 'usd_direksi', 'usd_manajer', 'usd_staf']);

        return $baris->map(fn ($n) => [
            'id' => (int) $n->id, 'benua' => $n->benua, 'negara' => $n->negara,
            'usd_direksi' => (float) $n->usd_direksi, 'usd_manajer' => (float) $n->usd_manajer, 'usd_staf' => (float) $n->usd_staf,
        ])->values()->all();
    }

    /** baris negara_sppds untuk tujuan ini (berdasar tujuan_sppds.id_negara); null untuk tujuan dalam negeri */
    public static function negaraTujuan($t): ?object
    {
        $id = (int) ($t->id ?? 0);
        if (!$id || !self::tersedia()) {
            return null;
        }
        if (!array_key_exists($id, self::$cacheNegara)) {
            $db = DB::connection('mysql4');
            $idNegara = $db->table('tujuan_sppds')->where('id', $id)->value('id_negara');
            self::$cacheNegara[$id] = $idNegara ? ($db->table('negara_sppds')->where('id', $idNegara)->first() ?: null) : null;
        }

        return self::$cacheNegara[$id];
    }

    /** tarif USD per hari negara itu bagi golongan pelaksana SPPD */
    public static function tarifUsd(object $negara, ?int $idGolongan): float
    {
        $kolom = self::KOLOM_GOLONGAN[(int) $idGolongan] ?? 'usd_staf';

        return (float) $negara->{$kolom};
    }

    /** rate hotel per malam menurut golongan pelaksana pada kategori Luar Provinsi (hotel luar negeri dihitung seperti SPPD luar provinsi) */
    private static function rateHotelLuarProvinsi($t): float
    {
        $db = DB::connection('mysql4');
        $sppd = $db->table('sppds')->where('id', (int) ($t->id_sppd ?? 0))->first(['golongan_rate', 'ketetapan']);
        $idKategori = $db->table('categori_sppds')->where('categori_sppd', 'Luar Provinsi')->value('id');
        if (!$sppd || !$idKategori) {
            return 0.0;
        }

        return (float) $db->table('master_biaya')->where('ketetapan', $sppd->ketetapan)->where('id_category', $idKategori)->where('id', $sppd->golongan_rate)->value('hotel');
    }

    /**
     * Rincian uang muka bentuk yang sama dengan UangMuka::rincian (komponen, termin, total) ditambah blok `luar_negeri`.
     *  - uang harian (USD, hari berbobot) mencakup uang makan, uang saku, transport lokal, dan biaya lain selain tiket dan hotel;
     *  - hotel dihitung seperti SPPD luar provinsi (rate rupiah per malam menurut golongan, aturan hotel admin / tidak menginap / sharing sama);
     *  - dibayar 100% sekaligus tanpa termin.
     *
     * @param object $t baris view hitungan_biaya (atau turunannya untuk extend)
     */
    public static function rincian($t, object $negara, float $tiket = 0): array
    {
        $idGolongan = DB::connection('mysql4')->table('sppds')->where('id', (int) ($t->id_sppd ?? 0))->value('golongan_rate');
        $tarif = self::tarifUsd($negara, $idGolongan ? (int) $idGolongan : null);
        $hari = max((int) $t->jumlah_hari, 1);
        // hari berbobot seperti uang makan dalam negeri: hari berangkat dan hari tiba dihitung sebagian sesuai jam (mis. 70%), hari lain penuh
        $rateBerangkat = (float) ($t->rate_wb ?? 1);
        $rateTiba = (float) ($t->rate_wt ?? 1);
        $hariHitung = (float) ($t->rate_hitung_hari ?? 0) > 0 ? (float) $t->rate_hitung_hari : (float) $hari;
        $usd = round($tarif * $hariHitung, 2);
        // kurs hanya yang diverifikasi Keuangan: tanggal voucher terakhir yang mereka set pada SPPD ini. Sebelum itu tidak ada rupiah dari USD:
        // dokumen dan layar menampilkan dolar dengan keterangan "belum ada rate yang diverifikasi oleh tim keuangan"
        $kurs = KursBi::untukSppd((int) ($t->id_sppd ?? 0));
        $tengah = $kurs ? (float) $kurs['tengah'] : 0.0;
        $rupiahUsd = round($usd * $tengah, 2);

        // bagian rupiah: hanya hotel (rate luar provinsi). Komponen lain nol karena sudah tercakup uang harian USD; BBM juga tercakup
        $malam = max($hari - 1, 0) + (int) ($t->malam_tambahan ?? 0);
        $porsiHotel = ($t->p_hotel ?? null) === null ? 100.0 : (float) $t->p_hotel;
        $rateHotel = ($t->share_with ?? null) === null ? self::rateHotelLuarProvinsi($t) : 0.0;
        $dasar = clone $t;
        foreach (['rate_um', 'rate_us', 'rate_tr', 'fix_um', 'fix_us', 'fix_tl', 'bbm'] as $k) {
            $dasar->{$k} = 0;
        }
        $dasar->rate_hotel = $rateHotel;
        $dasar->fix_hotel = $rateHotel * $malam * $porsiHotel / 100;
        $base = UangMuka::hitung($dasar, $tiket, true);
        $hotel = array_values(array_filter($base['komponen'], fn ($k) => $k['kode'] === 'hotel'));
        $rupiahLain = round((float) ($hotel[0]['jumlah'] ?? 0), 2);

        $uangHarian = [
            'kode' => 'uang_harian', 'nama' => 'Uang harian', 'dasar' => $rupiahUsd, 'rate' => $tarif, 'porsi' => 100.0,
            'qty' => $hariHitung, 'satuan' => 'hari', 'persen' => 100, 'jumlah' => $rupiahUsd, 'mata_uang' => 'USD', 'usd' => $usd,
            'catatan' => $negara->negara . ': USD ' . number_format($tarif, 2, ',', '.') . ' x ' . rtrim(rtrim(number_format($hariHitung, 2, ',', '.'), '0'), ',') . ' hari (berangkat ' . round($rateBerangkat * 100) . '%, tiba ' . round($rateTiba * 100) . '%) = USD ' . number_format($usd, 2, ',', '.') . '; mencakup uang makan, uang saku, transport lokal, dan biaya lain selain tiket dan hotel',
        ];
        $komponen = array_merge([$uangHarian], $hotel);
        $total = round($rupiahUsd + $rupiahLain, 2);
        $pecah = fn ($k) => array_intersect_key($k, array_flip(['kode', 'nama', 'rate', 'qty', 'satuan', 'porsi', 'persen', 'jumlah', 'usd', 'mata_uang']));
        // satu pembayaran 100%; jumlah rupiah dari USD dihitung ulang dengan kurs tanggal voucher saat voucher diunduh Keuangan
        $termin = array_merge($base['termin'][0], [
            'id' => 0, 'no' => 1, 'jumlah' => $total, 'usd' => $usd, 'keterangan' => 'Uang muka 100% (luar negeri)',
            'komponen' => array_map($pecah, array_merge([$uangHarian], array_filter($base['termin'][0]['komponen'], fn ($k) => $k['kode'] === 'hotel'))),
        ]);

        return array_merge($base, [
            'komponen' => $komponen,
            'total' => $total,
            'termin_aktif' => false,
            'termin' => [$termin],
            'luar_negeri' => [
                'id_negara' => (int) $negara->id, 'negara' => $negara->negara, 'benua' => $negara->benua,
                'mata_uang' => 'USD', 'tarif_usd' => $tarif, 'hari' => $hariHitung, 'hari_kalender' => $hari,
                'rate_berangkat' => $rateBerangkat, 'rate_tiba' => $rateTiba, 'usd_total' => $usd,
                // kurs terverifikasi (voucher yang sudah diunduh Keuangan); null bila belum ada
                'kurs' => $kurs ? [
                    'jual' => (float) $kurs['jual'], 'beli' => (float) $kurs['beli'], 'tengah' => $tengah,
                    'tanggal' => $kurs['tanggal'], 'tanggal_kurs' => $kurs['tanggal_kurs'], 'final' => true,
                ] : null,
                'rupiah' => $rupiahUsd,
                // bagian rupiah di luar USD (hotel rate luar provinsi): tidak bergantung pada kurs
                'rupiah_lain' => $rupiahLain,
            ],
        ]);
    }
}
