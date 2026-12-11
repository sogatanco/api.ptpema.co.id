-- Versi polos (tanpa information_schema) untuk hosting. Jalankan SEKALI.
-- Bila muncul 'Duplicate column name' berarti kolom sudah ada: abaikan.
ALTER TABLE asset_servis ADD COLUMN foto TEXT NULL;
