-- Rollback realisasi_bukti.sql: hapus tabel realisasi_rincian (rincian dan tautan bukti hilang; berkas di disk tidak terhapus).
-- realisasi_tujuan.rill_* tetap berisi total per komponen, jadi angka realisasi tidak berubah.

DROP TABLE IF EXISTS ptpemaco_sppdnew.realisasi_rincian;
