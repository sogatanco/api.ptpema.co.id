<?php

namespace App\Http\Controllers\eSign;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Employe;
use App\Models\ESign\VerifStep;
use App\Models\Structure;
use App\Models\ESign\Log;


class Logs extends Controller
{
    /**
     * Log dokumen. Trigger database menulis satu log tiap UPDATE langkah persetujuan, jadi muncul log dobel dan log palsu
     * ("Belum menyetujui/menandatangani" tanpa catatan, akibat UPDATE lain pada langkah yang masih menunggu). Di sini keduanya disaring,
     * untuk log lama maupun baru: log yang sama (orang + aktivitas) dalam 60 detik hanya ditampilkan sekali, dan log "Belum ..." tanpa
     * catatan penolakan tidak ditampilkan (penolakan sungguhan selalu memuat "dengan catatan").
     */
    public function getLogs($id_doc)
    {
        $semua = Log::where('id_document', $id_doc)->orderBy('created_at')->orderBy('id')->get();
        $nama = Employe::whereIn('employe_id', $semua->pluck('employe_id')->unique())->pluck('first_name', 'employe_id');
        $terakhir = [];
        $data = $semua->filter(function ($item) use (&$terakhir) {
            $aktivitas = trim((string) $item->activity);
            if (stripos($aktivitas, 'Belum') === 0 && stripos($aktivitas, 'catatan') === false) {
                return false;
            }
            $kunci = $item->employe_id . '|' . $aktivitas;
            $waktu = strtotime((string) $item->created_at);
            if (isset($terakhir[$kunci]) && $waktu - $terakhir[$kunci] <= 60) {
                return false;
            }
            $terakhir[$kunci] = $waktu;

            return true;
        })->values();
        foreach ($data as $item) {
            $item['first_name'] = $nama[$item->employe_id] ?? '-';
            $item['position_name'] = $item->id_current_position;
        }

        return new PostResource(true, 'data logs', $data);
    }

    public function getApproval($id_doc)
    {
        $data = VerifStep::where('id_doc', $id_doc)->get();
        foreach ($data as $item) {
            $item['first_name'] = Employe::where('employe_id', $item->id_employe)->first('first_name')->first_name;
            $item['position_name'] = $item->id_current_position;
        }
        return new PostResource(true,'data approval', $data);
    }
}
