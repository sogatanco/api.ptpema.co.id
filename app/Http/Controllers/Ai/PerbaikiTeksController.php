<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiPengaturan;
use App\Services\Ai\AiRiwayat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Perbaikan otomatis / cek typo untuk editor surat, memakai kunci API Alischa (AiPengaturan).
 * Klien mengirim potongan teks (tiap potongan = satu simpul teks di editor, format tebal/miring dsb. dijaga klien) dan menerima
 * jumlah potongan yang SAMA berisi teks hasil perbaikan; susunan dokumen tidak pernah dikirim atau diubah oleh server.
 */
class PerbaikiTeksController extends Controller
{
    private const MAKS_POTONGAN = 600;
    private const MAKS_KARAKTER = 40000;

    private const PETUNJUK = [
        'typo' => 'Tugas: cek typo. Perbaiki HANYA kesalahan ketik dan ejaan (huruf salah/tertukar/kurang/lebih, kata terpisah atau tergabung salah, huruf kapital awal kalimat dan nama, tanda baca yang jelas keliru, spasi ganda). Jangan mengubah pilihan kata, susunan kalimat, gaya, angka, nama, singkatan, atau isi.',
        'perbaiki' => 'Tugas: perbaiki otomatis. Perbaiki ejaan sesuai PUEBI/KBBI, tanda baca, huruf kapital, dan tata bahasa agar menjadi bahasa surat dinas yang baku, formal, dan jelas. Pertahankan makna, fakta, angka, tanggal, nama orang/instansi, nomor surat, dan singkatan; jangan menambah atau membuang informasi, dan jangan memperpanjang teks tanpa perlu.',
    ];

    public function perbaiki(Request $request)
    {
        $request->validate([
            'mode' => 'required|in:typo,perbaiki',
            'potongan' => 'required|array|min:1|max:' . self::MAKS_POTONGAN,
            'potongan.*' => 'nullable|string|max:8000',
        ]);

        $kunci = AiPengaturan::kunciApi();
        if ($kunci === '') {
            return response()->json(['success' => false, 'message' => 'Alischa belum dikonfigurasi. Hubungi superuser untuk mengisi kunci API di menu Setting.'], 503);
        }

        $potongan = array_values(array_map(fn ($t) => (string) $t, (array) $request->input('potongan')));
        if (array_sum(array_map('mb_strlen', $potongan)) > self::MAKS_KARAKTER) {
            return response()->json(['success' => false, 'message' => 'Surat terlalu panjang untuk diperbaiki sekaligus. Blok sebagian teks lalu coba lagi.'], 422);
        }

        $employeId = (string) \App\Models\Employe::employeId();
        try {
            $kuota = AiRiwayat::kuota($employeId);
            if ($kuota['habis']) {
                return response()->json(['success' => false, 'message' => 'Batas pemakaian harian Alischa sudah tercapai. Dapat dipakai lagi pukul 00.00.'], 429);
            }
        } catch (\Throwable $e) {
            // kuota tidak dapat dihitung: lanjut
        }

        $sistem = "Anda adalah Alischa, penyunting bahasa Indonesia untuk surat dinas PT Pembangunan Aceh (PEMA).\n"
            . self::PETUNJUK[$request->input('mode')] . "\n"
            . "Masukan: array JSON berisi potongan teks dari satu surat; potongan yang berurutan dapat merupakan bagian dari kalimat yang sama (mis. beda format tebal/miring), jadi baca sebagai satu naskah tetapi perbaiki di potongan tempat kesalahan itu berada. Jangan memindahkan kata antarpotongan.\n"
            . "Keluaran: HANYA array JSON (tanpa pagar kode, tanpa penjelasan) dengan jumlah elemen SAMA PERSIS dan urutan yang sama. Potongan yang sudah benar atau kosong dikembalikan apa adanya. Pertahankan spasi di awal dan akhir tiap potongan, karakter tab, dan jeda baris.";

        try {
            $client = AiPengaturan::klien($kunci);
            $respons = $client->messages->create(
                model: AiPengaturan::model(),
                maxTokens: 16000,
                system: $sistem,
                messages: [['role' => 'user', 'content' => json_encode($potongan, JSON_UNESCAPED_UNICODE)]],
            );
        } catch (\Anthropic\Core\Exceptions\RateLimitException $e) {
            return response()->json(['success' => false, 'message' => 'Layanan AI sedang sibuk. Coba lagi sebentar lagi.'], 429);
        } catch (\Anthropic\Core\Exceptions\AuthenticationException $e) {
            return response()->json(['success' => false, 'message' => 'Kunci API Alischa tidak valid. Hubungi superuser.'], 502);
        } catch (\Throwable $e) {
            Log::warning('Perbaiki teks gagal', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Layanan AI tidak dapat memproses permintaan ini.'], 502);
        }

        $teks = '';
        foreach ($respons->content as $blok) {
            if (isset($blok->text)) {
                $teks .= $blok->text;
            }
        }
        $teks = trim(preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($teks)));
        $hasil = json_decode($teks, true);
        if (!is_array($hasil) || count($hasil) !== count($potongan)) {
            Log::warning('Perbaiki teks: keluaran tidak sesuai', ['diminta' => count($potongan), 'diterima' => is_array($hasil) ? count($hasil) : null]);

            return response()->json(['success' => false, 'message' => 'Alischa mengembalikan hasil yang tidak sesuai. Coba lagi.'], 502);
        }
        $hasil = array_map(fn ($t) => is_string($t) ? $t : '', array_values($hasil));

        Log::info('Perbaiki teks dipakai', ['user' => auth()->id(), 'mode' => $request->input('mode'), 'potongan' => count($potongan)]);

        return response()->json(['success' => true, 'potongan' => $hasil]);
    }
}
