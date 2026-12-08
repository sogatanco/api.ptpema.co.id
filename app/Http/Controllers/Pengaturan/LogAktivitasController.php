<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Setting > Log Aktivitas (hanya role SuperAdmin): riwayat login, logout, buka menu, unduh dokumen, dan aksi pengguna beserta IP dan perangkat.
 */
class LogAktivitasController extends Controller
{
    private function saring(Request $request, bool $denganJenis = true)
    {
        $q = LogAktivitas::query();
        $dari = $request->query('dari');
        $sampai = $request->query('sampai');
        if ($dari) {
            $q->where('created_at', '>=', Carbon::parse($dari)->startOfDay());
        }
        if ($sampai) {
            $q->where('created_at', '<=', Carbon::parse($sampai)->endOfDay());
        }
        if ($request->filled('user_id')) {
            $q->where('user_id', (int) $request->query('user_id'));
        }
        if ($denganJenis && $request->filled('jenis')) {
            $q->where('jenis', (string) $request->query('jenis'));
        }
        if ($request->filled('ip')) {
            $q->where('ip', 'like', trim((string) $request->query('ip')) . '%');
        }
        if ($request->filled('device')) {
            $q->where('device_id', trim((string) $request->query('device')));
        }
        if ($request->filled('q')) {
            $kata = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $request->query('q'))) . '%';
            $q->where(fn ($w) => $w->where('deskripsi', 'like', $kata)->orWhere('path', 'like', $kata)->orWhere('nama', 'like', $kata)->orWhere('employe_id', 'like', $kata));
        }

        return $q;
    }

    public function index(Request $request)
    {
        if (!LogAktivitas::tersedia()) {
            return response()->json(['status' => true, 'data' => ['tersedia' => false, 'baris' => [], 'total' => 0, 'ringkasan' => (object) []]]);
        }
        $request->validate(['dari' => 'nullable|date', 'sampai' => 'nullable|date', 'per_halaman' => 'nullable|integer|min:10|max:200']);
        $perHalaman = (int) ($request->query('per_halaman') ?: 50);
        $hal = $this->saring($request)->orderByDesc('id')->paginate($perHalaman);
        // jumlah per jenis pada rentang yang sama (tanpa filter jenis), untuk kartu ringkasan
        $ringkasan = $this->saring($request, false)->select('jenis', DB::raw('count(*) as jumlah'))->groupBy('jenis')->pluck('jumlah', 'jenis');

        return response()->json(['status' => true, 'data' => [
            'tersedia' => true,
            'baris' => $hal->items(),
            'total' => $hal->total(),
            'halaman' => $hal->currentPage(),
            'halaman_terakhir' => $hal->lastPage(),
            'ringkasan' => $ringkasan,
        ]]);
    }

    /** pengguna yang punya catatan (90 hari terakhir) untuk pilihan filter */
    public function pengguna()
    {
        if (!LogAktivitas::tersedia()) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $data = LogAktivitas::query()->whereNotNull('user_id')->where('created_at', '>=', now()->subDays(90))
            ->select('user_id', DB::raw('max(nama) as nama'), DB::raw('max(employe_id) as employe_id'), DB::raw('count(*) as jumlah'))
            ->groupBy('user_id')->orderBy('nama')->limit(1000)->get();

        return response()->json(['status' => true, 'data' => $data]);
    }
}
