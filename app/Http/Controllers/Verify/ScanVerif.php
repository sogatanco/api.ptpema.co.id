<?php

namespace App\Http\Controllers\Verify;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Resources\PostResource;
use App\Models\Verify\ListVerif;
use App\Models\Adm\ListSurat;
use App\Models\Structure;

class ScanVerif extends Controller
{
    function getDetail($id_doc, Request $request )
    {
        $d = ListVerif::where('id_doc', $id_doc)->where('type', $request->type)->first();
        if ($d) {
            $d->tte_code = \App\Services\SuratTteService::codeFor($d->id_doc, (string) $request->type);
            $content = (int) $d->jenis_doc === 1 ? \App\Services\SuratTteService::sppdContentHash($d->id_doc) : \App\Services\SuratTteService::contentHash($d->id_doc);
            $chain = $d->tte_code ? \App\Services\SuratTteService::chain($d->id_doc, $content) : null;
            $d->chain_hash = $chain['hash'] ?? null;
            $d->chain_valid = $chain['valid'] ?? null;
            $d->pdf_hash = null;
            $d->pdf_hashes = [];
            if ($d->tte_code) {
                if ((int) $d->jenis_doc === 1) {
                    $d->pdf_hashes = \App\Services\SuratTteService::storedPdfHashes($d->id_doc, (string) $request->type);
                } else {
                    $d->pdf_hash = \App\Services\SuratTteService::storedPdfHash($d->id_doc, (string) $request->type, '');
                }
            }
            if ((int) $d->jenis_doc === 1 && $d->tte_code) {
                $d->original_hash = \App\Services\SuratTteService::sppdContentHash($d->id_doc);
            }
        }
        // daftar rincian pengeluaran riil (surat pernyataan rill) bertanda tangan digital: verifikasi memakai PDF-nya sendiri
        if ($d && in_array((string) $request->type, \App\Services\Sppd\PernyataanRillService::TIPE, true)) {
            $this->lengkapiRill($d, $id_doc);
        }
        if ($d->jenis_doc==2) {
            $data=ListSurat::where('no_document',$d->id_doc)->first();
            $data['signer']=Structure::where('employe_id', $data->sign_by)->first();
            $data['tteCode']=\App\Services\SuratTteService::codeFor($d->id_doc);
            $d->original_hash=\App\Services\SuratTteService::contentHash($d->id_doc);
            $data['tglSurat']=$data->created_at;
            $data['nomorSurat']=$data->nomor_surat;
            $data['lampiran']=$data->j_lampiran;
            $data['jenisLampiran']=$data->jenis_lampiran;
            $data['isiSurat']=$data->isi_surat;
            $data['ttdBy']=$data->sign_by;
            if($data->tembusans!==null && $data->tembusans!=='' ){
                $data['tembusans']=explode(',',$data->tembusans);
            }else{
                $data['tembusans']=[];
            }
            
            if($data->file_lampiran!==null && file_exists(public_path('adm/' . $data->file_lampiran))){
                $data['fileLampiran']=base64_encode(file_get_contents(public_path('adm/' . $data->file_lampiran)));   
            }else{
                $data['fileLampiran']='';
            }
            $d->detail= $data;
        }else{
            $d->detail= [];
        }
        return new PostResource(true, 'success', $d);
    }

    /** judul, hash PDF, status tanda tangan PDF, tautan dokumen, dan kedua penanda tangan surat pernyataan rill */
    private function lengkapiRill($d, string $idDoc): void
    {
        $sppd = \App\Models\Sppd\Sppd::where('nomor_dokumen', $idDoc)->first();
        $d->jenis_name = 'Daftar Rincian Pengeluaran Riil Perjalanan Dinas';
        $d->original_hash = null;
        $d->pdf_hash = null;
        $d->pdf_hashes = [];
        $d->berkas = null;
        $d->pdf_bertanda_tangan = false;
        if ($sppd) {
            $path = \App\Services\Sppd\PernyataanRillService::pathBerkas((int) $sppd->id);
            $disk = \Illuminate\Support\Facades\Storage::disk('public_sppd');
            if ($path && $disk->exists($path)) {
                $bytes = $disk->get($path);
                $d->berkas = $path;
                $d->pdf_hashes = [['kind' => '', 'hash' => hash('sha256', $bytes)]];
                $d->pdf_bertanda_tangan = str_contains($bytes, '/ByteRange');
            }
        }
        $peran = ['rill_admin' => 'Dibuat oleh', 'rill_pelaksana' => 'Yang melakukan perjalanan dinas'];
        $d->penanda_tangan = collect($peran)->map(function ($label, $tipe) use ($idDoc, $sppd) {
            $v = ListVerif::where('id_doc', $idDoc)->where('type', $tipe)->first();
            $step = \App\Models\ESign\VerifStep::where('id_doc', $idDoc)->where('type', $tipe)->orderByDesc('id')->first();
            if (!$step) {
                return null;
            }
            $tamu = trim((string) $step->id_employe) === '-' || trim((string) $step->id_employe) === '';

            return [
                'peran' => $label,
                'nama' => $tamu ? (string) ($sppd->nama ?? '') : (string) ($v->employe_name ?? ''),
                'jabatan' => (string) $step->id_current_position,
                'status' => $step->status,
                'kode' => $step->status === 'approve' ? \App\Services\SuratTteService::codeFor($idDoc, $tipe) : null,
                'waktu' => $step->status ? (string) $step->updated_at : null,
                'via' => $tamu ? 'tautan email' : 'akun',
            ];
        })->filter()->values()->all();
    }
}
