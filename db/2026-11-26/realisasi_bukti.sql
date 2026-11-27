-- Form realisasi SPPD: rincian biaya aktual per tujuan dengan bukti, bisa lebih dari satu baris per komponen.
--   Contoh: tiket pergi Rp 4.000.000 + tiket pulang + tiket transit; beberapa bill hotel. Sistem menjumlahkan otomatis ke realisasi_tujuan.rill_*.
--   jenis: tiket | boarding (boarding pass, hanya berkas, tanpa jumlah) | hotel | t_lokal | t_umum | bbm
--   bukti: path berkas (JPG/PNG/PDF) di disk public_sppd. Tiket yang sudah diupload divisi umum tidak perlu bukti tiket lagi; admin mengunggah boarding pass.
-- Tabel baru; tabel dan view lama tidak diubah (realisasi_tujuan.rill_* tetap berisi total per komponen).
-- Aman dijalankan berulang. Rollback: realisasi_bukti_rollback.sql (berkas bukti di disk tidak ikut terhapus)

CREATE TABLE IF NOT EXISTS ptpemaco_sppdnew.realisasi_rincian (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  id_tujuan BIGINT UNSIGNED NOT NULL,
  jenis VARCHAR(12) NOT NULL,
  urut SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  keterangan VARCHAR(150) NULL DEFAULT NULL,
  jumlah DECIMAL(15,2) NOT NULL DEFAULT 0,
  bukti VARCHAR(255) NULL DEFAULT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  KEY idx_realisasi_rincian_tujuan (id_tujuan, jenis, urut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Laporan: tabel_ada = 1
SELECT COUNT(*) AS tabel_ada FROM information_schema.tables WHERE table_schema = 'ptpemaco_sppdnew' AND table_name = 'realisasi_rincian';
