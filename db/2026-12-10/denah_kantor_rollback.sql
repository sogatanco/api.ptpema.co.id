-- Rollback denah_kantor.sql: hapus kedua denah beserta penanda asetnya (berkas gambar dihapus manual dari public/inven/denah/).
DELETE t FROM asset_denah_titik t JOIN asset_denah d ON d.id = t.id_denah WHERE d.file IN ('denah/pema_gedung_depan.png', 'denah/pema_gedung_belakang.png');
DELETE FROM asset_denah WHERE file IN ('denah/pema_gedung_depan.png', 'denah/pema_gedung_belakang.png');
