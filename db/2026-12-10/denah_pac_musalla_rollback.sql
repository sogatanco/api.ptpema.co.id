DELETE t FROM asset_denah_titik t JOIN asset_denah d ON d.id = t.id_denah WHERE d.file IN ('denah/pema_gedung_pac.png', 'denah/pema_musalla_rapat_internasional.png');
DELETE FROM asset_denah WHERE file IN ('denah/pema_gedung_pac.png', 'denah/pema_musalla_rapat_internasional.png');
-- hapus juga berkas gambarnya di public/inven/denah/ bila perlu
