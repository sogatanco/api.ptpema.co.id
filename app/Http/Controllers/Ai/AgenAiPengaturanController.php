<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiPengaturan;
use Illuminate\Http\Request;

/**
 * Pengaturan Agen AI untuk superuser: kunci API Anthropic, model, dan tingkat usaha.
 * Kunci utuh tidak pernah dikembalikan; respons hanya memuat status dan empat karakter terakhirnya.
 */
class AgenAiPengaturanController extends Controller
{
    private function gambaran(): array
    {
        return [
            'tabel_ada' => AiPengaturan::tabelAda(),
            'kunci_ada' => AiPengaturan::kunciApi() !== '',
            'kunci_akhir' => AiPengaturan::petaKunci(),
            'sumber_kunci' => AiPengaturan::sumberKunci(),
            'model' => AiPengaturan::model(),
            'effort' => AiPengaturan::effort(),
            'daftar_model' => collect(AiPengaturan::MODEL_DIDUKUNG)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values()->all(),
            'daftar_effort' => AiPengaturan::EFFORT,
            'batas_pesan_harian' => AiPengaturan::batasPesan(),
            'batas_token_harian' => AiPengaturan::batasToken(),
        ];
    }

    public function tampil()
    {
        return response()->json(['success' => true, 'data' => $this->gambaran()]);
    }

    public function simpan(Request $request)
    {
        if (!AiPengaturan::tabelAda()) {
            return response()->json(['success' => false, 'message' => 'Tabel ai_pengaturan belum ada: jalankan db/2026-12-02/ai_pengaturan.sql terlebih dulu.'], 422);
        }
        $request->validate([
            // kunci kosong = tidak mengubah kunci yang tersimpan
            'kunci_api' => ['nullable', 'string', 'min:20', 'max:300', 'regex:/^sk-ant-[A-Za-z0-9_\-]+$/'],
            'model' => 'required|in:' . implode(',', array_keys(AiPengaturan::MODEL_DIDUKUNG)),
            'effort' => 'nullable|in:' . implode(',', AiPengaturan::EFFORT),
            'batas_pesan_harian' => 'nullable|integer|min:0|max:100000',
            'batas_token_harian' => 'nullable|integer|min:0|max:1000000000',
        ], [
            'kunci_api.regex' => 'Format kunci API tidak dikenali (harus diawali "sk-ant-").',
        ]);

        $oleh = (string) (auth()->user()->employe_id ?? auth()->id());
        if ($request->filled('kunci_api')) {
            AiPengaturan::simpanKunci(trim((string) $request->input('kunci_api')), $oleh);
        }
        AiPengaturan::simpan('model', (string) $request->input('model'), $oleh);
        AiPengaturan::simpan('effort', $request->filled('effort') ? (string) $request->input('effort') : null, $oleh);
        // batas harian per karyawan: 0 = tanpa batas; kolom dikosongkan = kembali ke nilai bawaan (.env)
        foreach (['batas_pesan_harian', 'batas_token_harian'] as $kunciBatas) {
            if ($request->has($kunciBatas)) {
                AiPengaturan::simpan($kunciBatas, $request->filled($kunciBatas) ? (string) (int) $request->input($kunciBatas) : null, $oleh);
            }
        }

        return response()->json(['success' => true, 'message' => 'Pengaturan Agen AI disimpan.', 'data' => $this->gambaran()]);
    }

    public function hapusKunci()
    {
        if (AiPengaturan::tabelAda()) {
            AiPengaturan::simpanKunci(null, (string) (auth()->user()->employe_id ?? auth()->id()));
        }

        return response()->json(['success' => true, 'message' => 'Kunci API dihapus dari database.', 'data' => $this->gambaran()]);
    }

    /** uji koneksi: satu permintaan kecil (maks. 16 token) memakai kunci dan model yang tersimpan */
    public function uji()
    {
        $kunci = AiPengaturan::kunciApi();
        if ($kunci === '') {
            return response()->json(['success' => false, 'message' => 'Kunci API belum diisi.'], 422);
        }
        try {
            $client = AiPengaturan::klien($kunci);
            $client->messages->create(
                model: AiPengaturan::model(),
                maxTokens: 16,
                messages: [['role' => 'user', 'content' => 'Balas dengan satu kata: siap']],
            );
        } catch (\Anthropic\Core\Exceptions\AuthenticationException $e) {
            return response()->json(['success' => false, 'message' => 'Kunci API ditolak oleh Anthropic. Periksa kembali kuncinya.'], 422);
        } catch (\Anthropic\Core\Exceptions\APIStatusException $e) {
            return response()->json(['success' => false, 'message' => 'Anthropic menolak permintaan uji (kode ' . $e->getCode() . ').'], 422);
        } catch (\Throwable $e) {
            // rinci penyebab (mis. sertifikat SSL atau jaringan) untuk superuser; tidak memuat kunci
            $sebab = $e->getPrevious()?->getMessage() ?? $e->getMessage();
            $sebab = trim(preg_replace('/\s*\(see https?:\/\/\S+\)|for https?:\/\/\S+/', '', (string) $sebab));

            return response()->json(['success' => false, 'message' => 'Tidak dapat menghubungi layanan AI dari server' . ($sebab !== '' ? ': ' . mb_substr($sebab, 0, 200) : '.')], 502);
        }

        return response()->json(['success' => true, 'message' => 'Koneksi berhasil: kunci dan model dapat dipakai.']);
    }
}
