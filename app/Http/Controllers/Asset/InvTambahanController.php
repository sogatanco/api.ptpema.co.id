<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Employe;
use App\Models\Inven\Asset;
use App\Models\Inven\AssetChild;
use App\Models\Inven\AssetLog;
use App\Models\Inven\AssetServis;
use App\Models\Inven\assetCat;
use App\Models\Structure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Fitur tambahan menu Asset: riwayat, ubah massal, status & arsip, impor Excel, stock opname, denah kantor.
 * Tabel baru dibuat oleh db/2026-12-10/aset_fitur.sql.
 */
class InvTambahanController extends Controller
{
    private const STATUS = ['baik', 'rusak', 'hilang'];
    private const FORMAT_RESPONSIBLE = '/^\/\/[A-Za-z0-9]+\/\/(,\/\/[A-Za-z0-9]+\/\/)*$/';
    private const PLACEHOLDER = '/placeholder_asset.jpeg';

    private function log($idAsset, $activity)
    {
        $l = new AssetLog();
        $l->id_asset = $idAsset;
        $l->id_employee = Employe::employeId();
        $l->activity = mb_substr($activity, 0, 250);
        $l->save();
    }

    private function invalid($validator)
    {
        return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'data' => $validator->errors()], 422);
    }

    private function gagal($pesan, $kode = 422)
    {
        return response()->json(['success' => false, 'message' => $pesan, 'data' => null], $kode);
    }

    private function namaKaryawan($ids)
    {
        return Employe::whereIn('employe_id', collect($ids)->filter()->unique()->values())->pluck('first_name', 'employe_id');
    }

    // ---------------------------------------------------------------- dashboard

    /**
     * Ringkasan aset untuk tab Dashboard. PIC Aset melihat seluruh aset; karyawan lain hanya aset
     * yang menjadi tanggung jawabnya dan pengajuan servis miliknya.
     */
    public function dashboard()
    {
        $pic = in_array('PicAsset', auth()->user()->roles ?? [], true);
        $saya = Employe::employeId();

        if ($pic) {
            $assets = Asset::all(['id', 'asset_number', 'name', 'type', 'price', 'acquisition', 'status', 'status_catatan', 'lokasi_tipe', 'responsible']);
        } else {
            $idAsset = AssetChild::where('responsible', 'like', '%//' . $saya . '//%')->pluck('id_parent')->unique();
            $assets = Asset::whereIn('id', $idAsset)->get(['id', 'asset_number', 'name', 'type', 'price', 'acquisition', 'status', 'status_catatan', 'lokasi_tipe', 'responsible']);
        }
        $idAssets = $assets->pluck('id');
        $unit = AssetChild::whereIn('id_parent', $idAssets)->selectRaw('id_parent, count(*) n')->groupBy('id_parent')->pluck('n', 'id_parent');
        $totalUnit = (int) $unit->sum();
        $nilai = $assets->sum(fn ($a) => (float) $a->price * max(1, (int) ($unit[$a->id] ?? 1)));

        $kondisi = ['baik' => 0, 'rusak' => 0, 'hilang' => 0];
        foreach ($assets as $a) {
            $k = $a->status ?: 'baik';
            $kondisi[$k] = ($kondisi[$k] ?? 0) + 1;
        }

        $jenisNama = assetCat::pluck('name', 'code');
        $perJenis = $assets->groupBy('type')->map(fn ($g, $kode) => ['kode' => $kode, 'nama' => $jenisNama[$kode] ?? $kode, 'jumlah' => $g->count()])->sortByDesc('jumlah')->values();

        $tahunIni = (int) date('Y');
        $perTahun = [];
        foreach ($assets as $a) {
            $t = (int) substr((string) $a->acquisition, 0, 4);
            if ($t >= $tahunIni - 9 && $t <= $tahunIni) {
                $perTahun[$t] = ($perTahun[$t] ?? 0) + 1;
            }
        }
        $tahunDeret = [];
        for ($t = $tahunIni - 9; $t <= $tahunIni; $t++) {
            $tahunDeret[] = ['tahun' => $t, 'jumlah' => $perTahun[$t] ?? 0];
        }

        $kantor = $assets->where('lokasi_tipe', 'kantor');
        $ditandai = DB::table('asset_denah_titik')->whereIn('id_child', AssetChild::whereIn('id_parent', $kantor->pluck('id'))->select('id'))->count();
        $lokasi = [
            'kantor' => $kantor->count(),
            'orang' => $assets->count() - $kantor->count(),
            'unit_ditandai_denah' => $ditandai,
        ];

        // servis
        $servis = AssetServis::query();
        if (!$pic) {
            $servis->where('request_by', $saya);
        }
        $semuaServis = $servis->get(['id', 'asset_child', 'complaint', 'status', 'cost', 'created_at', 'updated_at', 'request_by']);
        $hitungServis = ['submit' => 0, 'progress' => 0, 'done' => 0, 'reject' => 0];
        foreach ($semuaServis as $v) {
            $hitungServis[$v->status] = ($hitungServis[$v->status] ?? 0) + 1;
        }
        $biayaBulan = array_fill(1, 12, 0);
        $ajuBulan = array_fill(1, 12, 0);
        foreach ($semuaServis as $v) {
            if ((int) date('Y', strtotime($v->created_at)) === $tahunIni) {
                $ajuBulan[(int) date('n', strtotime($v->created_at))]++;
            }
            if ($v->status === 'done' && (int) date('Y', strtotime($v->updated_at)) === $tahunIni) {
                $biayaBulan[(int) date('n', strtotime($v->updated_at))] += (float) $v->cost;
            }
        }
        $perBulan = [];
        foreach (['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'] as $i => $nama) {
            $perBulan[] = ['bulan' => $nama, 'pengajuan' => $ajuBulan[$i + 1], 'biaya' => $biayaBulan[$i + 1]];
        }
        $servisAktif = $semuaServis->whereIn('status', ['submit', 'progress'])->sortByDesc('id')->take(6)->values();
        $anakServis = AssetChild::whereIn('id', $servisAktif->pluck('asset_child'))->get()->keyBy('id');
        $indukServis = Asset::whereIn('id', $anakServis->pluck('id_parent'))->get()->keyBy('id');
        $menunggu = $servisAktif->map(function ($v) use ($anakServis, $indukServis) {
            $c = $anakServis->get($v->asset_child);
            $p = $c ? $indukServis->get($c->id_parent) : null;

            return ['id' => $v->id, 'asset_id' => $p->id ?? null, 'asset_number' => $c->asset_number ?? '-', 'name' => $p->name ?? '-', 'complaint' => $v->complaint, 'status' => $v->status, 'tanggal' => $v->created_at];
        });

        $bermasalah = $assets->whereIn('status', ['rusak', 'hilang'])->take(6)->values()->map(fn ($a) => ['id' => $a->id, 'asset_number' => $a->asset_number, 'name' => $a->name, 'status' => $a->status, 'catatan' => $a->status_catatan]);

        $data = [
            'mode' => $pic ? 'semua' : 'saya',
            'ringkasan' => ['aset' => $assets->count(), 'unit' => $totalUnit, 'nilai' => $nilai, 'kondisi' => $kondisi],
            'per_jenis' => $perJenis,
            'per_tahun' => $tahunDeret,
            'lokasi' => $lokasi,
            'servis' => ['hitung' => $hitungServis, 'biaya_tahun_ini' => array_sum($biayaBulan), 'per_bulan' => $perBulan, 'tahun' => $tahunIni, 'aktif' => $menunggu],
            'bermasalah' => $bermasalah,
        ];

        if ($pic) {
            $op = DB::table('asset_opname')->orderByDesc('id')->first();
            $data['opname'] = $op ? [
                'id' => $op->id, 'nama' => $op->nama, 'status' => $op->status, 'tanggal' => $op->created_at,
                'dicek' => DB::table('asset_opname_item')->where('id_opname', $op->id)->count(),
                'total_unit' => $totalUnit,
            ] : null;
            $data['perlu_tindakan'] = [
                'tanpa_penanggung_jawab' => $assets->filter(fn ($a) => trim((string) $a->responsible) === '')->count(),
                'kantor_belum_ditandai' => max(0, $kantor->count() - DB::table('asset_denah_titik')->whereIn('id_child', AssetChild::whereIn('id_parent', $kantor->pluck('id'))->select('id'))->distinct()->count('id_child')),
            ];
            $logs = AssetLog::orderByDesc('id')->limit(8)->get();
            $nama = $this->namaKaryawan($logs->pluck('id_employee'));
            $namaAset = Asset::withTrashed()->whereIn('id', $logs->pluck('id_asset'))->pluck('name', 'id');
            $data['aktivitas'] = $logs->map(fn ($l) => ['aset' => $namaAset[$l->id_asset] ?? '-', 'asset_id' => $l->id_asset, 'oleh' => $nama[$l->id_employee] ?? '-', 'aktivitas' => $l->activity, 'waktu' => $l->created_at])->values();
        }

        return new PostResource(true, 'dashboard aset', $data);
    }

    // ---------------------------------------------------------------- riwayat

    public function riwayat($id)
    {
        $asset = Asset::withTrashed()->find($id);
        if (!$asset) {
            return $this->gagal('Asset tidak ditemukan', 404);
        }
        $logs = AssetLog::where('id_asset', $id)->orderByDesc('id')->limit(300)->get();
        $anak = AssetChild::where('id_parent', $id)->pluck('asset_number', 'id');
        $servis = AssetServis::whereIn('asset_child', $anak->keys())->orderByDesc('id')->get();
        $nama = $this->namaKaryawan($logs->pluck('id_employee')->merge($servis->pluck('request_by')));

        return new PostResource(true, 'riwayat asset', [
            'log' => $logs->map(fn ($l) => [
                'id' => $l->id,
                'aktivitas' => $l->activity,
                'oleh' => $nama->get($l->id_employee) ?? $l->id_employee,
                'waktu' => $l->created_at,
            ])->values(),
            'servis' => $servis->map(fn ($s) => [
                'id' => $s->id,
                'nomor' => $anak->get($s->asset_child),
                'keluhan' => $s->complaint,
                'status' => $s->status,
                'biaya' => $s->cost,
                'bukti' => $s->proof,
                'diajukan_oleh' => $nama->get($s->request_by) ?? $s->request_by,
                'waktu' => $s->created_at,
                'selesai' => $s->status === 'done' ? $s->updated_at : null,
            ])->values(),
            'total_biaya' => (int) $servis->where('status', 'done')->sum('cost'),
        ]);
    }

    // ---------------------------------------------------------------- ubah massal

    public function ubahMassal(Request $request)
    {
        $v = Validator::make($request->all(), [
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'responsible' => ['nullable', 'string', 'max:255', 'regex:' . self::FORMAT_RESPONSIBLE],
            'location' => 'nullable|string|max:255',
            'lokasi_tipe' => 'nullable|in:kantor,orang',
            'sertakan_turunan' => 'nullable|boolean',
        ], ['responsible.regex' => 'Format penanggung jawab tidak valid'], ['ids' => 'asset', 'responsible' => 'penanggung jawab', 'location' => 'lokasi']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $responsible = trim((string) $request->responsible);
        $location = trim((string) $request->location);
        $tipe = (string) $request->input('lokasi_tipe', '');
        if ($responsible === '' && $location === '' && $tipe === '') {
            return $this->gagal('Isi penanggung jawab, lokasi, atau tipe lokasi yang akan diubah');
        }
        $sertakan = $request->boolean('sertakan_turunan', true);

        // penanggung jawab diganti: wajib dokumen serah kembali / serah terima (satu dokumen untuk semua aset terpilih)
        $perubahan = [];
        if ($responsible !== '') {
            foreach (Asset::whereIn('id', $request->ids)->get(['id', 'responsible']) as $a) {
                $perubahan[$a->id] = ['lama' => SerahTerimaController::idPenanggungJawab($a->responsible), 'baru' => SerahTerimaController::idPenanggungJawab($responsible)];
            }
        }
        [$galatDok, $dok] = SerahTerimaController::periksa($request, $perubahan);
        if ($galatDok) {
            return $galatDok;
        }

        $jumlah = DB::transaction(function () use ($request, $responsible, $location, $sertakan, $tipe) {
            $assets = Asset::whereIn('id', $request->ids)->get();
            foreach ($assets as $a) {
                $ubah = [];
                if ($responsible !== '') {
                    $a->responsible = $responsible;
                    $ubah[] = 'penanggung jawab';
                    if ($sertakan) {
                        AssetChild::where('id_parent', $a->id)->update(['responsible' => $responsible, 'updated_at' => now()]);
                    }
                }
                if ($tipe !== '') {
                    $a->lokasi_tipe = $tipe;
                    $ubah[] = 'tipe lokasi (' . ($tipe === 'orang' ? 'melekat pada orang' : 'di kantor') . ')';
                    if ($tipe === 'orang') {
                        $a->location = 'Melekat pada penanggung jawab';
                        // aset yang dipegang orang tidak punya posisi di denah kantor
                        DB::table('asset_denah_titik')->whereIn('id_child', AssetChild::where('id_parent', $a->id)->pluck('id'))->delete();
                    }
                }
                if ($location !== '' && ($tipe !== 'orang')) {
                    $a->location = $location;
                    $ubah[] = 'lokasi';
                }
                $a->save();
                $this->log($a->id, 'Ubah massal: ' . implode(' & ', $ubah) . ($responsible !== '' && $sertakan ? ' (termasuk nomor turunan)' : ''));
            }

            return $assets->count();
        });

        SerahTerimaController::catat($perubahan, $dok);

        return new PostResource(true, $jumlah . ' asset berhasil diubah', ['jumlah' => $jumlah]);
    }

    // ---------------------------------------------------------------- status & arsip

    public function ubahStatus(Request $request)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer',
            'status' => 'required|in:' . implode(',', self::STATUS),
            'catatan' => 'required_unless:status,baik|nullable|string|max:255',
            'bukti' => 'nullable|string',
        ], [], ['catatan' => 'catatan']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $a = Asset::find($request->id);
        if (!$a) {
            return $this->gagal('Asset tidak ditemukan', 404);
        }
        // rusak/hilang wajib berbukti: foto (JPG/PNG/WEBP) atau berita acara (PDF)
        $bukti = null;
        if ($request->status !== 'baik') {
            if ($request->filled('bukti')) {
                $bukti = $this->simpanBuktiStatus($a->id, (string) $request->bukti);
                if (!is_string($bukti)) {
                    return $bukti;
                }
            } elseif (!($a->status === $request->status && $a->status_bukti)) {
                return $this->gagal('Lampirkan foto atau berita acara (PDF) sebagai bukti kondisi ' . $request->status, 422);
            }
        }
        $a->status = $request->status;
        $a->status_catatan = $request->status === 'baik' ? null : trim((string) $request->catatan);
        if ($request->status === 'baik') {
            $a->status_bukti = null;
        } elseif ($bukti) {
            $a->status_bukti = $bukti;
        }
        $a->save();
        $this->log($a->id, 'Ubah status menjadi ' . $request->status . ($a->status_catatan ? ': ' . $a->status_catatan : ''));

        return new PostResource(true, 'Status asset diperbarui', []);
    }

    // simpan bukti status; mengembalikan path (string) atau response galat
    private function simpanBuktiStatus(int $idAsset, string $data)
    {
        $isi = base64_decode(preg_replace('#^data:[^,]*,#', '', $data), true);
        if (!$isi || strlen($isi) > 10 * 1024 * 1024) {
            return $this->gagal('Bukti tidak valid atau lebih dari 10 MB', 422);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($isi);
        $ekstensi = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if (!$ekstensi) {
            return $this->gagal('Bukti harus berupa foto (JPG/PNG/WEBP) atau berita acara PDF', 422);
        }
        $nama = 'status/' . $idAsset . '/' . now()->format('YmdHis') . '.' . $ekstensi;
        if (!Storage::disk('public_inven')->put($nama, $isi)) {
            return $this->gagal('Bukti gagal disimpan', 500);
        }

        return $nama;
    }

    public function arsip()
    {
        $data = Asset::onlyTrashed()->orderByDesc('deleted_at')->get();
        $nama = $this->namaKaryawan($data->pluck('dihapus_oleh'));
        $jumlahAnak = AssetChild::whereIn('id_parent', $data->pluck('id'))->selectRaw('id_parent, count(*) as n')->groupBy('id_parent')->pluck('n', 'id_parent');
        foreach ($data as $d) {
            $d->dihapus_nama = $nama->get($d->dihapus_oleh) ?? $d->dihapus_oleh;
            $d->amount = (int) $jumlahAnak->get($d->id, 0);
        }

        return new PostResource(true, 'arsip asset', $data);
    }

    public function pulihkan(Request $request)
    {
        $v = Validator::make($request->all(), ['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer'], [], ['ids' => 'asset']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $jumlah = DB::transaction(function () use ($request) {
            $assets = Asset::onlyTrashed()->whereIn('id', $request->ids)->get();
            foreach ($assets as $a) {
                $a->restore();
                $a->alasan_hapus = null;
                $a->dihapus_oleh = null;
                $a->save();
                $this->log($a->id, 'Asset dipulihkan dari arsip');
            }

            return $assets->count();
        });

        return new PostResource($jumlah > 0, $jumlah > 0 ? $jumlah . ' asset dipulihkan' : 'Asset tidak ditemukan di arsip', []);
    }

    // ---------------------------------------------------------------- impor Excel

    // Memeriksa (commit=false) atau menyimpan (commit=true) baris-baris hasil baca Excel di browser
    public function impor(Request $request)
    {
        $v = Validator::make($request->all(), ['rows' => 'required|array|min:1|max:500', 'commit' => 'nullable|boolean']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $kategori = assetCat::get()->keyBy('code');
        $orang = Structure::select('employe_id', 'first_name')->get()->unique('employe_id');
        $perId = $orang->keyBy(fn ($o) => strtolower($o->employe_id));
        $perNama = $orang->groupBy(fn ($o) => strtolower(trim($o->first_name)));
        $saya = Employe::employeId();

        $errors = [];
        $baris = [];
        foreach ($request->rows as $i => $r) {
            $no = $i + 1;
            $pesan = [];
            $name = trim((string) ($r['name'] ?? ''));
            $type = strtoupper(trim((string) ($r['type'] ?? '')));
            $price = $r['price'] ?? null;
            $acq = trim((string) ($r['acquisition'] ?? ''));
            $loc = trim((string) ($r['location'] ?? ''));
            $amount = (int) ($r['amount'] ?? 1) ?: 1;
            $vendor = trim((string) ($r['vendor'] ?? ''));
            $tipeLok = strtolower(trim((string) ($r['lokasi_tipe'] ?? '')));
            $tipeLok = in_array($tipeLok, ['orang', 'melekat', 'dipegang'], true) ? 'orang' : 'kantor';
            if ($tipeLok === 'orang' && $loc === '') $loc = 'Melekat pada penanggung jawab';
            $teksChild = strtolower(trim((string) ($r['punya_child'] ?? '')));
            // kosong = otomatis: jumlah lebih dari satu berarti barang bernomor turunan (mis. kursi)
            $punyaChild = $teksChild === '' ? $amount > 1 : in_array($teksChild, ['ya', 'y', '1', 'true', 'ada'], true);
            if ($teksChild !== '' && !$punyaChild && !in_array($teksChild, ['tidak', 't', 'n', '0', 'false', 'no'], true)) $pesan[] = 'kolom punya_child diisi ya/tidak';
            if (!$punyaChild && $amount > 1) $pesan[] = 'jumlah lebih dari 1 harus bernomor turunan (punya_child = ya)';

            if ($name === '' || mb_strlen($name) > 255) $pesan[] = 'nama wajib diisi (maks 255 huruf)';
            if (!$kategori->has($type)) $pesan[] = 'jenis "' . $type . '" tidak dikenal (' . $kategori->keys()->implode(', ') . ')';
            if (!is_numeric($price) || $price < 0 || $price != (int) $price) $pesan[] = 'harga harus angka bulat >= 0';
            $tgl = $acq !== '' ? date_create($acq) : false;
            if (!$tgl || $tgl->format('Y-m-d') !== date('Y-m-d', strtotime($acq)) || $tgl > new \DateTime('today')) $pesan[] = 'tanggal perolehan tidak valid (format YYYY-MM-DD, tidak boleh di masa depan)';
            if ($loc === '' || mb_strlen($loc) > 255) $pesan[] = 'lokasi wajib diisi (maks 255 huruf)';
            if ($amount < 1 || $amount > 999) $pesan[] = 'jumlah harus 1-999';
            if (mb_strlen($vendor) > 255) $pesan[] = 'vendor terlalu panjang';

            $resp = [];
            $teks = trim((string) ($r['responsible'] ?? ''));
            if ($teks === '') {
                $resp[] = $saya;
            } else {
                foreach (array_filter(array_map('trim', explode(',', $teks))) as $t) {
                    $key = strtolower($t);
                    if ($perId->has($key)) {
                        $resp[] = $perId->get($key)->employe_id;
                    } elseif ($perNama->has($key) && $perNama->get($key)->count() === 1) {
                        $resp[] = $perNama->get($key)->first()->employe_id;
                    } elseif ($perNama->has($key)) {
                        $pesan[] = 'penanggung jawab "' . $t . '" ambigu (lebih dari satu orang), pakai ID karyawan';
                    } else {
                        $pesan[] = 'penanggung jawab "' . $t . '" tidak ditemukan';
                    }
                }
            }

            if ($pesan) {
                $errors[] = ['baris' => $no, 'pesan' => implode('; ', $pesan)];
                continue;
            }
            $baris[] = [
                'name' => $name, 'type' => $type, 'price' => (int) $price, 'vendor' => $vendor !== '' ? $vendor : '-',
                'acquisition' => $tgl->format('Y-m-d'), 'location' => $loc, 'lokasi_tipe' => $tipeLok, 'amount' => $punyaChild ? $amount : 1, 'has_child' => $punyaChild,
                'responsible' => implode(',', array_map(fn ($id) => '//' . $id . '//', array_unique($resp))),
            ];
        }

        if ($errors) {
            return response()->json(['success' => false, 'message' => count($errors) . ' baris bermasalah, tidak ada yang disimpan', 'data' => ['errors' => $errors, 'jumlah' => count($request->rows)]], 422);
        }
        if (!$request->boolean('commit')) {
            return new PostResource(true, count($baris) . ' baris valid', ['errors' => [], 'jumlah' => count($baris)]);
        }

        $dibuat = DB::transaction(function () use ($baris) {
            $hasil = [];
            $counter = [];
            foreach ($baris as $b) {
                if (!isset($counter[$b['type']])) {
                    $counter[$b['type']] = (int) assetCat::where('code', $b['type'])->lockForUpdate()->value('last_number');
                }
                $d = strtotime($b['acquisition']);
                do {
                    $n = sprintf('%03d', ++$counter[$b['type']]);
                    $dipakai = Asset::withTrashed()->where(function ($q) use ($n, $b) {
                        $q->where('asset_number', 'like', $n . '-PEMA-' . $b['type'] . '-%')
                            ->orWhere('asset_number', 'like', $n . '-___-PEMA-' . $b['type'] . '-%');
                    })->exists();
                } while ($dipakai);
                $sufiks = '-PEMA-' . $b['type'] . '-' . app(InvController::class)->numberToRoman(date('m', $d)) . '-' . date('Y', $d);

                $a = new Asset();
                $a->asset_number = $n . $sufiks;
                $a->name = $b['name'];
                $a->type = $b['type'];
                $a->price = $b['price'];
                $a->vendor = $b['vendor'];
                $a->acquisition = $b['acquisition'];
                $a->file = self::PLACEHOLDER;
                $a->location = $b['location'];
                $a->responsible = $b['responsible'];
                $a->has_child = $b['has_child'] ? 1 : 0;
                $a->lokasi_tipe = $b['lokasi_tipe'];
                $a->save();
                if ($b['has_child']) {
                    for ($i = 1; $i <= $b['amount']; $i++) {
                        AssetChild::create(['asset_number' => $n . '-' . sprintf('%03d', $i) . $sufiks, 'responsible' => $b['responsible'], 'id_parent' => $a->id]);
                    }
                } else {
                    // tanpa nomor turunan: satu unit bernomor sama dengan induknya (seperti data lama)
                    AssetChild::create(['asset_number' => $a->asset_number, 'responsible' => $b['responsible'], 'id_parent' => $a->id]);
                }
                $this->log($a->id, 'Add new Asset data (impor Excel)');
                $hasil[] = $a->asset_number;
            }
            // trigger last_number bisa menambah sendiri; samakan dengan nomor terakhir yang dipakai
            foreach ($counter as $kode => $nomor) {
                assetCat::where('code', $kode)->update(['last_number' => $nomor]);
            }

            return $hasil;
        });

        return new PostResource(true, count($dibuat) . ' asset berhasil diimpor', ['dibuat' => $dibuat]);
    }

    // ---------------------------------------------------------------- stock opname

    private function totalUnit()
    {
        return AssetChild::whereIn('id_parent', Asset::select('id'))->count();
    }

    public function opnameDaftar()
    {
        $total = $this->totalUnit();
        $data = DB::table('asset_opname')->orderByDesc('id')->get();
        $hitung = DB::table('asset_opname_item')->selectRaw("id_opname, count(*) as dicek, sum(hasil = 'ditemukan') as ditemukan, sum(hasil = 'tidak_ditemukan') as hilang")->groupBy('id_opname')->get()->keyBy('id_opname');
        $nama = $this->namaKaryawan($data->pluck('dibuat_oleh'));
        foreach ($data as $d) {
            $h = $hitung->get($d->id);
            $d->dicek = (int) ($h->dicek ?? 0);
            $d->ditemukan = (int) ($h->ditemukan ?? 0);
            $d->tidak_ditemukan = (int) ($h->hilang ?? 0);
            $d->total = $total;
            $d->dibuat_nama = $nama->get($d->dibuat_oleh) ?? $d->dibuat_oleh;
        }

        return new PostResource(true, 'daftar stock opname', $data);
    }

    public function opnameBuat(Request $request)
    {
        $v = Validator::make($request->all(), ['nama' => 'required|string|min:3|max:150', 'keterangan' => 'nullable|string|max:255']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        if (DB::table('asset_opname')->where('status', 'open')->exists()) {
            return $this->gagal('Masih ada stock opname yang berjalan. Tutup dulu sebelum membuat yang baru.');
        }
        $id = DB::table('asset_opname')->insertGetId([
            'nama' => trim($request->nama), 'keterangan' => $request->keterangan, 'status' => 'open',
            'dibuat_oleh' => Employe::employeId(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return new PostResource(true, 'Stock opname dimulai', ['id' => $id]);
    }

    public function opnameDetail($id)
    {
        $op = DB::table('asset_opname')->where('id', $id)->first();
        if (!$op) {
            return $this->gagal('Stock opname tidak ditemukan', 404);
        }
        $anak = AssetChild::whereIn('id_parent', Asset::select('id'))->get(['id', 'asset_number', 'id_parent']);
        $parents = Asset::whereIn('id', $anak->pluck('id_parent')->unique())->get(['id', 'name', 'location'])->keyBy('id');
        $item = DB::table('asset_opname_item')->where('id_opname', $id)->get()->keyBy('id_child');
        $nama = $this->namaKaryawan($item->pluck('dicek_oleh'));

        $sudah = [];
        $belum = [];
        foreach ($anak as $c) {
            $p = $parents->get($c->id_parent);
            $baris = ['id_child' => $c->id, 'asset_number' => $c->asset_number, 'name' => $p->name ?? '-', 'location' => $p->location ?? '-'];
            $i = $item->get($c->id);
            if ($i) {
                $sudah[] = $baris + ['hasil' => $i->hasil, 'kondisi' => $i->kondisi, 'catatan' => $i->catatan, 'dicek_oleh' => $nama->get($i->dicek_oleh) ?? $i->dicek_oleh, 'waktu' => $i->updated_at];
            } else {
                $belum[] = $baris;
            }
        }
        usort($sudah, fn ($a, $b) => strcmp((string) $b['waktu'], (string) $a['waktu']));

        return new PostResource(true, 'detail stock opname', [
            'opname' => $op,
            'total' => $anak->count(),
            'sudah' => $sudah,
            'belum' => $belum,
        ]);
    }

    // kode = nomor aset (mis. 119-001-PEMA-PDM-III-2025), id unit, atau isi QR (.../asset/v/{id})
    public function opnameCek(Request $request, $id)
    {
        $op = DB::table('asset_opname')->where('id', $id)->first();
        if (!$op) {
            return $this->gagal('Stock opname tidak ditemukan', 404);
        }
        if ($op->status !== 'open') {
            return $this->gagal('Stock opname sudah ditutup');
        }
        $v = Validator::make($request->all(), [
            'kode' => 'required|string|max:255',
            'hasil' => 'required|in:ditemukan,tidak_ditemukan',
            'kondisi' => 'nullable|in:baik,rusak',
            'catatan' => 'nullable|string|max:255',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $kode = trim($request->kode);
        if (preg_match('#/asset/v/(\d+)#', $kode, $m)) {
            $kode = $m[1];
        }
        $anak = ctype_digit($kode) ? AssetChild::find((int) $kode) : AssetChild::where('asset_number', preg_replace('/\s+/', '', $kode))->first();
        $induk = $anak ? Asset::find($anak->id_parent) : null;
        if (!$anak || !$induk) {
            return $this->gagal('Aset dengan kode "' . $kode . '" tidak ditemukan');
        }
        $sudah = DB::table('asset_opname_item')->where('id_opname', $id)->where('id_child', $anak->id)->first();
        $data = [
            'hasil' => $request->hasil,
            'kondisi' => $request->hasil === 'ditemukan' ? ($request->kondisi ?: 'baik') : null,
            'catatan' => $request->catatan,
            'dicek_oleh' => Employe::employeId(),
            'updated_at' => now(),
        ];
        if ($sudah) {
            DB::table('asset_opname_item')->where('id', $sudah->id)->update($data);
        } else {
            DB::table('asset_opname_item')->insert($data + ['id_opname' => $id, 'id_child' => $anak->id, 'created_at' => now()]);
        }

        return new PostResource(true, $anak->asset_number . ' — ' . $induk->name . ($request->hasil === 'ditemukan' ? ' ditemukan' : ' tidak ditemukan'), ['sudah_dicek_sebelumnya' => (bool) $sudah]);
    }

    public function opnameTutup($id)
    {
        $op = DB::table('asset_opname')->where('id', $id)->first();
        if (!$op) {
            return $this->gagal('Stock opname tidak ditemukan', 404);
        }
        if ($op->status !== 'open') {
            return $this->gagal('Stock opname sudah ditutup');
        }
        DB::table('asset_opname')->where('id', $id)->update(['status' => 'closed', 'ditutup_at' => now(), 'updated_at' => now()]);

        return new PostResource(true, 'Stock opname ditutup', []);
    }

    // ---------------------------------------------------------------- denah kantor

    /**
     * Menaruh semua unit satu aset pada satu titik denah (dipakai form tambah/ubah aset).
     * Unit lebih dari satu digeser sedikit agar semua titiknya tetap terlihat; posisi tiap unit bisa dirapikan di tab Denah Kantor.
     */
    public static function pasangPosisi(int $idAsset, int $idDenah, float $x, float $y, ?string $catatan = null): int
    {
        $anak = AssetChild::where('id_parent', $idAsset)->orderBy('asset_number')->pluck('id')->values();
        $pemasang = Employe::employeId();
        foreach ($anak as $i => $idChild) {
            $data = [
                'id_denah' => $idDenah,
                'x' => round(min(100, $x + ($i % 10) * 1.2), 3),
                'y' => round(min(100, $y + intdiv($i, 10) * 1.2), 3),
                'catatan' => $catatan,
                'dipasang_oleh' => $pemasang,
                'updated_at' => now(),
            ];
            $ada = DB::table('asset_denah_titik')->where('id_child', $idChild)->first();
            if ($ada) {
                DB::table('asset_denah_titik')->where('id', $ada->id)->update($data);
            } else {
                DB::table('asset_denah_titik')->insert($data + ['id_child' => $idChild, 'created_at' => now()]);
            }
        }

        return $anak->count();
    }

    public static function lepasPosisi(int $idAsset): int
    {
        return DB::table('asset_denah_titik')->whereIn('id_child', AssetChild::where('id_parent', $idAsset)->pluck('id'))->delete();
    }

    // posisi aset pada denah (unit pertama yang sudah ditandai), untuk mengisi form ubah aset
    public static function posisiAset(int $idAsset): ?array
    {
        $anak = AssetChild::where('id_parent', $idAsset)->pluck('id');
        $t = DB::table('asset_denah_titik')->whereIn('id_child', $anak)->orderBy('id')->first();
        if (!$t) {
            return null;
        }
        $nama = DB::table('asset_denah')->where('id', $t->id_denah)->value('nama');

        return [
            'id_denah' => (int) $t->id_denah,
            'nama_denah' => $nama,
            'x' => (float) $t->x,
            'y' => (float) $t->y,
            'catatan' => $t->catatan,
            'jumlah_unit' => DB::table('asset_denah_titik')->whereIn('id_child', $anak)->count(),
        ];
    }

    public function denahDaftar()
    {
        $data = DB::table('asset_denah')->orderBy('id')->get(['id', 'nama', 'created_at']);
        $titik = DB::table('asset_denah_titik')->selectRaw('id_denah, count(*) as n')->groupBy('id_denah')->pluck('n', 'id_denah');
        foreach ($data as $d) {
            $d->jumlah_titik = (int) $titik->get($d->id, 0);
        }

        return new PostResource(true, 'daftar denah', $data);
    }

    public function denahTambah(Request $request)
    {
        $v = Validator::make($request->all(), ['nama' => 'required|string|min:2|max:150', 'file' => 'required|string'], [], ['nama' => 'nama denah', 'file' => 'gambar denah']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $bagian = explode(',', $request->file);
        $gambar = base64_decode($bagian[1] ?? '', true);
        $info = $gambar ? @getimagesizefromstring($gambar) : false;
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            return $this->gagal('Gambar denah harus PNG, JPG, atau WEBP');
        }
        if (strlen($gambar) > 8 * 1024 * 1024) {
            return $this->gagal('Ukuran gambar denah maksimal 8 MB');
        }
        $nama = 'denah/' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . image_type_to_extension($info[2]);
        if (!Storage::disk('public_inven')->put($nama, $gambar)) {
            return $this->gagal('Gambar denah gagal disimpan', 500);
        }
        $id = DB::table('asset_denah')->insertGetId([
            'nama' => trim($request->nama), 'file' => $nama, 'dibuat_oleh' => Employe::employeId(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return new PostResource(true, 'Denah ditambahkan', ['id' => $id]);
    }

    public function denahHapus(Request $request)
    {
        $d = DB::table('asset_denah')->where('id', (int) $request->id)->first();
        if (!$d) {
            return $this->gagal('Denah tidak ditemukan', 404);
        }
        DB::transaction(function () use ($d) {
            DB::table('asset_denah_titik')->where('id_denah', $d->id)->delete();
            DB::table('asset_denah')->where('id', $d->id)->delete();
        });
        Storage::disk('public_inven')->delete($d->file);

        return new PostResource(true, 'Denah dihapus beserta penandanya', []);
    }

    public function denahDetail($id)
    {
        $d = DB::table('asset_denah')->where('id', $id)->first();
        if (!$d) {
            return $this->gagal('Denah tidak ditemukan', 404);
        }
        $path = public_path('inven/' . $d->file);
        $d->gambar = app(InvController::class)->convertImageToBase64($path);

        $titik = DB::table('asset_denah_titik')->where('id_denah', $id)->get();
        $anak = AssetChild::whereIn('id', $titik->pluck('id_child'))->get()->keyBy('id');
        $induk = Asset::whereIn('id', $anak->pluck('id_parent'))->get()->keyBy('id');
        $pemasang = $this->namaKaryawan($titik->pluck('dipasang_oleh'));
        // penanggung jawab tiap aset (format //id//,//id//) untuk kartu info pada denah
        $idPj = $induk->pluck('responsible')->flatMap(fn ($r) => array_filter(array_map(fn ($m) => str_replace('//', '', $m), explode(',', (string) $r))));
        $namaPj = $this->namaKaryawan($idPj);
        $out = [];
        foreach ($titik as $t) {
            $c = $anak->get($t->id_child);
            $p = $c ? $induk->get($c->id_parent) : null;
            if (!$p) {
                continue; // unit/aset sudah dihapus atau diarsip
            }
            $out[] = [
                'id' => $t->id, 'id_child' => $t->id_child, 'asset_number' => $c->asset_number, 'name' => $p->name,
                'id_parent' => $p->id, 'status' => $p->status ?? 'baik', 'x' => (float) $t->x, 'y' => (float) $t->y,
                'foto' => $p->file, 'lokasi' => $p->location, 'jenis' => $p->type, 'lokasi_tipe' => $p->lokasi_tipe ?? 'kantor',
                'penanggung_jawab' => collect(explode(',', (string) $p->responsible))->map(fn ($m) => $namaPj->get(str_replace('//', '', $m)))->filter()->values(),
                'catatan' => $t->catatan, 'dipasang_oleh' => $pemasang->get($t->dipasang_oleh) ?? $t->dipasang_oleh, 'waktu' => $t->updated_at,
            ];
        }

        return new PostResource(true, 'detail denah', ['denah' => $d, 'titik' => $out]);
    }

    // unit aset yang boleh ditandai di denah: belum ditandai, atau sudah ditandai (untuk dipindah)
    public function denahUnit()
    {
        $anak = AssetChild::whereIn('id_parent', Asset::where('lokasi_tipe', 'kantor')->select('id'))->orderBy('asset_number')->get(['id', 'asset_number', 'id_parent', 'responsible']);
        $induk = Asset::whereIn('id', $anak->pluck('id_parent')->unique())->get(['id', 'name', 'location'])->keyBy('id');
        $posisi = DB::table('asset_denah_titik')->pluck('id_denah', 'id_child');
        $data = $anak->map(fn ($c) => [
            'id_child' => $c->id, 'asset_number' => $c->asset_number, 'name' => $induk->get($c->id_parent)->name ?? '-',
            'location' => $induk->get($c->id_parent)->location ?? '-', 'id_denah' => $posisi->get($c->id),
        ])->values();

        return new PostResource(true, 'unit asset', $data);
    }

    public function denahTandai(Request $request)
    {
        $v = Validator::make($request->all(), [
            'id_denah' => 'required|integer',
            'id_child' => 'required|integer',
            'x' => 'required|numeric|between:0,100',
            'y' => 'required|numeric|between:0,100',
            'catatan' => 'nullable|string|max:255',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        if (!DB::table('asset_denah')->where('id', $request->id_denah)->exists()) {
            return $this->gagal('Denah tidak ditemukan', 404);
        }
        $c = AssetChild::find($request->id_child);
        $a = $c ? Asset::find($c->id_parent) : null;
        if (!$c || !$a) {
            return $this->gagal('Unit asset tidak ditemukan', 404);
        }
        if (($a->lokasi_tipe ?? 'kantor') !== 'kantor') {
            return $this->gagal('Aset ini melekat pada orang, bukan di kantor. Ubah lokasinya ke "Di kantor" dulu untuk menandainya di denah.');
        }
        $ada = DB::table('asset_denah_titik')->where('id_child', $c->id)->first();
        $data = [
            'id_denah' => $request->id_denah, 'x' => round($request->x, 3), 'y' => round($request->y, 3),
            'catatan' => $request->catatan, 'dipasang_oleh' => Employe::employeId(), 'updated_at' => now(),
        ];
        if ($ada) {
            DB::table('asset_denah_titik')->where('id', $ada->id)->update($data);
        } else {
            DB::table('asset_denah_titik')->insert($data + ['id_child' => $c->id, 'created_at' => now()]);
        }
        $this->log($a->id, ($ada ? 'Memindahkan' : 'Menandai') . ' posisi ' . $c->asset_number . ' di denah kantor');

        return new PostResource(true, $c->asset_number . ' ditandai di denah', []);
    }

    public function denahLepas(Request $request)
    {
        $t = DB::table('asset_denah_titik')->where('id_child', (int) $request->id_child)->first();
        if (!$t) {
            return $this->gagal('Penanda tidak ditemukan', 404);
        }
        DB::table('asset_denah_titik')->where('id', $t->id)->delete();
        $c = AssetChild::find($t->id_child);
        if ($c) {
            $this->log($c->id_parent, 'Melepas penanda posisi ' . $c->asset_number . ' dari denah kantor');
        }

        return new PostResource(true, 'Penanda dilepas', []);
    }
}
