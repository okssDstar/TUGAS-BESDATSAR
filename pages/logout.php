<?php
/**
 * File        : pages/logout.php
 * Sistem      : MInjemPA
 * Deskripsi   : Menghapus sesi pengguna secara bersih dan mengarahkan ke halaman login.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

// Kosongkan seluruh variabel sesi
$_SESSION = [];

// Hapus cookie sesi di browser jika aktif
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

// Mulai sesi baru sejenak hanya untuk menampilkan pesan logout
session_start();
set_flash('info', 'Anda telah keluar dari sistem.');
header('Location: ' . base_url('pages/login.php'));
exit;
