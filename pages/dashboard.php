<?php
/**
 * File        : pages/dashboard.php
 * Sistem      : MInjemPA
 * Deskripsi   : Dasbor dinamis yang menyesuaikan ringkasan metrik, pintasan aksi,
 *               dan daftar aktivitas terbaru berdasarkan role pengguna yang login.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_login(); // Wajib login untuk mengakses dasbor

$pageTitle  = 'Dasbor Utama';
$useSidebar = true;

$pdo  = getPDO();
$user = current_user();
$role = current_role();
$uid  = (int) $user['id_user'];

// Hitung notifikasi belum dibaca untuk semua role non-publik
$stmtNotif = $pdo->prepare('SELECT COUNT(*) FROM notifikasi WHERE id_user = :uid AND is_dibaca = 0');
$stmtNotif->execute([':uid' => $uid]);
$unreadNotif = (int) $stmtNotif->fetchColumn();

// Siapkan metrik spesifik berdasarkan role
$stats       = [];
$recentRows  = [];

if ($role === ROLE_ADMIN) {
    $totalRuang = (int) $pdo->query('SELECT COUNT(*) FROM ruangan')->fetchColumn();
    $bookingAktifHariIni = (int) $pdo->query(
        "SELECT COUNT(*) FROM booking_ruangan br
         INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
         WHERE br.tanggal_booking = CURDATE() AND sb.kode_status = 'APPROVED'"
    )->fetchColumn();
    $tiketTerbuka = (int) $pdo->query(
        "SELECT COUNT(*) FROM laporan_kerusakan WHERE status_laporan IN ('Menunggu', 'Proses')"
    )->fetchColumn();
    $totalBiaya = (float) $pdo->query('SELECT COALESCE(SUM(biaya_perbaikan), 0) FROM riwayat_maintenance')->fetchColumn();

    $stats = [
        ['label' => 'Total Master Ruangan',     'value' => $totalRuang, 'note' => 'Gedung A, B, C & Internasional'],
        ['label' => 'Booking Aktif Hari Ini',   'value' => $bookingAktifHariIni, 'note' => 'Siap check-in / berlangsung'],
        ['label' => 'Tiket Kerusakan Terbuka',  'value' => $tiketTerbuka, 'note' => 'Menunggu / Dalam Penanganan'],
        ['label' => 'Akumulasi Biaya Perbaikan','value' => 'Rp ' . number_format($totalBiaya, 0, ',', '.'), 'note' => 'Total riwayat maintenance'],
    ];

    $recentRows = $pdo->query(
        'SELECT br.nomor_booking, u.nama_lengkap, r.kode_ruangan, br.tanggal_booking, sb.nama_status
         FROM booking_ruangan br
         INNER JOIN users u ON br.id_user = u.id_user
         INNER JOIN ruangan r ON br.id_ruangan = r.id_ruangan
         INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
         ORDER BY br.created_at DESC LIMIT 6'
    )->fetchAll();
} elseif ($role === ROLE_OPERATOR) {
    $taAktif = $pdo->query("SELECT CONCAT(kode_tahun, ' ', semester) FROM tahun_akademik WHERE is_aktif = 1 LIMIT 1")->fetchColumn() ?: '-';
    $totalMk     = (int) $pdo->query('SELECT COUNT(*) FROM mata_kuliah')->fetchColumn();
    $totalKelas  = (int) $pdo->query('SELECT COUNT(*) FROM kelas_kuliah')->fetchColumn();
    $totalJadwal = (int) $pdo->query('SELECT COUNT(*) FROM jadwal_kuliah')->fetchColumn();

    $stats = [
        ['label' => 'Periode Akademik Aktif', 'value' => $taAktif, 'note' => 'Tahun & semester berjalan'],
        ['label' => 'Total Mata Kuliah',      'value' => $totalMk, 'note' => 'Terdaftar lintas prodi'],
        ['label' => 'Total Kelas Kuliah',     'value' => $totalKelas, 'note' => 'Termasuk kelas team teaching'],
        ['label' => 'Slot Jadwal Tetap',      'value' => $totalJadwal, 'note' => 'Terpetakan pada ruangan'],
    ];
} elseif (in_array($role, [ROLE_MAHASISWA, ROLE_DOSEN], true)) {
    $stmtTotal = $pdo->prepare('SELECT COUNT(*) FROM booking_ruangan WHERE id_user = :uid');
    $stmtTotal->execute([':uid' => $uid]);
    $myTotal = (int) $stmtTotal->fetchColumn();

    $stmtApproved = $pdo->prepare(
        "SELECT COUNT(*) FROM booking_ruangan br
         INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
         WHERE br.id_user = :uid AND sb.kode_status = 'APPROVED'"
    );
    $stmtApproved->execute([':uid' => $uid]);
    $myApproved = (int) $stmtApproved->fetchColumn();

    $stmtDone = $pdo->prepare(
        "SELECT COUNT(*) FROM booking_ruangan br
         INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
         WHERE br.id_user = :uid AND sb.kode_status = 'COMPLETED'"
    );
    $stmtDone->execute([':uid' => $uid]);
    $myDone = (int) $stmtDone->fetchColumn();

    $stats = [
        ['label' => 'Total Pengajuan Saya',   'value' => $myTotal, 'note' => 'Seluruh riwayat reservasi'],
        ['label' => 'Reservasi Disetujui',    'value' => $myApproved, 'note' => 'Siap digunakan sesuai jadwal'],
        ['label' => 'Agenda Selesai',         'value' => $myDone, 'note' => 'Dapat diberikan ulasan'],
        ['label' => 'Notifikasi Belum Dibaca','value' => $unreadNotif, 'note' => 'Pemberitahuan sistem terbaru'],
    ];

    $stmtRecent = $pdo->prepare(
        'SELECT br.nomor_booking, r.kode_ruangan, br.tanggal_booking, br.tujuan_kegiatan, sb.nama_status
         FROM booking_ruangan br
         INNER JOIN ruangan r ON br.id_ruangan = r.id_ruangan
         INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
         WHERE br.id_user = :uid
         ORDER BY br.created_at DESC LIMIT 5'
    );
    $stmtRecent->execute([':uid' => $uid]);
    $recentRows = $stmtRecent->fetchAll();
} else {
    $tersedia = (int) $pdo->query("SELECT COUNT(*) FROM v_status_ruangan_hari_ini WHERE status_pemakaian_saat_ini = 'Kosong / Siap Dipinjam'")->fetchColumn();
    $stats = [
        ['label' => 'Ruangan Kosong Saat Ini', 'value' => $tersedia, 'note' => 'Berdasarkan status jam berjalan'],
    ];
}

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-body" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
        <div>
            <h2 style="margin: 0 0 4px; font-size: 18px;">Selamat Datang, <?= e($user['nama_lengkap']) ?></h2>
            <p style="margin: 0; color: var(--text-secondary);">
                Peran aktif: <strong><?= e($role) ?></strong> &middot; Nomor Induk: <code><?= e($user['nomor_induk']) ?></code>
            </p>
        </div>
        <div class="nav-actions">
            <?php if (in_array($role, [ROLE_MAHASISWA, ROLE_DOSEN, ROLE_ADMIN], true)): ?>
                <a href="<?= e(base_url('pages/matriks.php')) ?>" class="btn btn-outline">Cek Matriks Ruang</a>
                <a href="<?= e(base_url('pages/booking_form.php')) ?>" class="btn btn-primary">+ Ajukan Reservasi</a>
            <?php elseif ($role === ROLE_OPERATOR): ?>
                <a href="<?= e(base_url('pages/operator_jadwal.php')) ?>" class="btn btn-primary">Kelola Jadwal Kuliah</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="stats-grid">
    <?php foreach ($stats as $st): ?>
        <div class="stat-card">
            <div class="stat-label"><?= e($st['label']) ?></div>
            <div class="stat-value"><?= e((string) $st['value']) ?></div>
            <div class="stat-note"><?= e($st['note']) ?></div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($role === ROLE_ADMIN || in_array($role, [ROLE_MAHASISWA, ROLE_DOSEN], true)): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <?= $role === ROLE_ADMIN ? 'Transaksi Reservasi Terbaru (Lintas Pengguna)' : 'Riwayat Pengajuan Reservasi Terakhir Anda' ?>
            </h3>
            <a href="<?= e(base_url($role === ROLE_ADMIN ? 'pages/serah_kunci.php' : 'pages/riwayat_booking.php')) ?>" class="btn btn-outline btn-sm">
                Lihat Semua
            </a>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>No. Booking</th>
                        <?php if ($role === ROLE_ADMIN): ?>
                            <th>Pemohon</th>
                        <?php else: ?>
                            <th>Tujuan Kegiatan</th>
                        <?php endif; ?>
                        <th>Ruangan</th>
                        <th>Tanggal</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentRows)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 20px;">
                                Belum ada transaksi reservasi yang tercatat.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentRows as $row): ?>
                            <?php
                            $st = $row['nama_status'];
                            $badge = match ($st) {
                                'Disetujui'  => 'badge-success',
                                'Selesai'    => 'badge-info',
                                'Dibatalkan', 'Ditolak' => 'badge-danger',
                                default      => 'badge-neutral',
                            };
                            ?>
                            <tr>
                                <td><strong><?= e($row['nomor_booking']) ?></strong></td>
                                <td><?= e($role === ROLE_ADMIN ? $row['nama_lengkap'] : $row['tujuan_kegiatan']) ?></td>
                                <td><?= e($row['kode_ruangan']) ?></td>
                                <td><?= e($row['tanggal_booking']) ?></td>
                                <td><span class="badge <?= $badge ?>"><?= e($st) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
