-- Alur approval realisasi SPPD, 2026-12-03: pemverifikasi realisasi (langkah verif_realisasi) menyesuaikan pelaksana SPPD.
--   Pelaksana SPPD = Direktur Umum dan Keuangan  -> verifikasi realisasi oleh Direktur Utama.
--   Pelaksana lain                               -> verifikasi realisasi oleh Direktur Umum dan Keuangan (seperti sebelumnya).
-- Cara: kolom alur_langkah.lewati_jika_sama mendapat nilai baru 'ganti_pelaksana' (hanya dipakai prosedur bangun_alur_tambahan):
--   bila orang yang terpilih dari kolom sumber/nilai adalah pelaksana SPPD itu sendiri, dipakai pengganti dari kolom cadangan_sumber / cadangan_nilai.
--   Aturan real_baru dan real_ubah (langkah verif_realisasi): sumber posisi 6 (Direktur Umum dan Keuangan), pengganti posisi 3 (Direktur Utama).
--   Nilai ini juga bisa diatur di halaman Setting > Alur Approval (tambahan) pada tiap langkah.
-- Hanya berlaku untuk pengajuan realisasi berikutnya; langkah yang sudah dibuat tidak diubah.
-- Jalankan:  mysql --comments -u <user> -p < alur_realisasi_ganti_pelaksana.sql      Rollback: alur_realisasi_ganti_pelaksana_rollback.sql
-- Jalankan saat tidak ada pengajuan realisasi yang sedang dibuat. Setelah prosedur dibuat ulang, pastikan definer trigger tetap boleh menjalankannya
-- (lihat catatan GRANT EXECUTE di db/alur_approval_tambahan.sql).

UPDATE ptpemaco_esign.alur_langkah l JOIN ptpemaco_esign.alur_aturan a ON a.id = l.id_aturan
   SET l.lewati_jika_sama = 'ganti_pelaksana', l.cadangan_sumber = 'posisi', l.cadangan_nilai = 3
 WHERE a.modul IN ('real_baru', 'real_ubah') AND l.tipe = 'verif_realisasi';
UPDATE ptpemaco_esign.alur_aturan
   SET keterangan = 'Cek dokumen oleh PUK Divisi Umum, verifikasi dokumen oleh staf Keuangan (role VerifDoc), lalu verifikasi realisasi oleh Direktur Umum dan Keuangan (bila pelaksananya Direktur Umum dan Keuangan sendiri: oleh Direktur Utama)'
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
  DECLARE c_cad_sumber VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  DECLARE c_cad_nilai INT;
  DECLARE v_pelaksana VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL;
  DECLARE v_emp VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  DECLARE v_nama VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  DECLARE v_ada TINYINT;
  DECLARE v_lewati TINYINT;
  DECLARE cur CURSOR FOR
    SELECT tipe, sumber, nilai, urutan_sumber, lewati_jika_sama, lewati_ganda, nama_hr, cadangan_sumber, cadangan_nilai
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
    -- pelaksana SPPD ini, untuk langkah yang memakai pengganti bila pelaksananya sendiri yang terpilih ('ganti_pelaksana')
    SET v_pelaksana = (SELECT employe_id FROM ptpemaco_sppdnew.sppds WHERE nomor_dokumen = p_doc COLLATE utf8mb4_unicode_ci LIMIT 1);

    SET v_n = (SELECT COUNT(*) FROM ptpemaco_esign.alur_langkah WHERE id_aturan = v_aturan);
    OPEN cur;
    WHILE v_i < v_n DO
      SET v_i = v_i + 1;
      FETCH cur INTO c_tipe, c_sumber, c_nilai, c_off, c_lewati, c_ganda, c_nama_hr, c_cad_sumber, c_cad_nilai;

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

      -- bila orang yang terpilih adalah pelaksana SPPD itu sendiri (mis. Direktur Umum dan Keuangan yang melakukan perjalanan, lalu
      -- diminta memverifikasi realisasinya sendiri), pakai pengganti dari kolom cadangan (mis. Direktur Utama)
      IF c_lewati = 'ganti_pelaksana' AND v_emp IS NOT NULL AND c_cad_sumber IS NOT NULL AND v_pelaksana IS NOT NULL
         AND v_emp COLLATE utf8mb4_unicode_ci = v_pelaksana COLLATE utf8mb4_unicode_ci THEN
        SET v_emp = NULL;
        SET v_nama = NULL;
        CALL ptpemaco_esign.alur_cari(c_cad_sumber, c_cad_nilai, 0, c_nama_hr, NULL, NULL, NULL, v_emp, v_nama, v_ada);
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
