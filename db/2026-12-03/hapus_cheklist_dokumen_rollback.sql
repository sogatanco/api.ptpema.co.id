-- Rollback hapus_cheklist_dokumen.sql: buat kembali trigger ptpemaco_sppdnew.add_checlist_doc (definer = akun yang menjalankan skrip;
-- sesuaikan bila production memakai definer tertentu). Kode aplikasi harus dikembalikan juga bila fitur checklist dipakai lagi.

DROP TRIGGER IF EXISTS ptpemaco_sppdnew.add_checlist_doc;
DELIMITER $$
CREATE TRIGGER ptpemaco_sppdnew.add_checlist_doc AFTER INSERT ON ptpemaco_sppdnew.realisasi FOR EACH ROW
BEGIN

DELETE FROM ceklist_dok_realisasi WHERE id_sppd=NEW.id_sppd;

INSERT INTO ceklist_dok_realisasi(id_sppd, id_doc, status, keterangan, created_at) VALUES
(NEW.id_sppd, 1, 0, NULL, NEW.created_at),
(NEW.id_sppd, 2, 0, NULL, NEW.created_at),
(NEW.id_sppd, 3, 0, NULL, NEW.created_at),
(NEW.id_sppd, 4, 0, NULL, NEW.created_at),
(NEW.id_sppd, 5, 0, NULL, NEW.created_at),
(NEW.id_sppd, 6, 0, NULL, NEW.created_at),
(NEW.id_sppd, 7, 0, NULL, NEW.created_at),
(NEW.id_sppd, 8, 0, NULL, NEW.created_at),
(NEW.id_sppd, 9, 0, NULL, NEW.created_at),
(NEW.id_sppd, 10, 0, NULL, NEW.created_at);
END$$
DELIMITER ;
SELECT 'trigger add_checlist_doc dibuat kembali' AS hasil;
