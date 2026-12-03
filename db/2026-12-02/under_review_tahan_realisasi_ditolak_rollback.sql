-- Rollback under_review_tahan_realisasi_ditolak.sql: kembalikan view under_review ke definisi asli yang dicadangkan.
-- Tabel cadangan ptpemaco_sppdnew.view_backup_20261202_ur dibiarkan (hapus manual bila sudah tidak diperlukan).
-- Bila cadangan tidak ada, script berhenti dengan pesan dan view tidak diubah.


SET @ada = (SELECT COUNT(*) FROM `information_schema`.`TABLES` WHERE `TABLE_SCHEMA` = 'ptpemaco_sppdnew' AND `TABLE_NAME` = 'view_backup_20261202_ur');
SET @sql_ambil = IF(@ada > 0,
  'SELECT `definisi`, `definer`, `security_type` INTO @def, @definer, @sec FROM `ptpemaco_sppdnew`.`view_backup_20261202_ur` WHERE `nama` = ''under_review''',
  'SET @def = NULL');
PREPARE s1 FROM @sql_ambil;
EXECUTE s1;
DEALLOCATE PREPARE s1;

SET @sql = IF(@def IS NOT NULL,
  CONCAT('CREATE OR REPLACE ALGORITHM=UNDEFINED DEFINER=`', SUBSTRING_INDEX(@definer, '@', 1), '`@`', SUBSTRING_INDEX(@definer, '@', -1),
         '` SQL SECURITY ', @sec, ' VIEW `ptpemaco_sppdnew`.`under_review` AS ', @def),
  'SELECT ''Cadangan view_backup_20261202_ur tidak ditemukan, view TIDAK diubah'' AS pesan');
PREPARE s2 FROM @sql;
EXECUTE s2;
DEALLOCATE PREPARE s2;

SELECT IF(@def IS NOT NULL, 'under_review dikembalikan ke definisi asli', 'DIBATALKAN: cadangan tidak ada') AS hasil;
