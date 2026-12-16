<?php
/**
 * File        : includes/auth.php
 * Sistem      : MInjemPA
 * Deskripsi   : Manajemen sesi PHP yang aman, proteksi CSRF token, helper flash
 *               message, serta fungsi middleware otorisasi berbasis role.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

// Inisialisasi sesi hanya jika belum aktif
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Konstanta nama role sesuai tabel `roles` di database
define('ROLE_PUBLIK',    'Publik');
define('ROLE_MAHASISWA', 'Mahasiswa/Ormawa');
define('ROLE_DOSEN',     'Dosen');
define('ROLE_OPERATOR',  'Operator Prodi');
define('ROLE_ADMIN',     'Admin Sarpras');

/**
 * Escape output HTML untuk mencegah serangan XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Menghasilkan atau mengambil CSRF token sesi saat ini.
 */
function generate_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Menghasilkan elemen input hidden CSRF untuk disisipkan pada form HTML.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(generate_csrf_token()) . '">';
}

/**
 * Memvalidasi kecocokan CSRF token menggunakan hash_equals (timing-safe).
 */
function verify_csrf_token(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Menyimpan pesan notifikasi sementara (flash message) di sesi.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type, // 'success', 'danger', 'warning', 'info'
        'message' => $message,
    ];
}

/**
 * Mengambil dan menghapus flash message dari sesi.
 */
function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Memeriksa apakah pengguna sudah terautentikasi.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user']) && !empty($_SESSION['user']['id_user']);
}

/**
 * Mengembalikan data pengguna yang sedang login atau null jika belum login.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Mengembalikan nama role pengguna saat ini (default: 'Publik' jika belum login).
 */
function current_role(): string
{
    return $_SESSION['user']['nama_role'] ?? ROLE_PUBLIK;
}

/**
 * Middleware: Memastikan pengguna telah login.
 * Jika belum login, arahkan ke halaman login.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan masuk terlebih dahulu untuk mengakses halaman tersebut.');
        header('Location: ' . base_url('pages/login.php'));
        exit;
    }
}

/**
 * Middleware: Memastikan pengguna memiliki salah satu role yang diizinkan.
 *
 * @param string[] $allowedRoles Daftar nama role yang diperbolehkan
 */
function require_role(array $allowedRoles): void
{
    require_login();

    $userRole = current_role();
    if (!in_array($userRole, $allowedRoles, true)) {
        http_response_code(403);
        set_flash('danger', 'Akses ditolak. Peran Anda (' . $userRole . ') tidak memiliki izin untuk halaman ini.');
        header('Location: ' . base_url('pages/dashboard.php'));
        exit;
    }
}

/**
 * Menyelaraskan variabel sesi MySQL (@current_user_id, @current_ip) agar
 * Trigger audit (trg_after_booking_status_update_log) mencatat aktor yang tepat.
 */
function sync_mysql_audit_context(PDO $pdo): void
{
    $userId = is_logged_in() ? (int) $_SESSION['user']['id_user'] : null;
    $ipAddr = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

    $stmt = $pdo->prepare('SET @current_user_id = :uid, @current_ip = :ip');
    $stmt->execute([
        ':uid' => $userId,
        ':ip'  => $ipAddr,
    ]);
}

/**
 * Menyeragamkan tampilan nama gedung menjadi ringkas tanpa kata "Gedung"
 * (contoh: "FPMIPA A", "FPMIPA B", "FPMIPA C").
 */
function format_nama_gedung(string $namaGedung, string $kodeGedung = ''): string
{
    $map = [
        'GDA' => 'FPMIPA A',
        'GDB' => 'FPMIPA B',
        'GDC' => 'FPMIPA C',
    ];
    if ($kodeGedung !== '' && isset($map[$kodeGedung])) {
        return $map[$kodeGedung];
    }
    if (preg_match('/FPMIPA[- ]?([ABC])/i', $namaGedung, $m)) {
        return 'FPMIPA ' . strtoupper($m[1]);
    }
    return trim(preg_replace('/^Gedung\s+/i', '', $namaGedung) ?? $namaGedung);
}
