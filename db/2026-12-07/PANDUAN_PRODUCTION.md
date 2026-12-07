# Panduan production 2026-12-07

Fitur yang ikut dirilis: SPPD luar negeri (pilih negara per benua, uang harian USD, hotel rate luar provinsi, kurs BI di voucher), penggunaan anggaran renbis di layar approval, upload bukti bayar PDF/JPG/PNG, satu file Excel voucher + tabel biaya, dan upload realisasi hingga 100 MB per file.

Urutan: **1. Database → 2. Deploy kode → 3. `.env` → 4. Server → 5. Uji → (6. Rollback bila perlu)**

Semua perintah di bawah dijalankan di **server API**, di folder proyek (ganti `/path/ke/api` dengan lokasi sebenarnya). Perintah yang butuh hak admin diawali `sudo`.

---

## 1. Database (MySQL server)

Backup dulu, lalu jalankan script (aman diulang; nama database sudah tertulis di dalam script):

```bash
cd /path/ke/api
mysqldump -u USER -p ptpemaco_sppdnew > ~/ptpemaco_sppdnew_sebelum_2026-12-07.sql
mysql -u USER -p --default-character-set=utf8mb4 < db/2026-12-07/sppd_luar_negeri.sql
```

Periksa hasilnya (harus: `96`, satu baris kolom `id_negara`, tiga tabel):

```bash
mysql -u USER -p -e "
SELECT COUNT(*) AS jumlah_negara FROM ptpemaco_sppdnew.negara_sppds;
SHOW COLUMNS FROM ptpemaco_sppdnew.tujuan_sppds LIKE 'id_negara';
SHOW TABLES FROM ptpemaco_sppdnew WHERE Tables_in_ptpemaco_sppdnew IN ('negara_sppds','kurs_bi_sppds','sppd_kurs_voucher');"
```

Script membuat: tabel `negara_sppds` (96 negara + tarif USD), kolom `tujuan_sppds.id_negara`, tabel `kurs_bi_sppds` (cache kurs), dan `sppd_kurs_voucher` (kurs yang dipakai tiap voucher). Fitur lain tidak butuh script.

---

## 2. Deploy kode

File backend yang berubah: `app/Services/Sppd/KursBi.php` (baru), `LuarNegeri.php` (baru), `UangMuka.php`, `app/Http/Controllers/Sppd/PengajuanController.php`, `StaticDataController.php`, `RenbisController.php`, `routes/dapi.php`.

Setelah kode di server (git pull / upload):

```bash
cd /path/ke/api
php artisan cache:clear
php artisan route:clear
php artisan config:clear
```

Front-end: build ulang di mesin Anda (`npm run build`) lalu deploy hasil build.

Jangan ikut di-deploy/commit: `.env` front-end yang berubah di git, serta file PDF/Excel di root folder API (`*.pdf`, `UM SPPD ... .xlsx`, `IMG_2942.HEIC`, dan sejenisnya).

---

## 3. Ubah `.env` (server API)

Hanya satu variabel baru, **dan hanya bila PHP server gagal memverifikasi sertifikat BI**. Di Linux `curl.cainfo` dan `openssl.cafile` yang `no value` itu normal (curl memakai sertifikat sistem di `/etc/ssl/certs`), jadi jangan menilai dari itu. Tes langsung dari server:

```bash
cd /path/ke/api
php -r '$c=curl_init("https://www.bi.go.id/id"); curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>30,CURLOPT_NOBODY=>1]); curl_exec($c); echo "errno=",curl_errno($c)," ",curl_error($c)," HTTP ",curl_getinfo($c,CURLINFO_HTTP_CODE),"\n";'
```

- `errno=0` dan `HTTP 200`/`302`: **lewati bagian ini** (tidak perlu mengubah `.env`).
- `errno=60` ("SSL certificate problem"): tambahkan variabel di bawah. Bila `ls` menunjukkan filenya tidak ada, pasang dulu: `apt install -y ca-certificates`.
- `errno=28` (timeout), `6`/`7` (tidak terjangkau), atau `56` (koneksi diputus): bukan masalah sertifikat; lihat 4f (firewall/jaringan), atau coba ulang beberapa saat.
- Bila perlu menambahkan (pilih path sesuai OS; cek filenya ada):

```bash
cd /path/ke/api
ls /etc/ssl/certs/ca-certificates.crt        # Debian/Ubuntu
ls /etc/pki/tls/certs/ca-bundle.crt          # CentOS/RHEL/Alma

# Debian/Ubuntu:
grep -q '^KURS_BI_CA_BUNDLE=' .env || echo 'KURS_BI_CA_BUNDLE=/etc/ssl/certs/ca-certificates.crt' >> .env
# CentOS/RHEL/Alma (ganti baris di atas dengan ini):
# grep -q '^KURS_BI_CA_BUNDLE=' .env || echo 'KURS_BI_CA_BUNDLE=/etc/pki/tls/certs/ca-bundle.crt' >> .env

php artisan config:clear
```

Tidak ada perubahan `.env` untuk fitur lain.

---

## 4. Atur server

### a. Cek dulu jenis server yang dipakai

```bash
ps aux | grep -E "nginx|apache2|httpd|litespeed|php-fpm" | grep -v grep | head
php -v | head -1
php-fpm -v 2>/dev/null | head -1 || ls /etc/php 2>/dev/null
```

- Ada `nginx` → ikuti **4b (Nginx)**.
- Ada `apache2`/`httpd`/`litespeed` → ikuti **4c (Apache/LiteSpeed)**.
- Hosting cPanel/shared (tanpa akses root) → ikuti **4d**.

### b. Nginx (upload 100 MB + kurs BI)

Cari konfigurasi yang aktif dan apakah sudah ada batasnya:

```bash
sudo nginx -T 2>/dev/null | grep -nE "server_name|client_max_body_size|fastcgi_read_timeout|proxy_read_timeout"
```

Pasang pengaturan (file tambahan di `conf.d`, tidak menyentuh konfigurasi lama), lalu uji dan reload:

```bash
sudo tee /etc/nginx/conf.d/sppd-upload.conf > /dev/null <<'EOF'
client_max_body_size 700m;
client_body_timeout 300s;
fastcgi_read_timeout 300s;
proxy_read_timeout 300s;
EOF
sudo nginx -t && sudo systemctl reload nginx
```

Bila hasil `nginx -T` tadi menunjukkan `client_max_body_size` atau `*_read_timeout` yang sudah ditulis di dalam blok `server`/`location` API, nilai di blok itu yang menang: edit nilainya di file tersebut menjadi `700m` dan `300s`, lalu `sudo nginx -t && sudo systemctl reload nginx`.

### c. Apache / LiteSpeed

Apache tidak membatasi ukuran body secara bawaan. Yang perlu dipastikan hanya timeout:

```bash
sudo grep -rnE "^\s*(Timeout|LimitRequestBody)" /etc/apache2 /etc/httpd 2>/dev/null
```

Bila `Timeout` kurang dari 300, naikkan (Debian/Ubuntu):

```bash
sudo sed -i 's/^Timeout .*/Timeout 300/' /etc/apache2/apache2.conf
sudo apache2ctl configtest && sudo systemctl reload apache2
```

(RHEL/Alma: file `/etc/httpd/conf/httpd.conf`, reload dengan `sudo systemctl reload httpd`.) Bila ada baris `LimitRequestBody`, hapus atau ubah menjadi `734003200` (700 MB).

### d. Hosting cPanel / shared

Tidak ada akses nginx/apache: atur lewat **cPanel → MultiPHP INI Editor** (pilih domain API) isi `upload_max_filesize = 128M`, `post_max_size = 1200M`, `memory_limit = 2048M`, `max_execution_time = 300`, `max_input_time = 300`. Bila batas ukuran masih menolak, minta penyedia hosting menaikkan batas body request menjadi 700 MB.

### e. PHP (semua jenis server): `public/.user.ini`

Nilai sekarang: `post_max_size 600M`, `memory_limit 1024M`. Naikkan **bila RAM server cukup** (satu file 100 MB memakai sekitar 400 MB memori PHP, dan semua file realisasi dikirim dalam satu request; dengan 1024M aman sekitar 2 file 100 MB sekali simpan):

```bash
cd /path/ke/api/public
cp .user.ini .user.ini.bak
sed -i 's/^post_max_size.*/post_max_size = 1200M/; s/^memory_limit.*/memory_limit = 2048M/' .user.ini
cat .user.ini
```

`.user.ini` baru berlaku sekitar 5 menit (hanya untuk PHP FPM/FastCGI; untuk `mod_php`, ubah `php.ini`). Untuk memaksa langsung: `sudo systemctl reload php8.3-fpm` (ganti `8.3` dengan versi PHP Anda; lihat `ls /etc/php`).

Cek nilai yang benar-benar berlaku lewat web (file sementara, **hapus setelahnya**):

```bash
cd /path/ke/api/public
echo '<?php echo ini_get("post_max_size")," | ",ini_get("memory_limit")," | ",ini_get("upload_max_filesize")," | ",ini_get("max_execution_time");' > _cek_ini.php
curl -s https://DOMAIN-API/_cek_ini.php; echo
rm _cek_ini.php
```

### f. Kurs BI: pastikan server bisa menjangkau BI

```bash
curl -sS -m 30 -o /dev/null -w "HTTP %{http_code}\n" https://www.bi.go.id/id
```

Hasil `HTTP 200` atau `302` berarti terjangkau. Kalau `timeout`/`refused`, buka akses HTTPS keluar ke `www.bi.go.id` di firewall server. (Sebagai pembanding, pada beberapa percobaan BI sesekali memutus koneksi; aplikasi sudah mencoba ulang otomatis.)

---

## 5. Uji setelah deploy

1. **Pengajuan:** buat SPPD kategori Luar Negeri, pilih negara (per benua), simpan.
2. **Lembar persetujuan:** uang muka tampil dalam dolar dengan keterangan kurs dihitung saat penyajian uang muka; bagian "Penggunaan anggaran renbis" tampil dengan bar gradien.
3. **Lembar proses Keuangan:** panel "Kurs transaksi BI" memuat kurs; tombol Refresh bekerja.
4. **Voucher:** unduh dengan tanggal pilihan; file Excel punya tab Voucher, Tabel Biaya, dan Kurs; nama file mengikuti nama voucher.
5. **Pengajuan Biaya dan R Biaya** SPPD itu: kurs dan perhitungannya muncul dan sama dengan voucher.
6. **Upload realisasi:** satu file mendekati 100 MB; upload bukti bayar berupa gambar dan PDF.

Bila ada yang gagal, lihat log:

```bash
cd /path/ke/api
tail -n 50 storage/logs/laravel-$(date +%F).log
grep -a "Kurs BI gagal" storage/logs/laravel-*.log | tail -n 5
sudo tail -n 50 /var/log/nginx/error.log     # nginx; Apache: /var/log/apache2/error.log
```

Pesan "Kurs BI gagal diambil" memuat alasannya (sertifikat CA, koneksi, atau waktu habis).

---

## 6. Rollback

Database (menghapus 3 tabel dan kolom `id_negara`; SPPD luar negeri yang sudah dibuat kehilangan pilihan negaranya):

```bash
cd /path/ke/api
mysql -u USER -p < db/2026-12-07/sppd_luar_negeri_rollback.sql
```

Server: hapus `/etc/nginx/conf.d/sppd-upload.conf` (lalu `sudo nginx -t && sudo systemctl reload nginx`) dan kembalikan `public/.user.ini.bak` bila perlu. Kode: kembalikan commit sebelumnya, lalu `php artisan cache:clear`.
