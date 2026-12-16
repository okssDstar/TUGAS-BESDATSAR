<?php
/**
 * File        : pages/admin_maintenance.php
 * Sistem      : MInjemPA
 * Deskripsi   : Panel pengelolaan tiket laporan kerusakan dan pencatatan
 *               riwayat maintenance (teknisi, tindakan, biaya) oleh Admin Sarpras.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role([ROLE_ADMIN]);

$pageTitle  = 'Tiket Kerusakan & Maintenance';
$useSidebar = true;

$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan (CSRF) tidak valid.');
        header('Location: ' . base_url('pages/admin_maintenance.php'));
        exit;
    }

    $action    = $_POST['action'] ?? '';
    $idLaporan = (int) ($_POST['id_laporan'] ?? 0);

    if ($idLaporan <= 0) {
        set_flash('danger', 'ID laporan tidak valid.');
        header('Location: ' . base_url('pages/admin_maintenance.php'));
        exit;
    }

    $stmtLap = $pdo->prepare('SELECT * FROM laporan_kerusakan WHERE id_laporan = :id LIMIT 1');
    $stmtLap->execute([':id' => $idLaporan]);
    $lap = $stmtLap->fetch();

    if (!$lap) {
        set_flash('danger', 'Tiket laporan kerusakan tidak ditemukan.');
        header('Location: ' . base_url('pages/admin_maintenance.php'));
        exit;
    }

    if ($action === 'set_proses') {
        if ($lap['status_laporan'] !== 'Menunggu') {
            set_flash('warning', 'Hanya tiket berstatus Menunggu yang dapat dipindahkan ke Proses.');
            header('Location: ' . base_url('pages/admin_maintenance.php'));
            exit;
        }

        $stmtUpd = $pdo->prepare("UPDATE laporan_kerusakan SET status_laporan = 'Proses' WHERE id_laporan = :id");
        $stmtUpd->execute([':id' => $idLaporan]);
        set_flash('success', 'Status tiket #' . $idLaporan . ' diubah menjadi Proses.');
        header('Location: ' . base_url('pages/admin_maintenance.php'));
        exit;
    }

    if ($action === 'close_complete') {
        if ($lap['status_laporan'] === 'Selesai') {
            set_flash('info', 'Tiket #' . $idLaporan . ' sudah berstatus Selesai.');
            header('Location: ' . base_url('pages/admin_maintenance.php'));
            exit;
        }

        $idFasilitas      = (int) ($_POST['id_fasilitas'] ?? ($lap['id_fasilitas'] ?? 0));
        $tanggalPerbaikan = trim($_POST['tanggal_perbaikan'] ?? date('Y-m-d'));
        $namaTeknisi      = trim($_POST['nama_teknisi'] ?? '');
        $tindakan         = trim($_POST['tindakan_perbaikan'] ?? '');
        $biaya            = (float) ($_POST['biaya_perbaikan'] ?? -1);

        $dtCheck = DateTime::createFromFormat('Y-m-d', $tanggalPerbaikan);
        if (!$dtCheck || $dtCheck->format('Y-m-d') !== $tanggalPerbaikan) {
            set_flash('danger', 'Tanggal perbaikan tidak valid.');
            header('Location: ' . base_url('pages/admin_maintenance.php'));
            exit;
        }

        if ($idFasilitas <= 0 || $namaTeknisi === '' || $tindakan === '' || $biaya < 0) {
            set_flash('danger', 'Fasilitas, nama teknisi, tindakan perbaikan, dan biaya perbaikan (>= 0) wajib diisi.');
            header('Location: ' . base_url('pages/admin_maintenance.php'));
            exit;
        }

        try {
            $pdo->beginTransaction();

            $stmtUpd = $pdo->prepare("UPDATE laporan_kerusakan SET status_laporan = 'Selesai' WHERE id_laporan = :id");
            $stmtUpd->execute([':id' => $idLaporan]);

            $stmtIns = $pdo->prepare(
                'INSERT INTO riwayat_maintenance (id_laporan, id_ruangan, id_fasilitas, tanggal_perbaikan, nama_teknisi, tindakan_perbaikan, biaya_perbaikan)
                 VALUES (:lid, :rid, :fid, :tgl, :tek, :tind, :biaya)'
            );
            $stmtIns->execute([
                ':lid'   => $idLaporan,
                ':rid'   => (int) $lap['id_ruangan'],
                ':fid'   => $idFasilitas,
                ':tgl'   => $tanggalPerbaikan,
                ':tek'   => $namaTeknisi,
                ':tind'  => $tindakan,
                ':biaya' => $biaya,
            ]);

            $pdo->commit();
            set_flash('success', 'Tiket #' . $idLaporan . ' diselesaikan dan dicatat ke riwayat maintenance.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Error close maintenance: ' . $e->getMessage());
            set_flash('danger', 'Gagal menyimpan data penyelesaian maintenance.');
        }

        header('Location: ' . base_url('pages/admin_maintenance.php'));
        exit;
    }
}

$filterStatus = trim($_GET['status'] ?? '');
$sqlLap = "
    SELECT lk.*, r.kode_ruangan, r.nama_ruangan, f.nama_fasilitas, u.nama_lengkap AS pelapor
    FROM laporan_kerusakan lk
    INNER JOIN ruangan r ON lk.id_ruangan = r.id_ruangan
    INNER JOIN users u ON lk.id_pelapor = u.id_user
    LEFT JOIN fasilitas f ON lk.id_fasilitas = f.id_fasilitas
    WHERE 1=1
";
$params = [];
if (in_array($filterStatus, ['Menunggu', 'Proses', 'Selesai'], true)) {
    $sqlLap .= ' AND lk.status_laporan = :st';
    $params[':st'] = $filterStatus;
}
$sqlLap .= " ORDER BY FIELD(lk.status_laporan, 'Menunggu', 'Proses', 'Selesai'), FIELD(lk.tingkat_urgensi, 'Darurat', 'Tinggi', 'Sedang', 'Rendah'), lk.waktu_lapor DESC";

$stmtList = $pdo->prepare($sqlLap);
$stmtList->execute($params);
$tickets = $stmtList->fetchAll();

$fasilitasList = $pdo->query('SELECT id_fasilitas, nama_fasilitas FROM fasilitas ORDER BY nama_fasilitas ASC')->fetchAll();

$riwayatList = $pdo->query(
    'SELECT rm.*, r.kode_ruangan, f.nama_fasilitas
     FROM riwayat_maintenance rm
     INNER JOIN ruangan r ON rm.id_ruangan = r.id_ruangan
     INNER JOIN fasilitas f ON rm.id_fasilitas = f.id_fasilitas
     ORDER BY rm.tanggal_perbaikan DESC, rm.id_maintenance DESC
     LIMIT 20'
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header" style="flex-wrap: wrap;">
        <div>
            <h2 class="card-title">Daftar Tiket Laporan Kerusakan</h2>
            <small style="color: var(--text-muted);">Ubah status penanganan (Menunggu &rarr; Proses &rarr; Selesai) dan catat biaya perbaikan.</small>
        </div>
        <form method="GET" action="" style="display: flex; gap: 8px; align-items: center;">
            <select name="status" class="form-control" style="width: auto;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="Menunggu" <?= $filterStatus === 'Menunggu' ? 'selected' : '' ?>>Menunggu</option>
                <option value="Proses" <?= $filterStatus === 'Proses' ? 'selected' : '' ?>>Proses</option>
                <option value="Selesai" <?= $filterStatus === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID &amp; Waktu</th>
                    <th>Ruangan &amp; Fasilitas</th>
                    <th>Laporan &amp; Pelapor</th>
                    <th>Urgensi</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($tickets)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 28px; color: var(--text-muted);">
                            Tidak ada tiket laporan kerusakan sesuai filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tickets as $t): ?>
                        <?php
                        $tid = (int) $t['id_laporan'];
                        $stBadge = 'badge-warning';
                        if ($t['status_laporan'] === 'Proses') {
                            $stBadge = 'badge-info';
                        } elseif ($t['status_laporan'] === 'Selesai') {
                            $stBadge = 'badge-success';
                        }

                        $urgBadge = 'badge-neutral';
                        if ($t['tingkat_urgensi'] === 'Tinggi') {
                            $urgBadge = 'badge-warning';
                        } elseif ($t['tingkat_urgensi'] === 'Darurat') {
                            $urgBadge = 'badge-danger';
                        }
                        ?>
                        <tr>
                            <td>
                                <strong>#<?= $tid ?></strong>
                                <div style="font-size: 11.5px; color: var(--text-muted);"><?= e(date('d M Y H:i', strtotime($t['waktu_lapor']))) ?></div>
                            </td>
                            <td>
                                <strong><?= e($t['kode_ruangan']) ?></strong>
                                <div style="font-size: 12px; color: var(--text-secondary);"><?= e($t['nama_fasilitas'] ?? 'Umum / Lainnya') ?></div>
                            </td>
                            <td style="max-width: 280px;">
                                <strong><?= e($t['judul_laporan']) ?></strong>
                                <div style="font-size: 12px; color: var(--text-secondary);"><?= e($t['deskripsi']) ?></div>
                                <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">Pelapor: <?= e($t['pelapor']) ?></div>
                            </td>
                            <td><span class="badge <?= $urgBadge ?>"><?= e($t['tingkat_urgensi']) ?></span></td>
                            <td><span class="badge <?= $stBadge ?>"><?= e($t['status_laporan']) ?></span></td>
                            <td>
                                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                    <?php if ($t['status_laporan'] === 'Menunggu'): ?>
                                        <form method="POST" action="" style="display: inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="set_proses">
                                            <input type="hidden" name="id_laporan" value="<?= $tid ?>">
                                            <button type="submit" class="btn btn-outline btn-sm">Proses</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($t['status_laporan'] !== 'Selesai'): ?>
                                        <button type="button" class="btn btn-primary btn-sm btn-open-complete"
                                                data-id="<?= $tid ?>"
                                                data-ruang="<?= e($t['kode_ruangan']) ?>"
                                                data-judul="<?= e($t['judul_laporan']) ?>"
                                                data-fid="<?= (int) ($t['id_fasilitas'] ?? 0) ?>">
                                            Selesaikan
                                        </button>
                                    <?php else: ?>
                                        <span style="font-size: 12px; color: var(--text-muted);">Tertutup</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Riwayat Tindakan &amp; Biaya Maintenance</h3>
        <span class="badge badge-neutral"><?= count($riwayatList) ?> entri terakhir</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Ruangan</th>
                    <th>Fasilitas</th>
                    <th>Teknisi</th>
                    <th>Tindakan Perbaikan</th>
                    <th>Biaya</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($riwayatList)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 24px; color: var(--text-muted);">
                            Belum ada catatan riwayat maintenance.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($riwayatList as $rm): ?>
                        <tr>
                            <td style="white-space: nowrap;"><?= e(date('d M Y', strtotime($rm['tanggal_perbaikan']))) ?></td>
                            <td><strong><?= e($rm['kode_ruangan']) ?></strong></td>
                            <td><?= e($rm['nama_fasilitas']) ?></td>
                            <td><?= e($rm['nama_teknisi']) ?></td>
                            <td><?= e($rm['tindakan_perbaikan']) ?></td>
                            <td style="white-space: nowrap;"><strong>Rp <?= number_format((float) $rm['biaya_perbaikan'], 0, ',', '.') ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Penyelesaian Maintenance -->
<div id="completeModal" class="modal-backdrop" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true">
        <form method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="close_complete">
            <input type="hidden" name="id_laporan" id="compLid" value="">

            <div class="modal-header">
                <h3 class="modal-title">Selesaikan Tiket &amp; Catat Maintenance</h3>
                <button type="button" class="modal-close" id="compCloseBtn">&times;</button>
            </div>
            <div class="modal-body">
                <p id="compInfo" style="margin-top: 0; color: var(--text-secondary); font-size: 13.5px;"></p>

                <div class="form-row">
                    <div class="form-group">
                        <label for="compFid" class="form-label">Fasilitas Diperbaiki <span class="text-req">*</span></label>
                        <select id="compFid" name="id_fasilitas" class="form-control" required>
                            <option value="">-- Pilih Fasilitas --</option>
                            <?php foreach ($fasilitasList as $f): ?>
                                <option value="<?= (int) $f['id_fasilitas'] ?>"><?= e($f['nama_fasilitas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="compTgl" class="form-label">Tanggal Perbaikan <span class="text-req">*</span></label>
                        <input type="date" id="compTgl" name="tanggal_perbaikan" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="compTeknisi" class="form-label">Nama Teknisi <span class="text-req">*</span></label>
                        <input type="text" id="compTeknisi" name="nama_teknisi" class="form-control" maxlength="100"
                               placeholder="Contoh: Tim Teknisi Sarpras FPMIPA" required>
                    </div>
                    <div class="form-group">
                        <label for="compBiaya" class="form-label">Biaya Perbaikan (Rp) <span class="text-req">*</span></label>
                        <input type="number" id="compBiaya" name="biaya_perbaikan" class="form-control" min="0" step="500" value="0" required>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="compTindakan" class="form-label">Tindakan Perbaikan <span class="text-req">*</span></label>
                    <textarea id="compTindakan" name="tindakan_perbaikan" class="form-control" rows="3" required
                              placeholder="Jelaskan komponen yang diganti atau tindakan teknis yang dilakukan..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" id="compCancelBtn">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan &amp; Tutup Tiket</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('completeModal');
    const elLid = document.getElementById('compLid');
    const elFid = document.getElementById('compFid');
    const elInf = document.getElementById('compInfo');

    function closeModal() {
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    }

    document.querySelectorAll('.btn-open-complete').forEach(function (btn) {
        btn.addEventListener('click', function () {
            elLid.value = btn.getAttribute('data-id');
            elInf.textContent = 'Tiket #' + btn.getAttribute('data-id') + ' — ' + btn.getAttribute('data-ruang') + ': ' + btn.getAttribute('data-judul');
            const fid = btn.getAttribute('data-fid');
            elFid.value = (fid && fid !== '0') ? fid : '';
            modal.classList.add('open');
            modal.setAttribute('aria-hidden', 'false');
        });
    });

    document.getElementById('compCloseBtn').addEventListener('click', closeModal);
    document.getElementById('compCancelBtn').addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) {
        if (e.target === modal) closeModal();
    });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
