-- Mendaftarkan denah kantor PEMA (Gedung Depan dan Gedung Belakang) ke menu Asset > Denah Kantor.
-- PENTING: salin dulu dua gambar dari repo ke server, agar berkas ada di public/inven/denah/:
--   database/data/denah/gedung_depan.png     -> public/inven/denah/pema_gedung_depan.png
--   database/data/denah/gedung_belakang.png  -> public/inven/denah/pema_gedung_belakang.png
-- (Linux: mkdir -p public/inven/denah && cp ... ; pastikan folder dapat ditulis oleh web server.)
-- Butuh tabel asset_denah (dibuat oleh aset_fitur.sql). Aman dijalankan ulang. Rollback: denah_kantor_rollback.sql

INSERT INTO asset_denah (nama, file, dibuat_oleh, created_at, updated_at)
SELECT 'Gedung Depan', 'denah/pema_gedung_depan.png', 'sistem', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM asset_denah WHERE nama = 'Gedung Depan');

INSERT INTO asset_denah (nama, file, dibuat_oleh, created_at, updated_at)
SELECT 'Gedung Belakang', 'denah/pema_gedung_belakang.png', 'sistem', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM asset_denah WHERE nama = 'Gedung Belakang');

SELECT id, nama, file FROM asset_denah ORDER BY id;
