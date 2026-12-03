<?php

namespace App\Services\Sppd;

use App\Models\ESign\VerifStep;
use App\Services\SuratTteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Daftar rincian pengeluaran riil (surat pernyataan rill) bertanda tangan digital.
 * Tanda tangan tercatat sebagai langkah approval (rill_admin = "Dibuat oleh", rill_pelaksana = "Yang melakukan perjalanan dinas");
 * PDF-nya dibuat di browser dengan kotak tanda tangan di posisi tetap (KOTAK, satuan pt, harus sama dengan pernyataanRill.js di frontend),
 * lalu server menaruh stempel TTE pada kotak langkah yang sudah disetujui dan menandatangani PDF-nya.
 */
class PernyataanRillService
{
    public const KOTAK = [
        'rill_admin' => ['x' => 60, 'y' => 622, 'w' => 195, 'h' => 64],
        'rill_pelaksana' => ['x' => 335, 'y' => 622, 'w' => 200, 'h' => 64],
    ];

    public const TIPE = ['rill_admin', 'rill_pelaksana'];

    /** path berkas surat pernyataan rill (disimpan sebagai bukti rincian jenis 'pernyataan' pada tujuan pertama) */
    public static function pathBerkas(int $idSppd): ?string
    {
        return DB::connection('mysql4')->table('realisasi_rincian as r')
            ->join('tujuan_sppds as t', 't.id', '=', 'r.id_tujuan')
            ->where('t.id_sppd', $idSppd)->where('r.jenis', 'pernyataan')->whereNotNull('r.bukti')
            ->orderBy('r.id')->value('r.bukti');
    }

    /** taruh stempel TTE untuk langkah-langkah ($tipe) yang sudah disetujui pada PDF tersimpan, lalu tandatangani PDF-nya */
    public static function stempel($sppd, array $tipe): void
    {
        try {
            $path = self::pathBerkas((int) $sppd->id);
            $disk = Storage::disk('public_sppd');
            if (!$path || !$disk->exists($path)) {
                return;
            }
            $bytes = $disk->get($path);
            if (strncmp($bytes, '%PDF-', 5) !== 0) {
                return;
            }
            $doc = (string) $sppd->nomor_dokumen;
            $terakhir = null;
            foreach ($tipe as $t) {
                $step = VerifStep::where('id_doc', $doc)->where('type', $t)->where('status', 'approve')->first();
                if (!$step || !isset(self::KOTAK[$t])) {
                    continue;
                }
                $tte = SuratTteService::find($doc, $t);
                $qr = null;
                $waktu = $step->updated_at ? $step->updated_at->format('d/m/Y H:i') : date('d/m/Y H:i');
                if ($tte) {
                    $baris = array_values(array_filter(['Ditandatangani secara elektronik', (string) $tte['name'], (string) ($tte['position'] ?? ''), 'Kode TTE: ' . $tte['code'], $waktu], fn ($x) => $x !== ''));
                    $qr = SuratTteService::verifyUrl($doc, $t);
                    $terakhir = $tte;
                } else {
                    // pelaksana bukan karyawan: disetujui lewat tautan email, tanpa kode TTE
                    $baris = ['Disetujui secara elektronik', (string) $sppd->nama, 'melalui tautan email', $waktu];
                }
                $k = self::KOTAK[$t];
                $bytes = SuratTteService::stampPdf($bytes, $baris, $k['x'], $k['y'], $k['w'], $k['h'], $qr);
            }
            if ($terakhir) {
                // pembuat = penanda tangan "Dibuat oleh" (rill_admin), dicantumkan pada alasan tanda tangan di PDF beserta jabatannya
                $pembuat = SuratTteService::find($doc, 'rill_admin');
                $dibuat = $pembuat ? trim($pembuat['name'] . ($pembuat['position'] ? ' (' . $pembuat['position'] . ')' : '')) : '';
                $bytes = SuratTteService::signPdf($bytes, $doc, $terakhir + ['paraf' => [], 'dibuat_oleh' => $dibuat], 'rill', 'Daftar Rincian Pengeluaran Riil');
            }
            $disk->put($path, $bytes);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
