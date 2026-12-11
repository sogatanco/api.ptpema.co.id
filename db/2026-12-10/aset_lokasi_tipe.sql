-- Tambahan untuk database yang SUDAH menjalankan aset_fitur.sql versi lama (tanpa kolom lokasi_tipe).
-- Menambah kolom lokasi_tipe ke tabel assets. Aman dijalankan ulang (tidak menambah bila sudah ada).
-- Jalankan pada database utama (yang berisi tabel assets). Rollback: aset_lokasi_tipe_rollback.sql

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'lokasi_tipe');
-- 'kantor' = di kantor (boleh ditandai di denah), 'orang' = melekat pada penanggung jawab
SET @sql := IF(@ada = 0,
               "ALTER TABLE assets ADD COLUMN lokasi_tipe VARCHAR(10) NOT NULL DEFAULT 'kantor'",
               'SELECT ''lokasi_tipe sudah ada'' AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- cek: harus tampil satu baris lokasi_tipe
SELECT COLUMN_NAME, COLUMN_DEFAULT FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'lokasi_tipe';
