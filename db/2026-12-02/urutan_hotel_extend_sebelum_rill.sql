-- Urutan approval SPPD, 2026-12-02:  SPPD -> extend -> hotel 30% -> rill -> realisasi
-- Langkah rill pelaksana dan realisasi TIDAK lagi dihapus saat extend / Hotel 30% diajukan. Aturan hotel30 dan tambah_hari kini tidak menghapus apa pun
-- (hapus_tipe kosong): langkah extend / hotel ditambahkan di belakang, lalu aplikasi (PengajuanController::susunUlangRantaiRealisasi)
-- memindahkan rill pelaksana + rantai realisasi ke belakangnya dengan status menunggu. "Dibuat oleh" (rill_admin) tetap disetujui.
-- Sebelumnya tambah_hari menghapus rantai realisasi dan hotel30 tidak menghapus apa pun (langkah hotel jatuh sesudah realisasi).
-- Hanya mengubah aturan (data). Berlaku untuk pengajuan berikutnya; deploy backend baru lebih dulu atau bersamaan.
-- Jalankan:  mysql -u <user> -p < urutan_hotel_extend_sebelum_rill.sql      Rollback: urutan_hotel_extend_sebelum_rill_rollback.sql

UPDATE ptpemaco_esign.alur_aturan SET hapus_tipe = NULL, updated_at = NOW() WHERE modul IN ('hotel30', 'tambah_hari');

SELECT modul, hapus_tipe FROM ptpemaco_esign.alur_aturan WHERE modul IN ('hotel30', 'tambah_hari');
