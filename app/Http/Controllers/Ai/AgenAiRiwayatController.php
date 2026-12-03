<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiRiwayat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pemakaian dan riwayat percakapan Agen AI per karyawan, hanya untuk superuser (route role:SuperAdmin).
 * Membuka isi percakapan seseorang dicatat di log server (siapa membuka percakapan siapa) untuk akuntabilitas.
 */
class AgenAiRiwayatController extends Controller
{
    private function periode(Request $request): array
    {
        $valid = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
        $dari = $valid($request->query('dari')) ? $request->query('dari') : date('Y-m-01');
        $sampai = $valid($request->query('sampai')) ? $request->query('sampai') : date('Y-m-d');
        if ($sampai < $dari) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [$dari, $sampai];
    }

    private function belumAktif()
    {
        return response()->json(['success' => false, 'message' => 'Tabel riwayat belum ada: jalankan db/2026-12-02/ai_riwayat.sql terlebih dulu.'], 422);
    }

    /** nama dan jabatan karyawan: [employe_id => ['nama' => ..., 'jabatan' => ...]] */
    private function identitas(array $idKaryawan): array
    {
        if ($idKaryawan === []) {
            return [];
        }
        $nama = DB::table('employees')->whereIn('employe_id', $idKaryawan)->pluck('first_name', 'employe_id');
        $jabatan = DB::table('struktur_lengkap_oke')->whereIn('employe_id', $idKaryawan)->pluck('position_name', 'employe_id');
        $hasil = [];
        foreach ($idKaryawan as $id) {
            $hasil[$id] = ['nama' => $nama[$id] ?? $id, 'jabatan' => $jabatan[$id] ?? null];
        }

        return $hasil;
    }

    /** pemakaian per karyawan pada periode: percakapan, pertanyaan, token, dan perkiraan biaya */
    public function ringkasan(Request $request)
    {
        if (!AiRiwayat::aktif()) {
            return $this->belumAktif();
        }
        [$dari, $sampai] = $this->periode($request);

        $baris = DB::table('ai_pesan as m')
            ->join('ai_percakapan as p', 'p.id', '=', 'm.id_percakapan')
            ->whereBetween('m.created_at', [$dari . ' 00:00:00', $sampai . ' 23:59:59'])
            ->groupBy('p.employe_id', 'm.model')
            ->selectRaw("p.employe_id, m.model, COUNT(DISTINCT p.id) as percakapan, SUM(m.peran = 'user') as pertanyaan, COALESCE(SUM(m.token_masuk), 0) as masuk, COALESCE(SUM(m.token_keluar), 0) as keluar, MAX(m.created_at) as terakhir")
            ->get();

        $perKaryawan = [];
        foreach ($baris as $b) {
            $k = &$perKaryawan[$b->employe_id];
            $k = $k ?? ['employe_id' => $b->employe_id, 'percakapan' => 0, 'pertanyaan' => 0, 'token_masuk' => 0, 'token_keluar' => 0, 'biaya_usd' => 0.0, 'terakhir' => null];
            // percakapan dihitung ulang di bawah (satu percakapan bisa muncul di dua baris: pesan pengguna tanpa model dan jawaban dengan model)
            $k['pertanyaan'] += (int) $b->pertanyaan;
            $k['token_masuk'] += (int) $b->masuk;
            $k['token_keluar'] += (int) $b->keluar;
            $k['biaya_usd'] += AiRiwayat::biaya($b->model, (int) $b->masuk, (int) $b->keluar);
            $k['terakhir'] = max((string) $k['terakhir'], (string) $b->terakhir);
            unset($k);
        }
        $jumlahPercakapan = DB::table('ai_pesan as m')
            ->join('ai_percakapan as p', 'p.id', '=', 'm.id_percakapan')
            ->whereBetween('m.created_at', [$dari . ' 00:00:00', $sampai . ' 23:59:59'])
            ->groupBy('p.employe_id')
            ->selectRaw('p.employe_id, COUNT(DISTINCT p.id) as jumlah')
            ->pluck('jumlah', 'employe_id');

        $identitas = $this->identitas(array_keys($perKaryawan));
        $daftar = collect($perKaryawan)->map(function ($k) use ($identitas, $jumlahPercakapan) {
            $k['percakapan'] = (int) ($jumlahPercakapan[$k['employe_id']] ?? 0);
            $k['biaya_usd'] = round($k['biaya_usd'], 4);

            return $k + ['nama' => $identitas[$k['employe_id']]['nama'], 'jabatan' => $identitas[$k['employe_id']]['jabatan']];
        })->sortByDesc(fn ($k) => $k['token_masuk'] + $k['token_keluar'])->values();

        return response()->json(['success' => true, 'data' => [
            'dari' => $dari,
            'sampai' => $sampai,
            'total' => [
                'karyawan' => $daftar->count(),
                'percakapan' => (int) $daftar->sum('percakapan'),
                'pertanyaan' => (int) $daftar->sum('pertanyaan'),
                'token_masuk' => (int) $daftar->sum('token_masuk'),
                'token_keluar' => (int) $daftar->sum('token_keluar'),
                'biaya_usd' => round((float) $daftar->sum('biaya_usd'), 4),
            ],
            'karyawan' => $daftar,
        ]]);
    }

    /** daftar percakapan satu karyawan pada periode (terbaru di atas) */
    public function percakapanKaryawan(Request $request, string $employeId)
    {
        if (!AiRiwayat::aktif()) {
            return $this->belumAktif();
        }
        [$dari, $sampai] = $this->periode($request);
        $halaman = DB::table('ai_percakapan')
            ->where('employe_id', $employeId)
            ->whereBetween('updated_at', [$dari . ' 00:00:00', $sampai . ' 23:59:59'])
            ->orderByDesc('updated_at')
            ->paginate(20, ['id', 'judul', 'jumlah_pesan', 'token_masuk', 'token_keluar', 'created_at', 'updated_at']);
        $identitas = $this->identitas([$employeId]);

        return response()->json(['success' => true, 'data' => [
            'karyawan' => ['employe_id' => $employeId] + $identitas[$employeId],
            'percakapan' => $halaman->items(),
            'halaman' => $halaman->currentPage(),
            'terakhir' => $halaman->lastPage(),
            'jumlah' => $halaman->total(),
        ]]);
    }

    /** isi satu percakapan (dicatat di log server siapa yang membukanya) */
    public function percakapan(int $id)
    {
        if (!AiRiwayat::aktif()) {
            return $this->belumAktif();
        }
        $p = DB::table('ai_percakapan')->where('id', $id)->first();
        if (!$p) {
            return response()->json(['success' => false, 'message' => 'Percakapan tidak ditemukan.'], 404);
        }
        $pesan = DB::table('ai_pesan')->where('id_percakapan', $id)->orderBy('id')->get()->map(function ($m) {
            $m->lampiran = $m->lampiran ? json_decode($m->lampiran, true) : [];

            return $m;
        });
        Log::info('Riwayat Agen AI dibuka superuser', ['pembuka' => auth()->id(), 'percakapan' => $id, 'pemilik' => $p->employe_id]);
        $identitas = $this->identitas([$p->employe_id]);

        return response()->json(['success' => true, 'data' => [
            'percakapan' => $p,
            'karyawan' => ['employe_id' => $p->employe_id] + $identitas[$p->employe_id],
            'pesan' => $pesan,
        ]]);
    }
}
