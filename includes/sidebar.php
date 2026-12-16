<?php
/**
 * File        : includes/sidebar.php
 * Sistem      : MInjemPA — Manajemen & Peminjaman Ruangan FPMIPA UPI
 * Deskripsi   : Navigasi sidebar dinamis yang menyesuaikan daftar menu berdasarkan
 *               role pengguna yang sedang login.
 */

declare(strict_types=1);

$user        = current_user();
$role        = current_role();
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$sidebarLogo = base_url('assets/img/' . rawurlencode('FPMIPA bitu.jpg'));

/**
 * Helper penanda menu aktif pada sidebar.
 */
function nav_active(string $target, string $current): string
{
    return $target === $current ? 'active' : '';
}
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <a href="<?= e(base_url('index.php')) ?>" class="sidebar-brand-row">
            <img src="<?= e($sidebarLogo) ?>" alt="Logo MInjemPA" class="sidebar-logo-img">
            <div>
                <span class="sidebar-brand">MInjemPA</span>
                <span class="sidebar-subtitle">Reservasi Ruang FPMIPA</span>
            </div>
        </a>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Utama</div>
        <a href="<?= e(base_url('pages/dashboard.php')) ?>" class="sidebar-link <?= nav_active('dashboard.php', $currentPage) ?>">
            Dasbor Utama
        </a>
        <a href="<?= e(base_url('index.php')) ?>" class="sidebar-link <?= nav_active('index.php', $currentPage) ?>">
            Status Ruang Hari Ini
        </a>

        <?php if (in_array($role, [ROLE_MAHASISWA, ROLE_DOSEN, ROLE_ADMIN], true)): ?>
            <div class="nav-section-label">Reservasi &amp; Sarana</div>
            <a href="<?= e(base_url('pages/matriks.php')) ?>" class="sidebar-link <?= nav_active('matriks.php', $currentPage) ?>">
                Matriks Ketersediaan
            </a>
            <a href="<?= e(base_url('pages/booking_form.php')) ?>" class="sidebar-link <?= nav_active('booking_form.php', $currentPage) ?>">
                Ajukan Reservasi
            </a>
            <a href="<?= e(base_url('pages/riwayat_booking.php')) ?>" class="sidebar-link <?= nav_active('riwayat_booking.php', $currentPage) ?>">
                Riwayat Booking
            </a>
            <a href="<?= e(base_url('pages/lapor_kerusakan.php')) ?>" class="sidebar-link <?= nav_active('lapor_kerusakan.php', $currentPage) ?>">
                Lapor Kerusakan
            </a>
            <a href="<?= e(base_url('pages/ulasan.php')) ?>" class="sidebar-link <?= nav_active('ulasan.php', $currentPage) ?>">
                Ulasan Ruangan
            </a>
        <?php endif; ?>

        <?php if (in_array($role, [ROLE_OPERATOR, ROLE_ADMIN], true)): ?>
            <div class="nav-section-label">Akademik Prodi</div>
            <a href="<?= e(base_url('pages/operator_jadwal.php')) ?>" class="sidebar-link <?= nav_active('operator_jadwal.php', $currentPage) ?>">
                Jadwal Kuliah Tetap
            </a>
            <a href="<?= e(base_url('pages/operator_jadwal.php?tab=kelas')) ?>" class="sidebar-link">
                Master MK &amp; Kelas
            </a>
        <?php endif; ?>

        <?php if ($role === ROLE_ADMIN): ?>
            <div class="nav-section-label">Operasional Sarpras</div>
            <a href="<?= e(base_url('pages/admin_operasional.php')) ?>" class="sidebar-link <?= nav_active('admin_operasional.php', $currentPage) ?>">
                Serah Terima Kunci
            </a>
            <a href="<?= e(base_url('pages/admin_maintenance.php')) ?>" class="sidebar-link <?= nav_active('admin_maintenance.php', $currentPage) ?>">
                Tiket &amp; Maintenance
            </a>
            <a href="<?= e(base_url('pages/admin_ruangan.php')) ?>" class="sidebar-link <?= nav_active('admin_ruangan.php', $currentPage) ?>">
                Master Ruangan &amp; Aset
            </a>
            <a href="<?= e(base_url('pages/laporan_eksekutif.php')) ?>" class="sidebar-link <?= nav_active('laporan_eksekutif.php', $currentPage) ?>">
                Laporan Manajerial
            </a>
            <a href="<?= e(base_url('pages/admin_log.php')) ?>" class="sidebar-link <?= nav_active('admin_log.php', $currentPage) ?>">
                Audit Log Aktivitas
            </a>
        <?php endif; ?>

        <?php if ($role !== ROLE_PUBLIK): ?>
            <div class="nav-section-label">Akun</div>
            <a href="<?= e(base_url('pages/notifikasi.php')) ?>" class="sidebar-link <?= nav_active('notifikasi.php', $currentPage) ?>">
                Notifikasi
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <span class="user-pill-name"><?= e($user['nama_lengkap'] ?? 'Pengguna') ?></span>
        <span class="user-pill-role"><?= e($user['nomor_induk'] ?? '-') ?> &middot; <?= e($role) ?></span>
        <a href="<?= e(base_url('pages/logout.php')) ?>" class="btn btn-danger-outline">Keluar dari Sistem</a>
    </div>
</aside>
