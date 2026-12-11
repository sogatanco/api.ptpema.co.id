<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Inven\Asset;
use App\Models\Inven\assetCat;
use App\Models\Inven\AssetChild;
use App\Models\Inven\AssetLog;
use App\Models\Inven\AssetServis;
use App\Models\Employe;
use App\Http\Resources\PostResource;
use App\Models\Structure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Notification\NotificationController;
use App\Services\Notifikasi\Peristiwa;

class InvController extends Controller
{

    function index()
    {
        // yang terakhir diinput di paling atas
        $data = Asset::orderByDesc('id')->get();
        $this->withDetails($data);
        return new PostResource(true, 'data asset', $data);
    }

    function show($id)
    {
        $d = Asset::where('id', $id)->first();
        if (!$d) {
            return response()->json(['success' => false, 'message' => 'Asset tidak ditemukan', 'data' => null], 404);
        }
        $this->withDetails(collect([$d]));
        $d->denah_posisi = InvTambahanController::posisiAset($d->id);
        $d->file_image=$this->convertImageToBase64(public_path('inven'. $d->file));
        return new PostResource(true, 'data asset', $d);
    }

    // Looks up children, categories and responsible employees once for all rows
    // (struktur_lengkap_oke per row took ~2 minutes for the full list)
    private function withDetails($assets)
    {
        $children = AssetChild::whereIn('id_parent', $assets->pluck('id'))->get()->groupBy('id_parent');
        $cats = assetCat::get()->keyBy('code');
        $people = $this->people($assets->pluck('responsible')->merge($children->flatten()->pluck('responsible')));

        foreach ($assets as $d) {
            $cat = $cats->get($d->type);
            $d->responsible_list = $this->responsibleList($d->responsible, $people);
            $d->type_name = $cat->name ?? null;
            $child = $children->get($d->id, collect())->values();
            foreach ($child as $c) {
                $c->res_list = $c->responsible !== NULL ? $this->responsibleList($c->responsible, $people) : [];
            }
            $d->child = $child;
            if (($d->lokasi_tipe ?? 'kantor') === 'orang') {
                // melekat pada orang: lokasi = pemegang tiap unit (bukan teks tetap)
                $pemegang = $child->flatMap(fn ($c) => collect($c->res_list)->filter()->pluck('first_name'))->unique()->values();
                $d->location = $pemegang->isNotEmpty() ? $pemegang->implode(', ') : $d->location;
            }
            $d->amount = count($child);
            $d->price = $d->amount * $d->price;
            // harga beli - (umur aset x persentase penyusutan pertahun x harga beli), tidak kurang dari 0
            $d->current = max(0, round($d->price - ($this->getAnnual($d->acquisition) * ($cat->depreciation ?? 0) / 100 * $d->price), 0));
            $d->old = $this->getUmur($d->acquisition, date("Y-m-d"));
        }

        return $assets;
    }

    // responsible is stored as "//id1//,//id2//"
    private function people($responsibles)
    {
        $ids = $responsibles->filter()->flatMap(fn ($r) => explode(',', str_replace('//', '', $r)))->unique()->values();

        return Structure::whereIn('employe_id', $ids)->get()->unique('employe_id')->keyBy('employe_id');
    }

    private function responsibleList($responsible, $people)
    {
        return array_map(fn ($m) => $people->get(str_replace('//', '', $m)), explode(',', (string) $responsible));
    }

    function getUmur($start, $end)
    {
        $umur = (new \DateTime($start))->diff(new \DateTime($end));
        if ($umur->y === 0 && $umur->m === 0) {
            return $umur->d . ' day';
        } else if ($umur->y === 0) {
            return $umur->m . ' month ' . $umur->d . ' day';
        } else {
            return $umur->y . ' year ' . $umur->m . ' month';
        }
    }

    function getAnnual($when)
    {
        $umur = strtotime(date("Y-m-d")) - strtotime($when);
        return $umur / (365 * 60 * 60 * 24);
    }

    private function invalid($validator)
    {
        return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'data' => $validator->errors()], 422);
    }

    function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'type' => 'required|exists:asset_cats,code',
            'price' => 'required|integer|min:0',
            'vendor' => 'nullable|string|max:255',
            'acquisition' => 'required|date|before_or_equal:today',
            'punya_child' => 'nullable|boolean',
            'amount' => 'required_if:punya_child,true,1|nullable|integer|min:1|max:999',
            'file' => 'required|string',
            'lokasi_tipe' => 'nullable|in:kantor,orang',
            'location' => 'required_unless:lokasi_tipe,orang|nullable|string|max:255',
            'denah' => 'nullable|array',
            'denah.id_denah' => 'required_with:denah|integer|exists:asset_denah,id',
            'denah.x' => 'required_with:denah|numeric|between:0,100',
            'denah.y' => 'required_with:denah|numeric|between:0,100',
            'denah.catatan' => 'nullable|string|max:255',
            'responsible' => 'required|string|max:255',
        ], [], ['name' => 'nama', 'type' => 'jenis', 'price' => 'harga beli', 'acquisition' => 'tanggal perolehan', 'amount' => 'jumlah', 'file' => 'gambar', 'location' => 'lokasi', 'responsible' => 'penanggung jawab']);
        if ($validator->fails()) {
            return $this->invalid($validator);
        }
        // true = barang berjumlah banyak dengan nomor turunan (mis. kursi); false = satu barang tanpa turunan
        $punyaChild = $request->has('punya_child') ? $request->boolean('punya_child') : (int) $request->amount > 1;
        $jumlah = $punyaChild ? max(1, (int) $request->amount) : 1;
        $dataImage = explode(',', $request->file);
        $image = base64_decode($dataImage[1] ?? '', true);
        if (!$image || !@getimagesizefromstring($image)) {
            return response()->json(['success' => false, 'message' => 'Gambar tidak valid'], 422);
        }
        $image_name = '/' . time() . '_' . $request->type . '.png';
        if (!Storage::disk('public_inven')->put($image_name, $image)) {
            return new PostResource(false, 'Gambar gagal disimpan', []);
        }

        $db = DB::transaction(function () use ($request, $image_name, $punyaChild, $jumlah) {
            // Lock the category row so two saves at once can't take the same number (a trigger bumps last_number on insert)
            $cat = assetCat::where('code', $request->type)->lockForUpdate()->first();
            $db = new Asset();
            $d = strtotime($request->acquisition);
            $db->asset_number = sprintf("%03d", $cat->last_number + 1) . '-PEMA-' . $request->type . '-' . $this->numberToRoman(date('m', $d)) . '-' . date('Y', $d);
            $db->name = $request->name;
            $db->type = $request->type;
            $db->price = $request->price;
            $db->vendor = $request->vendor;
            $db->acquisition = date('Y-m-d', $d);
            $db->file = $image_name;
            $db->lokasi_tipe = $request->input('lokasi_tipe', 'kantor');
            $db->location = $db->lokasi_tipe === 'orang' ? 'Melekat pada penanggung jawab' : $request->location;
            $db->responsible = $request->responsible;
            $db->has_child = $punyaChild ? 1 : 0;
            $db->save();

            if ($punyaChild) {
                $numb = explode('-PEMA-', $db->asset_number);
                for ($i = 1; $i <= $jumlah; $i++) {
                    AssetChild::create(['asset_number' => $numb[0] . '-' . sprintf("%03d", $i) . '-PEMA-' . $numb[1], 'responsible' => $request->responsible, 'id_parent' => $db->id,]);
                }
            } else {
                // tanpa nomor turunan: satu unit bernomor sama dengan induknya (seperti data lama)
                AssetChild::create(['asset_number' => $db->asset_number, 'responsible' => $request->responsible, 'id_parent' => $db->id]);
            }
            $this->log($db->id, 'Add new Asset data');
            // lokasi di kantor + posisi dipilih pada form: langsung ditandai di denah
            if ($db->lokasi_tipe === 'kantor' && $request->filled('denah.id_denah')) {
                InvTambahanController::pasangPosisi($db->id, (int) $request->input('denah.id_denah'), (float) $request->input('denah.x'), (float) $request->input('denah.y'), $request->input('denah.catatan'));
                $this->log($db->id, 'Menandai posisi di denah kantor');
            }

            return $db;
        });

        return new PostResource(true, 'Asset ' . $db->asset_number . ' berhasil disimpan', $db->acquisition);
    }

    private function log($idAsset, $activity)
    {
        $l = new AssetLog();
        $l->id_asset = $idAsset;
        $l->id_employee = Employe::employeId();
        $l->activity = $activity;
        $l->save();
    }

    function updateAsset(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:assets,id',
            'name' => 'required|string|max:255',
            'price' => 'required|integer|min:0',
            'vendor' => 'nullable|string|max:255',
            'acquisition' => 'required|date|before_or_equal:today',
            'lokasi_tipe' => 'nullable|in:kantor,orang',
            'location' => 'required_unless:lokasi_tipe,orang|nullable|string|max:255',
            'denah' => 'nullable|array',
            'denah.id_denah' => 'required_with:denah|integer|exists:asset_denah,id',
            'denah.x' => 'required_with:denah|numeric|between:0,100',
            'denah.y' => 'required_with:denah|numeric|between:0,100',
            'denah.catatan' => 'nullable|string|max:255',
            'lepas_denah' => 'nullable|boolean',
            'responsible' => 'required|string|max:255',
        ], [], ['name' => 'nama', 'price' => 'harga beli', 'acquisition' => 'tanggal perolehan', 'location' => 'lokasi', 'responsible' => 'penanggung jawab']);
        if ($validator->fails()) {
            return $this->invalid($validator);
        }
        $db = Asset::find($request->id);
        // penanggung jawab berubah: wajib dokumen serah kembali (dihapus) / serah terima (ditambah)
        $perubahan = [$db->id => ['lama' => SerahTerimaController::idPenanggungJawab($db->responsible), 'baru' => SerahTerimaController::idPenanggungJawab($request->responsible)]];
        [$galatDok, $dok] = SerahTerimaController::periksa($request, $perubahan);
        if ($galatDok) {
            return $galatDok;
        }
        $db->name = $request->name;
        $db->price = $request->price;
        $db->vendor = $request->vendor;
        $db->acquisition = date('Y-m-d', strtotime($request->acquisition));
        $tipe = $request->input('lokasi_tipe', $db->lokasi_tipe ?: 'kantor');
        $db->lokasi_tipe = $tipe;
        $db->location = $tipe === 'orang' ? 'Melekat pada penanggung jawab' : $request->location;
        $db->responsible = $request->responsible;
        if ($db->save()) {
            if ($tipe === 'orang') {
                // aset yang dipegang orang tidak punya posisi di denah kantor
                $anak = AssetChild::where('id_parent', $db->id)->pluck('id');
                DB::table('asset_denah_titik')->whereIn('id_child', $anak)->delete();
            } elseif ($request->filled('denah.id_denah')) {
                InvTambahanController::pasangPosisi($db->id, (int) $request->input('denah.id_denah'), (float) $request->input('denah.x'), (float) $request->input('denah.y'), $request->input('denah.catatan'));
                $this->log($request->id, 'Menandai posisi di denah kantor');
            } elseif ($request->boolean('lepas_denah')) {
                InvTambahanController::lepasPosisi($db->id);
                $this->log($request->id, 'Melepas penanda posisi dari denah kantor');
            }
            SerahTerimaController::catat($perubahan, $dok);
            $this->log($request->id, 'Update asset data');
            return new PostResource(true, 'updated succesfully', []);
        }
        return new PostResource(false, 'failed', []);
    }

    function uChild(Request $request)
    {
        $db = AssetChild::find($request->id);
        if (!$db) {
            return new PostResource(false, 'Asset tidak ditemukan', []);
        }
        // wajib dokumen serah kembali (dihapus) / serah terima (ditambah)
        $perubahan = [$db->id_parent => ['lama' => SerahTerimaController::idPenanggungJawab($db->responsible), 'baru' => SerahTerimaController::idPenanggungJawab($request->responsible), 'unit' => [$db->asset_number]]];
        [$galatDok, $dok] = SerahTerimaController::periksa($request, $perubahan);
        if ($galatDok) {
            return $galatDok;
        }
        $db->responsible = $request->responsible;
        if ($db->save()) {
            SerahTerimaController::catat($perubahan, $dok);
            $this->log($db->id_parent, 'Update Responsible for asset child ' . $db->asset_number);
            return new PostResource(true, 'Changed Succesfully !!', []);
        }
        return new PostResource(false, 'failed', []);
    }

    function deleteChild(Request $request)
    {
        if (empty($request->data[0]['id_parent']) || !Asset::where('id', $request->data[0]['id_parent'])->value('has_child')) {
            return new PostResource(false, 'Asset ini tanpa nomor turunan (barang tunggal)', []);
        }
        $ids = array();
        $chekid = array();
        foreach ($request->data as $d) {
            array_push($ids, $d['id']);
        }
        foreach (AssetChild::where('id_parent', $request->data[0]['id_parent'])->get() as $t) {
            array_push($chekid, $t['id']);
        }

        if (count($ids) >= count($chekid)) {
            return new PostResource(false, ' Failed !! You have to leave one row', []);
        } else {
            if (AssetChild::destroy($ids)) {
                $l = new AssetLog();
                $l->id_asset = $request->data[0]['id_parent'];
                $l->id_employee = Employe::employeId();
                $l->activity = 'Delete ' . count($ids) . ' childs of asset';
                if ($l->save()) {
                    return new PostResource(true, 'Deleted Succesfully !', []);
                }
            }
        }

        return new PostResource(array_diff($ids, $chekid) == [], 'berhasil', count($chekid));
    }

    function deleteAsset(Request $request)
    {
        $ids = collect($request->data)->pluck('id')->filter()->values()->all();
        if (!$ids) {
            return new PostResource(false, 'Pilih asset yang akan dihapus', []);
        }
        $alasan = trim((string) $request->alasan);
        if (mb_strlen($alasan) < 3 || mb_strlen($alasan) > 255) {
            return response()->json(['success' => false, 'message' => 'Alasan penghapusan wajib diisi (3-255 huruf)', 'data' => null], 422);
        }
        // Dipindah ke arsip (hapus lunak): data, nomor turunan, dan riwayat tetap ada dan bisa dipulihkan
        $deleted = DB::transaction(function () use ($ids, $alasan) {
            $assets = Asset::whereIn('id', $ids)->get();
            foreach ($assets as $a) {
                $a->alasan_hapus = $alasan;
                $a->dihapus_oleh = Employe::employeId();
                $a->save();
                $this->log($a->id, 'Asset dipindah ke arsip: ' . $alasan);
            }
            Asset::destroy($assets->pluck('id')->all());

            return $assets->count();
        });
        if ($deleted) {
            return new PostResource(true, $deleted . ' asset dipindah ke arsip', $ids);
        }
        return new PostResource(false, 'Asset tidak ditemukan', []);
    }
    function addChild(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id_parent' => 'required|exists:assets,id',
            'amount' => 'required|integer|min:1|max:999',
        ], [], ['amount' => 'jumlah']);
        if ($validator->fails()) {
            return $this->invalid($validator);
        }
        if (!Asset::where('id', $request->id_parent)->value('has_child')) {
            return new PostResource(false, 'Asset ini tanpa nomor turunan (barang tunggal)', []);
        }
        $last = AssetChild::where('id_parent', $request->id_parent)->orderBy('asset_number', 'DESC')->first();
        if (!$last) {
            return new PostResource(false, 'Asset ini belum punya nomor turunan', []);
        }
        $resp = Asset::find($request->id_parent)->responsible;
        if (preg_match('/^(.+-PEMA-.+)-(\d{3})$/', $last->asset_number, $m)) {
            // gaya akhiran di ujung: NOMOR-001, NOMOR-002, ...
            $urut = (int) $m[2];
            if ($urut + $request->amount > 999) {
                return new PostResource(false, 'Jumlah unit melebihi batas 999', []);
            }
            for ($i = $urut + 1; $i <= $urut + $request->amount; $i++) {
                AssetChild::create(['asset_number' => $m[1] . '-' . sprintf('%03d', $i), 'id_parent' => $request->id_parent, 'responsible' => $resp]);
            }
        } else {
            // gaya lama: NNN-001-PEMA-...
            $num = explode('-PEMA-', $last->asset_number);
            $numP = explode('-', $num[0]);
            if (count($num) !== 2 || !isset($numP[1])) {
                return new PostResource(false, 'Format nomor turunan tidak dikenali', []);
            }
            for ($i = $numP[1] + 1; $i <= $numP[1] + $request->amount; $i++) {
                AssetChild::create(['asset_number' => $numP[0] . '-' . sprintf("%03d", $i) . '-PEMA-' . $num[1], 'id_parent' => $request->id_parent, 'responsible' => $resp]);
            }
        }
        $this->log($request->id_parent, 'Add ' . $request->amount . ' childs to asset');
        return new PostResource(true, 'sucess', []);
    }

    // Barang tunggal diubah menjadi barang berjumlah banyak: unit lama menjadi nomor turunan …-001 (id tetap,
    // jadi denah, servis, dan QR tetap berlaku), unit berikutnya …-002, …-003, dst.
    function jadikanChild(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer|exists:assets,id',
            'amount' => 'required|integer|min:2|max:999',
        ], [], ['amount' => 'jumlah unit']);
        if ($validator->fails()) {
            return $this->invalid($validator);
        }

        $hasil = DB::transaction(function () use ($request) {
            $a = Asset::lockForUpdate()->find($request->id);
            if ($a->has_child) {
                return 'Asset ini sudah memiliki nomor turunan';
            }
            $anak = AssetChild::where('id_parent', $a->id)->lockForUpdate()->get();
            if ($anak->count() !== 1) {
                return 'Data unit asset ini tidak lazim (' . $anak->count() . ' unit); hubungi admin';
            }
            if (strpos($a->asset_number, '-PEMA-') === false) {
                return 'Format nomor asset tidak dikenali';
            }
            // nomor turunan = nomor asset + akhiran urutan di ujung (…-001, …-002, …)
            $pertama = $anak->first();
            $pertama->asset_number = $a->asset_number . '-001';
            $pertama->save();
            for ($i = 2; $i <= $request->amount; $i++) {
                AssetChild::create(['asset_number' => $a->asset_number . '-' . sprintf('%03d', $i), 'id_parent' => $a->id, 'responsible' => $a->responsible]);
            }
            $a->has_child = 1;
            $a->save();
            $this->log($a->id, 'Diubah menjadi barang berjumlah banyak: ' . $request->amount . ' unit bernomor turunan (unit lama menjadi ' . $pertama->asset_number . ')');

            return true;
        });

        if ($hasil !== true) {
            return response()->json(['success' => false, 'message' => $hasil, 'data' => null], 422);
        }

        return new PostResource(true, 'Asset diubah menjadi ' . $request->amount . ' unit bernomor turunan', []);
    }

    function changeImage(Request $request)
    {
        $db = Asset::find($request->id);
        $dataImage = explode(',', (string) $request->file);
        $image = base64_decode($dataImage[1] ?? '', true);
        if (!$db || !$image || !@getimagesizefromstring($image)) {
            return response()->json(['success' => false, 'message' => 'Gambar tidak valid'], 422);
        }
        if ($db->file === '/placeholder_asset.jpeg') {
            $image_name = '/' . $db->asset_number . '.png';
        } else {
            $image_name = $db->file;
        }


        if (Storage::disk('public_inven')->put($image_name, $image)) {
            $db1 = Asset::find($request->id);
            $db1->file = $image_name;
            $l = new AssetLog();
            $l->id_asset = $request->id;
            $l->id_employee = Employe::employeId();
            $l->activity = 'Update asset image';
            if ($l->save() && $db1->save()) {
                return new PostResource(true, 'Changed Succesfully !!', []);
            }
        }
        return new PostResource(false, 'Gambar gagal disimpan', []);
    }

    function getAssetOnMe()
    {
        $data = AssetChild::where('responsible', 'like', '%//' . Employe::employeId() . '//%')
            ->whereIn('id_parent', Asset::select('id'))->orderByDesc('id_parent')->orderBy('asset_number')->get();
        $parents = Asset::whereIn('id', $data->pluck('id_parent'))->get()->keyBy('id');
        $cats = assetCat::get()->keyBy('code');
        $inService = AssetServis::whereIn('asset_child', $data->pluck('id'))->whereNotIn('status', ['done', 'reject'])->pluck('asset_child')->flip();
        $people = $this->people($data->pluck('responsible'));
        foreach ($data as $d) {
            $parent = $parents->get($d->id_parent);
            $d->name = $parent->name;
            $d->request_service = $inService->has($d->id);
            $d->location = ($parent->lokasi_tipe ?? 'kantor') === 'orang' ? 'Melekat pada Anda' : $parent->location;
            $d->file = $parent->file;
            $d->type_name = $cats->get($parent->type)->name ?? '-';
            $d->res_list = $this->responsibleList($d->responsible, $people);
        }

        return new PostResource(true, 'data asset', $data);
    }

    function numberToRoman($number)
    {
        $map = array('M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1);
        $returnValue = '';
        while ($number > 0) {
            foreach ($map as $roman => $int) {
                if ($number >= $int) {
                    $number -= $int;
                    $returnValue .= $roman;
                    break;
                }
            }
        }
        return $returnValue;
    }

    function requestService(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'asset_child' => 'required|integer|exists:asset_children,id',
            'complaint' => 'required|string|min:3|max:255',
            'foto' => 'nullable|array|max:3',
            'foto.*' => 'string',
        ], [], ['asset_child' => 'asset', 'complaint' => 'keluhan', 'foto' => 'foto bukti']);
        if ($validator->fails()) {
            return $this->invalid($validator);
        }
        // foto bukti kerusakan (opsional, maksimal 3): JPG/PNG/WEBP, masing-masing maksimal 5 MB
        $foto = [];
        foreach ($request->input('foto', []) as $mentah) {
            $isi = base64_decode(preg_replace('#^data:[^,]*,#', '', $mentah), true);
            $info = $isi ? @getimagesizefromstring($isi) : false;
            $ekstensi = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;
            if (!$ekstensi || strlen($isi) > 5 * 1024 * 1024) {
                return response()->json(['success' => false, 'message' => 'Foto bukti harus berupa gambar JPG/PNG/WEBP maksimal 5 MB', 'data' => null], 422);
            }
            $foto[] = ['isi' => $isi, 'ekstensi' => $ekstensi];
        }
        $child = AssetChild::find($request->asset_child);
        $me = Employe::employeId();
        // pegawai hanya boleh mengajukan servis untuk aset yang menjadi tanggung jawabnya
        if (!in_array('PicAsset', auth()->user()->roles ?? []) && !str_contains((string) $child->responsible, '//' . $me . '//')) {
            return response()->json(['success' => false, 'message' => 'Aset ini bukan tanggung jawab Anda', 'data' => null], 403);
        }
        if (!Asset::where('id', $child->id_parent)->exists()) {
            return response()->json(['success' => false, 'message' => 'Asset sudah dihapus', 'data' => null], 422);
        }
        if (AssetServis::where('asset_child', $child->id)->whereNotIn('status', ['done', 'reject'])->exists()) {
            return response()->json(['success' => false, 'message' => 'Aset ini masih punya permintaan servis yang berjalan', 'data' => null], 422);
        }

        $db = new AssetServis();
        $db->asset_child = $child->id;
        $db->complaint = trim($request->complaint);
        $db->request_by = $me;
        $db->status = 'submit';
        if ($db->save()) {
            if ($foto) {
                $path = [];
                foreach ($foto as $n => $f) {
                    $nama = 'servis/foto/' . $db->id . '-' . ($n + 1) . '.' . $f['ekstensi'];
                    if (Storage::disk('public_inven')->put($nama, $f['isi'])) {
                        $path[] = $nama;
                    }
                }
                $db->foto = json_encode($path);
                $db->save();
            }
            $this->log($child->id_parent, 'Request Service for ' . $child->asset_number . ($foto ? ' (' . count($foto) . ' foto bukti)' : ''));
            $recipients = Structure::select('employe_id')->where('roles', 'like', '%PicAsset%')->get();
            if (!Peristiwa::asetService('permintaan', $db, $me)) {
                NotificationController::new('REQUEST_SERVICE', $recipients, '#request');
            }
            return new PostResource(true, 'success !!', []);
        }
        return new PostResource(false, 'Permintaan servis gagal disimpan', []);
    }

    function getRequest(Request $request)
    {
        if (in_array("PicAsset", auth()->user()->roles)) {
            // ?semua=1: sertakan servis selesai/ditolak (riwayat); tanpa itu hanya yang masih berjalan
            $data = $request->boolean('semua')
                ? AssetServis::orderByDesc('id')->limit(500)->get()
                : AssetServis::where('status', '!=', 'reject')->where('status', '!=', 'done')->get();
        } else {
            $data = AssetServis::where('request_by', Employe::employeId())->latest()->get();
        }
        $children = AssetChild::whereIn('id', $data->pluck('asset_child'))->get()->keyBy('id');
        $parents = Asset::whereIn('id', $children->pluck('id_parent'))->get()->keyBy('id');
        $requesters = Employe::whereIn('employe_id', $data->pluck('request_by'))->pluck('first_name', 'employe_id');
        foreach ($data as $d) {
            $child = $children->get($d->asset_child);
            $parent = $child ? $parents->get($child->id_parent) : null;
            $d->requester = $requesters->get($d->request_by);
            $d->asset_number = $child->asset_number ?? '(asset sudah dihapus)';
            $d->asset_name = $parent->name ?? '(asset sudah dihapus)';
            $d->asset_id = $parent->id ?? null;
            $d->location = $parent->location ?? '-';
            $d->foto = json_decode($d->foto ?? '[]', true) ?: [];
        }
        return new PostResource(true, 'data service', $data);
    }

    function updateStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer|exists:asset_servis,id',
            'status' => 'required|in:progress,reject',
        ], [], ['status' => 'status']);
        if ($validator->fails()) {
            return $this->invalid($validator);
        }
        $db = AssetServis::find($request->id);
        // submit -> progress/reject, progress -> reject; yang sudah selesai atau ditolak tidak bisa diubah lagi
        if (!in_array($db->status, ['submit', 'progress'], true) || $db->status === $request->status) {
            return response()->json(['success' => false, 'message' => 'Status servis tidak bisa diubah dari "' . $db->status . '" ke "' . $request->status . '"', 'data' => null], 422);
        }
        $db->status = $request->status;
        if ($db->save()) {
            $child = AssetChild::find($db->asset_child);
            if ($child) {
                $this->log($child->id_parent, 'Service for ' . $child->asset_number . ' was ' . $request->status);
            }
            if (!Peristiwa::asetService($request->status === 'progress' ? 'disetujui' : 'ditolak', $db, Employe::employeId())) {
                NotificationController::new($request->status === 'progress' ? 'SERVICE_APPROVED' : 'SERVICE_REJECTED', $db->request_by, '#request');
            }
            return new PostResource(true, 'success !!', []);
        }
        return new PostResource(false, 'Status servis gagal disimpan', []);
    }

    function uploadBukti(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'asset_number' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9\-]+$/'],
            'id' => 'required|integer|exists:asset_servis,id',
            'base64file' => 'required|string',
        ], ['asset_number.regex' => 'Nomor asset tidak valid'], ['base64file' => 'berkas bukti']);
        if ($validator->fails()) {
            return $this->invalid($validator);
        }
        $file = base64_decode(preg_replace('#^data:[^,]*,#', '', $request->base64file), true);
        if (!$file || strncmp($file, '%PDF', 4) !== 0) {
            return response()->json(['success' => false, 'message' => 'Bukti harus berupa berkas PDF', 'data' => null], 422);
        }
        if (strlen($file) > 10 * 1024 * 1024) {
            return response()->json(['success' => false, 'message' => 'Ukuran bukti maksimal 10 MB', 'data' => null], 422);
        }
        $name = 'service/' . $request->asset_number . '/' . (int) $request->id . '.pdf';
        if (Storage::disk('public_inven')->put($name, $file)) {
            return new PostResource(true, 'success !!', ["filename" => $name]);
        }
        return new PostResource(false, 'Bukti gagal disimpan', []);
    }

    function doneService(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer|exists:asset_servis,id',
            'cost' => 'required|integer|min:0',
            'proof' => 'nullable|string|max:255',
        ], [], ['cost' => 'biaya', 'proof' => 'bukti']);
        if ($validator->fails()) {
            return $this->invalid($validator);
        }
        $db = AssetServis::find($request->id);
        if ($db->status !== 'progress') {
            return response()->json(['success' => false, 'message' => 'Hanya servis yang sedang diproses yang bisa diselesaikan', 'data' => null], 422);
        }
        $db->status = 'done';
        $db->cost = $request->cost;
        $db->proof = $request->proof;
        if ($db->save()) {
            $child = AssetChild::find($db->asset_child);
            if ($child) {
                $this->log($child->id_parent, 'Service done for ' . $child->asset_number);
            }
            if (!Peristiwa::asetService('selesai', $db, Employe::employeId())) {
                NotificationController::new('SERVICE_DONE', $db->request_by, '#request');
            }
            return new PostResource(true, 'success !!', []);
        }
        return new PostResource(false, 'Penyelesaian servis gagal disimpan', []);
    }

    // Hasil pindai QR label (id = id unit/asset_children), wajib login. Sengaja tanpa harga, vendor, dan nama pemegang.
    function scan($id)
    {
        $c = AssetChild::find($id);
        $d = $c ? Asset::find($c->id_parent) : null;
        if (!$d) {
            return response()->json(['success' => false, 'message' => 'Asset tidak ditemukan', 'data' => null], 404);
        }
        $cat = assetCat::where('code', $d->type)->first();

        return new PostResource(true, 'data asset', [
            'asset_number' => $c->asset_number,
            'parent_number' => $d->asset_number,
            'name' => $d->name,
            'type_name' => $cat->name ?? null,
            'location' => ($d->lokasi_tipe ?? 'kantor') === 'orang' ? 'Melekat pada karyawan' : $d->location,
            'acquisition' => $d->acquisition,
            'old' => $this->getUmur($d->acquisition, date('Y-m-d')),
            'status' => $d->status ?? 'baik',
            'has_child' => (bool) $d->has_child,
            'file_image' => $this->convertImageToBase64(public_path('inven' . $d->file)),
            'updated_at' => $c->updated_at,
        ]);
    }

    public function convertImageToBase64($imagePath)
    {
        if (file_exists($imagePath)) {
            
            $fileContent = file_get_contents($imagePath);


            $mimeType = mime_content_type($imagePath);

            // Encode ke base64
            $base64Image = 'data:' . $mimeType . ';base64,' . base64_encode($fileContent);

            return $base64Image;
        }

        return '';
    }

}
