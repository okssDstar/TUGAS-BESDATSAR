-- ============================================================================
-- File        : 01_schema.sql
-- Sistem      : Sistem Informasi Reservasi & Manajemen Penggunaan Ruangan FPMIPA
-- Deskripsi   : Skema DDL lengkap (32 tabel fisik dalam 6 modul fungsional),
--               1 View, 1 Stored Procedure, dan 2 Database Trigger.
-- Engine      : InnoDB (mendukung transaksi ACID & Foreign Key)
-- Charset     : utf8mb4_unicode_ci
-- ============================================================================

USE `db_ruangan_fpmipa`;

-- Nonaktifkan sementara pengecekan FK saat drop/recreate untuk keamanan eksekusi ulang
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- MODUL 1: PENGGUNA & AKADEMIK (6 TABEL)
-- ============================================================================

-- 1. Tabel roles: Menyimpan peran/hak akses pengguna sistem
DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
    `id_role`   INT AUTO_INCREMENT PRIMARY KEY,
    `nama_role` VARCHAR(50) NOT NULL,
    `deskripsi` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `uq_roles_nama` UNIQUE (`nama_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel users: Menyimpan akun autentikasi seluruh aktor sistem
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id_user`       INT AUTO_INCREMENT PRIMARY KEY,
    `id_role`       INT NOT NULL,
    `nama_lengkap`  VARCHAR(120) NOT NULL,
    `nomor_induk`   VARCHAR(30) NOT NULL COMMENT 'NIM / NIP / NIK',
    `email`         VARCHAR(100) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `nomor_telepon` VARCHAR(20) NULL,
    `is_aktif`      TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `uq_users_nomor_induk` UNIQUE (`nomor_induk`),
    CONSTRAINT `uq_users_email` UNIQUE (`email`),
    CONSTRAINT `chk_users_aktif` CHECK (`is_aktif` IN (0, 1)),
    CONSTRAINT `fk_users_role` FOREIGN KEY (`id_role`)
        REFERENCES `roles` (`id_role`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel fakultas: Master data fakultas (default entitas FPMIPA)
DROP TABLE IF EXISTS `fakultas`;
CREATE TABLE `fakultas` (
    `id_fakultas`   INT AUTO_INCREMENT PRIMARY KEY,
    `kode_fakultas` VARCHAR(20) NOT NULL,
    `nama_fakultas` VARCHAR(120) NOT NULL,
    `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `uq_fakultas_kode` UNIQUE (`kode_fakultas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel program_studi: Master program studi jenjang S1, S2, dan S3
DROP TABLE IF EXISTS `program_studi`;
CREATE TABLE `program_studi` (
    `id_prodi`    INT AUTO_INCREMENT PRIMARY KEY,
    `id_fakultas` INT NOT NULL,
    `kode_prodi`  VARCHAR(20) NOT NULL,
    `nama_prodi`  VARCHAR(120) NOT NULL,
    `jenjang`     ENUM('S1', 'S2', 'S3') NOT NULL,
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `uq_prodi_kode` UNIQUE (`kode_prodi`),
    CONSTRAINT `fk_prodi_fakultas` FOREIGN KEY (`id_fakultas`)
        REFERENCES `fakultas` (`id_fakultas`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel dosen: Profil akademik dosen yang terhubung 1-to-1 ke tabel users
DROP TABLE IF EXISTS `dosen`;
CREATE TABLE `dosen` (
    `id_dosen`      INT AUTO_INCREMENT PRIMARY KEY,
    `id_user`       INT NOT NULL,
    `id_prodi`      INT NOT NULL,
    `kode_dosen`    VARCHAR(20) NOT NULL,
    `nidn`          VARCHAR(20) NULL,
    `status_ikatan` VARCHAR(50) NOT NULL DEFAULT 'Tetap',
    CONSTRAINT `uq_dosen_user` UNIQUE (`id_user`),
    CONSTRAINT `uq_dosen_kode` UNIQUE (`kode_dosen`),
    CONSTRAINT `fk_dosen_user` FOREIGN KEY (`id_user`)
        REFERENCES `users` (`id_user`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_dosen_prodi` FOREIGN KEY (`id_prodi`)
        REFERENCES `program_studi` (`id_prodi`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel mahasiswa: Profil akademik mahasiswa/ormawa yang terhubung 1-to-1 ke users
DROP TABLE IF EXISTS `mahasiswa`;
CREATE TABLE `mahasiswa` (
    `id_mahasiswa`    INT AUTO_INCREMENT PRIMARY KEY,
    `id_user`         INT NOT NULL,
    `id_prodi`        INT NOT NULL,
    `angkatan`        YEAR NOT NULL,
    `status_akademik` VARCHAR(30) NOT NULL DEFAULT 'Aktif',
    CONSTRAINT `uq_mahasiswa_user` UNIQUE (`id_user`),
    CONSTRAINT `fk_mahasiswa_user` FOREIGN KEY (`id_user`)
        REFERENCES `users` (`id_user`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_mahasiswa_prodi` FOREIGN KEY (`id_prodi`)
        REFERENCES `program_studi` (`id_prodi`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- MODUL 2: MASTER RUANG & LOKASI (5 TABEL)
-- ============================================================================

-- 7. Tabel gedung: Master gedung di lingkungan FPMIPA
DROP TABLE IF EXISTS `gedung`;
CREATE TABLE `gedung` (
    `id_gedung`     INT AUTO_INCREMENT PRIMARY KEY,
    `kode_gedung`   VARCHAR(20) NOT NULL,
    `nama_gedung`   VARCHAR(100) NOT NULL,
    `jumlah_lantai` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    CONSTRAINT `uq_gedung_kode` UNIQUE (`kode_gedung`),
    CONSTRAINT `chk_gedung_lantai` CHECK (`jumlah_lantai` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel lantai: Pemetaan lantai dan sayap gedung (East/South/North/West/Central/None)
DROP TABLE IF EXISTS `lantai`;
CREATE TABLE `lantai` (
    `id_lantai`    INT AUTO_INCREMENT PRIMARY KEY,
    `id_gedung`    INT NOT NULL,
    `nomor_lantai` TINYINT NOT NULL,
    `sayap_gedung` ENUM('East', 'South', 'North', 'West', 'Central', 'None') NOT NULL DEFAULT 'None',
    CONSTRAINT `uq_lantai_gedung_sayap` UNIQUE (`id_gedung`, `nomor_lantai`, `sayap_gedung`),
    CONSTRAINT `fk_lantai_gedung` FOREIGN KEY (`id_gedung`)
        REFERENCES `gedung` (`id_gedung`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel kategori_ruangan: Klasifikasi fungsi ruang (Kelas Teori, Lab Komputer, dll.)
DROP TABLE IF EXISTS `kategori_ruangan`;
CREATE TABLE `kategori_ruangan` (
    `id_kategori_ruangan` INT AUTO_INCREMENT PRIMARY KEY,
    `nama_kategori`       VARCHAR(80) NOT NULL,
    `keterangan`          TEXT NULL,
    CONSTRAINT `uq_kategori_ruangan_nama` UNIQUE (`nama_kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabel status_ruangan: Status kondisi fisik sarana (murni 3NF, bukan status jadwal)
DROP TABLE IF EXISTS `status_ruangan`;
CREATE TABLE `status_ruangan` (
    `id_status_ruangan` INT AUTO_INCREMENT PRIMARY KEY,
    `nama_status`       ENUM('Tersedia', 'Maintenance', 'Ditutup') NOT NULL,
    `deskripsi`         TEXT NULL,
    CONSTRAINT `uq_status_ruangan_nama` UNIQUE (`nama_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tabel ruangan: Master ruangan perkuliahan dan laboratorium FPMIPA
DROP TABLE IF EXISTS `ruangan`;
CREATE TABLE `ruangan` (
    `id_ruangan`          INT AUTO_INCREMENT PRIMARY KEY,
    `id_lantai`           INT NOT NULL,
    `id_kategori_ruangan` INT NOT NULL,
    `id_status_ruangan`   INT NOT NULL,
    `kode_ruangan`        VARCHAR(20) NOT NULL,
    `nama_ruangan`        VARCHAR(100) NOT NULL,
    `kapasitas`           INT UNSIGNED NOT NULL,
    CONSTRAINT `uq_ruangan_kode` UNIQUE (`kode_ruangan`),
    CONSTRAINT `chk_ruangan_kapasitas` CHECK (`kapasitas` > 0),
    CONSTRAINT `fk_ruangan_lantai` FOREIGN KEY (`id_lantai`)
        REFERENCES `lantai` (`id_lantai`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_ruangan_kategori` FOREIGN KEY (`id_kategori_ruangan`)
        REFERENCES `kategori_ruangan` (`id_kategori_ruangan`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_ruangan_status` FOREIGN KEY (`id_status_ruangan`)
        REFERENCES `status_ruangan` (`id_status_ruangan`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- MODUL 3: FASILITAS & PEMELIHARAAN (5 TABEL, TERMASUK 1 TABEL M-N)
-- ============================================================================

-- 12. Tabel kategori_fasilitas: Pengelompokan jenis sarana (Elektronik, Audio Visual, dll.)
DROP TABLE IF EXISTS `kategori_fasilitas`;
CREATE TABLE `kategori_fasilitas` (
    `id_kategori_fasilitas` INT AUTO_INCREMENT PRIMARY KEY,
    `nama_kategori`         VARCHAR(80) NOT NULL,
    `keterangan`            TEXT NULL,
    CONSTRAINT `uq_kategori_fasilitas_nama` UNIQUE (`nama_kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Tabel fasilitas: Master katalog inventaris tetap maupun pinjaman bergerak
DROP TABLE IF EXISTS `fasilitas`;
CREATE TABLE `fasilitas` (
    `id_fasilitas`          INT AUTO_INCREMENT PRIMARY KEY,
    `id_kategori_fasilitas` INT NOT NULL,
    `kode_fasilitas`        VARCHAR(30) NOT NULL,
    `nama_fasilitas`        VARCHAR(100) NOT NULL,
    `tipe_inventaris`       ENUM('Tetap', 'Pinjaman') NOT NULL,
    CONSTRAINT `uq_fasilitas_kode` UNIQUE (`kode_fasilitas`),
    CONSTRAINT `fk_fasilitas_kategori` FOREIGN KEY (`id_kategori_fasilitas`)
        REFERENCES `kategori_fasilitas` (`id_kategori_fasilitas`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Tabel ruangan_fasilitas [M-N #1]: Pemetaan inventaris tetap di setiap ruangan
DROP TABLE IF EXISTS `ruangan_fasilitas`;
CREATE TABLE `ruangan_fasilitas` (
    `id_ruangan_fasilitas` INT AUTO_INCREMENT PRIMARY KEY,
    `id_ruangan`           INT NOT NULL,
    `id_fasilitas`         INT NOT NULL,
    `jumlah`               INT UNSIGNED NOT NULL DEFAULT 1,
    `kondisi_baik`         INT UNSIGNED NOT NULL DEFAULT 1,
    `kondisi_rusak`        INT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT `uq_ruangan_fasilitas` UNIQUE (`id_ruangan`, `id_fasilitas`),
    CONSTRAINT `chk_rf_jumlah` CHECK (`kondisi_baik` + `kondisi_rusak` = `jumlah`),
    CONSTRAINT `fk_rf_ruangan` FOREIGN KEY (`id_ruangan`)
        REFERENCES `ruangan` (`id_ruangan`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rf_fasilitas` FOREIGN KEY (`id_fasilitas`)
        REFERENCES `fasilitas` (`id_fasilitas`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Tabel laporan_kerusakan: Tiket pelaporan gangguan sarana oleh civitas akademika
DROP TABLE IF EXISTS `laporan_kerusakan`;
CREATE TABLE `laporan_kerusakan` (
    `id_laporan`      INT AUTO_INCREMENT PRIMARY KEY,
    `id_ruangan`      INT NOT NULL,
    `id_fasilitas`    INT NULL,
    `id_pelapor`      INT NOT NULL,
    `judul_laporan`   VARCHAR(150) NOT NULL,
    `deskripsi`       TEXT NOT NULL,
    `tingkat_urgensi` ENUM('Rendah', 'Sedang', 'Tinggi', 'Darurat') NOT NULL DEFAULT 'Sedang',
    `status_laporan`  ENUM('Menunggu', 'Proses', 'Selesai') NOT NULL DEFAULT 'Menunggu',
    `waktu_lapor`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_lk_ruangan` FOREIGN KEY (`id_ruangan`)
        REFERENCES `ruangan` (`id_ruangan`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_lk_fasilitas` FOREIGN KEY (`id_fasilitas`)
        REFERENCES `fasilitas` (`id_fasilitas`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_lk_pelapor` FOREIGN KEY (`id_pelapor`)
        REFERENCES `users` (`id_user`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Tabel riwayat_maintenance: Catatan tindakan perbaikan fisik dan biaya pemeliharaan
DROP TABLE IF EXISTS `riwayat_maintenance`;
CREATE TABLE `riwayat_maintenance` (
    `id_maintenance`     INT AUTO_INCREMENT PRIMARY KEY,
    `id_laporan`         INT NULL,
    `id_ruangan`         INT NOT NULL,
    `id_fasilitas`       INT NOT NULL,
    `tanggal_perbaikan`  DATE NOT NULL,
    `nama_teknisi`       VARCHAR(100) NOT NULL,
    `tindakan_perbaikan` TEXT NOT NULL,
    `biaya_perbaikan`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    CONSTRAINT `chk_rm_biaya` CHECK (`biaya_perbaikan` >= 0),
    CONSTRAINT `fk_rm_laporan` FOREIGN KEY (`id_laporan`)
        REFERENCES `laporan_kerusakan` (`id_laporan`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_rm_ruangan` FOREIGN KEY (`id_ruangan`)
        REFERENCES `ruangan` (`id_ruangan`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_rm_fasilitas` FOREIGN KEY (`id_fasilitas`)
        REFERENCES `fasilitas` (`id_fasilitas`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- MODUL 4: JADWAL KULIAH TETAP (5 TABEL)
-- ============================================================================

-- 17. Tabel tahun_akademik: Periode semester aktif perkuliahan
DROP TABLE IF EXISTS `tahun_akademik`;
CREATE TABLE `tahun_akademik` (
    `id_tahun_akademik` INT AUTO_INCREMENT PRIMARY KEY,
    `kode_tahun`        VARCHAR(20) NOT NULL COMMENT 'Contoh: 2026/2027',
    `semester`          ENUM('Ganjil', 'Genap') NOT NULL,
    `is_aktif`          TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT `uq_tahun_semester` UNIQUE (`kode_tahun`, `semester`),
    CONSTRAINT `chk_ta_aktif` CHECK (`is_aktif` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Tabel mata_kuliah: Katalog mata kuliah per program studi
DROP TABLE IF EXISTS `mata_kuliah`;
CREATE TABLE `mata_kuliah` (
    `id_mata_kuliah` INT AUTO_INCREMENT PRIMARY KEY,
    `id_prodi`       INT NOT NULL,
    `kode_mk`        VARCHAR(20) NOT NULL,
    `nama_mk`        VARCHAR(150) NOT NULL,
    `sks_teori`      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `sks_praktik`    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT `uq_mk_kode` UNIQUE (`kode_mk`),
    CONSTRAINT `chk_mk_sks` CHECK (`sks_teori` + `sks_praktik` > 0),
    CONSTRAINT `fk_mk_prodi` FOREIGN KEY (`id_prodi`)
        REFERENCES `program_studi` (`id_prodi`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Tabel kelas_kuliah: Kelas perkuliahan dengan dukungan team teaching (Dosen 1 & 2)
DROP TABLE IF EXISTS `kelas_kuliah`;
CREATE TABLE `kelas_kuliah` (
    `id_kelas_kuliah`     INT AUTO_INCREMENT PRIMARY KEY,
    `id_tahun_akademik`   INT NOT NULL,
    `id_mata_kuliah`      INT NOT NULL,
    `id_dosen`            INT NOT NULL COMMENT 'Dosen pengampu utama',
    `id_dosen_pendamping` INT NULL COMMENT 'Dosen pendamping (team teaching)',
    `kode_kelas`          VARCHAR(30) NOT NULL,
    `nama_kelas`          VARCHAR(50) NOT NULL,
    CONSTRAINT `uq_kelas_kode` UNIQUE (`kode_kelas`),
    CONSTRAINT `fk_kelas_ta` FOREIGN KEY (`id_tahun_akademik`)
        REFERENCES `tahun_akademik` (`id_tahun_akademik`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_kelas_mk` FOREIGN KEY (`id_mata_kuliah`)
        REFERENCES `mata_kuliah` (`id_mata_kuliah`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_kelas_dosen_utama` FOREIGN KEY (`id_dosen`)
        REFERENCES `dosen` (`id_dosen`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_kelas_dosen_pendamping` FOREIGN KEY (`id_dosen_pendamping`)
        REFERENCES `dosen` (`id_dosen`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. Tabel slot_waktu: Pembagian sesi jam kuliah; mendukung slot non-tatap muka (22:20 -)
DROP TABLE IF EXISTS `slot_waktu`;
CREATE TABLE `slot_waktu` (
    `id_slot_waktu` INT AUTO_INCREMENT PRIMARY KEY,
    `kode_slot`     VARCHAR(20) NOT NULL,
    `jam_mulai`     TIME NOT NULL,
    `jam_selesai`   TIME NULL COMMENT 'NULL khusus untuk slot non-tatap muka 22:20 -',
    `is_tatap_muka` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1=Tatap Muka, 0=Non-Tatap Muka',
    CONSTRAINT `uq_slot_kode` UNIQUE (`kode_slot`),
    CONSTRAINT `chk_slot_tatap_muka` CHECK (`is_tatap_muka` IN (0, 1)),
    CONSTRAINT `chk_slot_jam` CHECK (`jam_selesai` IS NULL OR `jam_selesai` > `jam_mulai`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. Tabel jadwal_kuliah: Alokasi jadwal tetap mingguan kelas kuliah pada ruangan
DROP TABLE IF EXISTS `jadwal_kuliah`;
CREATE TABLE `jadwal_kuliah` (
    `id_jadwal`       INT AUTO_INCREMENT PRIMARY KEY,
    `id_kelas_kuliah` INT NOT NULL,
    `id_ruangan`      INT NOT NULL,
    `id_slot_waktu`   INT NOT NULL,
    `hari`            ENUM('Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu') NOT NULL,
    CONSTRAINT `uq_jadwal_ruang_slot_hari` UNIQUE (`id_ruangan`, `id_slot_waktu`, `hari`),
    CONSTRAINT `fk_jadwal_kelas` FOREIGN KEY (`id_kelas_kuliah`)
        REFERENCES `kelas_kuliah` (`id_kelas_kuliah`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_jadwal_ruangan` FOREIGN KEY (`id_ruangan`)
        REFERENCES `ruangan` (`id_ruangan`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_jadwal_slot` FOREIGN KEY (`id_slot_waktu`)
        REFERENCES `slot_waktu` (`id_slot_waktu`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- MODUL 5: BOOKING & PERSETUJUAN (7 TABEL, TERMASUK 2 TABEL M-N)
-- ============================================================================

-- 22. Tabel kategori_kegiatan: Jenis kegiatan peminjaman & aturan wajib dokumen bagi dosen
DROP TABLE IF EXISTS `kategori_kegiatan`;
CREATE TABLE `kategori_kegiatan` (
    `id_kategori_kegiatan`   INT AUTO_INCREMENT PRIMARY KEY,
    `nama_kategori_kegiatan` VARCHAR(100) NOT NULL,
    `wajib_dokumen`          TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT `uq_kat_kegiatan_nama` UNIQUE (`nama_kategori_kegiatan`),
    CONSTRAINT `chk_kat_kegiatan_dok` CHECK (`wajib_dokumen` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. Tabel status_booking: Referensi status siklus hidup reservasi ruangan
DROP TABLE IF EXISTS `status_booking`;
CREATE TABLE `status_booking` (
    `id_status_booking` INT AUTO_INCREMENT PRIMARY KEY,
    `kode_status`       VARCHAR(30) NOT NULL,
    `nama_status`       ENUM('Draft', 'Disetujui', 'Ditolak', 'Dibatalkan', 'Selesai') NOT NULL,
    CONSTRAINT `uq_status_booking_kode` UNIQUE (`kode_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24. Tabel booking_ruangan: Transaksi utama pengajuan reservasi ruangan (24/7)
DROP TABLE IF EXISTS `booking_ruangan`;
CREATE TABLE `booking_ruangan` (
    `id_booking`           INT AUTO_INCREMENT PRIMARY KEY,
    `nomor_booking`        VARCHAR(30) NOT NULL,
    `id_user`              INT NOT NULL COMMENT 'Pemohon reservasi',
    `id_ruangan`           INT NOT NULL,
    `id_kategori_kegiatan` INT NOT NULL,
    `id_status_booking`    INT NOT NULL,
    `tanggal_booking`      DATE NOT NULL,
    `tujuan_kegiatan`      TEXT NOT NULL,
    `created_at`           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `uq_booking_nomor` UNIQUE (`nomor_booking`),
    CONSTRAINT `fk_booking_user` FOREIGN KEY (`id_user`)
        REFERENCES `users` (`id_user`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_booking_ruangan` FOREIGN KEY (`id_ruangan`)
        REFERENCES `ruangan` (`id_ruangan`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_booking_kategori` FOREIGN KEY (`id_kategori_kegiatan`)
        REFERENCES `kategori_kegiatan` (`id_kategori_kegiatan`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_booking_status` FOREIGN KEY (`id_status_booking`)
        REFERENCES `status_booking` (`id_status_booking`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 25. Tabel dokumen_booking: Berkas legalitas izin kegiatan (wajib bagi Mahasiswa/Ormawa)
DROP TABLE IF EXISTS `dokumen_booking`;
CREATE TABLE `dokumen_booking` (
    `id_dokumen`   INT AUTO_INCREMENT PRIMARY KEY,
    `id_booking`   INT NOT NULL,
    `nama_berkas`  VARCHAR(255) NOT NULL,
    `jalur_file`   VARCHAR(255) NOT NULL,
    `tipe_berkas`  VARCHAR(50) NOT NULL,
    `waktu_unggah` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_dokumen_booking` FOREIGN KEY (`id_booking`)
        REFERENCES `booking_ruangan` (`id_booking`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 26. Tabel booking_detail_slot [M-N #2]: Relasi multi-sesi reservasi terhadap slot waktu
DROP TABLE IF EXISTS `booking_detail_slot`;
CREATE TABLE `booking_detail_slot` (
    `id_booking_slot` INT AUTO_INCREMENT PRIMARY KEY,
    `id_booking`      INT NOT NULL,
    `id_slot_waktu`   INT NOT NULL,
    CONSTRAINT `uq_booking_detail_slot` UNIQUE (`id_booking`, `id_slot_waktu`),
    CONSTRAINT `fk_bds_booking` FOREIGN KEY (`id_booking`)
        REFERENCES `booking_ruangan` (`id_booking`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bds_slot` FOREIGN KEY (`id_slot_waktu`)
        REFERENCES `slot_waktu` (`id_slot_waktu`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 27. Tabel booking_fasilitas_tambahan [M-N #3]: Peminjaman sarana bergerak tambahan
DROP TABLE IF EXISTS `booking_fasilitas_tambahan`;
CREATE TABLE `booking_fasilitas_tambahan` (
    `id_booking_fasilitas` INT AUTO_INCREMENT PRIMARY KEY,
    `id_booking`           INT NOT NULL,
    `id_fasilitas`         INT NOT NULL,
    `jumlah_pinjam`        INT UNSIGNED NOT NULL DEFAULT 1,
    CONSTRAINT `uq_booking_fasilitas` UNIQUE (`id_booking`, `id_fasilitas`),
    CONSTRAINT `chk_bft_jumlah` CHECK (`jumlah_pinjam` > 0),
    CONSTRAINT `fk_bft_booking` FOREIGN KEY (`id_booking`)
        REFERENCES `booking_ruangan` (`id_booking`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bft_fasilitas` FOREIGN KEY (`id_fasilitas`)
        REFERENCES `fasilitas` (`id_fasilitas`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 28. Tabel approval_booking: Jejak audit persetujuan otomatis sistem & override admin
DROP TABLE IF EXISTS `approval_booking`;
CREATE TABLE `approval_booking` (
    `id_approval`      INT AUTO_INCREMENT PRIMARY KEY,
    `id_booking`       INT NOT NULL,
    `id_petugas`       INT NULL COMMENT 'NULL jika Sistem-Auto',
    `tipe_approval`    ENUM('Sistem-Auto', 'Manual-Admin') NOT NULL,
    `status_keputusan` ENUM('Disetujui', 'Ditolak', 'Dibatalkan') NOT NULL DEFAULT 'Disetujui',
    `catatan`          TEXT NULL,
    `waktu_approval`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_approval_booking` FOREIGN KEY (`id_booking`)
        REFERENCES `booking_ruangan` (`id_booking`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_approval_petugas` FOREIGN KEY (`id_petugas`)
        REFERENCES `users` (`id_user`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- MODUL 6: OPERASIONAL & AUDIT (4 TABEL)
-- ============================================================================

-- 29. Tabel serah_terima_kunci: Pencatatan sirkulasi kunci fisik (Check-in & Check-out)
DROP TABLE IF EXISTS `serah_terima_kunci`;
CREATE TABLE `serah_terima_kunci` (
    `id_serah_terima`     INT AUTO_INCREMENT PRIMARY KEY,
    `id_booking`          INT NOT NULL,
    `id_petugas_ambil`    INT NOT NULL,
    `waktu_ambil_kunci`   DATETIME NOT NULL,
    `id_petugas_kembali`  INT NULL,
    `waktu_kembali_kunci` DATETIME NULL,
    `kondisi_ruang_pasca` TEXT NULL,
    CONSTRAINT `uq_stk_booking` UNIQUE (`id_booking`),
    CONSTRAINT `chk_stk_waktu` CHECK (`waktu_kembali_kunci` IS NULL OR `waktu_kembali_kunci` >= `waktu_ambil_kunci`),
    CONSTRAINT `fk_stk_booking` FOREIGN KEY (`id_booking`)
        REFERENCES `booking_ruangan` (`id_booking`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_stk_petugas_ambil` FOREIGN KEY (`id_petugas_ambil`)
        REFERENCES `users` (`id_user`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_stk_petugas_kembali` FOREIGN KEY (`id_petugas_kembali`)
        REFERENCES `users` (`id_user`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 30. Tabel ulasan_ruangan: Evaluasi rating & komentar kebersihan pasca pemakaian
DROP TABLE IF EXISTS `ulasan_ruangan`;
CREATE TABLE `ulasan_ruangan` (
    `id_ulasan`                      INT AUTO_INCREMENT PRIMARY KEY,
    `id_booking`                     INT NOT NULL,
    `id_user`                        INT NOT NULL,
    `id_ruangan`                     INT NOT NULL,
    `rating`                         TINYINT UNSIGNED NOT NULL,
    `komentar_kebersihan_kenyamanan` TEXT NULL,
    `waktu_ulasan`                   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `uq_ulasan_booking` UNIQUE (`id_booking`),
    CONSTRAINT `chk_ulasan_rating` CHECK (`rating` BETWEEN 1 AND 5),
    CONSTRAINT `fk_ulasan_booking` FOREIGN KEY (`id_booking`)
        REFERENCES `booking_ruangan` (`id_booking`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ulasan_user` FOREIGN KEY (`id_user`)
        REFERENCES `users` (`id_user`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_ulasan_ruangan` FOREIGN KEY (`id_ruangan`)
        REFERENCES `ruangan` (`id_ruangan`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 31. Tabel notifikasi: Pusat pemberitahuan internal bagi pengguna sistem
DROP TABLE IF EXISTS `notifikasi`;
CREATE TABLE `notifikasi` (
    `id_notifikasi`    INT AUTO_INCREMENT PRIMARY KEY,
    `id_user`          INT NOT NULL COMMENT 'Penerima notifikasi',
    `judul_notifikasi` VARCHAR(150) NOT NULL,
    `pesan_notifikasi` TEXT NOT NULL,
    `tautan_tujuan`    VARCHAR(255) NULL,
    `is_dibaca`        TINYINT(1) NOT NULL DEFAULT 0,
    `waktu_dikirim`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `chk_notif_dibaca` CHECK (`is_dibaca` IN (0, 1)),
    CONSTRAINT `fk_notif_user` FOREIGN KEY (`id_user`)
        REFERENCES `users` (`id_user`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 32. Tabel log_aktivitas: Rekaman audit trail operasi sistem & perubahan status
DROP TABLE IF EXISTS `log_aktivitas`;
CREATE TABLE `log_aktivitas` (
    `id_log`               INT AUTO_INCREMENT PRIMARY KEY,
    `id_user`              INT NULL,
    `nama_modul`           VARCHAR(80) NOT NULL,
    `jenis_aksi`           ENUM('INSERT', 'UPDATE', 'DELETE', 'AUTO_BOOK') NOT NULL,
    `keterangan_aktivitas` TEXT NOT NULL,
    `alamat_ip`            VARCHAR(45) NULL,
    `waktu_perekaman`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`)
        REFERENCES `users` (`id_user`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mengaktifkan kembali pengecekan Foreign Key
SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- INDEKS TAMBAHAN UNTUK OPTIMASI KUERI MATRIKS & LAPORAN
-- ============================================================================
CREATE INDEX `idx_booking_tanggal_ruang` ON `booking_ruangan` (`tanggal_booking`, `id_ruangan`, `id_status_booking`);
CREATE INDEX `idx_jadwal_hari_ruang`     ON `jadwal_kuliah` (`hari`, `id_ruangan`, `id_slot_waktu`);
CREATE INDEX `idx_notif_user_baca`       ON `notifikasi` (`id_user`, `is_dibaca`);

-- ============================================================================
-- OBJEK BASIS DATA LANJUTAN: 1 VIEW
-- ============================================================================

-- View: v_status_ruangan_hari_ini
-- Mengonsolidasikan informasi master ruangan (gedung, lantai, kategori, status fisik)
-- dengan evaluasi dinamis pemakaian jam berjalan saat ini (jadwal kuliah tetap atau
-- booking yang disetujui) untuk mempercepat pembacaan halaman matriks publik.
DROP VIEW IF EXISTS `v_status_ruangan_hari_ini`;
CREATE VIEW `v_status_ruangan_hari_ini` AS
SELECT
    r.id_ruangan,
    r.kode_ruangan,
    r.nama_ruangan,
    r.kapasitas,
    kr.nama_kategori AS kategori_ruangan,
    g.kode_gedung,
    g.nama_gedung,
    l.nomor_lantai,
    l.sayap_gedung,
    sr.nama_status AS status_kelayakan_sarana,
    CASE
        WHEN sr.nama_status <> 'Tersedia' THEN sr.nama_status
        WHEN EXISTS (
            SELECT 1
            FROM jadwal_kuliah jk
            INNER JOIN kelas_kuliah kk ON jk.id_kelas_kuliah = kk.id_kelas_kuliah
            INNER JOIN tahun_akademik ta ON kk.id_tahun_akademik = ta.id_tahun_akademik
            INNER JOIN slot_waktu sw ON jk.id_slot_waktu = sw.id_slot_waktu
            WHERE jk.id_ruangan = r.id_ruangan
              AND ta.is_aktif = 1
              AND sw.is_tatap_muka = 1
              AND jk.hari = ELT(DAYOFWEEK(CURDATE()), 'Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu')
              AND CURTIME() BETWEEN sw.jam_mulai AND sw.jam_selesai
        ) THEN 'Terpakai (Kuliah Tetap)'
        WHEN EXISTS (
            SELECT 1
            FROM booking_ruangan br
            INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
            INNER JOIN booking_detail_slot bds ON br.id_booking = bds.id_booking
            INNER JOIN slot_waktu sw ON bds.id_slot_waktu = sw.id_slot_waktu
            WHERE br.id_ruangan = r.id_ruangan
              AND br.tanggal_booking = CURDATE()
              AND sb.kode_status = 'APPROVED'
              AND sw.is_tatap_muka = 1
              AND CURTIME() BETWEEN sw.jam_mulai AND sw.jam_selesai
        ) THEN 'Terpakai (Reservasi)'
        ELSE 'Kosong / Siap Dipinjam'
    END AS status_pemakaian_saat_ini
FROM ruangan r
INNER JOIN lantai l ON r.id_lantai = l.id_lantai
INNER JOIN gedung g ON l.id_gedung = g.id_gedung
INNER JOIN kategori_ruangan kr ON r.id_kategori_ruangan = kr.id_kategori_ruangan
INNER JOIN status_ruangan sr ON r.id_status_ruangan = sr.id_status_ruangan;

-- ============================================================================
-- OBJEK BASIS DATA LANJUTAN: 1 STORED PROCEDURE
-- ============================================================================

DELIMITER $$

-- Stored Procedure: sp_cek_bentrok_ruangan
-- Validasi ganda secara atomik untuk memeriksa ketersediaan ruangan pada tanggal
-- dan slot waktu tertentu terhadap: (0) kelayakan fisik ruangan, (1) jadwal kuliah
-- tetap semester aktif, dan (2) transaksi booking_ruangan yang telah disetujui.
DROP PROCEDURE IF EXISTS `sp_cek_bentrok_ruangan`$$
CREATE PROCEDURE `sp_cek_bentrok_ruangan` (
    IN  p_id_ruangan INT,
    IN  p_tanggal    DATE,
    IN  p_id_slot    INT,
    OUT p_is_bentrok BOOLEAN
)
BEGIN
    DECLARE v_hari_indonesia VARCHAR(10);
    DECLARE v_ruang_tidak_tersedia INT DEFAULT 0;
    DECLARE v_bentrok_jadwal INT DEFAULT 0;
    DECLARE v_bentrok_booking INT DEFAULT 0;

    -- Konversi indeks hari MySQL (1=Minggu .. 7=Sabtu) ke format ENUM hari Indonesia
    SET v_hari_indonesia = ELT(
        DAYOFWEEK(p_tanggal),
        'Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'
    );

    -- 0. Pastikan kondisi fisik ruangan dalam status 'Tersedia'
    SELECT COUNT(*) INTO v_ruang_tidak_tersedia
    FROM ruangan r
    INNER JOIN status_ruangan sr ON r.id_status_ruangan = sr.id_status_ruangan
    WHERE r.id_ruangan = p_id_ruangan
      AND sr.nama_status <> 'Tersedia';

    -- 1. Evaluasi konflik dengan jadwal kuliah tetap semester aktif (hanya slot tatap muka)
    SELECT COUNT(*) INTO v_bentrok_jadwal
    FROM jadwal_kuliah jk
    INNER JOIN kelas_kuliah kk ON jk.id_kelas_kuliah = kk.id_kelas_kuliah
    INNER JOIN tahun_akademik ta ON kk.id_tahun_akademik = ta.id_tahun_akademik
    INNER JOIN slot_waktu sw ON jk.id_slot_waktu = sw.id_slot_waktu
    WHERE jk.id_ruangan = p_id_ruangan
      AND jk.hari = v_hari_indonesia
      AND jk.id_slot_waktu = p_id_slot
      AND ta.is_aktif = 1
      AND sw.is_tatap_muka = 1;

    -- 2. Evaluasi konflik dengan reservasi lain yang sudah berstatus Disetujui (APPROVED)
    SELECT COUNT(*) INTO v_bentrok_booking
    FROM booking_ruangan br
    INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
    INNER JOIN booking_detail_slot bds ON br.id_booking = bds.id_booking
    WHERE br.id_ruangan = p_id_ruangan
      AND br.tanggal_booking = p_tanggal
      AND bds.id_slot_waktu = p_id_slot
      AND sb.kode_status = 'APPROVED';

    -- Kembalikan TRUE (1) jika ditemukan bentrok atau ruangan tidak tersedia, FALSE (0) jika aman
    IF (v_ruang_tidak_tersedia > 0 OR v_bentrok_jadwal > 0 OR v_bentrok_booking > 0) THEN
        SET p_is_bentrok = TRUE;
    ELSE
        SET p_is_bentrok = FALSE;
    END IF;
END$$

-- ============================================================================
-- OBJEK BASIS DATA LANJUTAN: 2 DATABASE TRIGGER
-- ============================================================================

-- Trigger 1: trg_after_booking_insert_auto_approval
-- Otomatis mencatat jejak audit persetujuan sistem (Sistem-Auto) ke tabel
-- approval_booking setiap kali reservasi baru berhasil disimpan ke booking_ruangan.
DROP TRIGGER IF EXISTS `trg_after_booking_insert_auto_approval`$$
CREATE TRIGGER `trg_after_booking_insert_auto_approval`
AFTER INSERT ON `booking_ruangan`
FOR EACH ROW
BEGIN
    INSERT INTO `approval_booking` (
        `id_booking`,
        `id_petugas`,
        `tipe_approval`,
        `status_keputusan`,
        `catatan`
    ) VALUES (
        NEW.id_booking,
        NULL,
        'Sistem-Auto',
        'Disetujui',
        'Persetujuan otomatis via verifikasi sistem bebas bentrok 24 jam'
    );
END$$

-- Trigger 2: trg_after_booking_status_update_log
-- Otomatis merekam jejak audit ke tabel log_aktivitas setiap kali terjadi
-- perubahan status pada tabel booking_ruangan (misal: Disetujui -> Dibatalkan/Selesai).
DROP TRIGGER IF EXISTS `trg_after_booking_status_update_log`$$
CREATE TRIGGER `trg_after_booking_status_update_log`
AFTER UPDATE ON `booking_ruangan`
FOR EACH ROW
BEGIN
    DECLARE v_status_lama VARCHAR(30);
    DECLARE v_status_baru VARCHAR(30);

    IF OLD.id_status_booking <> NEW.id_status_booking THEN
        SELECT nama_status INTO v_status_lama
        FROM status_booking
        WHERE id_status_booking = OLD.id_status_booking;

        SELECT nama_status INTO v_status_baru
        FROM status_booking
        WHERE id_status_booking = NEW.id_status_booking;

        INSERT INTO `log_aktivitas` (
            `id_user`,
            `nama_modul`,
            `jenis_aksi`,
            `keterangan_aktivitas`,
            `alamat_ip`
        ) VALUES (
            COALESCE(@current_user_id, NEW.id_user),
            'Booking & Persetujuan',
            'UPDATE',
            CONCAT(
                'Perubahan status tiket booking ', NEW.nomor_booking,
                ' dari "', IFNULL(v_status_lama, '-'),
                '" menjadi "', IFNULL(v_status_baru, '-'), '"'
            ),
            COALESCE(@current_ip, 'SYSTEM')
        );
    END IF;
END$$

DELIMITER ;
