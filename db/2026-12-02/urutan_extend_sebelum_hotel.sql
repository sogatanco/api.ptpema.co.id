-- Urutan approval SPPD, 2026-12-02 (bagian 2): extend baru selalu SEBELUM hotel 30% yang masih menunggu.
-- bangun_alur_tambahan: untuk modul 'tambah_hari', langkah hotel (pemohon, approval_hotel) yang belum diputuskan diangkat lalu ditambahkan lagi sesudah langkah extend baru.
-- Sekaligus MENGEMBALIKAN penanganan @alur_tipe_ganti (tipe langkah 'extend-<nomor>' dari trigger ss) yang ikut hilang saat
-- prosedur ditulis ulang di 2026-11-30/alur_realisasi_verifdoc.sql. Tanpa itu extend baru bertipe 'extend', bukan 'extend-<nomor>'.
-- Jalankan SESUDAH urutan_hotel_extend_sebelum_rill.sql:  mysql --comments -u <user> -p < urutan_extend_sebelum_hotel.sql
-- Rollback: urutan_extend_sebelum_hotel_rollback.sql (memulihkan prosedur versi 2026-11-30 plus @alur_tipe_ganti). Jalankan saat tidak ada pengajuan extend yang sedang dibuat.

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
    -- extend baru harus berada SEBELUM hotel 30%: langkah hotel yang belum diputuskan (tanpa tanda tangan) diangkat dulu,
    -- lalu ditambahkan lagi sesudah langkah extend. Hotel yang sudah disetujui tidak dipindah.
    DROP TEMPORARY TABLE IF EXISTS tmp_hotel_pindah;
    IF p_modul = 'tambah_hari' THEN
      CREATE TEMPORARY TABLE tmp_hotel_pindah (
        n INT AUTO_INCREMENT PRIMARY KEY,
        id_employe VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
        id_current_position VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
        type VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
      );
      INSERT INTO tmp_hotel_pindah (id_employe, id_current_position, type)
        SELECT id_employe, id_current_position, type FROM ptpemaco_esign.verif_steps
        WHERE id_doc = p_doc AND type IN ('pemohon', 'approval_hotel') AND status IS NULL ORDER BY step, id;
      DELETE FROM ptpemaco_esign.verif_steps WHERE id_doc = p_doc AND type IN ('pemohon', 'approval_hotel') AND status IS NULL;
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
        VALUES (v_emp, v_nama, p_doc, v_step, IF(c_tipe = 'extend' AND @alur_tipe_ganti IS NOT NULL, @alur_tipe_ganti, c_tipe), NULL, NULL);
        SET v_step = v_step + 1;
      END IF;
    END WHILE;
    CLOSE cur;
    IF p_modul = 'tambah_hari' THEN
      INSERT INTO ptpemaco_esign.verif_steps (id_employe, id_current_position, id_doc, step, type, status, ket)
        SELECT id_employe, id_current_position, p_doc, v_step + n - 1, type, NULL, NULL FROM tmp_hotel_pindah ORDER BY n;
    END IF;
    DROP TEMPORARY TABLE IF EXISTS tmp_hotel_pindah;
  END IF;
END$$
DELIMITER ;
