<?php
/**
 * File        : includes/header.php
 * Sistem      : MInjemPA — Manajemen & Peminjaman Ruangan FPMIPA UPI
 * Deskripsi   : Header HTML modular. Mendukung mode layout ber-sidebar (dasbor
 *               terautentikasi) dan mode publik/autentikasi (navbar atas).
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$pageTitle   = $pageTitle ?? 'MInjemPA';
$useSidebar  = $useSidebar ?? is_logged_in();
$customBody  = $customBody ?? false;
$flash       = get_flash();
$logoUrl     = base_url('assets/img/' . rawurlencode('FPMIPA bitu.jpg'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | MInjemPA — FPMIPA UPI</title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body>
<div id="toastContainer" class="toast-container" aria-live="polite" aria-atomic="true"></div>

<?php if ($useSidebar): ?>
<div class="app-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="main-wrapper">
        <header class="main-topbar">
            <h1 class="page-title-bar"><?= e($pageTitle) ?></h1>
            <div class="nav-actions">
                <span class="badge badge-info"><?= e(current_role()) ?></span>
                <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline btn-sm">Beranda Publik</a>
            </div>
        </header>
        <main class="main-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>
<?php else: ?>
<header class="top-navbar">
    <a href="<?= e(base_url('index.php')) ?>" class="brand-logo">
        <img src="<?= e($logoUrl) ?>" alt="Logo MInjemPA" class="brand-logo-img">
        <span class="brand-text-wrap">
            <span class="brand-name">MInjemPA</span>
            <span class="brand-dept">FPMIPA UPI</span>
        </span>
    </a>
    <nav class="nav-actions">
        <a href="<?= e(base_url('index.php')) ?>" class="nav-link <?= basename($_SERVER['PHP_SELF'] ?? '') === 'index.php' ? 'active' : '' ?>">Ketersediaan</a>
        <?php if (is_logged_in()): ?>
            <a href="<?= e(base_url('pages/matriks.php')) ?>" class="nav-link">Matriks 24 Jam</a>
            <a href="<?= e(base_url('pages/dashboard.php')) ?>" class="btn btn-primary btn-sm">Dasbor (<?= e(current_role()) ?>)</a>
            <a href="<?= e(base_url('pages/logout.php')) ?>" class="btn btn-outline btn-sm">Keluar</a>
        <?php else: ?>
            <a href="<?= e(base_url('pages/login.php')) ?>" class="btn btn-outline btn-sm">Masuk</a>
            <a href="<?= e(base_url('pages/register.php')) ?>" class="btn btn-primary btn-sm">Daftar Akun</a>
        <?php endif; ?>
    </nav>
</header>
<?php if (!$customBody): ?>
<div class="public-container">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
<?php endif; ?>
<?php endif; ?>
