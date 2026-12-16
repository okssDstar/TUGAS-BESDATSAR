<?php
/**
 * File        : pages/admin_log.php
 * Sistem      : MInjemPA
 * Deskripsi   : Halaman Audit Log Aktivitas untuk Admin Sarpras. Menampilkan
 *               rekaman jejak audit dari tabel `log_aktivitas` (termasuk entri
 *               otomatis dari Trigger `trg_after_booking_status_update_log`).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role([ROLE_ADMIN]);

$pageTitle  = 'Audit Log Aktivitas Sistem';
$useSidebar = true;

$pdo = getPDO();

$filterAksi = trim($_GET['aksi'] ?? '');
$sql = "
    SELECT l.*, u.nama_lengkap, u.nomor_induk, r.nama_role
    FROM log_aktivitas l
    LEFT JOIN users u ON l.id_user = u.id_user
    LEFT JOIN roles r ON u.id_role = r.id_role
    WHERE 1=1
";
$params = [];

if (in_array($filterAksi, ['INSERT', 'UPDATE', 'DELETE', 'AUTO_BOOK'], true)) {
    $sql .= ' AND l.jenis_aksi = :aksi';
    $params[':aksi'] = $filterAksi;
}

$sql .= ' ORDER BY l.waktu_perekaman DESC, l.id_log DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header" style="flex-wrap: wrap;">
        <div>
            <h2 class="card-title">Rekaman Audit Trail (`log_aktivitas`)</h2>
            <small style="color: var(--text-muted);">Menampilkan 200 aktivitas terbaru termasuk perubahan status booking via Database Trigger.</small>
        </div>
        <form method="GET" action="" style="display: flex; gap: 8px; align-items: center;">
            <select name="aksi" class="form-control" style="width: auto;" onchange="this.form.submit()">
                <option value="">Semua Jenis Aksi</option>
                <?php foreach (['AUTO_BOOK', 'UPDATE', 'INSERT', 'DELETE'] as $ax): ?>
                    <option value="<?= $ax ?>" <?= $filterAksi === $ax ? 'selected' : '' ?>><?= $ax ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Aktor</th>
                    <th>Modul</th>
                    <th>Aksi</th>
                    <th>Keterangan Aktivitas</th>
                    <th>Alamat IP</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 28px; color: var(--text-muted);">
                            Belum ada rekaman log aktivitas.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $l): ?>
                        <?php
                        $aksiBadge = 'badge-neutral';
                        if ($l['jenis_aksi'] === 'AUTO_BOOK') {
                            $aksiBadge = 'badge-success';
                        } elseif ($l['jenis_aksi'] === 'UPDATE') {
                            $aksiBadge = 'badge-info';
                        } elseif ($l['jenis_aksi'] === 'DELETE') {
                            $aksiBadge = 'badge-danger';
                        }
                        ?>
                        <tr>
                            <td style="white-space: nowrap;"><?= e(date('d M Y H:i:s', strtotime($l['waktu_perekaman']))) ?></td>
                            <td>
                                <?php if (!empty($l['nama_lengkap'])): ?>
                                    <strong><?= e($l['nama_lengkap']) ?></strong>
                                    <div style="font-size: 11.5px; color: var(--text-muted);"><?= e($l['nama_role'] ?? '-') ?></div>
                                <?php else: ?>
                                    <span style="color: var(--text-muted);">SYSTEM</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($l['nama_modul']) ?></td>
                            <td><span class="badge <?= $aksiBadge ?>"><?= e($l['jenis_aksi']) ?></span></td>
                            <td><?= e($l['keterangan_aktivitas']) ?></td>
                            <td><code><?= e($l['alamat_ip'] ?? '-') ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
