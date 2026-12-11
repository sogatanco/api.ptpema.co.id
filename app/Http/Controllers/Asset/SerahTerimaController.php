<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Employe;
use App\Models\Inven\Asset;
use App\Models\Inven\AssetChild;
use App\Models\Inven\AssetLog;
use App\Models\Structure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

// Berita acara serah terima / serah kembali aset kantor. Kelengkapan diisi PIC Aset sebelum dicetak,
// lalu berkas bertanda tangan diunggah sebagai bukti.
class SerahTerimaController extends Controller
{
    private function gagal($pesan, $kode = 422)
    {
        return response()->json(['success' => false, 'message' => $pesan, 'data' => null], $kode);
    }

    private function jabatan($employeId)
    {
        return $employeId ? Structure::where('employe_id', $employeId)->value('position_name') : null;
    }

    private function log($idAsset, $aktivitas)
    {
        $l = new AssetLog();
        $l->id_asset = $idAsset;
        $l->id_employee = Employe::employeId();
        $l->activity = mb_substr($aktivitas, 0, 250);
        $l->save();
    }

    private function bentuk($r)
    {
        $r->unit = json_decode($r->unit ?? '[]', true) ?: [];
        $r->kelengkapan = json_decode($r->kelengkapan ?? '[]', true) ?: [];

        return $r;
    }

    public function daftar($id)
    {
        $asset = Asset::withTrashed()->find($id);
        if (!$asset) {
            return $this->gagal('Asset tidak ditemukan', 404);
        }
        $data = DB::table('asset_serah_terima')->where('id_asset', $id)->orderByDesc('id')->get()->map(fn ($r) => $this->bentuk($r));
        $unit = AssetChild::where('id_parent', $id)->orderBy('asset_number')->pluck('asset_number');

        return new PostResource(true, 'daftar serah terima', ['asset' => ['id' => $asset->id, 'name' => $asset->name, 'has_child' => (bool) ($asset->has_child ?? true)], 'unit' => $unit, 'data' => $data]);
    }

    public function simpan(Request $request)
    {
        $v = Validator::make($request->all(), [
            'id_asset' => 'required|integer',
            'jenis' => 'required|in:serah_terima,serah_kembali',
            'tanggal' => 'required|date',
            'pihak1_id' => 'required|string|max:50',
            'pihak2_id' => 'required|string|max:50|different:pihak1_id',
            'unit' => 'required|array|min:1|max:500',
            'unit.*' => 'string|max:100',
            'kelengkapan' => 'nullable|array|max:30',
            'kelengkapan.*.nama' => 'required|string|max:150',
            'kelengkapan.*.jumlah' => 'required|integer|min:1|max:9999',
            'kelengkapan.*.satuan' => 'nullable|string|max:30',
            'kelengkapan.*.kondisi' => 'nullable|string|max:50',
            'kondisi' => 'nullable|string|max:100',
            'mengetahui_nama' => 'nullable|string|max:150',
            'mengetahui_jabatan' => 'nullable|string|max:150',
        ], ['pihak2_id.different' => 'Pihak pertama dan pihak kedua tidak boleh orang yang sama'], ['pihak1_id' => 'pihak pertama', 'pihak2_id' => 'pihak kedua', 'unit' => 'unit aset']);
        if ($v->fails()) {
            return $this->gagal($v->errors()->first());
        }
        $asset = Asset::find($request->id_asset);
        if (!$asset) {
            return $this->gagal('Asset tidak ditemukan', 404);
        }
        $nomorSah = AssetChild::where('id_parent', $asset->id)->pluck('asset_number')->all();
        $unit = array_values(array_unique($request->unit));
        if (array_diff($unit, $nomorSah)) {
            return $this->gagal('Ada unit yang bukan milik asset ini');
        }
        $p = Employe::whereIn('employe_id', [$request->pihak1_id, $request->pihak2_id])->pluck('first_name', 'employe_id');
        if (!$p->has($request->pihak1_id) || !$p->has($request->pihak2_id)) {
            return $this->gagal('Karyawan tidak ditemukan');
        }
        $kelengkapan = collect($request->kelengkapan ?? [])->map(fn ($k) => [
            'nama' => trim($k['nama']), 'jumlah' => (int) $k['jumlah'], 'satuan' => trim($k['satuan'] ?? '') ?: 'Unit', 'kondisi' => trim($k['kondisi'] ?? '') ?: 'Baik',
        ])->values();

        $id = DB::table('asset_serah_terima')->insertGetId([
            'id_asset' => $asset->id,
            'jenis' => $request->jenis,
            'tanggal' => date('Y-m-d', strtotime($request->tanggal)),
            'pihak1_id' => $request->pihak1_id, 'pihak1_nama' => $p[$request->pihak1_id], 'pihak1_jabatan' => $this->jabatan($request->pihak1_id),
            'pihak2_id' => $request->pihak2_id, 'pihak2_nama' => $p[$request->pihak2_id], 'pihak2_jabatan' => $this->jabatan($request->pihak2_id),
            'unit' => json_encode($unit),
            'kelengkapan' => json_encode($kelengkapan),
            'kondisi' => trim((string) $request->kondisi) ?: 'Baik',
            'mengetahui_nama' => $request->mengetahui_nama ? trim($request->mengetahui_nama) : null,
            'mengetahui_jabatan' => $request->mengetahui_jabatan ? trim($request->mengetahui_jabatan) : null,
            'dibuat_oleh' => Employe::employeId(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->log($asset->id, 'Buat berita acara ' . ($request->jenis === 'serah_kembali' ? 'serah kembali' : 'serah terima') . ': ' . $p[$request->pihak1_id] . ' → ' . $p[$request->pihak2_id]);

        return new PostResource(true, 'Berita acara dibuat', ['id' => $id]);
    }

    // berkas bertanda tangan: PDF atau foto
    public function unggah(Request $request, $id)
    {
        $v = Validator::make($request->all(), ['berkas' => 'required|string'], [], ['berkas' => 'berkas']);
        if ($v->fails()) {
            return $this->gagal($v->errors()->first());
        }
        $r = DB::table('asset_serah_terima')->where('id', $id)->first();
        if (!$r) {
            return $this->gagal('Berita acara tidak ditemukan', 404);
        }
        $isi = base64_decode(preg_replace('#^data:[^,]*,#', '', $request->berkas), true);
        if (!$isi || strlen($isi) > 10 * 1024 * 1024) {
            return $this->gagal('Berkas tidak valid atau lebih dari 10 MB');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($isi);
        $ekstensi = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if (!$ekstensi) {
            return $this->gagal('Berkas harus berupa PDF atau foto (JPG/PNG/WEBP)');
        }
        $nama = 'serah_terima/' . (int) $id . '/' . now()->format('YmdHis') . '.' . $ekstensi;
        if (!Storage::disk('public_inven')->put($nama, $isi)) {
            return $this->gagal('Berkas gagal disimpan', 500);
        }
        DB::table('asset_serah_terima')->where('id', $id)->update(['berkas' => $nama, 'updated_at' => now()]);
        $this->log($r->id_asset, 'Unggah berkas bertanda tangan berita acara #' . $id);

        return new PostResource(true, 'Berkas diunggah', ['berkas' => $nama]);
    }

    // hanya yang belum berkas (salah isi); yang sudah berkas dipertahankan sebagai bukti
    public function hapus($id)
    {
        $r = DB::table('asset_serah_terima')->where('id', $id)->first();
        if (!$r) {
            return $this->gagal('Berita acara tidak ditemukan', 404);
        }
        if ($r->berkas) {
            return $this->gagal('Berita acara yang sudah ada berkas bertanda tangan tidak dapat dihapus');
        }
        DB::table('asset_serah_terima')->where('id', $id)->delete();
        $this->log($r->id_asset, 'Hapus berita acara #' . $id);

        return new PostResource(true, 'Berita acara dihapus', []);
    }

    // ---------------------------------------------------------------- wajib dokumen saat penanggung jawab berganti

    public static function idPenanggungJawab($responsible): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($m) => trim(str_replace('//', '', $m)), explode(',', (string) $responsible)))));
    }

    private static function galat($pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan, 'data' => null], 422);
    }

    private static function bacaDokumen(string $data): array
    {
        $isi = base64_decode(preg_replace('#^data:[^,]*,#', '', $data), true);
        if (!$isi || strlen($isi) > 10 * 1024 * 1024) {
            return ['galat' => 'Dokumen tidak valid atau lebih dari 10 MB'];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($isi);
        $ekstensi = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if (!$ekstensi) {
            return ['galat' => 'Dokumen harus berupa PDF atau foto (JPG/PNG/WEBP)'];
        }

        return ['isi' => $isi, 'ekstensi' => $ekstensi];
    }

    /**
     * Penanggung jawab dihapus -> wajib dokumen serah kembali (dok_serah_kembali);
     * penanggung jawab ditambah -> wajib dokumen serah terima (dok_serah_terima).
     * $perubahan: [idAsset => ['lama' => [id...], 'baru' => [id...]]]. Mengembalikan [response galat|null, dokumen].
     */
    public static function periksa(Request $request, array $perubahan): array
    {
        $hapus = $tambah = false;
        foreach ($perubahan as $c) {
            $hapus = $hapus || count(array_diff($c['lama'], $c['baru'])) > 0;
            $tambah = $tambah || count(array_diff($c['baru'], $c['lama'])) > 0;
        }
        $dok = [];
        foreach (['serah_kembali' => $hapus, 'serah_terima' => $tambah] as $jenis => $wajib) {
            if (!$wajib) {
                continue;
            }
            $mentah = $request->input('dok_' . $jenis);
            if (!is_string($mentah) || $mentah === '') {
                return [self::galat($jenis === 'serah_kembali'
                    ? 'Penanggung jawab dihapus: unggah dokumen serah kembali (bukti serah kembali aset)'
                    : 'Penanggung jawab ditambahkan: unggah dokumen serah terima (bukti terima aset)'), []];
            }
            $d = self::bacaDokumen($mentah);
            if (isset($d['galat'])) {
                return [self::galat($d['galat']), []];
            }
            $dok[$jenis] = $d;
        }

        // kelengkapan (tas, charger, dst.) yang ikut dicatat pada berita acara
        if ($dok) {
            $v = Validator::make($request->all(), [
                'kelengkapan' => 'nullable|array|max:30',
                'kelengkapan.*.nama' => 'required|string|max:150',
                'kelengkapan.*.jumlah' => 'required|integer|min:1|max:9999',
                'kelengkapan.*.satuan' => 'nullable|string|max:30',
                'kelengkapan.*.kondisi' => 'nullable|string|max:50',
            ], [], ['kelengkapan.*.nama' => 'nama kelengkapan', 'kelengkapan.*.jumlah' => 'jumlah kelengkapan']);
            if ($v->fails()) {
                return [self::galat($v->errors()->first()), []];
            }
            $dok['_kelengkapan'] = collect($request->kelengkapan ?? [])->map(fn ($k) => [
                'nama' => trim($k['nama']), 'jumlah' => (int) $k['jumlah'], 'satuan' => trim($k['satuan'] ?? '') ?: 'Unit', 'kondisi' => trim($k['kondisi'] ?? '') ?: 'Baik',
            ])->values()->all();
        }

        return [null, $dok];
    }

    /** Simpan dokumen dan catat berita acara per aset/orang yang berubah. Dipanggil setelah perubahan tersimpan. */
    public static function catat(array $perubahan, array $dok): void
    {
        $kelengkapan = $dok['_kelengkapan'] ?? [];
        unset($dok['_kelengkapan']);
        if (!$dok) {
            return;
        }
        $berkas = [];
        foreach ($dok as $jenis => $d) {
            $nama = 'serah_terima/' . $jenis . '/' . now()->format('YmdHis') . '-' . substr(md5(uniqid('', true)), 0, 6) . '.' . $d['ekstensi'];
            Storage::disk('public_inven')->put($nama, $d['isi']);
            $berkas[$jenis] = $nama;
        }
        $pic = Employe::employeId();
        $semua = [$pic];
        foreach ($perubahan as $c) {
            $semua = array_merge($semua, $c['lama'], $c['baru']);
        }
        $nama = Employe::whereIn('employe_id', array_unique($semua))->pluck('first_name', 'employe_id');
        $jabatan = Structure::whereIn('employe_id', array_unique($semua))->pluck('position_name', 'employe_id');
        $baris = fn ($id) => [$id, $nama->get($id) ?? $id, $jabatan->get($id)];
        $log = new self();
        $tahu = self::pukUmum();

        foreach ($perubahan as $idAsset => $c) {
            $rencana = [];
            foreach (array_diff($c['lama'], $c['baru']) as $id) {
                $rencana[] = ['serah_kembali', $baris($id), $baris($pic)]; // pemegang lama mengembalikan ke PIC
            }
            foreach (array_diff($c['baru'], $c['lama']) as $id) {
                $rencana[] = ['serah_terima', $baris($pic), $baris($id)]; // PIC menyerahkan ke pemegang baru
            }
            foreach ($rencana as [$jenis, $p1, $p2]) {
                if (!isset($berkas[$jenis])) {
                    continue;
                }
                $unit = $c['unit'] ?? AssetChild::where('id_parent', $idAsset)->pluck('asset_number')->all();
                DB::table('asset_serah_terima')->insert([
                    'id_asset' => $idAsset, 'jenis' => $jenis, 'tanggal' => now()->toDateString(),
                    'pihak1_id' => $p1[0], 'pihak1_nama' => $p1[1], 'pihak1_jabatan' => $p1[2],
                    'pihak2_id' => $p2[0], 'pihak2_nama' => $p2[1], 'pihak2_jabatan' => $p2[2],
                    'unit' => json_encode($unit), 'kelengkapan' => json_encode($kelengkapan), 'kondisi' => 'Baik',
                    'mengetahui_nama' => $tahu['nama'], 'mengetahui_jabatan' => $tahu['jabatan'],
                    'berkas' => $berkas[$jenis], 'dibuat_oleh' => $pic, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $log->log($idAsset, ($jenis === 'serah_kembali' ? 'Serah kembali: ' : 'Serah terima: ') . $p1[1] . ' → ' . $p2[1] . ' (dokumen terlampir)');
            }
        }
    }

    /** PUK (pimpinan unit kerja) Divisi Umum, yang "mengetahui" pada berita acara: dinamis mengikuti data divisi. */
    public static function pukUmum(): array
    {
        $id = DB::table('divisions')->where('organization_name', 'Divisi Umum')->value('PUK')
            ?: DB::table('divisions')->where('organization_name', 'like', '%Umum%')->value('PUK');
        if (!$id) {
            return ['id' => null, 'nama' => null, 'jabatan' => null];
        }

        return ['id' => $id, 'nama' => Employe::where('employe_id', $id)->value('first_name'), 'jabatan' => Structure::where('employe_id', $id)->value('position_name')];
    }

    public function mengetahui()
    {
        return new PostResource(true, 'mengetahui', self::pukUmum());
    }

    // jabatan karyawan, untuk mengisi formulir
    public function jabatanKaryawan($employeId)
    {
        return new PostResource(true, 'jabatan', ['jabatan' => $this->jabatan($employeId)]);
    }
}
