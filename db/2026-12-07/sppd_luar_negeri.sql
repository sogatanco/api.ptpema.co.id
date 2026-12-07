-- SPPD luar negeri: tarif uang harian per negara (USD) menurut "Tabel Satuan Biaya Uang Harian Perjalanan Dinas Luar Negeri"
-- (PD PEMA 002-20240801, 1 Agustus 2024), pilihan negara per tujuan, dan cache kurs BI untuk voucher.
--  1. negara_sppds           : benua + negara + tarif USD per hari untuk tiga kolom tarif (Direksi/Komisaris, Manajer, Staf)
--  2. tujuan_sppds.id_negara : negara tujuan (diisi admin di form pengajuan bila kategori = Luar Negeri); NULL untuk tujuan dalam negeri
--  3. kurs_bi_sppds          : kurs transaksi BI per tanggal (jual, beli, tengah) agar voucher yang sudah dicetak bisa dihitung ulang sama persis
-- Pemetaan golongan -> kolom tarif ada di aplikasi (App\Services\Sppd\LuarNegeri): Direksi/Komisaris dan Golongan 1 = Direksi,
-- Manajer/Komite dan Golongan 2 = Manajer, Supervisor, Staf, Supporting, dan Golongan 3 = Staf.
-- Aman dijalankan berulang (tabel/kolom yang sudah ada dilewati; negara yang sudah ada tidak ditimpa). Rollback: sppd_luar_negeri_rollback.sql

CREATE TABLE IF NOT EXISTS `ptpemaco_sppdnew`.`negara_sppds` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `benua` VARCHAR(60) NOT NULL,
  `negara` VARCHAR(100) NOT NULL,
  `urut` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `usd_direksi` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `usd_manajer` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `usd_staf` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `negara_sppds_negara_unique` (`negara`),
  KEY `negara_sppds_benua_index` (`benua`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `ptpemaco_sppdnew`.`negara_sppds` (`benua`, `negara`, `urut`, `usd_direksi`, `usd_manajer`, `usd_staf`, `created_at`, `updated_at`) VALUES
('Amerika Utara', 'Amerika Serikat', 1, 563, 505, 447, NOW(), NOW()),
('Amerika Utara', 'Kanada', 2, 467, 416, 365, NOW(), NOW()),
('Amerika Selatan', 'Argentina', 3, 402, 351, 349, NOW(), NOW()),
('Amerika Selatan', 'Venezuela', 4, 388, 344, 343, NOW(), NOW()),
('Amerika Selatan', 'Brasil', 5, 396, 378, 351, NOW(), NOW()),
('Amerika Selatan', 'Chili', 6, 370, 332, 294, NOW(), NOW()),
('Amerika Selatan', 'Kolombia', 7, 413, 405, 365, NOW(), NOW()),
('Amerika Selatan', 'Peru', 8, 352, 320, 280, NOW(), NOW()),
('Amerika Selatan', 'Suriname', 9, 364, 268, 268, NOW(), NOW()),
('Amerika Selatan', 'Ekuador', 10, 355, 319, 283, NOW(), NOW()),
('Amerika Tengah', 'Meksiko', 11, 468, 417, 366, NOW(), NOW()),
('Amerika Tengah', 'Kuba', 12, 385, 345, 305, NOW(), NOW()),
('Amerika Tengah', 'Panama', 13, 357, 320, 283, NOW(), NOW()),
('Eropa Barat', 'Austria', 14, 453, 347, 317, NOW(), NOW()),
('Eropa Barat', 'Belgia', 15, 456, 406, 357, NOW(), NOW()),
('Eropa Barat', 'Perancis', 16, 464, 413, 381, NOW(), NOW()),
('Eropa Barat', 'Jerman', 17, 415, 368, 324, NOW(), NOW()),
('Eropa Barat', 'Belanda', 18, 416, 368, 324, NOW(), NOW()),
('Eropa Barat', 'Swiss', 19, 570, 444, 401, NOW(), NOW()),
('Eropa Utara', 'Denmark', 20, 491, 428, 375, NOW(), NOW()),
('Eropa Utara', 'Finlandia', 21, 442, 394, 346, NOW(), NOW()),
('Eropa Utara', 'Norwegia', 22, 559, 389, 386, NOW(), NOW()),
('Eropa Utara', 'Swedia', 23, 519, 461, 403, NOW(), NOW()),
('Eropa Utara', 'Inggris', 24, 774, 583, 582, NOW(), NOW()),
('Eropa Selatan', 'Bosnia dan Herzegovina', 25, 420, 334, 333, NOW(), NOW()),
('Eropa Selatan', 'Kroasia', 26, 506, 406, 405, NOW(), NOW()),
('Eropa Selatan', 'Spanyol', 27, 413, 335, 296, NOW(), NOW()),
('Eropa Selatan', 'Yunani', 28, 379, 327, 289, NOW(), NOW()),
('Eropa Selatan', 'Italia', 29, 637, 446, 427, NOW(), NOW()),
('Eropa Selatan', 'Portugal', 30, 382, 308, 273, NOW(), NOW()),
('Eropa Selatan', 'Serbia', 31, 375, 326, 288, NOW(), NOW()),
('Eropa Timur', 'Bulgaria', 32, 367, 320, 284, NOW(), NOW()),
('Eropa Timur', 'Ceko', 33, 526, 447, 367, NOW(), NOW()),
('Eropa Timur', 'Hongaria', 34, 438, 390, 345, NOW(), NOW()),
('Eropa Timur', 'Polandia', 35, 415, 363, 320, NOW(), NOW()),
('Eropa Timur', 'Rumania', 36, 381, 313, 277, NOW(), NOW()),
('Eropa Timur', 'Rusia', 37, 512, 407, 406, NOW(), NOW()),
('Eropa Timur', 'Slovakia', 38, 394, 341, 303, NOW(), NOW()),
('Eropa Timur', 'Ukraina', 39, 436, 375, 331, NOW(), NOW()),
('Afrika Barat', 'Nigeria', 40, 422, 402, 340, NOW(), NOW()),
('Afrika Barat', 'Senegal', 41, 359, 322, 285, NOW(), NOW()),
('Afrika Timur', 'Etiopia', 42, 320, 288, 256, NOW(), NOW()),
('Afrika Timur', 'Kenya', 43, 358, 293, 274, NOW(), NOW()),
('Afrika Timur', 'Madagaskar', 44, 306, 276, 246, NOW(), NOW()),
('Afrika Timur', 'Tanzania', 45, 332, 299, 266, NOW(), NOW()),
('Afrika Timur', 'Zimbabwe', 46, 319, 287, 255, NOW(), NOW()),
('Afrika Timur', 'Mozambik', 47, 329, 265, 264, NOW(), NOW()),
('Afrika Selatan', 'Namibia', 48, 334, 268, 251, NOW(), NOW()),
('Afrika Selatan', 'Afrika Selatan', 49, 374, 317, 294, NOW(), NOW()),
('Afrika Utara', 'Aljazair', 50, 328, 295, 286, NOW(), NOW()),
('Afrika Utara', 'Mesir', 51, 400, 358, 316, NOW(), NOW()),
('Afrika Utara', 'Maroko', 52, 323, 291, 259, NOW(), NOW()),
('Afrika Utara', 'Tunisia', 53, 247, 225, 203, NOW(), NOW()),
('Afrika Utara', 'Sudan', 54, 328, 295, 262, NOW(), NOW()),
('Afrika Utara', 'Libya', 55, 254, 189, 165, NOW(), NOW()),
('Asia Barat', 'Azerbaijan', 56, 459, 365, 364, NOW(), NOW()),
('Asia Barat', 'Bahrain', 57, 424, 284, 217, NOW(), NOW()),
('Asia Barat', 'Irak', 58, 392, 351, 310, NOW(), NOW()),
('Asia Barat', 'Yordania', 59, 428, 382, 336, NOW(), NOW()),
('Asia Barat', 'Kuwait', 60, 491, 437, 383, NOW(), NOW()),
('Asia Barat', 'Libanon', 61, 389, 348, 307, NOW(), NOW()),
('Asia Barat', 'Qatar', 62, 448, 349, 290, NOW(), NOW()),
('Asia Barat', 'Suriah', 63, 301, 272, 243, NOW(), NOW()),
('Asia Barat', 'Turki', 64, 364, 311, 276, NOW(), NOW()),
('Asia Barat', 'Uni Emirat Arab', 65, 502, 446, 391, NOW(), NOW()),
('Asia Barat', 'Yaman', 66, 249, 226, 204, NOW(), NOW()),
('Asia Barat', 'Saudi Arabia', 67, 398, 356, 314, NOW(), NOW()),
('Asia Barat', 'Kesultanan Oman', 68, 437, 390, 343, NOW(), NOW()),
('Asia Timur', 'Republik Rakyat Tiongkok', 69, 351, 315, 279, NOW(), NOW()),
('Asia Timur', 'Hongkong', 70, 507, 451, 395, NOW(), NOW()),
('Asia Timur', 'Jepang', 71, 428, 382, 336, NOW(), NOW()),
('Asia Timur', 'Korea Selatan', 72, 467, 425, 421, NOW(), NOW()),
('Asia Timur', 'Korea Utara', 73, 321, 300, 278, NOW(), NOW()),
('Asia Selatan', 'Afghanistan', 74, 262, 238, 214, NOW(), NOW()),
('Asia Selatan', 'Bangladesh', 75, 313, 243, 238, NOW(), NOW()),
('Asia Selatan', 'India', 76, 329, 327, 325, NOW(), NOW()),
('Asia Selatan', 'Pakistan', 77, 277, 251, 225, NOW(), NOW()),
('Asia Selatan', 'Srilanka', 78, 332, 299, 266, NOW(), NOW()),
('Asia Selatan', 'Iran', 79, 332, 299, 266, NOW(), NOW()),
('Asia Tengah', 'Uzbekistan', 80, 352, 287, 254, NOW(), NOW()),
('Asia Tengah', 'Kazakhstan', 81, 420, 334, 333, NOW(), NOW()),
('Asia Tenggara', 'Filipina', 82, 367, 266, 226, NOW(), NOW()),
('Asia Tenggara', 'Singapura', 83, 519, 461, 403, NOW(), NOW()),
('Asia Tenggara', 'Malaysia', 84, 304, 274, 244, NOW(), NOW()),
('Asia Tenggara', 'Thailand', 85, 330, 297, 264, NOW(), NOW()),
('Asia Tenggara', 'Myanmar', 86, 250, 210, 196, NOW(), NOW()),
('Asia Tenggara', 'Laos', 87, 277, 251, 225, NOW(), NOW()),
('Asia Tenggara', 'Vietnam', 88, 292, 244, 219, NOW(), NOW()),
('Asia Tenggara', 'Brunei Darussalam', 89, 278, 252, 226, NOW(), NOW()),
('Asia Tenggara', 'Kamboja', 90, 223, 201, 196, NOW(), NOW()),
('Asia Tenggara', 'Timor Leste', 91, 345, 236, 212, NOW(), NOW()),
('Asia Pasifik', 'Australia', 92, 585, 424, 393, NOW(), NOW()),
('Asia Pasifik', 'Selandia Baru', 93, 461, 411, 361, NOW(), NOW()),
('Asia Pasifik', 'Kaledonia Baru', 94, 387, 299, 266, NOW(), NOW()),
('Asia Pasifik', 'Papua Nugini', 95, 476, 429, 376, NOW(), NOW()),
('Asia Pasifik', 'Fiji', 96, 365, 327, 289, NOW(), NOW());

-- kolom negara di tujuan
SET @ada = (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE table_schema = 'ptpemaco_sppdnew' AND table_name = 'tujuan_sppds' AND column_name = 'id_negara');
SET @sql = IF(@ada = 0,
  'ALTER TABLE `ptpemaco_sppdnew`.`tujuan_sppds` ADD COLUMN `id_negara` INT UNSIGNED NULL DEFAULT NULL',
  'SELECT ''Kolom tujuan_sppds.id_negara sudah ada, dilewati'' AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- cache kurs transaksi BI per tanggal (USD): kurs tengah = (jual + beli) / 2
CREATE TABLE IF NOT EXISTS `ptpemaco_sppdnew`.`kurs_bi_sppds` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tanggal` DATE NOT NULL COMMENT 'tanggal diminta (tanggal cetak voucher)',
  `tanggal_kurs` DATE NOT NULL COMMENT 'tanggal kurs BI yang dipakai (hari kerja terakhir bila tanggal diminta libur)',
  `mata_uang` VARCHAR(3) NOT NULL DEFAULT 'USD',
  `kurs_jual` DECIMAL(14,2) NOT NULL,
  `kurs_beli` DECIMAL(14,2) NOT NULL,
  `kurs_tengah` DECIMAL(14,2) NOT NULL,
  `sumber` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kurs_bi_sppds_tanggal_mata_uang_unique` (`tanggal`, `mata_uang`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kurs yang dipakai pada voucher uang muka SPPD ini (dicatat saat Keuangan mengunduh voucher); dokumen Pengajuan Biaya dan R Biaya
-- membaca kurs ini agar angkanya sama dengan voucher. Voucher yang dicetak ulang menimpa catatan sebelumnya.
CREATE TABLE IF NOT EXISTS `ptpemaco_sppdnew`.`sppd_kurs_voucher` (
  `id_sppd` INT UNSIGNED NOT NULL,
  `tanggal` DATE NOT NULL COMMENT 'tanggal voucher',
  `tanggal_kurs` DATE NOT NULL,
  `mata_uang` VARCHAR(3) NOT NULL DEFAULT 'USD',
  `kurs_jual` DECIMAL(14,2) NOT NULL,
  `kurs_beli` DECIMAL(14,2) NOT NULL,
  `kurs_tengah` DECIMAL(14,2) NOT NULL,
  `dicetak_oleh` VARCHAR(50) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id_sppd`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT (SELECT COUNT(*) FROM `ptpemaco_sppdnew`.`negara_sppds`) AS jumlah_negara;
