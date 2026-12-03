-- Rollback log_realisasi_ganda.sql: semua "Memperbarui Laporan Realisasi" kembali menjadi "Membuat Laporan Realisasi"
-- (teks "Memperbarui Laporan Realisasi" baru dipakai oleh script ini dan oleh kode aplikasi baru; yang dibuat kode baru ikut kembali)
UPDATE ptpemaco_esign.logs SET activity = 'Membuat Laporan Realisasi' WHERE activity = 'Memperbarui Laporan Realisasi';
