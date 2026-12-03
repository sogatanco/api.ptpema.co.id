-- Rollback urutan_hotel_extend_sebelum_rill.sql: hotel30 kembali tidak menghapus langkah, tambah_hari hanya menghapus rantai realisasi
UPDATE ptpemaco_esign.alur_aturan SET hapus_tipe = NULL, updated_at = NOW() WHERE modul = 'hotel30';
UPDATE ptpemaco_esign.alur_aturan SET hapus_tipe = 'check_document,verif_realisasi,verif_document', updated_at = NOW() WHERE modul = 'tambah_hari';
