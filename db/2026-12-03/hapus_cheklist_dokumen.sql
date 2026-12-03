-- Hapus fitur checklist dokumen realisasi (cek dokumen / verifikasi dokumen tidak lagi memakai tabel Ada / Sesuai / Tidak sesuai), 2026-12-03.
-- Yang dihapus: trigger ptpemaco_sppdnew.add_checlist_doc (AFTER INSERT pada realisasi) yang mengisi ceklist_dok_realisasi untuk tiap realisasi baru.
-- Data lama di ceklist_dok_realisasi / checklist_document TIDAK dihapus (tetap sebagai arsip); hapus manual bila sudah tidak diperlukan.
-- Kode aplikasi (model Cheklist*, penyimpanan hasil periksa, saran Ada/Tidak, kartu Cheklist di halaman Doc) dihapus di rilis yang sama:
-- jalankan skrip ini SESUDAH aplikasi baru terpasang agar tidak ada pengajuan realisasi yang masih berjalan dengan kode lama.
-- Aman dijalankan berulang. Rollback: hapus_cheklist_dokumen_rollback.sql

DROP TRIGGER IF EXISTS ptpemaco_sppdnew.add_checlist_doc;
SELECT 'trigger add_checlist_doc dihapus' AS hasil;
