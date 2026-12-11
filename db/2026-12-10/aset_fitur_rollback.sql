-- Rollback fitur Asset. PERHATIAN: menghapus kolom status/arsip dan seluruh data stock opname.
-- Aset yang sudah diarsip (deleted_at terisi) akan tampak lagi sebagai aset aktif bila kolom dibuang; pulihkan/hapus dulu bila perlu.
DROP TABLE IF EXISTS asset_denah_titik;
DROP TABLE IF EXISTS asset_denah;
DROP TABLE IF EXISTS asset_opname_item;
DROP TABLE IF EXISTS asset_opname;
ALTER TABLE assets DROP COLUMN status, DROP COLUMN status_catatan, DROP COLUMN deleted_at, DROP COLUMN alasan_hapus, DROP COLUMN dihapus_oleh, DROP COLUMN has_child, DROP COLUMN lokasi_tipe;
