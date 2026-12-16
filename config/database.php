<?php
/**
 * File        : config/database.php
 * Sistem      : MInjemPA - Sistem Informasi Reservasi & Manajemen Ruangan
 * Deskripsi   : Konfigurasi koneksi basis data MySQL menggunakan PHP PDO
 *               dengan akun non-root 'app_fpmipa' dan prepared statements native.
 */

declare(strict_types=1);

// Konstanta konfigurasi koneksi database (sesuai 00_init_db_user.sql)
define('DB_HOST', 'localhost');
define('DB_NAME', 'db_ruangan_fpmipa');
define('DB_USER', 'app_fpmipa');
define('DB_PASS', 'Fpmipa2026Secure!');
define('DB_CHARSET', 'utf8mb4');

/**
 * Mengembalikan instance tunggal (singleton) koneksi PDO.
 * Menggunakan ATTR_EMULATE_PREPARES => false agar MySQL menjalankan
 * prepared statements secara native untuk mencegah SQL Injection.
 */
function getPDO(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Catat pesan detail ke log server, tampilkan pesan umum ke pengguna
            error_log('Koneksi Database Gagal: ' . $e->getMessage());
            http_response_code(500);
            exit('Terjadi gangguan koneksi ke server basis data. Pastikan layanan MySQL Laragon aktif.');
        }
    }

    return $pdo;
}

/**
 * Menghasilkan URL dasar proyek secara dinamis agar kompatibel baik melalui
 * http://localhost/siruang-fpmipa/ maupun virtual host http://siruang-fpmipa.test/
 */
function base_url(string $path = ''): string
{
    static $base = null;

    if ($base === null) {
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');

        if ($docRoot !== '' && str_starts_with($appRoot, $docRoot)) {
            $relative = substr($appRoot, strlen($docRoot));
            $base = rtrim($relative, '/');
        } else {
            $base = '';
        }
    }

    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $cleanPath;
}
