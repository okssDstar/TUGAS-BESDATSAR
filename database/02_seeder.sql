-- ============================================================================
-- File        : 02_seeder.sql
-- Sistem      : Sistem Informasi Reservasi & Manajemen Penggunaan Ruangan FPMIPA
-- Deskripsi   : Data seeding lengkap meliputi data master (>= 5 baris/tabel),
--               31 ruangan asli FPMIPA beserta aturan inventarisnya, jadwal kuliah
--               3NF (termasuk team teaching & slot 22:20 -), serta 22 transaksi
--               operasional booking lengkap.
-- Password    : Seluruh akun uji menggunakan password mentah: Fpmipa2026!
-- ============================================================================

USE `db_ruangan_fpmipa`;

SET FOREIGN_KEY_CHECKS = 0;

-- Bersihkan data lama agar seeder bersifat idempoten saat dijalankan ulang
TRUNCATE TABLE `log_aktivitas`;
TRUNCATE TABLE `notifikasi`;
TRUNCATE TABLE `ulasan_ruangan`;
TRUNCATE TABLE `serah_terima_kunci`;
TRUNCATE TABLE `approval_booking`;
TRUNCATE TABLE `booking_fasilitas_tambahan`;
TRUNCATE TABLE `booking_detail_slot`;
TRUNCATE TABLE `dokumen_booking`;
TRUNCATE TABLE `booking_ruangan`;
TRUNCATE TABLE `status_booking`;
TRUNCATE TABLE `kategori_kegiatan`;
TRUNCATE TABLE `jadwal_kuliah`;
TRUNCATE TABLE `slot_waktu`;
TRUNCATE TABLE `kelas_kuliah`;
TRUNCATE TABLE `mata_kuliah`;
TRUNCATE TABLE `tahun_akademik`;
TRUNCATE TABLE `riwayat_maintenance`;
TRUNCATE TABLE `laporan_kerusakan`;
TRUNCATE TABLE `ruangan_fasilitas`;
TRUNCATE TABLE `fasilitas`;
TRUNCATE TABLE `kategori_fasilitas`;
TRUNCATE TABLE `ruangan`;
TRUNCATE TABLE `status_ruangan`;
TRUNCATE TABLE `kategori_ruangan`;
TRUNCATE TABLE `lantai`;
TRUNCATE TABLE `gedung`;
TRUNCATE TABLE `mahasiswa`;
TRUNCATE TABLE `dosen`;
TRUNCATE TABLE `program_studi`;
TRUNCATE TABLE `fakultas`;
TRUNCATE TABLE `users`;
TRUNCATE TABLE `roles`;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- 1. MASTER PENGGUNA & AKADEMIK
-- ============================================================================

-- 1.1 Roles (5 baris)
INSERT INTO `roles` (`id_role`, `nama_role`, `deskripsi`) VALUES
(1, 'Publik', 'Pengunjung umum/tamu yang hanya melihat matriks jadwal ruangan hari ini'),
(2, 'Mahasiswa/Ormawa', 'Mahasiswa dan perwakilan organisasi mahasiswa (wajib unggah dokumen izin)'),
(3, 'Dosen', 'Tenaga pengajar FPMIPA yang dapat mengajukan reservasi dan melihat jadwal'),
(4, 'Operator Prodi', 'Pengelola data akademik, mata kuliah, kelas, dan jadwal kuliah tetap'),
(5, 'Admin Sarpras', 'Staf sarana prasarana & admin fakultas (override, kunci, maintenance, laporan)');

-- 1.2 Users (13 akun; hash bcrypt valid untuk password mentah: Fpmipa2026!)
INSERT INTO `users` (`id_user`, `id_role`, `nama_lengkap`, `nomor_induk`, `email`, `password_hash`, `nomor_telepon`, `is_aktif`) VALUES
(1,  5, 'Drs. Hendra Gunawan, M.Si.',     '198501012010121001', 'sarpras@fpmipa.upi.edu',     '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081220001001', 1),
(2,  4, 'Rina Kartika, S.Kom., M.T.',     '199003152015042001', 'operator.ik@fpmipa.upi.edu', '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081220001002', 1),
(3,  3, 'Prof. Dr. Ahmad Fauzi, M.Si.',   '197805122005011002', 'ahmad.fauzi@fpmipa.upi.edu', '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081220001003', 1),
(4,  3, 'Dr. Siti Aminah, M.Pd.',         '198109202008122003', 'siti.aminah@fpmipa.upi.edu', '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081220001004', 1),
(5,  3, 'Dr. Budi Santoso, M.Kom.',       '197511042002121001', 'budi.santoso@fpmipa.upi.edu','$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081220001005', 1),
(6,  3, 'Dewi Lestari, S.Si., M.Sc.',     '198407182012122002', 'dewi.lestari@fpmipa.upi.edu','$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081220001006', 1),
(7,  3, 'Dr. Hendra Wijaya, M.Si.',       '198802252014041001', 'hendra.wijaya@fpmipa.upi.edu','$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC','081220001007', 1),
(8,  2, 'Daffa Ziyad Ulhaq R',            '2508022',            'daffa.ziyad@upi.edu',        '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081321002001', 1),
(9,  2, 'Nadia Putri Maharani',           '2508045',            'nadia.putri@upi.edu',        '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081321002002', 1),
(10, 2, 'Rizky Pratama Putra',            '2508078',            'rizky.pratama@upi.edu',      '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081321002003', 1),
(11, 2, 'Ketua BEM KEMA FPMIPA',          '2508001',            'bem.fpmipa@upi.edu',         '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081321002004', 1),
(12, 2, 'Ketua HIMAKOM FPMIPA',           '2508002',            'himakom@upi.edu',            '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081321002005', 1),
(13, 1, 'Tamu Publik FPMIPA',             '3273010101990001',   'tamu@upi.edu',               '$2y$10$imb7Kl9uJBUfj3HBwo3/q.u/nVfckCEK985VH3uEgJ9ZcQHZU46kC', '081399990000', 1);

-- 1.3 Fakultas (5 baris, default utama FPMIPA)
INSERT INTO `fakultas` (`id_fakultas`, `kode_fakultas`, `nama_fakultas`) VALUES
(1, 'FPMIPA', 'Fakultas Pendidikan Matematika dan Ilmu Pengetahuan Alam'),
(2, 'FPIPS',  'Fakultas Pendidikan Ilmu Pengetahuan Sosial'),
(3, 'FPBS',   'Fakultas Pendidikan Bahasa dan Sastra'),
(4, 'FPTK',   'Fakultas Pendidikan Teknologi dan Kejuruan'),
(5, 'FPOK',   'Fakultas Pendidikan Olahraga dan Kesehatan');

-- 1.4 Program Studi (6 baris, mencakup jenjang S1, S2, S3)
INSERT INTO `program_studi` (`id_prodi`, `id_fakultas`, `kode_prodi`, `nama_prodi`, `jenjang`) VALUES
(1, 1, 'P1071', 'Pendidikan Ilmu Pengetahuan Alam', 'S3'),
(2, 1, 'IK101', 'Ilmu Komputer',                    'S1'),
(3, 1, 'PM102', 'Pendidikan Matematika',            'S1'),
(4, 1, 'PF103', 'Pendidikan Fisika',                'S1'),
(5, 1, 'KM201', 'Pendidikan Kimia',                 'S2'),
(6, 1, 'BI104', 'Biologi',                          'S1');

-- 1.5 Dosen (5 baris)
INSERT INTO `dosen` (`id_dosen`, `id_user`, `id_prodi`, `kode_dosen`, `nidn`, `status_ikatan`) VALUES
(1, 3, 1, 'DSN-AFZ', '0012057801', 'Tetap'),
(2, 4, 3, 'DSN-STA', '0020098102', 'Tetap'),
(3, 5, 2, 'DSN-BDS', '0004117503', 'Tetap'),
(4, 6, 4, 'DSN-DWL', '0018078404', 'Tetap'),
(5, 7, 5, 'DSN-HDW', '0025028805', 'Tetap');

-- 1.6 Mahasiswa (5 baris)
INSERT INTO `mahasiswa` (`id_mahasiswa`, `id_user`, `id_prodi`, `angkatan`, `status_akademik`) VALUES
(1, 8,  2, 2025, 'Aktif'),
(2, 9,  3, 2025, 'Aktif'),
(3, 10, 4, 2025, 'Aktif'),
(4, 11, 6, 2024, 'Aktif'),
(5, 12, 2, 2024, 'Aktif');

-- ============================================================================
-- 2. MASTER RUANG & LOKASI (31 RUANGAN ASLI FPMIPA)
-- ============================================================================

-- 2.1 Gedung (5 baris)
INSERT INTO `gedung` (`id_gedung`, `kode_gedung`, `nama_gedung`, `jumlah_lantai`) VALUES
(1, 'GDA',       'Gedung A (FPMIPA-A)', 4),
(2, 'GDB',       'Gedung B (FPMIPA-B)', 4),
(3, 'GDC',       'Gedung C (FPMIPA-C)', 3),
(4, 'LAB-SAINS', 'Gedung Laboratorium Terpadu (Lab-Sains)', 3),
(5, 'PKO-MIPA',  'Gedung Pusat Kegiatan Ormawa MIPA', 2);

-- 2.2 Lantai (13 baris mencakup seluruh sayap East/South/West/Central/None)
INSERT INTO `lantai` (`id_lantai`, `id_gedung`, `nomor_lantai`, `sayap_gedung`) VALUES
(1,  1, 1, 'West'),
(2,  1, 2, 'East'),
(3,  1, 2, 'South'),
(4,  1, 3, 'East'),
(5,  1, 4, 'East'),
(6,  1, 3, 'South'),
(7,  2, 1, 'None'),
(8,  2, 3, 'None'),
(9,  2, 4, 'None'),
(10, 3, 1, 'None'),
(11, 3, 3, 'None'),
(12, 4, 1, 'Central'),
(13, 5, 1, 'Central');

-- 2.3 Kategori Ruangan (5 baris)
INSERT INTO `kategori_ruangan` (`id_kategori_ruangan`, `nama_kategori`, `keterangan`) VALUES
(1, 'Kelas Teori',          'Ruang perkuliahan reguler berkapasitas 40 mahasiswa'),
(2, 'Lab Komputer',         'Laboratorium komputasi dan praktikum pemrograman'),
(3, 'Smart Classroom',      'Ruang kelas campuran & Program Internasional dilengkapi TV Display 65 inci'),
(4, 'Laboratorium Terpadu', 'Laboratorium sains dan komputasi terpadu berkapasitas besar'),
(5, 'Ruang Seminar',        'Ruang diskusi, sidang, dan seminar akademik');

-- 2.4 Status Ruangan (3 status fisik murni)
INSERT INTO `status_ruangan` (`id_status_ruangan`, `nama_status`, `deskripsi`) VALUES
(1, 'Tersedia',    'Ruangan dalam kondisi fisik normal dan siap digunakan'),
(2, 'Maintenance', 'Ruangan sedang dalam proses perbaikan sarana/prasarana'),
(3, 'Ditutup',     'Ruangan ditutup sementara oleh pihak fakultas');

-- 2.5 Ruangan (Seluruh 31 ruangan asli FPMIPA)
INSERT INTO `ruangan` (`id_ruangan`, `id_lantai`, `id_kategori_ruangan`, `id_status_ruangan`, `kode_ruangan`, `nama_ruangan`, `kapasitas`) VALUES
-- Gedung A Sayap East (3 ruangan)
(1,  4, 1, 1, 'E-301', 'Ruang Kuliah E-301', 40),
(2,  5, 1, 1, 'E-405', 'Ruang Kuliah E-405', 40),
(3,  5, 1, 1, 'E-406', 'Ruang Kuliah E-406', 40),
-- Gedung A Sayap South (5 ruangan)
(4,  6, 1, 1, 'S-301', 'Ruang Kuliah S-301', 40),
(5,  6, 1, 1, 'S-302', 'Ruang Kuliah S-302', 40),
(6,  6, 1, 1, 'S-304', 'Ruang Kuliah S-304', 40),
(7,  6, 1, 1, 'S-305', 'Ruang Kuliah S-305', 40),
(8,  6, 1, 1, 'S-306', 'Ruang Kuliah S-306', 40),
-- Gedung B (7 ruangan)
(9,  7, 1, 1, 'B-113', 'Ruang Kuliah B-113', 40),
(10, 7, 1, 1, 'B-114', 'Ruang Kuliah B-114', 40),
(11, 7, 1, 1, 'B-115', 'Ruang Kuliah B-115', 40),
(12, 8, 1, 1, 'B-301', 'Ruang Kuliah B-301', 40),
(13, 8, 1, 1, 'B-303', 'Ruang Kuliah B-303', 40),
(14, 8, 1, 1, 'B-304', 'Ruang Kuliah B-304', 40),
(15, 9, 1, 1, 'B-405', 'Ruang Kuliah B-405', 40),
-- Gedung C (13 ruangan; C-309 diset Maintenance sebagai simulasi status fisik)
(16, 10, 1, 1, 'C-102', 'Ruang Kuliah C-102', 40),
(17, 10, 1, 1, 'C-103', 'Ruang Kuliah C-103', 40),
(18, 10, 1, 1, 'C-105', 'Ruang Kuliah C-105', 40),
(19, 10, 1, 1, 'C-106', 'Ruang Kuliah C-106', 40),
(20, 10, 1, 1, 'C-107', 'Ruang Kuliah C-107', 40),
(21, 11, 1, 1, 'C-301', 'Ruang Kuliah C-301', 40),
(22, 11, 1, 1, 'C-302', 'Ruang Kuliah C-302', 40),
(23, 11, 1, 1, 'C-303', 'Ruang Kuliah C-303', 40),
(24, 11, 1, 1, 'C-304', 'Ruang Kuliah C-304', 40),
(25, 11, 1, 1, 'C-305', 'Ruang Kuliah C-305', 40),
(26, 11, 1, 1, 'C-307', 'Ruang Kuliah C-307', 40),
(27, 11, 1, 1, 'C-308', 'Ruang Kuliah C-308', 40),
(28, 11, 1, 2, 'C-309', 'Ruang Kuliah C-309', 40),
-- Ruang Kelas Program Internasional / Smart Classroom di Gedung A (3 ruangan)
(29, 1, 3, 1, 'W-101', 'Ruang Internasional 1 (W-101)', 40),
(30, 2, 3, 1, 'E-201', 'Ruang Internasional 2 (E-201)', 40),
(31, 3, 3, 1, 'S-202', 'Ruang Internasional 3 (S-202)', 40);

-- ============================================================================
-- 3. MASTER FASILITAS & PEMETAAN INVENTARIS RUANGAN (M-N #1)
-- ============================================================================

-- 3.1 Kategori Fasilitas (5 baris)
INSERT INTO `kategori_fasilitas` (`id_kategori_fasilitas`, `nama_kategori`, `keterangan`) VALUES
(1, 'Elektronik',   'Peralatan listrik dan pendingin ruangan'),
(2, 'Audio Visual', 'Perangkat proyeksi, layar display, dan tata suara'),
(3, 'Mebel',        'Meja dan kursi perkuliahan maupun laboratorium'),
(4, 'Pendukung',    'Sarana tulis dan kelengkapan kelas'),
(5, 'Komputasi',    'Perangkat komputer dan workstation laboratorium');

-- 3.2 Fasilitas (12 baris: 9 Tetap, 3 Pinjaman)
INSERT INTO `fasilitas` (`id_fasilitas`, `id_kategori_fasilitas`, `kode_fasilitas`, `nama_fasilitas`, `tipe_inventaris`) VALUES
(1,  2, 'FAS-INF',     'Proyektor Infocus',                   'Tetap'),
(2,  2, 'FAS-TV65',    'Layar TV Display 65 Inci',            'Tetap'),
(3,  5, 'FAS-PC',      'PC Unit Komputer',                    'Tetap'),
(4,  1, 'FAS-AC',      'Pendingin Udara (AC Split)',          'Tetap'),
(5,  3, 'FAS-KRS-MHS', 'Kursi Kuliah Mahasiswa',              'Tetap'),
(6,  3, 'FAS-KRS-LAB', 'Kursi Praktikum Lab',                 'Tetap'),
(7,  3, 'FAS-KRS-DSN', 'Kursi Kerja Dosen',                   'Tetap'),
(8,  3, 'FAS-MJA-DSN', 'Meja Dosen Pengajar',                 'Tetap'),
(9,  4, 'FAS-WB',      'Papan Tulis Whiteboard',              'Tetap'),
(10, 2, 'FAS-MIC',     'Mikrofon Nirkabel (Mic Wireless)',    'Pinjaman'),
(11, 2, 'FAS-SPK',     'Speaker Portabel Aktif',              'Pinjaman'),
(12, 1, 'FAS-KBL',     'Kabel Ekstensi Listrik (Kabel Roll)', 'Pinjaman');

-- 3.3 Ruangan Fasilitas [M-N #1]
-- Aturan ketat:
--   a) Seluruh 31 ruangan mendapat: 1 Infocus, 40 Kursi Mahasiswa, 1 Kursi Dosen, 1 Meja Dosen, 1 Whiteboard.
INSERT INTO `ruangan_fasilitas` (`id_ruangan`, `id_fasilitas`, `jumlah`, `kondisi_baik`, `kondisi_rusak`)
SELECT r.id_ruangan, 1, 1, 1, 0 FROM ruangan r;

INSERT INTO `ruangan_fasilitas` (`id_ruangan`, `id_fasilitas`, `jumlah`, `kondisi_baik`, `kondisi_rusak`)
SELECT r.id_ruangan, 5, 40, 40, 0 FROM ruangan r;

INSERT INTO `ruangan_fasilitas` (`id_ruangan`, `id_fasilitas`, `jumlah`, `kondisi_baik`, `kondisi_rusak`)
SELECT r.id_ruangan, 7, 1, 1, 0 FROM ruangan r;

INSERT INTO `ruangan_fasilitas` (`id_ruangan`, `id_fasilitas`, `jumlah`, `kondisi_baik`, `kondisi_rusak`)
SELECT r.id_ruangan, 8, 1, 1, 0 FROM ruangan r;

INSERT INTO `ruangan_fasilitas` (`id_ruangan`, `id_fasilitas`, `jumlah`, `kondisi_baik`, `kondisi_rusak`)
SELECT r.id_ruangan, 9, 1, 1, 0 FROM ruangan r;

--   b) Gedung B & C (Kelas Teori) mendapat 2 Unit AC Split. Kelas Biasa Gedung A TIDAK memiliki AC!
INSERT INTO `ruangan_fasilitas` (`id_ruangan`, `id_fasilitas`, `jumlah`, `kondisi_baik`, `kondisi_rusak`)
SELECT r.id_ruangan, 4, 2, IF(r.kode_ruangan = 'C-309', 1, 2), IF(r.kode_ruangan = 'C-309', 1, 0)
FROM ruangan r
INNER JOIN lantai l ON r.id_lantai = l.id_lantai
INNER JOIN gedung g ON l.id_gedung = g.id_gedung
WHERE g.kode_gedung IN ('GDB', 'GDC');

--   c) Smart Classroom / Ruang Internasional (W-101, E-201, S-202 di Gedung A):
--      Mendapat 1 Layar TV Display 65 Inci dan 1 Unit AC Split (khusus Smart Classroom di Gedung A).
INSERT INTO `ruangan_fasilitas` (`id_ruangan`, `id_fasilitas`, `jumlah`, `kondisi_baik`, `kondisi_rusak`)
SELECT r.id_ruangan, 2, 1, 1, 0
FROM ruangan r
WHERE r.id_kategori_ruangan = 3;

INSERT INTO `ruangan_fasilitas` (`id_ruangan`, `id_fasilitas`, `jumlah`, `kondisi_baik`, `kondisi_rusak`)
SELECT r.id_ruangan, 4, 1, 1, 0
FROM ruangan r
WHERE r.id_kategori_ruangan = 3;

-- ============================================================================
-- 4. JADWAL KULIAH TETAP SEMESTER AKTIF
-- ============================================================================

-- 4.1 Tahun Akademik (5 baris; 2026/2027 Ganjil aktif)
INSERT INTO `tahun_akademik` (`id_tahun_akademik`, `kode_tahun`, `semester`, `is_aktif`) VALUES
(1, '2024/2025', 'Ganjil', 0),
(2, '2024/2025', 'Genap',  0),
(3, '2025/2026', 'Ganjil', 0),
(4, '2025/2026', 'Genap',  0),
(5, '2026/2027', 'Ganjil', 1);

-- 4.2 Mata Kuliah (6 baris)
INSERT INTO `mata_kuliah` (`id_mata_kuliah`, `id_prodi`, `kode_mk`, `nama_mk`, `sks_teori`, `sks_praktik`) VALUES
(1, 1, 'KA802', 'STATISTIKA PENELITIAN',          3, 0),
(2, 2, 'IK301', 'BASIS DATA RELASIONAL',          2, 1),
(3, 2, 'IK305', 'REKAYASA PERANGKAT LUNAK',       3, 0),
(4, 3, 'PM201', 'KALKULUS PEUBAH BANYAK',         3, 0),
(5, 4, 'PF204', 'FISIKA MODERN',                  3, 0),
(6, 5, 'KM502', 'KIMIA ANALITIK LANJUT',          2, 1);

-- 4.3 Kelas Kuliah (6 baris; menyertakan contoh Team Teaching pada id_dosen_pendamping)
INSERT INTO `kelas_kuliah` (`id_kelas_kuliah`, `id_tahun_akademik`, `id_mata_kuliah`, `id_dosen`, `id_dosen_pendamping`, `kode_kelas`, `nama_kelas`) VALUES
(1, 5, 1, 1, 2,    '2610009800', 'S3-IPA-A'),
(2, 5, 2, 3, 1,    '2610001201', 'ILKOM-3A'),
(3, 5, 3, 3, NULL, '2610001202', 'ILKOM-3B'),
(4, 5, 4, 2, NULL, '2610002101', 'PMAT-3A'),
(5, 5, 5, 4, 5,    '2610003101', 'PFIS-3A'),
(6, 5, 6, 5, NULL, '2610004101', 'S2-KIM-A');

-- 4.4 Slot Waktu (10 baris: 9 slot tatap muka + 1 slot khusus non-tatap muka 22:20 -)
INSERT INTO `slot_waktu` (`id_slot_waktu`, `kode_slot`, `jam_mulai`, `jam_selesai`, `is_tatap_muka`) VALUES
(1,  'S-01',   '07:00:00', '08:40:00', 1),
(2,  'S-02',   '08:40:00', '10:20:00', 1),
(3,  'S-03',   '10:20:00', '12:00:00', 1),
(4,  'S-04',   '13:00:00', '14:40:00', 1),
(5,  'S-05',   '14:40:00', '16:20:00', 1),
(6,  'S-06',   '16:20:00', '18:00:00', 1),
(7,  'S-07',   '18:30:00', '20:10:00', 1),
(8,  'S-08',   '20:10:00', '21:50:00', 1),
(9,  'S-2220', '22:20:00', NULL,       0);

-- 4.5 Jadwal Kuliah Tetap (12 baris Senin-Jumat + jadwal bimbingan slot 22:20 -)
INSERT INTO `jadwal_kuliah` (`id_jadwal`, `id_kelas_kuliah`, `id_ruangan`, `id_slot_waktu`, `hari`) VALUES
(1,  2, 1,  1, 'Senin'),   -- E-301 Senin S-01
(2,  2, 1,  2, 'Senin'),   -- E-301 Senin S-02
(3,  3, 9,  1, 'Selasa'),  -- B-113 Selasa S-01
(4,  4, 4,  2, 'Selasa'),  -- S-301 Selasa S-02
(5,  1, 29, 3, 'Rabu'),    -- W-101 Rabu S-03 (Internasional 1)
(6,  2, 16, 1, 'Rabu'),    -- C-102 Rabu S-01
(7,  5, 10, 4, 'Rabu'),    -- B-114 Rabu S-04
(8,  3, 2,  2, 'Kamis'),   -- E-405 Kamis S-02
(9,  4, 17, 3, 'Kamis'),   -- C-103 Kamis S-03
(10, 6, 30, 4, 'Jumat'),   -- E-201 Jumat S-04 (Internasional 2)
(11, 5, 11, 1, 'Jumat'),   -- B-115 Jumat S-01
(12, 1, 29, 9, 'Jumat');   -- W-101 Jumat 22:20 - (Non-Tatap Muka bimbingan S3)

-- ============================================================================
-- 5. MASTER BOOKING & 22 TRANSAKSI OPERASIONAL LENGKAP
-- ============================================================================

-- 5.1 Kategori Kegiatan (5 baris)
INSERT INTO `kategori_kegiatan` (`id_kategori_kegiatan`, `nama_kategori_kegiatan`, `wajib_dokumen`) VALUES
(1, 'Kuliah Pengganti / Tambahan', 0),
(2, 'Seminar / Sidang Akademik',   0),
(3, 'Kegiatan Ormawa / UKM',       1),
(4, 'Praktikum / Workshop Khusus', 1),
(5, 'Rapat Koordinasi / Evaluasi', 0);

-- 5.2 Status Booking (5 baris)
INSERT INTO `status_booking` (`id_status_booking`, `kode_status`, `nama_status`) VALUES
(1, 'DRAFT',     'Draft'),
(2, 'APPROVED',  'Disetujui'),
(3, 'REJECTED',  'Ditolak'),
(4, 'CANCELLED', 'Dibatalkan'),
(5, 'COMPLETED', 'Selesai');

-- 5.3 Booking Ruangan (22 transaksi riil: weekday & weekend)
-- Catatan: INSERT akan memicu Trigger 1 (trg_after_booking_insert_auto_approval)
-- secara otomatis mencatat 'Sistem-Auto' ke tabel approval_booking.
INSERT INTO `booking_ruangan` (`id_booking`, `nomor_booking`, `id_user`, `id_ruangan`, `id_kategori_kegiatan`, `id_status_booking`, `tanggal_booking`, `tujuan_kegiatan`) VALUES
(1,  'BK-202612-0001', 8,  4,  3, 2, '2026-12-05', 'Rapat Kerja Awal Kepengurusan HIMAKOM (Weekend Sabtu)'),
(2,  'BK-202612-0002', 9,  9,  3, 2, '2026-12-06', 'Pelatihan Desain Grafis Mahasiswa Matematika (Weekend Minggu)'),
(3,  'BK-202612-0003', 3,  29, 2, 2, '2026-12-07', 'Sidang Terbuka Proposal Disertasi S3 IPA'),
(4,  'BK-202612-0004', 11, 16, 3, 2, '2026-12-08', 'Musyawarah Besar BEM KEMA FPMIPA'),
(5,  'BK-202612-0005', 5,  10, 1, 2, '2026-12-09', 'Kuliah Pengganti Basis Data Relasional Kelas 3A'),
(6,  'BK-202612-0006', 12, 18, 3, 2, '2026-12-10', 'Workshop Pemrograman Web Laravel HIMAKOM'),
(7,  'BK-202612-0007', 4,  5,  2, 2, '2026-12-11', 'Seminar Nasional Pendidikan Matematika FPMIPA'),
(8,  'BK-202612-0008', 10, 12, 3, 2, '2026-12-12', 'Latihan Dasar Kepemimpinan Mahasiswa Fisika (Weekend Sabtu)'),
(9,  'BK-202612-0009', 8,  21, 3, 2, '2026-12-13', 'Tryout UTBK & Olimpiade Sains Regional (Weekend Minggu)'),
(10, 'BK-202612-0010', 6,  11, 4, 2, '2026-12-14', 'Praktikum Simulasi Fisika Komputasi'),
(11, 'BK-202612-0011', 9,  22, 3, 2, '2026-12-15', 'Rapat Persiapan Dies Natalis FPMIPA'),
(12, 'BK-202612-0012', 11, 30, 3, 2, '2026-12-16', 'Studium Generale Kewirausahaan Mahasiswa Sains'),
(13, 'BK-202612-0013', 3,  1,  5, 2, '2026-12-16', 'Rapat Evaluasi Kurikulum Prodi S3 IPA'),
(14, 'BK-202612-0014', 5,  17, 1, 2, '2026-12-16', 'Responsi Tambahan Persiapan UAS Basis Data'),
(15, 'BK-202612-0015', 12, 19, 3, 2, '2026-12-17', 'Lomba Competitive Programming Internal FPMIPA'),
(16, 'BK-202612-0016', 7,  31, 2, 2, '2026-12-18', 'Ujian Tesis Mahasiswa Magister Pendidikan Kimia'),
(17, 'BK-202612-0017', 8,  6,  3, 2, '2026-12-19', 'Seminar Karir & Magang Industri IT (Weekend Sabtu)'),
(18, 'BK-202612-0018', 10, 13, 3, 2, '2026-12-20', 'Bakti Sosial & Pengabdian Masyarakat HMPS Fisika (Weekend Minggu)'),
(19, 'BK-202612-0019', 4,  23, 1, 2, '2026-12-21', 'Kuliah Tamu Pembelajaran Matematika Digital'),
(20, 'BK-202612-0020', 9,  24, 3, 2, '2026-12-22', 'Bedah Buku & Diskusi Ilmiah Mahasiswa'),
(21, 'BK-202612-0021', 11, 25, 3, 2, '2026-12-23', 'Rapat Pleno Akhir Tahun BEM FPMIPA'),
(22, 'BK-202612-0022', 6,  14, 5, 2, '2026-12-24', 'Rapat Koordinasi Persiapan Semester Genap');

-- 5.4 Booking Detail Slot [M-N #2] (Multi-sesi 2-3 slot per transaksi)
INSERT INTO `booking_detail_slot` (`id_booking`, `id_slot_waktu`) VALUES
(1, 2), (1, 3),
(2, 1), (2, 2), (2, 3),
(3, 4), (3, 5),
(4, 2), (4, 3),
(5, 5), (5, 6),
(6, 4), (6, 5),
(7, 1), (7, 2),
(8, 2), (8, 3), (8, 4),
(9, 1), (9, 2),
(10, 5), (10, 6),
(11, 4), (11, 5),
(12, 2), (12, 3),
(13, 4), (13, 5),
(14, 6), (14, 7),
(15, 3), (15, 4),
(16, 1), (16, 2),
(17, 2), (17, 3),
(18, 1), (18, 2),
(19, 4), (19, 5),
(20, 2), (20, 3),
(21, 5), (21, 6),
(22, 1), (22, 2);

-- 5.5 Booking Fasilitas Tambahan [M-N #3] (Sarana bergerak: Mic, Speaker, Kabel Roll)
INSERT INTO `booking_fasilitas_tambahan` (`id_booking`, `id_fasilitas`, `jumlah_pinjam`) VALUES
(1,  10, 2), (1,  11, 1),
(2,  10, 2), (2,  12, 2),
(3,  10, 3),
(4,  10, 2), (4,  11, 1), (4, 12, 1),
(6,  12, 4),
(7,  10, 3), (7,  11, 1),
(8,  10, 2), (8,  11, 1),
(9,  10, 2), (9,  12, 2),
(12, 10, 2), (12, 11, 1),
(15, 12, 5),
(17, 10, 2), (17, 11, 1),
(18, 10, 2),
(21, 10, 2), (21, 11, 1);

-- 5.6 Dokumen Booking (Wajib bagi Mahasiswa/Ormawa & kategori wajib_dokumen=1)
INSERT INTO `dokumen_booking` (`id_booking`, `nama_berkas`, `jalur_file`, `tipe_berkas`) VALUES
(1,  'surat_izin_raker_himakom.pdf',       'uploads/dokumen/surat_izin_raker_himakom.pdf',       'application/pdf'),
(2,  'proposal_pelatihan_desain.pdf',      'uploads/dokumen/proposal_pelatihan_desain.pdf',      'application/pdf'),
(4,  'surat_izin_mubes_bem.pdf',           'uploads/dokumen/surat_izin_mubes_bem.pdf',           'application/pdf'),
(6,  'proposal_workshop_laravel.pdf',      'uploads/dokumen/proposal_workshop_laravel.pdf',      'application/pdf'),
(8,  'surat_pengantar_ldkm_fisika.pdf',    'uploads/dokumen/surat_pengantar_ldkm_fisika.pdf',    'application/pdf'),
(9,  'surat_izin_tryout_regional.pdf',     'uploads/dokumen/surat_izin_tryout_regional.pdf',     'application/pdf'),
(10, 'modul_praktikum_fisika_komp.pdf',    'uploads/dokumen/modul_praktikum_fisika_komp.pdf',    'application/pdf'),
(11, 'surat_izin_panitia_dies_natalis.pdf','uploads/dokumen/surat_izin_panitia_dies_natalis.pdf','application/pdf'),
(12, 'proposal_studium_generale.pdf',      'uploads/dokumen/proposal_studium_generale.pdf',      'application/pdf'),
(15, 'proposal_lomba_cp_fpmipa.pdf',       'uploads/dokumen/proposal_lomba_cp_fpmipa.pdf',       'application/pdf'),
(17, 'surat_izin_seminar_karir.pdf',       'uploads/dokumen/surat_izin_seminar_karir.pdf',       'application/pdf'),
(18, 'surat_pengantar_baksos_fisika.pdf',  'uploads/dokumen/surat_pengantar_baksos_fisika.pdf',  'application/pdf'),
(20, 'surat_izin_bedah_buku.pdf',          'uploads/dokumen/surat_izin_bedah_buku.pdf',          'application/pdf'),
(21, 'surat_izin_pleno_bem.pdf',           'uploads/dokumen/surat_izin_pleno_bem.pdf',           'application/pdf');

-- 5.7 Serah Terima Kunci (Check-in & Check-out untuk booking yang sudah selesai & berjalan)
INSERT INTO `serah_terima_kunci` (`id_booking`, `id_petugas_ambil`, `waktu_ambil_kunci`, `id_petugas_kembali`, `waktu_kembali_kunci`, `kondisi_ruang_pasca`) VALUES
(1,  1, '2026-12-05 08:30:00', 1, '2026-12-05 12:10:00', 'Ruangan bersih, seluruh fasilitas dalam kondisi baik.'),
(2,  1, '2026-12-06 06:50:00', 1, '2026-12-06 12:15:00', 'Baik, kabel roll kembali lengkap.'),
(3,  1, '2026-12-07 12:50:00', 1, '2026-12-07 16:30:00', 'Ruangan rapi, AC dan proyektor dimatikan.'),
(4,  1, '2026-12-08 08:35:00', 1, '2026-12-08 12:05:00', 'Bersih dan tertata kembali.'),
(5,  1, '2026-12-09 14:30:00', 1, '2026-12-09 18:10:00', 'Normal, papan tulis sudah dihapus.'),
(6,  1, '2026-12-10 12:55:00', 1, '2026-12-10 16:35:00', 'Baik, ditemukan 1 kabel VGA sedikit longgar.'),
(7,  1, '2026-12-11 06:50:00', 1, '2026-12-11 10:30:00', 'Sangat baik, kursi tersusun rapi.'),
(8,  1, '2026-12-12 08:30:00', 1, '2026-12-12 14:45:00', 'Baik dan bersih.'),
(12, 1, '2026-12-16 08:30:00', NULL, NULL, NULL), -- Sedang berlangsung (Check-in saja)
(13, 1, '2026-12-16 12:50:00', NULL, NULL, NULL); -- Sedang berlangsung (Check-in saja)

-- 5.8 Update Status Booking menjadi 'Selesai' (5) & 'Dibatalkan' (4)
-- Sekaligus memicu Trigger 2 (trg_after_booking_status_update_log) untuk log_aktivitas!
SET @current_user_id = 1;
SET @current_ip = '127.0.0.1';

UPDATE `booking_ruangan` SET `id_status_booking` = 5 WHERE `id_booking` IN (1, 2, 3, 4, 5, 6, 7, 8);
UPDATE `booking_ruangan` SET `id_status_booking` = 4 WHERE `id_booking` IN (11, 20);

-- Catat jejak pembatalan darurat/manual pada approval_booking untuk booking yang dibatalkan
INSERT INTO `approval_booking` (`id_booking`, `id_petugas`, `tipe_approval`, `status_keputusan`, `catatan`) VALUES
(11, 1, 'Manual-Admin', 'Dibatalkan', 'Dibatalkan oleh Admin Sarpras karena jadwal perbaikan instalasi listrik C-302.'),
(20, 1, 'Manual-Admin', 'Dibatalkan', 'Pemohon mengajukan pembatalan karena perubahan agenda.');

-- 5.9 Ulasan Ruangan (8 ulasan untuk booking yang telah Selesai)
INSERT INTO `ulasan_ruangan` (`id_booking`, `id_user`, `id_ruangan`, `rating`, `komentar_kebersihan_kenyamanan`) VALUES
(1, 8,  4,  5, 'Ruangan S-301 sangat bersih dan nyaman untuk rapat kerja.'),
(2, 9,  9,  5, 'AC Gedung B dingin dan proyektor sangat jelas.'),
(3, 3,  29, 5, 'Smart Classroom W-101 sangat representatif untuk sidang disertasi.'),
(4, 11, 16, 4, 'Cukup nyaman, pencahayaan ruangan baik.'),
(5, 5,  10, 5, 'Kondisi ruang B-114 prima dan bebas gangguan.'),
(6, 12, 18, 4, 'Kabel roll pinjaman sangat membantu kegiatan workshop.'),
(7, 4,  5,  5, 'Tata suara speaker portabel jelas dan ruangan rapi.'),
(8, 10, 12, 4, 'Fasilitas memadai untuk kegiatan akhir pekan.');

-- 5.10 Laporan Kerusakan (6 tiket)
INSERT INTO `laporan_kerusakan` (`id_ruangan`, `id_fasilitas`, `id_pelapor`, `judul_laporan`, `deskripsi`, `tingkat_urgensi`, `status_laporan`) VALUES
(28, 4, 4,  'AC Split Ruang C-309 Tidak Dingin',       'Unit AC bagian kiri mengeluarkan suara bising dan tidak dingin saat kuliah.', 'Tinggi',  'Proses'),
(18, 1, 12, 'Kabel Proyektor Infocus C-105 Longgar',   'Tampilan proyektor berkedip jika kabel HDMI/VGA tersentuh.',                  'Sedang',  'Selesai'),
(4,  5, 8,  '2 Kursi Mahasiswa S-301 Sandaran Lepas',  'Terdapat 2 unit kursi dengan baut sandaran yang kendor.',                     'Rendah',  'Selesai'),
(10, 9, 5,  'Whiteboard B-114 Berbekas Spidol Permanen','Sebagian permukaan papan tulis sulit dihapus.',                               'Rendah',  'Menunggu'),
(29, 2, 3,  'Remote TV Display W-101 Baterai Habis',   'Remote TV 65 inci tidak merespons saat hendak mengganti input.',              'Sedang',  'Selesai'),
(25, 4, 9,  'AC C-305 Meneteskan Air Kondensasi',      'Air menetes dari unit indoor AC di dekat meja dosen.',                        'Tinggi',  'Menunggu');

-- 5.11 Riwayat Maintenance (5 catatan perbaikan & biaya)
INSERT INTO `riwayat_maintenance` (`id_laporan`, `id_ruangan`, `id_fasilitas`, `tanggal_perbaikan`, `nama_teknisi`, `tindakan_perbaikan`, `biaya_perbaikan`) VALUES
(2,    18, 1, '2026-12-11', 'Teknisi AV FPMIPA (Pak Ujang)', 'Penggantian kabel HDMI 10 meter dan kalibrasi port proyektor.', 275000.00),
(3,    4,  5, '2026-12-08', 'Tim Sarpras Internal',          'Pengencangan dan penggantian baut sandaran 2 unit kursi.',       45000.00),
(5,    29, 2, '2026-12-09', 'Tim Sarpras Internal',          'Penggantian baterai remote TV Display 65 inci.',                 25000.00),
(1,    28, 4, '2026-12-15', 'CV Sejuk Teknik Mandiri',       'Pembersihan evaporator AC Split dan pengisian ulang freon R32.',450000.00),
(NULL, 16, 1, '2026-12-02', 'Teknisi AV FPMIPA (Pak Ujang)', 'Pembersihan berkala filter lensa proyektor Infocus.',           100000.00);

-- 5.12 Notifikasi (5 notifikasi pengguna)
INSERT INTO `notifikasi` (`id_user`, `judul_notifikasi`, `pesan_notifikasi`, `tautan_tujuan`, `is_dibaca`) VALUES
(8,  'Reservasi BK-202612-0001 Disetujui', 'Pengajuan reservasi ruang S-301 pada 2026-12-05 disetujui otomatis oleh sistem.', 'pages/riwayat_booking.php', 1),
(9,  'Reservasi BK-202612-0011 Dibatalkan', 'Mohon maaf, reservasi ruang C-302 pada 2026-12-15 dibatalkan karena perbaikan listrik.', 'pages/riwayat_booking.php', 0),
(3,  'Jadwal Bimbingan S3 Tercatat', 'Jadwal bimbingan disertasi slot 22:20 - di W-101 telah aktif pada sistem.', 'pages/jadwal_kuliah.php', 1),
(1,  'Laporan Kerusakan Baru di C-305', 'Terdapat laporan urgensi Tinggi terkait AC meneteskan air di ruang C-305.', 'pages/kerusakan.php', 0),
(12, 'Jangan Lupa Beri Ulasan Ruangan', 'Agenda BK-202612-0006 telah selesai. Silakan isi ulasan kebersihan ruang C-105.', 'pages/ulasan.php', 1);
