-- Menambah denah Gedung PAC serta Musalla & R. Rapat Internasional ke Asset > Denah Kantor.
-- PENTING: salin dulu dua gambar dari repo ke server, agar berkas ada di public/inven/denah/:
--   database/data/denah/gedung_pac.png                    -> public/inven/denah/pema_gedung_pac.png
--   database/data/denah/musalla_rapat_internasional.png   -> public/inven/denah/pema_musalla_rapat_internasional.png
-- Butuh tabel asset_denah (aset_fitur.sql). Aman dijalankan ulang. Rollback: denah_pac_musalla_rollback.sql

INSERT INTO asset_denah (nama, file, dibuat_oleh, created_at, updated_at)
SELECT 'Gedung PAC', 'denah/pema_gedung_pac.png', 'sistem', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM asset_denah WHERE nama = 'Gedung PAC');

INSERT INTO asset_denah (nama, file, dibuat_oleh, created_at, updated_at)
SELECT 'Musalla & R. Rapat Internasional', 'denah/pema_musalla_rapat_internasional.png', 'sistem', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM asset_denah WHERE nama = 'Musalla & R. Rapat Internasional');

SELECT id, nama, file FROM asset_denah ORDER BY id;
