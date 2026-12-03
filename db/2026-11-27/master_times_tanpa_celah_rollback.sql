-- Rollback master_times_tanpa_celah.sql: kembalikan batas slot ke menit penuh (celah detik muncul lagi).

UPDATE `ptpemaco_sppdnew`.`master_times` SET `end` = SUBTIME(`end`, '00:00:59') WHERE SECOND(`end`) = 59;
UPDATE `ptpemaco_sppdnew`.`master_times` SET `start` = '00:01:00' WHERE `start` = '00:00:00';
