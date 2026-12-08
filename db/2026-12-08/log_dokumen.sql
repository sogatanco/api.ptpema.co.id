-- LOG DOKUMEN SURAT: bersihkan log dobel + cegah log dobel baru. Satu script untuk semua perubahan database.
-- Jalankan di phpMyAdmin (tab SQL) pada database yang berisi tabel `logs`. Rollback: log_dokumen_rollback.sql
-- Dobel = dokumen, orang, dan aktivitas sama, dibuat dalam selisih 60 detik dari log yang lebih dulu ada; baris paling awal dipertahankan.

-- 1) Pratinjau: jumlah baris dobel (tidak mengubah apa pun)
SELECT COUNT(*) AS akan_dihapus
FROM logs l
WHERE EXISTS (
  SELECT 1 FROM logs e
  WHERE e.id < l.id AND e.id_document = l.id_document AND e.employe_id = l.employe_id AND e.activity = l.activity
    AND TIMESTAMPDIFF(SECOND, e.created_at, l.created_at) BETWEEN 0 AND 60
);

-- 2) Cadangkan baris dobel, lalu hapus
CREATE TABLE IF NOT EXISTS logs_dobel_backup_20261208 LIKE logs;

INSERT INTO logs_dobel_backup_20261208
SELECT l.* FROM logs l
WHERE EXISTS (
  SELECT 1 FROM logs e
  WHERE e.id < l.id AND e.id_document = l.id_document AND e.employe_id = l.employe_id AND e.activity = l.activity
    AND TIMESTAMPDIFF(SECOND, e.created_at, l.created_at) BETWEEN 0 AND 60
)
AND l.id NOT IN (SELECT id FROM logs_dobel_backup_20261208);

DELETE l FROM logs l JOIN logs_dobel_backup_20261208 b ON b.id = l.id;

-- 3) Pencegah: tiap menit, log dobel dari 10 menit terakhir dibersihkan (tanpa mengubah trigger yang ada)
--    Perlu event scheduler aktif:  SET GLOBAL event_scheduler = ON;  (permanen: event_scheduler=ON di my.cnf)
DROP EVENT IF EXISTS ev_logs_hapus_dobel;

DELIMITER $$
CREATE EVENT ev_logs_hapus_dobel
ON SCHEDULE EVERY 1 MINUTE
DO
BEGIN
  DELETE l FROM logs l
  WHERE l.created_at >= NOW() - INTERVAL 10 MINUTE
    AND EXISTS (
      SELECT 1 FROM (SELECT id, id_document, employe_id, activity, created_at FROM logs WHERE created_at >= NOW() - INTERVAL 11 MINUTE) e
      WHERE e.id < l.id AND e.id_document = l.id_document AND e.employe_id = l.employe_id AND e.activity = l.activity
        AND TIMESTAMPDIFF(SECOND, e.created_at, l.created_at) BETWEEN 0 AND 60
    );
END$$
DELIMITER ;

-- 4) Periksa: harus 0, dan event harus terdaftar
SELECT COUNT(*) AS sisa_dobel
FROM logs l
WHERE EXISTS (
  SELECT 1 FROM logs e
  WHERE e.id < l.id AND e.id_document = l.id_document AND e.employe_id = l.employe_id AND e.activity = l.activity
    AND TIMESTAMPDIFF(SECOND, e.created_at, l.created_at) BETWEEN 0 AND 60
);
SHOW EVENTS LIKE 'ev_logs_hapus_dobel';
SHOW VARIABLES LIKE 'event_scheduler';
