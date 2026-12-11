# Urutan push modul Asset ke server

Semua script SQL sudah diuji berurutan pada MySQL 8.0 (skema dasar tanpa fitur baru), dijalankan dua kali (idempotent), lalu di-rollback berurutan terbalik sampai bersih.

## 0. Persiapan
1. Backup database utama (`ptpemaco_apam`) dan folder `public/inven`.
2. Rencanakan jam sepi; tidak perlu maintenance mode.

## 1. Script SQL (database `ptpemaco_apam`), urut

| # | File | Isi | Catatan |
|---|------|-----|---------|
| 1 | `2026-12-09/aset_umum.sql` | impor 82 aset umum | **Hanya bila belum pernah dijalankan.** Nomor yang sudah ada dilewati. Bila memakai klien `mysql` CLI di Windows tambahkan `--default-character-set=utf8mb4`. |
| 2 | `2026-12-10/aset_fitur.sql` | kolom assets (status, arsip, lokasi_tipe, has_child) + tabel opname & denah | Memakai `DELIMITER`. Di phpMyAdmin/GUI yang menolak DELIMITER pakai `aset_fitur_polos.sql`. Sudah mencakup `lokasi_tipe`, jadi **`aset_lokasi_tipe.sql` TIDAK perlu dijalankan.** |
| 3 | `2026-12-10/aset_status_bukti.sql` | kolom `assets.status_bukti` | |
| 4 | `2026-12-10/aset_serah_terima.sql` | tabel `asset_serah_terima` | |
| 5 | `2026-12-11/servis_foto.sql` | kolom `asset_servis.foto` | |
| 6 | `2026-12-10/denah_kantor.sql` | daftar denah Gedung Depan & Belakang | Salin PNG dulu (langkah 2) |
| 7 | `2026-12-10/denah_pac_musalla.sql` | daftar denah Gedung PAC & Musalla | Salin PNG dulu (langkah 2) |

Contoh: `mysql -u USER -p ptpemaco_apam < db/2026-12-10/aset_fitur.sql`

Tidak perlu `php artisan migrate`: migrasi di `database/migrations/2026_12_1*` setara dengan SQL di atas. Jangan jalankan keduanya pada server yang sama kecuali memang ingin (migrasi juga aman diulang karena memeriksa kolom/tabel yang sudah ada).

### Hosting tanpa akses `information_schema` (galat #1044)
Akun database server (`ptpemaco`) tidak boleh membaca `information_schema`, jadi script berpenjaga (`aset_fitur.sql`, `aset_status_bukti.sql`, `servis_foto.sql`, `aset_lokasi_tipe.sql`) gagal. Pakai versi polos, masing-masing dijalankan SEKALI:
- langkah 2 -> `aset_fitur_polos.sql`
- langkah 3 -> `aset_status_bukti_polos.sql`
- langkah 5 -> `servis_foto_polos.sql`
Bila muncul "Duplicate column name", kolom itu sudah ada (mis. dari eksekusi sebelumnya yang sebagian berhasil): lewati bagian itu. Langkah 4, 6, 7 dan impor aset tidak memakai `information_schema`.

## 2. Berkas gambar denah
Salin dari repo ke server (folder harus dapat ditulis web server):

```
database/data/denah/gedung_depan.png                   -> public/inven/denah/pema_gedung_depan.png
database/data/denah/gedung_belakang.png                -> public/inven/denah/pema_gedung_belakang.png
database/data/denah/gedung_pac.png                     -> public/inven/denah/pema_gedung_pac.png
database/data/denah/musalla_rapat_internasional.png    -> public/inven/denah/pema_musalla_rapat_internasional.png
```

Pastikan juga ada dan dapat ditulis: `public/inven/status`, `public/inven/servis/foto`, `public/inven/serah_terima` (dibuat otomatis oleh aplikasi bila izin folder induk `public/inven` benar).

## 3. Deploy backend (repo `api.ptpema.co.id`)
Urutan: SQL (langkah 1) -> salin PNG (langkah 2) -> push/pull kode backend. Kode baru memakai kolom baru, jadi SQL harus lebih dulu.
- File baru/ubah: `InvController.php`, `InvTambahanController.php`, `SerahTerimaController.php`, `Models/Inven/Asset.php`, `routes/dapi.php`, migrasi, `database/data/denah/`, `db/`.
- Setelah pull: `php artisan route:clear` (dan `route:cache` bila dipakai), `php artisan config:clear`.

## 4. Deploy frontend (repo `pema-sys-front`)
Backend harus sudah hidup lebih dulu (halaman Asset memanggil endpoint baru).
- `npm run build` lalu unggah hasil build / push sesuai alur Hostinger yang dipakai (env tetap dari Hostinger, bukan repo).
- Paket `docx` harus terpasang (`npm install` sudah mencakup bila ada di package.json).

## 5. Verifikasi
1. Menu Asset terbuka di tab **Dashboard**; angka tampil.
2. Denah Kantor: 4 denah tampil gambarnya (bukan gambar rusak).
3. Ubah penanggung jawab aset -> diminta unggah dokumen; "Unduh format Word" menghasilkan .docx.
4. Pengajuan servis dengan foto; hasilnya muncul di detail.
5. Arsipkan lalu pulihkan satu aset uji.

## Rollback
Jalankan file `*_rollback.sql` dengan urutan **terbalik**: servis_foto, denah_pac_musalla, denah_kantor, aset_serah_terima, aset_status_bukti, aset_fitur, (aset_umum). `aset_umum_rollback.sql` sengaja tidak menghapus `125-PEMA-PDM-VI-2025` karena sudah ada sebelumnya di server. Kembalikan kode backend/frontend ke commit sebelumnya.
