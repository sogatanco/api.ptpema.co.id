-- Rollback ai_pengaturan.sql: menghapus tabel pengaturan Agen AI (kunci API yang tersimpan ikut hilang)
DROP TABLE IF EXISTS ptpemaco_apam.ai_pengaturan;
