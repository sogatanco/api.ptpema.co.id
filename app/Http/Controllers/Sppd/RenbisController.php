<?php

namespace App\Http\Controllers\Sppd;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Employe;
use App\Models\Sppd\Renbis;
use App\Models\Sppd\ListSppdRingan;
use App\Models\Sppd\SppdVoid;
use App\Models\Sppd\TujuanSppd;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Atur renbis (RKAP PEMA) per tahun. Hanya PUK (pimpinan unit kerja) divisi Keuangan:
 * orang yang tercatat di kolom PUK pada tabel divisions untuk divisi yang namanya memuat "Keuangan".
 */
class RenbisController extends Controller
{
    private function boleh(): bool
    {
        return DB::table('divisions')
            ->where('PUK', Employe::employeId())
            ->where('organization_name', 'like', '%Keuangan%')
            ->exists();
    }

    private function ditolak()
    {
        return response()->json(['success' => false, 'message' => 'Menu ini hanya untuk PUK divisi Keuangan.'], 403);
    }

    private function gagal(string $pesan, int $kode = 422)
    {
        return response()->json(['success' => false, 'message' => $pesan], $kode);
    }

    private function aturan(Request $request): array
    {
        return $request->validate([
            'renbis' => 'required|string|max:255',
            'tahun' => 'required|integer|between:2000,2100',
            'rkap' => 'required|numeric|min:0|max:999999999999999',
        ], [
            'renbis.required' => 'Nama renbis wajib diisi.',
            'tahun.required' => 'Tahun wajib diisi.',
            'rkap.required' => 'Nilai RKAP wajib diisi.',
            'rkap.min' => 'Nilai RKAP tidak boleh negatif.',
        ]);
    }

    /**
     * Pemakaian per renbis: [realisasi, pengajuan].
     * realisasi  = jumlah biaya riil yang sudah dicatat (realisasi_biaya).
     * pengajuan  = perkiraan biaya (hitungan_biaya) SPPD yang sudah approve (ditandatangani), tidak void, dan belum punya realisasi;
     *              SPPD yang sudah punya realisasi dihitung lewat realisasinya saja supaya tidak terhitung dua kali.
     */
    private function pemakaian(array $ids, ?int $kecualiSppd = null): array
    {
        if (!$ids) {
            return [collect(), collect()];
        }
        $db = DB::connection('mysql4');
        // $kecualiSppd: SPPD yang sedang diperiksa tidak ikut dihitung (ditampilkan terpisah sebagai bagian "SPPD ini")
        $realisasi = $db->table('realisasi_biaya')->whereIn('id_rkap', $ids)->when($kecualiSppd, fn ($q) => $q->where('id_sppd', '!=', $kecualiSppd))
            ->selectRaw('id_rkap, sum(jumlah_rill) as jumlah')->groupBy('id_rkap')->pluck('jumlah', 'id_rkap');

        $sudahRealisasi = $db->table('realisasi_biaya')->distinct()->pluck('id_sppd')->map(fn ($v) => (int) $v)->all();
        $void = SppdVoid::ids();
        $disetujui = ListSppdRingan::where('current_status', 'signed')->pluck('id')->map(fn ($v) => (int) $v)
            ->reject(fn ($v) => in_array($v, $sudahRealisasi, true) || in_array($v, $void, true) || $v === $kecualiSppd)->values()->all();

        $pengajuan = collect();
        if ($disetujui) {
            $pengajuan = $db->table('hitungan_biaya as h')
                ->join('tujuan_sppds as t', 't.id', '=', 'h.id')
                ->whereIn('t.rkap', $ids)->whereIn('h.id_sppd', $disetujui)
                ->selectRaw('t.rkap as rkap, sum(h.total_biaya) as jumlah')->groupBy('t.rkap')->pluck('jumlah', 'rkap');
        }

        return [$realisasi, $pengajuan];
    }

    /**
     * Penggunaan anggaran (RKAP) renbis yang dipilih SPPD ini, untuk layar approval: per renbis, terpakai oleh SPPD lain
     * (realisasi + perkiraan SPPD yang sudah approve), bagian SPPD ini, dan persentasenya terhadap RKAP.
     * Bagian SPPD ini = realisasinya bila sudah ada, selain itu perkiraan biayanya.
     */
    public function pemakaianSppd($id)
    {
        $db = DB::connection('mysql4');
        $idSppd = (int) $id;
        $ids = TujuanSppd::where('id_sppd', $idSppd)->whereNotNull('rkap')->pluck('rkap')->map(fn ($v) => (int) $v)->unique()->values()->all();
        if (!$ids) {
            return new PostResource(true, 'pemakaian renbis', []);
        }
        [$realisasi, $pengajuan] = $this->pemakaian($ids, $idSppd);

        $adaRealisasi = $db->table('realisasi_biaya')->where('id_sppd', $idSppd)->exists();
        $ini = $adaRealisasi
            ? $db->table('realisasi_biaya')->where('id_sppd', $idSppd)->whereIn('id_rkap', $ids)->selectRaw('id_rkap, sum(jumlah_rill) as jumlah')->groupBy('id_rkap')->pluck('jumlah', 'id_rkap')
            : $db->table('hitungan_biaya as h')->join('tujuan_sppds as t', 't.id', '=', 'h.id')->where('h.id_sppd', $idSppd)->whereIn('t.rkap', $ids)
                ->selectRaw('t.rkap as rkap, sum(h.total_biaya) as jumlah')->groupBy('t.rkap')->pluck('jumlah', 'rkap');

        $data = Renbis::whereIn('id', $ids)->orderBy('renbis')->get()->map(function ($r) use ($realisasi, $pengajuan, $ini) {
            $rkap = (float) $r->rkap;
            $lain = (float) ($realisasi[$r->id] ?? 0) + (float) ($pengajuan[$r->id] ?? 0);
            $bagianIni = (float) ($ini[$r->id] ?? 0);
            $persen = fn ($nilai) => $rkap > 0 ? round($nilai / $rkap * 100, 1) : null;

            return [
                'id' => $r->id, 'renbis' => $r->renbis, 'tahun' => (int) $r->tahun >= 2000 ? (int) $r->tahun : null, 'rkap' => $rkap,
                'terpakai' => $lain, 'persen_terpakai' => $persen($lain),
                'sppd_ini' => $bagianIni, 'setelah' => $lain + $bagianIni, 'persen_setelah' => $persen($lain + $bagianIni),
            ];
        })->values();

        return new PostResource(true, 'pemakaian renbis', $data);
    }

    // dipakai frontend untuk menampilkan atau menyembunyikan menu
    public function akses()
    {
        return new PostResource(true, 'akses renbis', ['akses' => $this->boleh()]);
    }

    // daftar renbis satu tahun (default tahun berjalan) beserta pilihan tahun yang tersedia
    public function index(Request $request)
    {
        if (!$this->boleh()) {
            return $this->ditolak();
        }
        // tahun=tanpa: renbis yang belum punya tahun (kosong atau tidak valid), ditampilkan di tab terpisah
        $tanpaTahun = $request->tahun === 'tanpa';
        $tahun = $tanpaTahun ? null : (int) ($request->tahun ?: date('Y'));
        $tahunTersedia = Renbis::query()->where('tahun', '>=', 2000)->distinct()->orderByDesc('tahun')->pluck('tahun')->map(fn ($t) => (int) $t)->all();
        if (!in_array((int) date('Y'), $tahunTersedia, true)) {
            $tahunTersedia[] = (int) date('Y');
            rsort($tahunTersedia);
        }

        $tanpa = fn ($q) => $q->where(fn ($w) => $w->whereNull('tahun')->orWhere('tahun', '<', 2000));
        $rows = ($tanpaTahun ? $tanpa(Renbis::query()) : Renbis::where('tahun', $tahun))->orderBy('renbis')->get();
        // jumlah pemakaian per renbis (SPPD), supaya kelihatan mana yang tidak bisa dihapus
        $dipakai = TujuanSppd::whereIn('rkap', $rows->pluck('id'))->selectRaw('rkap, count(*) as jml')->groupBy('rkap')->pluck('jml', 'rkap');
        [$realisasi, $pengajuan] = $this->pemakaian($rows->pluck('id')->all());
        $data = $rows->map(function ($r) use ($dipakai, $realisasi, $pengajuan) {
            $real = (float) ($realisasi[$r->id] ?? 0);
            $aju = (float) ($pengajuan[$r->id] ?? 0);

            return [
                'id' => $r->id,
                'renbis' => $r->renbis,
                'tahun' => (int) $r->tahun >= 2000 ? (int) $r->tahun : null,
                'rkap' => (int) $r->rkap,
                'dipakai' => (int) ($dipakai[$r->id] ?? 0),
                'realisasi' => $real,
                // realisasi + perkiraan biaya pengajuan yang sudah approve tetapi belum direalisasi
                'realisasi_pengajuan' => $real + $aju,
            ];
        });

        return new PostResource(true, 'data renbis', ['tahun' => $tanpaTahun ? 'tanpa' : $tahun, 'tahun_tersedia' => $tahunTersedia, 'jumlah_tanpa_tahun' => $tanpa(Renbis::query())->count(), 'data' => $data]);
    }

    public function store(Request $request)
    {
        if (!$this->boleh()) {
            return $this->ditolak();
        }
        $d = $this->aturan($request);
        if (Renbis::where('tahun', $d['tahun'])->whereRaw('LOWER(renbis) = ?', [mb_strtolower(trim($d['renbis']))])->exists()) {
            return $this->gagal('Renbis dengan nama itu sudah ada di tahun ' . $d['tahun'] . '.');
        }
        $r = Renbis::create(['renbis' => trim($d['renbis']), 'tahun' => $d['tahun'], 'rkap' => $d['rkap']]);

        return new PostResource(true, 'Renbis ditambahkan', ['id' => $r->id]);
    }

    /**
     * Impor renbis dari Excel (dibaca di peramban, dikirim sebagai daftar baris): { baris: [{ no, renbis, tahun, rkap }] }.
     * Tiap baris divalidasi seperti tambah satu per satu. Renbis yang sudah ada (tahun + nama sama, tanpa membedakan huruf besar-kecil)
     * dilewati, begitu juga duplikat di dalam file yang sama; baris tidak valid ditolak dengan alasannya. Baris valid lain tetap disimpan.
     */
    public function impor(Request $request)
    {
        if (!$this->boleh()) {
            return $this->ditolak();
        }
        $request->validate(['baris' => 'required|array|min:1|max:1000'], [
            'baris.required' => 'Tidak ada baris yang dibaca dari file.',
            'baris.max' => 'Maksimal 1.000 baris per impor.',
        ]);

        $ada = [];
        foreach (Renbis::query()->where('tahun', '>=', 2000)->get(['renbis', 'tahun']) as $r) {
            $ada[(int) $r->tahun . '|' . mb_strtolower(trim((string) $r->renbis))] = true;
        }
        $dalamFile = [];
        $ditambah = [];
        $dilewati = [];
        $ditolak = [];

        DB::connection('mysql4')->transaction(function () use ($request, &$ada, &$dalamFile, &$ditambah, &$dilewati, &$ditolak) {
            foreach (array_values((array) $request->input('baris')) as $i => $b) {
                $b = (array) $b;
                $no = (int) ($b['no'] ?? $i + 2);
                $nama = trim((string) ($b['renbis'] ?? ''));
                $tahun = $b['tahun'] ?? null;
                $rkap = $b['rkap'] ?? null;
                $tolak = function (string $alasan) use (&$ditolak, $no, $nama) {
                    $ditolak[] = ['no' => $no, 'renbis' => $nama, 'alasan' => $alasan];
                };

                if ($nama === '') {
                    $tolak('Nama renbis kosong.');
                } elseif (mb_strlen($nama) > 255) {
                    $tolak('Nama renbis lebih dari 255 karakter.');
                } elseif (!is_numeric($tahun) || (float) $tahun != (int) $tahun || (int) $tahun < 2000 || (int) $tahun > 2100) {
                    $tolak('Tahun tidak valid (harus 2000 sampai 2100).');
                } elseif (!is_numeric($rkap) || (float) $rkap < 0 || (float) $rkap > 999999999999999) {
                    $tolak('Nilai RKAP tidak valid (harus angka, tidak negatif).');
                } else {
                    $tahun = (int) $tahun;
                    $kunci = $tahun . '|' . mb_strtolower($nama);
                    if (isset($dalamFile[$kunci])) {
                        $dilewati[] = ['no' => $no, 'renbis' => $nama, 'tahun' => $tahun, 'alasan' => 'Duplikat dalam file (baris ' . $dalamFile[$kunci] . ').'];
                    } elseif (isset($ada[$kunci])) {
                        $dilewati[] = ['no' => $no, 'renbis' => $nama, 'tahun' => $tahun, 'alasan' => 'Sudah ada di tahun ' . $tahun . '.'];
                    } else {
                        Renbis::create(['renbis' => $nama, 'tahun' => $tahun, 'rkap' => round((float) $rkap)]);
                        $ditambah[] = ['no' => $no, 'renbis' => $nama, 'tahun' => $tahun];
                    }
                    $dalamFile[$kunci] = $no;
                }
            }
        });

        return new PostResource(true, count($ditambah) . ' renbis ditambahkan, ' . count($dilewati) . ' dilewati, ' . count($ditolak) . ' ditolak.', [
            'ditambah' => count($ditambah),
            'dilewati' => count($dilewati),
            'ditolak' => count($ditolak),
            'rincian_ditambah' => array_slice($ditambah, 0, 200),
            'rincian_dilewati' => array_slice($dilewati, 0, 200),
            'rincian_ditolak' => array_slice($ditolak, 0, 200),
        ]);
    }

    public function update(Request $request, $id)
    {
        if (!$this->boleh()) {
            return $this->ditolak();
        }
        $r = Renbis::find($id);
        if (!$r) {
            return $this->gagal('Renbis tidak ditemukan.', 404);
        }
        $d = $this->aturan($request);
        if (Renbis::where('id', '!=', $r->id)->where('tahun', $d['tahun'])->whereRaw('LOWER(renbis) = ?', [mb_strtolower(trim($d['renbis']))])->exists()) {
            return $this->gagal('Renbis dengan nama itu sudah ada di tahun ' . $d['tahun'] . '.');
        }
        $r->update(['renbis' => trim($d['renbis']), 'tahun' => $d['tahun'], 'rkap' => $d['rkap']]);

        return new PostResource(true, 'Renbis diperbarui', []);
    }

    public function destroy($id)
    {
        if (!$this->boleh()) {
            return $this->ditolak();
        }
        $r = Renbis::find($id);
        if (!$r) {
            return $this->gagal('Renbis tidak ditemukan.', 404);
        }
        // renbis yang sudah dipakai SPPD atau booking rapat tidak boleh dihapus: datanya akan kehilangan acuan
        $sppd = TujuanSppd::where('rkap', $r->id)->count();
        $rapat = DB::table('meetings')->where('renbis_id', $r->id)->count();
        if ($sppd > 0 || $rapat > 0) {
            return $this->gagal("Renbis ini sudah dipakai ($sppd tujuan SPPD, $rapat booking rapat) sehingga tidak bisa dihapus. Ubah namanya bila perlu.");
        }
        $r->delete();

        return new PostResource(true, 'Renbis dihapus', []);
    }
}
