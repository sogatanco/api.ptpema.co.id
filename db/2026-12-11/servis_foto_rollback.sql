SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'asset_servis' AND COLUMN_NAME = 'foto');
SET @sql := IF(@ada = 1, 'ALTER TABLE asset_servis DROP COLUMN foto', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
