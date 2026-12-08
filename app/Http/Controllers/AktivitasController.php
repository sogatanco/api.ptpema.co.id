<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Menerima aktivitas yang terjadi di browser: buka menu dan unduh/buka dokumen (yang dibuat atau dibuka langsung di browser tidak melewati server).
 * Dikirim berkelompok oleh aplikasi web; IP, perangkat, dan pengguna ditambahkan di sini dari permintaannya, bukan dari isi kiriman.
 */
class AktivitasController extends Controller
{
    public function catat(Request $request)
    {
        $d = $request->validate([
            'events' => 'required|array|min:1|max:30',
            'events.*.jenis' => 'required|in:menu,unduh',
            'events.*.judul' => 'nullable|string|max:200',
            'events.*.path' => 'nullable|string|max:255',
            'events.*.waktu' => 'nullable|date',
        ]);
        $sekarang = now();
        foreach ($d['events'] as $e) {
            // waktu dari browser hanya dipakai bila wajar (satu hari terakhir, tidak di masa depan); selain itu waktu server
            $waktu = $sekarang;
            if (!empty($e['waktu'])) {
                $w = Carbon::parse($e['waktu'])->setTimezone(config('app.timezone'));
                if ($w->lte($sekarang) && $w->gte($sekarang->copy()->subDay())) {
                    $waktu = $w;
                }
            }
            // buang query dan hash dari jalur (bisa memuat token tautan)
            $path = isset($e['path']) ? preg_replace('/[?#].*$/', '', (string) $e['path']) : null;
            $segmen = $path ? explode('/', trim($path, '/')) : [];
            LogAktivitas::catat($e['jenis'], $request, [
                'modul' => $segmen[0] ?? null,
                'deskripsi' => $e['judul'] ?? null,
                'metode' => 'GET',
                'path' => $path,
                'waktu' => $waktu,
            ]);
        }

        return response()->json(['status' => true]);
    }
}
