-- Kolom foto bukti pada pengajuan servis (JSON daftar path). Aman dijalankan ulang.
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'asset_servis' AND COLUMN_NAME = 'foto');
SET @sql := IF(@ada = 0, 'ALTER TABLE asset_servis ADD COLUMN foto TEXT NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
