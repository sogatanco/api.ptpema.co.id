-- Fitur menu Asset: status kondisi + arsip (hapus lunak), stock opname, dan denah kantor.
-- Aman dijalankan ulang (kolom/tabel hanya dibuat bila belum ada). Rollback: aset_fitur_rollback.sql
-- Jalankan pada database utama (yang berisi tabel assets).

DROP PROCEDURE IF EXISTS tmp_aset_fitur;
DELIMITER //
CREATE PROCEDURE tmp_aset_fitur()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'status') THEN
    ALTER TABLE assets ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'baik';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'status_catatan') THEN
    ALTER TABLE assets ADD COLUMN status_catatan VARCHAR(255) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'deleted_at') THEN
    ALTER TABLE assets ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'alasan_hapus') THEN
    ALTER TABLE assets ADD COLUMN alasan_hapus VARCHAR(255) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'dihapus_oleh') THEN
    ALTER TABLE assets ADD COLUMN dihapus_oleh VARCHAR(255) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'lokasi_tipe') THEN
    -- 'kantor' = berada di kantor (boleh ditandai di denah), 'orang' = melekat pada penanggung jawab
    ALTER TABLE assets ADD COLUMN lokasi_tipe VARCHAR(10) NOT NULL DEFAULT 'kantor';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'has_child') THEN
    -- 1 = barang berjumlah banyak dengan nomor turunan (mis. kursi), 0 = satu barang tanpa turunan
    ALTER TABLE assets ADD COLUMN has_child TINYINT(1) NOT NULL DEFAULT 0;
    UPDATE assets a SET a.has_child = IF((SELECT COUNT(*) FROM asset_children c WHERE c.id_parent = a.id) > 1, 1, 0);
  END IF;
END//
DELIMITER ;
CALL tmp_aset_fitur();
DROP PROCEDURE tmp_aset_fitur;

CREATE TABLE IF NOT EXISTS asset_opname (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama VARCHAR(150) NOT NULL,
  keterangan VARCHAR(255) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'open',
  dibuat_oleh VARCHAR(255) NOT NULL,
  ditutup_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asset_opname_item (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_opname BIGINT UNSIGNED NOT NULL,
  id_child BIGINT UNSIGNED NOT NULL,
  hasil VARCHAR(20) NOT NULL,
  kondisi VARCHAR(20) NULL,
  catatan VARCHAR(255) NULL,
  dicek_oleh VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_opname_child (id_opname, id_child)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asset_denah (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama VARCHAR(150) NOT NULL,
  file VARCHAR(255) NOT NULL,
  dibuat_oleh VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- posisi unit aset (asset_children) pada denah; x/y dalam persen lebar/tinggi gambar (0-100)
CREATE TABLE IF NOT EXISTS asset_denah_titik (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_denah BIGINT UNSIGNED NOT NULL,
  id_child BIGINT UNSIGNED NOT NULL,
  x DECIMAL(6,3) NOT NULL,
  y DECIMAL(6,3) NOT NULL,
  catatan VARCHAR(255) NULL,
  dipasang_oleh VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_denah_child (id_child),
  KEY idx_denah (id_denah)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME IN ('status','status_catatan','deleted_at','alasan_hapus','dihapus_oleh','has_child','lokasi_tipe');
