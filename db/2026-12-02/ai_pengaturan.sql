-- Pengaturan Agen AI (Claude), 2026-12-02: tempat superuser menyimpan kunci API Anthropic, model, dan tingkat usaha lewat halaman Setting.
-- Kunci API disimpan terenkripsi oleh aplikasi (APP_KEY Laravel), bukan teks biasa. Tabel dibuat di database aplikasi utama (ptpemaco_apam).
-- Jalankan:  mysql -u <user> -p < ai_pengaturan.sql      Rollback: ai_pengaturan_rollback.sql

CREATE TABLE IF NOT EXISTS ptpemaco_apam.ai_pengaturan (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kunci VARCHAR(60) NOT NULL,
  nilai TEXT NULL,
  diubah_oleh VARCHAR(255) NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ai_pengaturan_kunci_unik (kunci)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

SELECT 'ai_pengaturan siap' AS hasil, COUNT(*) AS baris FROM ptpemaco_apam.ai_pengaturan;
