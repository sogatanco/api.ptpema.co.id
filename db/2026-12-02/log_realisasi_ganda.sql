-- Log "Membuat Laporan Realisasi" yang tercatat berulang karena laporan yang diubah dihapus lalu disisipkan ulang (trigger `insert doc`), 2026-12-02:
-- pada tiap dokumen, hanya log pertama yang tetap "Membuat Laporan Realisasi"; log berikutnya diubah menjadi "Memperbarui Laporan Realisasi".
-- Kode aplikasi baru sudah melakukan hal yang sama untuk perubahan berikutnya. Hanya mengubah teks aktivitas, tidak ada baris yang dihapus.
-- Jalankan:  mysql -u <user> -p < log_realisasi_ganda.sql      Rollback: log_realisasi_ganda_rollback.sql

UPDATE ptpemaco_esign.logs l
  JOIN (SELECT id_document, MIN(id) AS pertama FROM ptpemaco_esign.logs WHERE activity = 'Membuat Laporan Realisasi' GROUP BY id_document) p
    ON p.id_document = l.id_document
   SET l.activity = 'Memperbarui Laporan Realisasi'
 WHERE l.activity = 'Membuat Laporan Realisasi' AND l.id > p.pertama;

SELECT activity, COUNT(*) AS jumlah FROM ptpemaco_esign.logs WHERE activity IN ('Membuat Laporan Realisasi', 'Memperbarui Laporan Realisasi') GROUP BY activity;
