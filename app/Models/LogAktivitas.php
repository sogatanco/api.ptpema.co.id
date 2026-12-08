<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu baris per aktivitas pengguna (login, logout, buka menu, unduh/buka dokumen, aksi simpan/ubah/hapus), dengan IP dan ID perangkat.
 * Tabel ptpemaco_apam.log_aktivitas (db/2026-12-08/log_aktivitas.sql). Pencatatan tidak boleh mengganggu aplikasi: tanpa tabelnya atau
 * bila gagal, aktivitas diabaikan. Isi permintaan (password, berkas, pesan) tidak pernah disimpan.
 */
class LogAktivitas extends Model
{
    protected $table = 'log_aktivitas';

    public $timestamps = false;

    protected $guarded = [];

    public const JENIS = ['login', 'login_gagal', 'logout', 'menu', 'unduh', 'aksi'];

    /** tabelnya sudah ada (hasil "ada" disimpan 5 menit; selama belum ada dicek ulang tiap 5 menit) */
    public static function tersedia(): bool
    {
        try {
            return Cache::remember('log_aktivitas_ada', 300, fn () => Schema::hasTable('log_aktivitas'));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * IP klien dan rantai headernya. Di belakang Cloudflare/proxy, request->ip() hanya IP proxy, jadi dipakai CF-Connecting-IP,
     * lalu X-Forwarded-For paling kiri. Rantai lengkap ikut disimpan karena header ini bisa dipalsukan bila server diakses langsung.
     *
     * @return array{0:?string,1:?string}
     */
    public static function ipKlien(Request $request): array
    {
        $cf = trim((string) $request->headers->get('CF-Connecting-IP'));
        $xff = trim((string) $request->headers->get('X-Forwarded-For'));
        $kandidat = $cf !== '' ? $cf : ($xff !== '' ? trim(explode(',', $xff)[0]) : '');
        $ip = filter_var($kandidat, FILTER_VALIDATE_IP) ? $kandidat : $request->ip();
        $rantai = trim(implode(' | ', array_filter(['cf=' . $cf, 'xff=' . $xff, 'remote=' . $request->ip()], fn ($x) => !str_ends_with($x, '='))));

        return [$ip, $rantai !== '' ? mb_substr($rantai, 0, 255) : null];
    }

    /** ID perangkat dari header X-Device-Id (dikirim aplikasi web); hanya huruf, angka, dan tanda hubung */
    public static function idPerangkat(Request $request): ?string
    {
        $id = (string) $request->headers->get('X-Device-Id');

        return preg_match('/^[A-Za-z0-9-]{8,64}$/', $id) ? $id : null;
    }

    /** nama dan ID karyawan untuk user_id (disimpan 10 menit agar tidak menambah query di setiap catatan) */
    private static function identitas(int $userId): array
    {
        try {
            return Cache::remember("aktv_identitas:$userId", 600, function () use ($userId) {
                $emp = Employe::where('user_id', $userId)->first(['employe_id', 'first_name']);
                $id = DB::table('users')->where('id', $userId)->value('employe_id') ?: ($emp->employe_id ?? null);

                return [$id ? (string) $id : null, $emp ? trim((string) $emp->first_name) : null];
            });
        } catch (\Throwable $e) {
            return [null, null];
        }
    }

    /**
     * Catat satu aktivitas. $o: user_id, jenis tambahan opsional (modul, deskripsi, metode, path, status, sesi_id, nama, employe_id, waktu).
     * Pengguna diambil dari token bila user_id tidak diberikan. Tidak pernah melempar galat.
     */
    public static function catat(string $jenis, Request $request, array $o = []): void
    {
        try {
            if (!self::tersedia() || !in_array($jenis, self::JENIS, true)) {
                return;
            }
            $userId = $o['user_id'] ?? (Auth::guard('api')->id() ?: null);
            [$empId, $nama] = $userId ? self::identitas((int) $userId) : [null, null];
            [$ip, $rantai] = self::ipKlien($request);
            $ua = (string) $request->userAgent();
            $sesi = $o['sesi_id'] ?? null;
            if ($sesi === null && $userId) {
                try {
                    $sesi = (int) Auth::guard('api')->payload()->get('sid') ?: null;
                } catch (\Throwable $e) {
                    $sesi = null;
                }
            }

            self::insert([
                'user_id' => $userId,
                'employe_id' => $o['employe_id'] ?? $empId,
                'nama' => isset($o['nama']) ? mb_substr((string) $o['nama'], 0, 120) : ($nama ? mb_substr($nama, 0, 120) : null),
                'jenis' => $jenis,
                'modul' => isset($o['modul']) ? mb_substr((string) $o['modul'], 0, 60) : null,
                'deskripsi' => isset($o['deskripsi']) ? mb_substr((string) $o['deskripsi'], 0, 255) : null,
                'metode' => isset($o['metode']) ? mb_substr((string) $o['metode'], 0, 8) : null,
                'path' => isset($o['path']) ? mb_substr((string) $o['path'], 0, 255) : null,
                'status' => $o['status'] ?? null,
                'ip' => $ip,
                'ip_rantai' => $rantai,
                'device_id' => self::idPerangkat($request),
                'perangkat' => $ua !== '' ? UserSession::namaPerangkat($ua) : null,
                'user_agent' => $ua !== '' ? mb_substr($ua, 0, 512) : null,
                'sesi_id' => $sesi,
                'created_at' => $o['waktu'] ?? now(),
            ]);
        } catch (\Throwable $e) {
            // log aktivitas tidak boleh mengganggu aplikasi
        }
    }
}
