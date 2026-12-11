-- Versi polos aset_fitur.sql (tanpa DELIMITER/prosedur) untuk phpMyAdmin.
-- Jalankan SEKALI saja pada database yang berisi tabel assets (lokal: ptpemaco_apam).
-- Bila muncul "Duplicate column name", kolom itu sudah ada: hapus baris ADD COLUMN yang bersangkutan lalu jalankan lagi.

ALTER TABLE assets
  ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'baik',
  ADD COLUMN status_catatan VARCHAR(255) NULL,
  ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL,
  ADD COLUMN alasan_hapus VARCHAR(255) NULL,
  ADD COLUMN dihapus_oleh VARCHAR(255) NULL,
  ADD COLUMN has_child TINYINT(1) NOT NULL DEFAULT 0,
  -- 'kantor' = di kantor (boleh ditandai di denah), 'orang' = melekat pada penanggung jawab
  ADD COLUMN lokasi_tipe VARCHAR(10) NOT NULL DEFAULT 'kantor';

-- 1 = barang berjumlah banyak dengan nomor turunan (mis. kursi), 0 = satu barang
UPDATE assets a SET a.has_child = IF((SELECT COUNT(*) FROM asset_children c WHERE c.id_parent = a.id) > 1, 1, 0);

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

-- cek: harus tampil 7 kolom (tanpa information_schema, karena akun hosting tidak diizinkan)
SHOW COLUMNS FROM assets WHERE Field IN ('status','status_catatan','deleted_at','alasan_hapus','dihapus_oleh','has_child','lokasi_tipe');
