-- Alur approval realisasi SPPD (aturan real_baru), 2026-11-30:
--   1. check_document   : PUK Divisi Umum (organization_id 20)            [sebelumnya Supervisor Umum, jabatan 43]
--   2. verif_document   : staf Keuangan pemegang role VerifDoc (sumber baru 'role_verifdoc') [sebelumnya PUK Divisi Umum]
--   3. verif_realisasi  : Direktur Umum dan Keuangan (jabatan 6)          [tidak berubah]
-- Sumber baru 'role_verifdoc' ditambahkan ke ptpemaco_esign.bangun_alur_tambahan: pegawai pertama di ptpemaco_apam.users
-- yang rolenya memuat "VerifDoc" (saat ini Putri Meilia, 202309076K). Bila tidak ada, pengajuan gagal dengan pesan jelas.
-- Aturan real_ubah (dipakai trigger update realisasi) hanya ada di database lokal dan ikut disamakan dengan real_baru.
-- Hanya berlaku untuk pengajuan realisasi berikutnya; langkah dokumen yang sudah dibuat tidak diubah.
-- Jalankan:  mysql --comments -u <user> -p < alur_realisasi_verifdoc.sql      Rollback: alur_realisasi_verifdoc_rollback.sql
-- Jalankan saat tidak ada pengajuan realisasi yang sedang dibuat.

UPDATE ptpemaco_esign.alur_langkah l JOIN ptpemaco_esign.alur_aturan a ON a.id = l.id_aturan
   SET l.sumber = 'puk_divisi', l.nilai = 20
 WHERE a.modul IN ('real_baru', 'real_ubah') AND l.tipe = 'check_document';
UPDATE ptpemaco_esign.alur_langkah l JOIN ptpemaco_esign.alur_aturan a ON a.id = l.id_aturan
   SET l.sumber = 'role_verifdoc', l.nilai = NULL
 WHERE a.modul IN ('real_baru', 'real_ubah') AND l.tipe = 'verif_document';
UPDATE ptpemaco_esign.alur_aturan
   SET keterangan = 'Cek dokumen oleh PUK Divisi Umum, verifikasi dokumen oleh staf Keuangan (role VerifDoc), lalu verifikasi realisasi oleh Direktur Umum dan Keuangan'
 WHERE modul IN ('real_baru', 'real_ubah');

DROP PROCEDURE IF EXISTS ptpemaco_esign.bangun_alur_tambahan;
DELIMITER $$
CREATE PROCEDURE ptpemaco_esign.bangun_alur_tambahan(
  IN p_modul VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, IN p_doc VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, IN p_pemohon VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, IN p_jabatan VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci)
BEGIN
  DECLARE v_aturan INT UNSIGNED DEFAULT NULL;
  DECLARE v_hapus VARCHAR(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL;
  DECLARE v_step INT DEFAULT 1;
  DECLARE v_n INT DEFAULT 0;
  DECLARE v_i INT DEFAULT 0;
  DECLARE c_tipe VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  DECLARE c_sumber VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  DECLARE c_nilai INT;
  DECLARE c_off INT;
  DECLARE c_lewati VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  DECLARE c_ganda TINYINT;
  DECLARE c_nama_hr TINYINT;
  DECLARE v_emp VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  DECLARE v_nama VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  DECLARE v_ada TINYINT;
  DECLARE v_lewati TINYINT;
  DECLARE cur CURSOR FOR
    SELECT tipe, sumber, nilai, urutan_sumber, lewati_jika_sama, lewati_ganda, nama_hr
    FROM ptpemaco_esign.alur_langkah
    WHERE id_aturan = v_aturan
    ORDER BY urutan, id;

  SET v_aturan = (SELECT id FROM ptpemaco_esign.alur_aturan WHERE modul = p_modul AND aktif = 1 ORDER BY id LIMIT 1);

  IF v_aturan IS NOT NULL THEN
    -- hapus langkah lama dengan tipe tertentu, lalu tambahkan langkah baru sesudah langkah terakhir yang tersisa
    SET v_hapus = (SELECT hapus_tipe FROM ptpemaco_esign.alur_aturan WHERE id = v_aturan);
    IF v_hapus IS NOT NULL AND v_hapus <> '' THEN
      DELETE FROM ptpemaco_esign.verif_steps WHERE id_doc = p_doc AND FIND_IN_SET(type, v_hapus) > 0;
    END IF;
    SET v_step = (SELECT step FROM ptpemaco_esign.verif_steps WHERE id_doc = p_doc ORDER BY step DESC LIMIT 1);
    IF v_step IS NULL THEN
      -- dokumen belum punya langkah apa pun: trigger lama gagal di sini (nomor langkah NULL), jadi gagalkan juga
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Alur tambahan SPPD: dokumen belum punya langkah approval';
    END IF;
    SET v_step = v_step + 1;

    SET v_n = (SELECT COUNT(*) FROM ptpemaco_esign.alur_langkah WHERE id_aturan = v_aturan);
    OPEN cur;
    WHILE v_i < v_n DO
      SET v_i = v_i + 1;
      FETCH cur INTO c_tipe, c_sumber, c_nilai, c_off, c_lewati, c_ganda, c_nama_hr;

      SET v_emp = NULL;
      SET v_nama = NULL;
      IF c_sumber = 'ttd_dokumen' THEN
        -- penandatangan dokumen SPPD: orang di langkah sign yang sudah ada
        SELECT id_employe, id_current_position INTO v_emp, v_nama
        FROM ptpemaco_esign.verif_steps
        WHERE id_doc = p_doc AND type = 'sign'
        LIMIT 1;
      ELSEIF c_sumber = 'pemohon_sppd' THEN
        SET v_emp = p_pemohon;
        SET v_nama = p_jabatan;
      ELSEIF c_sumber = 'role_verifdoc' THEN
        -- staf Keuangan pemegang role VerifDoc
        SELECT s.employe_id, s.position_name INTO v_emp, v_nama
        FROM ptpemaco_apam.users u
        JOIN ptpemaco_apam.struktur_lengkap_oke s ON s.employe_id = u.employe_id
        WHERE u.roles LIKE '%"VerifDoc"%' AND s.position_name IS NOT NULL
        ORDER BY u.id
        LIMIT 1;
      ELSEIF c_sumber = 'puk_divisi' THEN
        CALL ptpemaco_esign.alur_cari('puk', NULL, 0, 0, c_nilai, NULL, NULL, v_emp, v_nama, v_ada);
      ELSE
        CALL ptpemaco_esign.alur_cari(c_sumber, c_nilai, c_off, c_nama_hr, NULL, NULL, NULL, v_emp, v_nama, v_ada);
      END IF;

      -- orang untuk langkah ini tidak ditemukan: gagalkan pengajuan (trigger lama juga gagal karena kolom id_employe wajib terisi),
      -- supaya tidak ada dokumen dengan alur yang bolong
      IF v_emp IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Alur tambahan SPPD: orang untuk salah satu langkah tidak ditemukan (periksa aturan di Setting > Alur Approval)';
      END IF;

      SET v_lewati = 0;
      IF c_ganda = 1 AND EXISTS (SELECT 1 FROM ptpemaco_esign.verif_steps x WHERE x.id_doc = p_doc AND x.id_employe = v_emp) THEN
        SET v_lewati = 1;
      END IF;

      IF v_lewati = 0 THEN
        INSERT INTO ptpemaco_esign.verif_steps
          (id_employe, id_current_position, id_doc, step, type, status, ket)
        VALUES (v_emp, v_nama, p_doc, v_step, c_tipe, NULL, NULL);
        SET v_step = v_step + 1;
      END IF;
    END WHILE;
    CLOSE cur;
  END IF;
END$$
DELIMITER ;
