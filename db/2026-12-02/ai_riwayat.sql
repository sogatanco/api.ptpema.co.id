-- Riwayat dan pemakaian Agen AI (Alischa) per karyawan, 2026-12-02: superuser dapat melihat percakapan dan jumlah token tiap karyawan di Setting.
-- ai_percakapan : satu baris per percakapan (milik satu akun). ai_pesan : satu baris per pesan (pengguna atau asisten) beserta token untuk jawaban.
-- Yang disimpan: teks pesan dan jawaban, nama / jenis / ukuran lampiran (isi lampiran TIDAK disimpan), model, token, status. Karyawan diberi tahu di panel bahwa percakapan dicatat.
-- Jalankan:  mysql -u <user> -p < ai_riwayat.sql      Rollback: ai_riwayat_rollback.sql (menghapus seluruh riwayat)

CREATE TABLE IF NOT EXISTS ptpemaco_apam.ai_percakapan (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  employe_id VARCHAR(255) NOT NULL,
  judul VARCHAR(160) NULL,
  jumlah_pesan INT UNSIGNED NOT NULL DEFAULT 0,
  token_masuk BIGINT UNSIGNED NOT NULL DEFAULT 0,
  token_keluar BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY ai_percakapan_employe (employe_id, updated_at),
  KEY ai_percakapan_user (user_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ptpemaco_apam.ai_pesan (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_percakapan BIGINT UNSIGNED NOT NULL,
  peran VARCHAR(12) NOT NULL,
  isi MEDIUMTEXT NULL,
  lampiran TEXT NULL,
  model VARCHAR(60) NULL,
  token_masuk INT UNSIGNED NULL,
  token_keluar INT UNSIGNED NULL,
  status VARCHAR(20) NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY ai_pesan_percakapan (id_percakapan, id),
  KEY ai_pesan_waktu (created_at),
  CONSTRAINT ai_pesan_percakapan_fk FOREIGN KEY (id_percakapan) REFERENCES ptpemaco_apam.ai_percakapan (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

SELECT 'ai_riwayat siap' AS hasil, (SELECT COUNT(*) FROM ptpemaco_apam.ai_percakapan) AS percakapan, (SELECT COUNT(*) FROM ptpemaco_apam.ai_pesan) AS pesan;
