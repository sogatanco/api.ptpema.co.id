-- Tabel berita acara serah terima / serah kembali aset. Aman dijalankan ulang.
CREATE TABLE IF NOT EXISTS asset_serah_terima (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_asset BIGINT UNSIGNED NOT NULL,
  jenis VARCHAR(20) NOT NULL,
  tanggal DATE NOT NULL,
  pihak1_id VARCHAR(50) NULL,
  pihak1_nama VARCHAR(255) NOT NULL,
  pihak1_jabatan VARCHAR(255) NULL,
  pihak2_id VARCHAR(50) NULL,
  pihak2_nama VARCHAR(255) NOT NULL,
  pihak2_jabatan VARCHAR(255) NULL,
  unit TEXT NULL,
  kelengkapan TEXT NULL,
  kondisi VARCHAR(100) NOT NULL DEFAULT 'Baik',
  mengetahui_nama VARCHAR(255) NULL,
  mengetahui_jabatan VARCHAR(255) NULL,
  berkas VARCHAR(255) NULL,
  dibuat_oleh VARCHAR(50) NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY asset_serah_terima_id_asset_index (id_asset)
) DEFAULT CHARSET=utf8mb4;
