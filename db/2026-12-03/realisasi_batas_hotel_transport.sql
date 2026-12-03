-- View realisasi_biaya: hotel DAN transportasi lokal yang diinput di realisasi dibayar paling banyak sebesar anggarannya (2026-12-03).
--   Hotel            : dibayar paling banyak rate hotel x jumlah malam (tanggal tiba - berangkat riil).
--   Transport lokal  : dibayar paling banyak rate transport lokal (rate_tr) x hari riil (kolom rate_hari) x porsi p_tl / 100, sama dengan rumus fix_tl.
--   Nilai yang diinput tetap di kolom rill_hotel dan fix_tr (tidak diubah); nilai yang dibayar ada di kolom baru.
--   Tujuan yang rate-nya 0 / kosong (mis. hotel ikut sharing ST lain) tidak dibatasi.
--   Transport lokal dengan VENDOR atau KENDARAAN KANTOR (pilihan admin) tidak dihitung sama sekali, walau ada isian/bukti: bayar_t_lokal = 0.
-- Yang berubah pada view:
--   jumlah_rill : komponen hotel memakai bayar_hotel dan komponen transport lokal memakai bayar_t_lokal; komponen lain TIDAK berubah.
--   kolom baru di AKHIR (view turunan tetap valid): bayar_hotel, malam_hotel, rate_hotel, bayar_t_lokal, batas_t_lokal.
-- SKRIP INI MENGGANTIKAN realisasi_hotel_batas_rate.sql (2026-12-02): jalankan salah satunya. Selalu bertolak dari definisi asli yang dicadangkan
-- di ptpemaco_sppdnew.view_backup_20261202 (dipakai bersama skrip 12-02, hanya disimpan sekali), jadi aman dijalankan berulang dan aman
-- bila skrip 12-02 sudah pernah dijalankan. Rollback: realisasi_hotel_batas_rate_rollback.sql (2026-12-02) atau realisasi_batas_hotel_transport_rollback.sql.
-- Bila penanda tidak ditemukan pada definisi, script berhenti dengan pesan dan view tidak diubah.

CREATE TABLE IF NOT EXISTS `ptpemaco_sppdnew`.`view_backup_20261202` (
  `nama` VARCHAR(64) NOT NULL,
  `definer` VARCHAR(255) NOT NULL,
  `security_type` VARCHAR(16) NOT NULL,
  `definisi` LONGTEXT NOT NULL,
  `dibuat` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `ptpemaco_sppdnew`.`view_backup_20261202` (`nama`, `definer`, `security_type`, `definisi`)
SELECT `TABLE_NAME`, `DEFINER`, `SECURITY_TYPE`, `VIEW_DEFINITION`
FROM `information_schema`.`VIEWS`
WHERE `TABLE_SCHEMA` = 'ptpemaco_sppdnew' AND `TABLE_NAME` = 'realisasi_biaya';

-- definisi dibaca sebagai BINER agar perbandingan teks tidak bentrok kolasi (kolom tabel vs kolasi sesi server: error 1267)
SET @def = CAST((SELECT `definisi` FROM `ptpemaco_sppdnew`.`view_backup_20261202` WHERE `nama` = 'realisasi_biaya') AS BINARY);
SET @definer = (SELECT `definer` FROM `ptpemaco_sppdnew`.`view_backup_20261202` WHERE `nama` = 'realisasi_biaya');
SET @sec = (SELECT `security_type` FROM `ptpemaco_sppdnew`.`view_backup_20261202` WHERE `nama` = 'realisasi_biaya');

-- ekspresi kolom rate_hari (hari riil berbobot) disalin dari definisi sendiri: antara "AS `jumlah_hari`," dan " AS `rate_hari`"
SET @a_rh = LOCATE('AS `jumlah_hari`,', @def) + CHAR_LENGTH('AS `jumlah_hari`,');
SET @z_rh = LOCATE(' AS `rate_hari`', @def);
SET @rate_hari = SUBSTRING(@def, @a_rh, @z_rh - @a_rh);

-- penanda hotel: "... `a`.`rill_hotel`) + `a`.`rill_bbm`) AS `jumlah_rill`"; penanda transport lokal: "`a`.`rill_t_lokal`) + `a`.`rill_t_umum`)"
SET @m_h = '`a`.`rill_hotel`) + `a`.`rill_bbm`) AS `jumlah_rill`';
SET @m_t = '`a`.`rill_t_lokal`) + `a`.`rill_t_umum`)';
SET @ok = (@def IS NOT NULL)
  AND @a_rh > CHAR_LENGTH('AS `jumlah_hari`,') AND @z_rh > @a_rh
  AND (CHAR_LENGTH(@def) - CHAR_LENGTH(REPLACE(@def, @m_h, ''))) = CHAR_LENGTH(@m_h)
  AND (CHAR_LENGTH(@def) - CHAR_LENGTH(REPLACE(@def, @m_t, ''))) = CHAR_LENGTH(@m_t)
  AND LOCATE('`hb`.`rate_hotel`', @def) = 0
  AND LOCATE('`bayar_hotel`', @def) = 0;

SET @malam = '(to_days(`a`.`rill_wt`) - to_days(`a`.`rill_wb`))';
SET @bayar_hotel = CONCAT('if((ifnull(`hb`.`rate_hotel`,0) > 0), least(`a`.`rill_hotel`, (`hb`.`rate_hotel` * greatest(', @malam, ', 0))), `a`.`rill_hotel`)');
SET @batas_tl = CONCAT('(`hb`.`rate_tr` * greatest(', @rate_hari, ', 0) * (`hb`.`p_tl` / 100))');
SET @bayar_tl_dasar = CONCAT('if((ifnull(`hb`.`rate_tr`,0) > 0), least(`a`.`rill_t_lokal`, ', @batas_tl, '), `a`.`rill_t_lokal`)');
-- transport lokal dengan VENDOR atau KENDARAAN KANTOR (tujuan_sppds.transport_lokal, pilihan admin) tidak dihitung: dibayar 0, batas 0.
-- Hanya dipasang bila kolom transport_lokal sudah ada (skrip db/2026-11-26).
SET @ada_kantor = (SELECT COUNT(*) FROM `information_schema`.`COLUMNS` WHERE `TABLE_SCHEMA` = 'ptpemaco_sppdnew' AND `TABLE_NAME` = 'tujuan_sppds' AND `COLUMN_NAME` = 'transport_lokal');
SET @bayar_tl = IF(@ada_kantor > 0, CONCAT('if((`t`.`transport_lokal` in (''vendor'',''kantor'')), 0, ', @bayar_tl_dasar, ')'), @bayar_tl_dasar);
SET @batas_tl = IF(@ada_kantor > 0, CONCAT('if((`t`.`transport_lokal` in (''vendor'',''kantor'')), 0, ', @batas_tl, ')'), @batas_tl);

SET @baru_t = CONCAT(@bayar_tl, ') + `a`.`rill_t_umum`)');
SET @baru_h = CONCAT(@bayar_hotel, ') + `a`.`rill_bbm`) AS `jumlah_rill`, ', @bayar_hotel, ' AS `bayar_hotel`, ', @malam, ' AS `malam_hotel`, `hb`.`rate_hotel` AS `rate_hotel`, ',
                     @bayar_tl, ' AS `bayar_t_lokal`, ', @batas_tl, ' AS `batas_t_lokal`');

SET @sql = IF(@ok,
  CONCAT('CREATE OR REPLACE ALGORITHM=UNDEFINED DEFINER=`', SUBSTRING_INDEX(@definer, '@', 1), '`@`', SUBSTRING_INDEX(@definer, '@', -1),
         '` SQL SECURITY ', @sec, ' VIEW `ptpemaco_sppdnew`.`realisasi_biaya` AS ', REPLACE(REPLACE(@def, @m_t, @baru_t), @m_h, @baru_h)),
  'SELECT ''Penanda pada definisi view tidak ditemukan atau view sudah berubah, realisasi_biaya TIDAK diubah'' AS pesan');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT IF(@ok, 'realisasi_biaya diperbarui: hotel dan transport lokal dibatasi anggarannya', 'DIBATALKAN: view tidak diubah') AS hasil;
