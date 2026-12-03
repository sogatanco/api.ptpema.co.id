<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiRiwayat;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat percakapan Agen AI milik akun yang sedang login (route role:Employee).
 * Hanya percakapan dengan user_id akun ini yang bisa dibuka; superuser melihat semua lewat AgenAiRiwayatController.
 */
class AgenAiRiwayatSayaController extends Controller
{
    /** kuota dan pemakaian Alischa saya hari ini (direset pukul 00.00) */
    public function kuota()
    {
        return response()->json(['success' => true, 'data' => AiRiwayat::kuota((string) \App\Models\Employe::employeId())]);
    }

    /** daftar percakapan saya, terbaru di atas */
    public function daftar()
    {
        if (!AiRiwayat::aktif()) {
            return response()->json(['success' => true, 'data' => ['percakapan' => [], 'halaman' => 1, 'terakhir' => 1, 'jumlah' => 0]]);
        }
        $halaman = DB::table('ai_percakapan')
            ->where('user_id', auth()->id())
            ->where('jumlah_pesan', '>', 0)
            ->orderByDesc('updated_at')
            ->paginate(30, ['id', 'judul', 'jumlah_pesan', 'created_at', 'updated_at']);

        return response()->json(['success' => true, 'data' => [
            'percakapan' => $halaman->items(),
            'halaman' => $halaman->currentPage(),
            'terakhir' => $halaman->lastPage(),
            'jumlah' => $halaman->total(),
        ]]);
    }

    /** isi satu percakapan saya, untuk dilanjutkan */
    public function tampil(int $id)
    {
        $p = AiRiwayat::aktif() ? DB::table('ai_percakapan')->where('id', $id)->where('user_id', auth()->id())->first(['id', 'judul', 'created_at', 'updated_at']) : null;
        if (!$p) {
            return response()->json(['success' => false, 'message' => 'Percakapan tidak ditemukan.'], 404);
        }
        $pesan = DB::table('ai_pesan')->where('id_percakapan', $id)->orderBy('id')->get(['id', 'peran', 'isi', 'lampiran', 'status', 'created_at'])->map(function ($m) {
            $m->lampiran = $m->lampiran ? json_decode($m->lampiran, true) : [];

            return $m;
        });

        return response()->json(['success' => true, 'data' => ['percakapan' => $p, 'pesan' => $pesan]]);
    }
}
