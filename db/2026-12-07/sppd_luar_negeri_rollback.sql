-- Rollback sppd_luar_negeri.sql: hapus tabel negara_sppds dan kurs_bi_sppds serta kolom tujuan_sppds.id_negara
-- (pilihan negara pada tujuan dan kurs tersimpan hilang; SPPD luar negeri kembali dihitung dengan tarif kategori biasa).
SET @ada = (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE table_schema = 'ptpemaco_sppdnew' AND table_name = 'tujuan_sppds' AND column_name = 'id_negara');
SET @sql = IF(@ada = 1,
  'ALTER TABLE `ptpemaco_sppdnew`.`tujuan_sppds` DROP COLUMN `id_negara`',
  'SELECT ''Kolom tujuan_sppds.id_negara tidak ada, dilewati'' AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

DROP TABLE IF EXISTS `ptpemaco_sppdnew`.`sppd_kurs_voucher`;
DROP TABLE IF EXISTS `ptpemaco_sppdnew`.`kurs_bi_sppds`;
DROP TABLE IF EXISTS `ptpemaco_sppdnew`.`negara_sppds`;
