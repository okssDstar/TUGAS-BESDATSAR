-- ============================================================================
-- File        : 00_init_db_user.sql
-- Sistem      : Sistem Informasi Reservasi & Manajemen Penggunaan Ruangan FPMIPA
-- Deskripsi   : Inisialisasi database utama dan akun pengguna MySQL non-root
--               dengan hak akses terbatas (Principle of Least Privilege).
-- Catatan     : Jalankan skrip ini menggunakan akun root/administrator MySQL.
-- ============================================================================

-- 1. Membuat database utama jika belum ada dengan charset utf8mb4_unicode_ci
--    agar mendukung karakter Unicode penuh dan pengurutan teks yang akurat.
CREATE DATABASE IF NOT EXISTS `db_ruangan_fpmipa`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

-- 2. Membuat user aplikasi khusus non-root pada host 'localhost'
--    Catatan: CREATE USER IF NOT EXISTS memastikan skrip aman dijalankan ulang.
CREATE USER IF NOT EXISTS 'app_fpmipa'@'localhost'
    IDENTIFIED BY 'Fpmipa2026Secure!';

-- 3. Memberikan hak akses terbatas (hanya DML & eksekusi Stored Procedure)
--    User aplikasi tidak diberi hak DDL (DROP, ALTER, CREATE) maupun GRANT.
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE
    ON `db_ruangan_fpmipa`.*
    TO 'app_fpmipa'@'localhost';

-- 4. Menerapkan perubahan hak akses secara langsung di server MySQL
FLUSH PRIVILEGES;
