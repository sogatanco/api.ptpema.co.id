-- Kolom bukti (foto / berita acara) untuk status aset rusak/hilang. Aman dijalankan ulang.
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'status_bukti');
SET @sql := IF(@ada = 0, 'ALTER TABLE assets ADD COLUMN status_bukti VARCHAR(255) NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
