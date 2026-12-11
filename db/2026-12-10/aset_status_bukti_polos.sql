-- Versi polos (tanpa information_schema) untuk hosting. Jalankan SEKALI.
-- Bila muncul 'Duplicate column name' berarti kolom sudah ada: abaikan.
ALTER TABLE assets ADD COLUMN status_bukti VARCHAR(255) NULL;
