-- Rollback ai_riwayat.sql: menghapus riwayat percakapan dan pemakaian Agen AI (tidak dapat dikembalikan)
DROP TABLE IF EXISTS ptpemaco_apam.ai_pesan;
DROP TABLE IF EXISTS ptpemaco_apam.ai_percakapan;
