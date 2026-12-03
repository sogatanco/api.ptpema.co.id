-- Perbaikan celah detik pada slot jam master_times (faktor uang makan/saku hari berangkat dan pulang).
--   Sebelumnya slot berakhir di menit penuh dan slot berikutnya mulai semenit kemudian (mis. 09:00:00 | 09:01:00, 17:00:00 | 17:01:00, 23:59:00).
--   Jam yang jatuh di celah (mis. 17:00:46 atau 09:00:30) tidak cocok dengan slot mana pun, sehingga rate_wb/rate_wt, uang makan, dan uang saku di view
--   realisasi_biaya menjadi NULL.
--   Perbaikan: akhir tiap slot ditambah 59 detik (09:00:59, 17:00:59, 23:59:59) dan awal slot pertama menjadi 00:00:00.
--   Hasil untuk jam menit penuh tidak berubah (09:00 tetap slot 1, 09:01 tetap slot 2); yang berubah hanya jam yang sebelumnya jatuh di celah.
-- Berlaku untuk semua ketetapan. Salinan ketetapan baru (pengaturan biaya) menyalin slot ini apa adanya sehingga ikut tanpa celah.
-- Aman dijalankan berulang. Rollback: master_times_tanpa_celah_rollback.sql

UPDATE `ptpemaco_sppdnew`.`master_times` SET `end` = ADDTIME(`end`, '00:00:59') WHERE SECOND(`end`) = 0;
UPDATE `ptpemaco_sppdnew`.`master_times` SET `start` = '00:00:00' WHERE `start` = '00:01:00';

-- Laporan: celah = 0 (jam 00:00:00 s.d. 23:59:59 tertutup tanpa celah dan tanpa tumpang tindih)
SELECT COUNT(*) AS celah FROM `ptpemaco_sppdnew`.`master_times` a
 WHERE a.`end` < '23:59:59'
   AND NOT EXISTS (SELECT 1 FROM `ptpemaco_sppdnew`.`master_times` b WHERE b.ketetapan = a.ketetapan AND b.`start` = ADDTIME(a.`end`, '00:00:01'));
