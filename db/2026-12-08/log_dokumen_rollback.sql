-- Rollback log_dokumen.sql: hentikan event pencegah dan kembalikan log yang dihapus.
DROP EVENT IF EXISTS ev_logs_hapus_dobel;
INSERT INTO logs SELECT * FROM logs_dobel_backup_20261208 WHERE id NOT IN (SELECT id FROM logs);
DROP TABLE IF EXISTS logs_dobel_backup_20261208;
