<?php

namespace App\Http\Middleware;

use App\Models\LogAktivitas;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Mencatat aksi pengguna yang sudah login di api/* dan dapi/*: permintaan yang mengubah data (POST/PUT/PATCH/DELETE) dan unduhan berkas dari server.
 * Dijalankan SETELAH respons terkirim (terminate), jadi tidak menambah waktu tunggu pengguna, dan tidak pernah mengganggu permintaan.
 * Yang dicatat hanya metadata (metode, jalur, status, IP, perangkat). Isi permintaan tidak disimpan. Jalur yang diabaikan: config/aktivitas.php.
 * Buka menu dan unduhan yang dibuat di browser dicatat dari aplikasi web lewat dapi/aktivitas/catat.
 */
class CatatAktivitas
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if (!$request->is('api/*', 'dapi/*') || $request->is(...(array) config('aktivitas.abaikan', []))) {
                return;
            }
            $unduh = $this->adalahUnduhan($response);
            $mutasi = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
            if (!$mutasi && !$unduh) {
                return;
            }
            $status = $response->getStatusCode();
            // belum login atau token ditolak: bukan aktivitas pengguna
            if ($status === 401 || !LogAktivitas::tersedia() || !Auth::guard('api')->check()) {
                return;
            }

            $pola = $request->route() ? $request->route()->uri() : $request->path();
            $pola = preg_replace('#^d?api/#', '', (string) $pola);
            $segmen = explode('/', trim($request->path(), '/'));
            LogAktivitas::catat($unduh ? 'unduh' : 'aksi', $request, [
                'modul' => $segmen[1] ?? $segmen[0] ?? null,
                'deskripsi' => ($unduh ? 'Unduh berkas ' : 'Aksi ') . $request->method() . ' ' . $pola,
                'metode' => $request->method(),
                'path' => '/' . $request->path(),
                'status' => $status,
            ]);
        } catch (\Throwable $e) {
            // pencatatan tidak boleh mengganggu aplikasi
        }
    }

    private function adalahUnduhan(Response $response): bool
    {
        if ($response->getStatusCode() >= 400) {
            return false;
        }
        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            $disposisi = (string) $response->headers->get('Content-Disposition');

            return $disposisi === '' || stripos($disposisi, 'attachment') !== false || stripos($disposisi, 'filename') !== false;
        }

        return stripos((string) $response->headers->get('Content-Disposition'), 'attachment') !== false;
    }
}
