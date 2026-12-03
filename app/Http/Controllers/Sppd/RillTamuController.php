<?php

namespace App\Http\Controllers\Sppd;

use App\Http\Controllers\Controller;
use App\Models\Employe;
use App\Models\ESign\Log;
use App\Models\ESign\VerifStep;
use App\Services\Sppd\PernyataanRillService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Tanda tangan daftar rincian pengeluaran riil oleh pelaksana SPPD yang bukan karyawan (employe_id '-'):
 * tanpa akun, lewat tautan email berisi token sekali pakai (tabel hotel30_tokens dipakai bersama, dibedakan oleh jenis langkahnya).
 */
class RillTamuController extends Controller
{
    private const BERLAKU_HARI = 14;

    private function frontendUrl(): string
    {
        return rtrim(env('FRONTEND_URL', 'https://sys.pema.co.id'), '/');
    }

    private function sppd(int $idSppd)
    {
        $sppd = DB::connection('mysql4')->table('sppds')->where('id', $idSppd)
            ->first(['id', 'nomor_dokumen', 'nomor_sppd', 'employe_id', 'nama', 'jabatan', 'submitted_by']);
        abort_if(!$sppd, 404, 'SPPD tidak ditemukan.');

        return $sppd;
    }

    private function langkahPelaksana($sppd): ?VerifStep
    {
        return VerifStep::where('id_doc', $sppd->nomor_dokumen)->where('type', 'rill_pelaksana')->whereNull('status')->orderByDesc('id')->first();
    }

    private function catatLog(string $doc, string $nama, ?string $jabatan, string $aktivitas): void
    {
        try {
            $l = new Log();
            $l->employe_id = '-';
            $l->id_current_position = trim($nama . ($jabatan ? ' (' . $jabatan . ')' : ''));
            $l->id_document = $doc;
            $l->activity = $aktivitas;
            $l->save();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Token baru (yang lama untuk langkah yang sama dibatalkan) dan emailnya. */
    public static function buatDanKirim(int $idSppd, string $email): array
    {
        $self = new self();
        $sppd = $self->sppd($idSppd);
        $langkah = $self->langkahPelaksana($sppd);
        if (!$langkah) {
            return [false, 'Langkah tanda tangan pelaksana tidak ditemukan atau sudah selesai.'];
        }
        $idTujuan = (int) DB::connection('mysql4')->table('tujuan_sppds')->where('id_sppd', $idSppd)->orderBy('id')->value('id');
        $db = DB::connection('esign');
        $db->table('hotel30_tokens')->where('id_step', $langkah->id)->whereNull('dipakai_at')->delete();
        $plain = Str::random(64);
        $db->table('hotel30_tokens')->insert([
            'id_doc' => $sppd->nomor_dokumen,
            'id_step' => $langkah->id,
            'id_tujuan' => $idTujuan,
            'nama' => $sppd->nama,
            'jabatan' => $sppd->jabatan,
            'email' => $email,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays(self::BERLAKU_HARI),
            'dibuat_oleh' => (string) Employe::employeId(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $link = $self->frontendUrl() . '/sppd/rill/' . $plain;
        $nama = e($sppd->nama);
        $nomor = e($sppd->nomor_sppd ?: $sppd->nomor_dokumen);
        $html = "<p>Yth. {$nama},</p>"
            . "<p>Anda diminta menandatangani <b>Daftar Rincian Pengeluaran Riil Perjalanan Dinas</b> untuk perjalanan dinas <b>{$nomor}</b>.</p>"
            . "<p><a href=\"{$link}\" style=\"background:#1976d2;color:#fff;padding:10px 20px;text-decoration:none;border-radius:4px\">Tinjau &amp; Tandatangani</a></p>"
            . "<p>Jika tombol tidak berfungsi, salin tautan ini: {$link}</p>"
            . '<p>Tautan berlaku ' . self::BERLAKU_HARI . ' hari, bersifat pribadi, dan hanya dapat dipakai sekali.</p>';
        try {
            Mail::html($html, function ($m) use ($email, $sppd) {
                $m->to($email, $sppd->nama)->subject('Tanda Tangan Rincian Pengeluaran Riil: ' . ($sppd->nomor_sppd ?: $sppd->nomor_dokumen));
            });
            $db->table('hotel30_tokens')->where('token_hash', hash('sha256', $plain))->update(['dikirim_at' => now()]);
        } catch (\Throwable $e) {
            report($e);

            return [false, 'Permintaan dibuat tetapi email gagal dikirim. Coba kirim ulang.'];
        }
        $self->catatLog($sppd->nomor_dokumen, $sppd->nama, $sppd->jabatan, 'Permintaan tanda tangan rincian pengeluaran riil dikirim ke email pelaksana');

        return [true, 'Permintaan tanda tangan dikirim ke ' . $email];
    }

    // ---------- Pengaju / admin (login) ----------

    public function kirim(Request $request, $idSppd)
    {
        $request->validate(['email' => 'required|email|max:150']);
        $sppd = $this->sppd((int) $idSppd);
        $me = (string) Employe::employeId();
        abort_if((string) $sppd->submitted_by !== $me && !in_array('AdminSPPD', auth()->user()->roles ?? [], true), 403, 'Hanya pengaju atau AdminSPPD yang boleh mengirim ulang.');
        [$ok, $pesan] = self::buatDanKirim((int) $idSppd, $request->input('email'));

        return response()->json(['status' => $ok, 'message' => $pesan], $ok ? 200 : 422);
    }

    // ---------- Publik (token) ----------

    private function cariToken(string $plain, bool $kunci = false)
    {
        $q = DB::connection('esign')->table('hotel30_tokens as k')
            ->join('verif_steps as v', 'v.id', '=', 'k.id_step')
            ->where('v.type', 'rill_pelaksana')
            ->where('k.token_hash', hash('sha256', $plain))
            ->select('k.*');
        if ($kunci) {
            $q->lockForUpdate();
        }

        return $q->first();
    }

    public function publikInfo($token)
    {
        $t = $this->cariToken($token);
        if (!$t) {
            return response()->json(['status' => false, 'message' => 'Tautan tidak valid.'], 404);
        }
        $sppd = DB::connection('mysql4')->table('sppds')->where('nomor_dokumen', $t->id_doc)->first(['id', 'nomor_sppd']);
        $tujuan = $sppd ? DB::connection('mysql4')->table('tujuan_sppds')->where('id_sppd', $sppd->id)->orderBy('id')->pluck('detail_tujuan') : collect();

        return response()->json(['status' => true, 'data' => [
            'nama' => $t->nama,
            'jabatan' => $t->jabatan,
            'nomor' => $sppd->nomor_sppd ?? $t->id_doc,
            'tujuan' => $tujuan,
            'berkas' => $sppd ? PernyataanRillService::pathBerkas((int) $sppd->id) : null,
            'sudah_dipakai' => $t->dipakai_at !== null,
            'hasil' => $t->hasil,
            'kedaluwarsa' => $t->dipakai_at === null && now()->gt($t->expires_at),
        ]], 200);
    }

    public function publikJawab(Request $request, $token)
    {
        $request->validate(['hasil' => 'required|in:setuju,tolak', 'catatan' => 'nullable|string|max:200']);
        $setuju = $request->input('hasil') === 'setuju';
        $doc = null;
        $out = DB::connection('esign')->transaction(function () use ($request, $token, $setuju, &$doc) {
            $t = $this->cariToken($token, true);
            if (!$t) {
                return [404, 'Tautan tidak valid.'];
            }
            if ($t->dipakai_at !== null) {
                return [409, 'Tautan ini sudah dipakai.'];
            }
            if (now()->gt($t->expires_at)) {
                return [410, 'Tautan sudah kedaluwarsa. Minta pengaju mengirim ulang.'];
            }
            $langkah = VerifStep::where('id', $t->id_step)->lockForUpdate()->first();
            if (!$langkah || $langkah->status !== null) {
                return [409, 'Persetujuan ini sudah diproses.'];
            }
            $langkah->status = $setuju ? 'approve' : 'rejected';
            $langkah->ket = substr(trim(($setuju ? 'Ditandatangani' : 'Ditolak') . ' oleh ' . $t->nama . ' melalui tautan email. ' . $request->input('catatan')), 0, 250);
            $langkah->save();
            DB::connection('esign')->table('hotel30_tokens')->where('id', $t->id)->update([
                'dipakai_at' => now(), 'hasil' => $setuju ? 'setuju' : 'tolak', 'ip' => $request->ip(), 'updated_at' => now(),
            ]);
            $this->catatLog($t->id_doc, $t->nama, $t->jabatan, $setuju ? 'Rincian pengeluaran riil ditandatangani pelaksana (tautan email)' : 'Rincian pengeluaran riil ditolak pelaksana (tautan email)');
            $doc = $t->id_doc;

            return [200, $setuju ? 'Terima kasih, tanda tangan Anda tercatat.' : 'Penolakan Anda tercatat.'];
        });

        if ($out[0] === 200 && $setuju && $doc) {
            $sppd = DB::connection('mysql4')->table('sppds')->where('nomor_dokumen', $doc)->first();
            if ($sppd) {
                PernyataanRillService::stempel($sppd, ['rill_pelaksana']);
            }
        }

        return response()->json(['status' => $out[0] === 200, 'message' => $out[1]], $out[0]);
    }
}
