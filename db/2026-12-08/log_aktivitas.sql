-- Log aktivitas pengguna (2026-12-08): login, login gagal, logout, buka menu, unduh/buka dokumen, dan aksi (simpan/ubah/hapus) di aplikasi,
-- lengkap dengan IP, ID perangkat, dan browser/OS. Hanya SuperAdmin yang bisa melihatnya (Setting > Log Aktivitas).
--   jenis: login | login_gagal | logout | menu | unduh | aksi
--   ip        : IP klien (CF-Connecting-IP / X-Forwarded-For bila lewat Cloudflare/proxy), ip_rantai: seluruh rantai header untuk pemeriksaan
--   device_id : ID acak per browser (disimpan di browser pengguna). Alamat MAC TIDAK bisa dibaca web: browser tidak pernah mengirimnya dan
--               server hanya melihat IP (lewat Cloudflare/NAT bahkan bukan IP perangkat), jadi device_id yang dipakai untuk mengenali perangkat.
-- Isi permintaan (password, file, pesan chat) TIDAK disimpan. Catatan lebih lama dari 180 hari dihapus otomatis (aktivitas:bersihkan).
-- Tabel baru; tidak mengubah tabel yang ada. Aman dijalankan berulang. Rollback: log_aktivitas_rollback.sql

CREATE TABLE IF NOT EXISTS `ptpemaco_apam`.`log_aktivitas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `employe_id` VARCHAR(30) NULL DEFAULT NULL,
  `nama` VARCHAR(120) NULL DEFAULT NULL,
  `jenis` VARCHAR(16) NOT NULL,
  `modul` VARCHAR(60) NULL DEFAULT NULL,
  `deskripsi` VARCHAR(255) NULL DEFAULT NULL,
  `metode` VARCHAR(8) NULL DEFAULT NULL,
  `path` VARCHAR(255) NULL DEFAULT NULL,
  `status` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `ip` VARCHAR(45) NULL DEFAULT NULL,
  `ip_rantai` VARCHAR(255) NULL DEFAULT NULL,
  `device_id` VARCHAR(64) NULL DEFAULT NULL,
  `perangkat` VARCHAR(120) NULL DEFAULT NULL,
  `user_agent` VARCHAR(512) NULL DEFAULT NULL,
  `sesi_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `log_aktivitas_waktu_idx` (`created_at`),
  KEY `log_aktivitas_user_waktu_idx` (`user_id`, `created_at`),
  KEY `log_aktivitas_jenis_waktu_idx` (`jenis`, `created_at`),
  KEY `log_aktivitas_ip_idx` (`ip`),
  KEY `log_aktivitas_device_idx` (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT COUNT(*) AS tabel_ada FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'ptpemaco_apam' AND TABLE_NAME = 'log_aktivitas';
