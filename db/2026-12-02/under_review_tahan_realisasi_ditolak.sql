-- View under_review (antrean "menunggu persetujuan saya"): dokumen SPPD yang realisasinya DITOLAK tidak diteruskan ke langkah berikutnya (2026-12-02).
--   Bila salah satu langkah cek dokumen / verifikasi dokumen / verifikasi realisasi berstatus rejected, langkah realisasi berikutnya yang masih menunggu
--   tidak lagi dianggap "langkah berjalan" (tidak masuk antrean verifikator berikutnya) sampai admin memperbaiki dan mengirim ulang realisasi
--   (pengiriman ulang menghapus rantai lama lewat trigger realisasi dan membangunnya kembali).
--   Penolakan extend / Hotel 30% TIDAK menahan: SPPD-nya tetap disetujui dan realisasi boleh berjalan, jadi hanya tipe realisasi yang dihitung.
-- Hanya kondisi "where" yang ditambah; kolom view tidak berubah. Definisi asli dicadangkan di ptpemaco_sppdnew.view_backup_20261202_ur
-- (hanya sekali, tidak ditimpa bila script diulang). Aman dijalankan berulang. Rollback: under_review_tahan_realisasi_ditolak_rollback.sql
-- Bila penanda tidak ditemukan, script berhenti dengan pesan dan view tidak diubah.

CREATE TABLE IF NOT EXISTS `ptpemaco_sppdnew`.`view_backup_20261202_ur` (
  `nama` VARCHAR(64) NOT NULL,
  `definer` VARCHAR(255) NOT NULL,
  `security_type` VARCHAR(16) NOT NULL,
  `definisi` LONGTEXT NOT NULL,
  `dibuat` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `ptpemaco_sppdnew`.`view_backup_20261202_ur` (`nama`, `definer`, `security_type`, `definisi`)
SELECT `TABLE_NAME`, `DEFINER`, `SECURITY_TYPE`, `VIEW_DEFINITION`
FROM `information_schema`.`VIEWS`
WHERE `TABLE_SCHEMA` = 'ptpemaco_sppdnew' AND `TABLE_NAME` = 'under_review';

-- definisi dibaca sebagai BINER agar perbandingan teks tidak bentrok kolasi (kolom tabel vs kolasi sesi server: error 1267)
SET @def = CAST((SELECT `definisi` FROM `ptpemaco_sppdnew`.`view_backup_20261202_ur` WHERE `nama` = 'under_review') AS BINARY);
SET @definer = (SELECT `definer` FROM `ptpemaco_sppdnew`.`view_backup_20261202_ur` WHERE `nama` = 'under_review');
SET @sec = (SELECT `security_type` FROM `ptpemaco_sppdnew`.`view_backup_20261202_ur` WHERE `nama` = 'under_review');

-- ujung kondisi where: "... and (`vs`.`status` is null)))))" (harus tepat satu kali, dan di akhir definisi)
SET @m = '(`vs`.`status` is null)))))';
SET @ok = (@def IS NOT NULL)
  AND (CHAR_LENGTH(@def) - CHAR_LENGTH(REPLACE(@def, @m, ''))) = CHAR_LENGTH(@m)
  AND RIGHT(@def, CHAR_LENGTH(@m)) = @m;

SET @baru = CONCAT('(`vs`.`status` is null))))',
  ' and (not(exists(select 1 from `ptpemaco_esign`.`verif_steps` `rj` where ((`rj`.`id_doc` = `a`.`id_doc`)',
  ' and (`rj`.`type` in (''check_document'',''verif_document'',''verif_realisasi''))',
  ' and (`rj`.`status` in (''rejected'',''reject''))))))',
  ')');

SET @sql = IF(@ok,
  CONCAT('CREATE OR REPLACE ALGORITHM=UNDEFINED DEFINER=`', SUBSTRING_INDEX(@definer, '@', 1), '`@`', SUBSTRING_INDEX(@definer, '@', -1),
         '` SQL SECURITY ', @sec, ' VIEW `ptpemaco_sppdnew`.`under_review` AS ', LEFT(@def, CHAR_LENGTH(@def) - CHAR_LENGTH(@m)), @baru),
  'SELECT ''Penanda pada definisi view tidak ditemukan atau view sudah berubah, under_review TIDAK diubah'' AS pesan');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT IF(@ok, 'under_review diperbarui: realisasi yang ditolak menahan langkah berikutnya', 'DIBATALKAN: view tidak diubah') AS hasil;
