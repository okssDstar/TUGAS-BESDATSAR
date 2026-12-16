<?php
/**
 * File        : pages/admin_operasional.php
 * Sistem      : MInjemPA
 * Deskripsi   : Meja Kerja Serah Terima Kunci & Audit (Admin Sarpras).
 *               Mendukung Check-in Kunci, Check-out Kunci (mengubah status
 *               menjadi Selesai), serta Override / Pembatalan Darurat.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role([ROLE_ADMIN]);

$pageTitle  = 'Serah Terima Kunci & Override';
$useSidebar = true;

$pdo     = getPDO();
$admin   = current_user();
$adminId = (int) $admin['id_user'];

// Proses aksi POST: Check-in, Check-out, Override Pembatalan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan (CSRF) tidak valid. Silakan coba lagi.');
        header('Location: ' . base_url('pages/admin_operasional.php'));
        exit;
    }

    $action    = $_POST['action'] ?? '';
    $idBooking = (int) ($_POST['id_booking'] ?? 0);

    if ($idBooking <= 0) {
        set_flash('danger', 'ID booking tidak valid.');
        header('Location: ' . base_url('pages/admin_operasional.php'));
        exit;
    }

    $stmtBk = $pdo->prepare(
        'SELECT br.id_booking, br.nomor_booking, br.id_user, br.tanggal_booking,
                r.kode_ruangan, sb.kode_status, sb.nama_status
         FROM booking_ruangan br
         INNER JOIN ruangan r ON br.id_ruangan = r.id_ruangan
         INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
         WHERE br.id_booking = :bid
         LIMIT 1'
    );
    $stmtBk->execute([':bid' => $idBooking]);
    $bk = $stmtBk->fetch();

    if (!$bk) {
        set_flash('danger', 'Data reservasi tidak ditemukan.');
        header('Location: ' . base_url('pages/admin_operasional.php'));
        exit;
    }

    if ($action === 'checkin') {
        if ($bk['kode_status'] !== 'APPROVED') {
            set_flash('warning', 'Check-in hanya dapat dilakukan pada booking berstatus Disetujui.');
            header('Location: ' . base_url('pages/admin_operasional.php'));
            exit;
        }

        $stmtExist = $pdo->prepare('SELECT COUNT(*) FROM serah_terima_kunci WHERE id_booking = :bid');
        $stmtExist->execute([':bid' => $idBooking]);
        if ((int) $stmtExist->fetchColumn() > 0) {
            set_flash('info', 'Kunci untuk reservasi ' . $bk['nomor_booking'] . ' sudah tercatat diambil.');
            header('Location: ' . base_url('pages/admin_operasional.php'));
            exit;
        }

        try {
            $stmtIn = $pdo->prepare(
                'INSERT INTO serah_terima_kunci (id_booking, id_petugas_ambil, waktu_ambil_kunci)
                 VALUES (:bid, :pid, NOW())'
            );
            $stmtIn->execute([':bid' => $idBooking, ':pid' => $adminId]);
            set_flash('success', 'Check-in kunci untuk ' . $bk['nomor_booking'] . ' (' . $bk['kode_ruangan'] . ') berhasil dicatat.');
        } catch (Throwable $e) {
            error_log('Error checkin kunci: ' . $e->getMessage());
            set_flash('danger', 'Gagal mencatat check-in kunci.');
        }

        header('Location: ' . base_url('pages/admin_operasional.php'));
        exit;
    }

    if ($action === 'checkout') {
        $kondisi = trim($_POST['kondisi_ruang_pasca'] ?? '');
        if ($kondisi === '') {
            $kondisi = 'Ruangan dan fasilitas dalam kondisi baik.';
        }

        try {
            $pdo->beginTransaction();

            $stmtStk = $pdo->prepare('SELECT id_serah_terima, waktu_kembali_kunci FROM serah_terima_kunci WHERE id_booking = :bid LIMIT 1');
            $stmtStk->execute([':bid' => $idBooking]);
            $stk = $stmtStk->fetch();

            if (!$stk) {
                $pdo->rollBack();
                set_flash('warning', 'Reservasi ini belum melakukan check-in kunci.');
                header('Location: ' . base_url('pages/admin_operasional.php'));
                exit;
            }

            if ($stk['waktu_kembali_kunci'] !== null) {
                $pdo->rollBack();
                set_flash('info', 'Check-out kunci sudah pernah dicatat sebelumnya.');
                header('Location: ' . base_url('pages/admin_operasional.php'));
                exit;
            }

            $stmtUpdStk = $pdo->prepare(
                'UPDATE serah_terima_kunci
                 SET id_petugas_kembali = :pid, waktu_kembali_kunci = NOW(), kondisi_ruang_pasca = :kondisi
                 WHERE id_booking = :bid'
            );
            $stmtUpdStk->execute([
                ':pid'     => $adminId,
                ':kondisi' => $kondisi,
                ':bid'     => $idBooking,
            ]);

            $idCompleted = (int) $pdo->query("SELECT id_status_booking FROM status_booking WHERE kode_status = 'COMPLETED' LIMIT 1")->fetchColumn();
            if ($idCompleted <= 0) {
                throw new RuntimeException('Status COMPLETED tidak ditemukan.');
            }

            sync_mysql_audit_context($pdo);
            $stmtUpdBk = $pdo->prepare('UPDATE booking_ruangan SET id_status_booking = :sid WHERE id_booking = :bid');
            $stmtUpdBk->execute([':sid' => $idCompleted, ':bid' => $idBooking]);

            // Kirim notifikasi ke pemohon agar dapat mengisi ulasan
            $stmtNotif = $pdo->prepare(
                'INSERT INTO notifikasi (id_user, judul_notifikasi, pesan_notifikasi, tautan_tujuan)
                 VALUES (:uid, :judul, :pesan, :tautan)'
            );
            $stmtNotif->execute([
                ':uid'    => (int) $bk['id_user'],
                ':judul'  => 'Reservasi Selesai — ' . $bk['nomor_booking'],
                ':pesan'  => 'Pengembalian kunci ruangan ' . $bk['kode_ruangan'] . ' telah dikonfirmasi. Anda kini dapat memberikan ulasan ruangan.',
                ':tautan' => 'pages/riwayat_booking.php',
            ]);

            $pdo->commit();
            set_flash('success', 'Check-out kunci ' . $bk['nomor_booking'] . ' selesai. Status booking diubah menjadi Selesai.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Error checkout kunci: ' . $e->getMessage());
            set_flash('danger', 'Gagal memproses check-out kunci.');
        }

        header('Location: ' . base_url('pages/admin_operasional.php'));
        exit;
    }

    if ($action === 'override_cancel') {
        $alasan = trim($_POST['catatan'] ?? '');
        if ($alasan === '') {
            set_flash('danger', 'Alasan resmi wajib diisi untuk melakukan pembatalan darurat (Override).');
            header('Location: ' . base_url('pages/admin_operasional.php'));
            exit;
        }

        if ($bk['kode_status'] !== 'APPROVED') {
            set_flash('warning', 'Hanya booking berstatus Disetujui yang dapat dibatalkan melalui Override.');
            header('Location: ' . base_url('pages/admin_operasional.php'));
            exit;
        }

        try {
            $pdo->beginTransaction();

            $idCancelled = (int) $pdo->query("SELECT id_status_booking FROM status_booking WHERE kode_status = 'CANCELLED' LIMIT 1")->fetchColumn();
            if ($idCancelled <= 0) {
                throw new RuntimeException('Status CANCELLED tidak ditemukan.');
            }

            sync_mysql_audit_context($pdo);
            $stmtUpd = $pdo->prepare('UPDATE booking_ruangan SET id_status_booking = :sid WHERE id_booking = :bid');
            $stmtUpd->execute([':sid' => $idCancelled, ':bid' => $idBooking]);

            // Catat di approval_booking sebagai Manual-Admin
            $stmtApp = $pdo->prepare(
                "INSERT INTO approval_booking (id_booking, id_petugas, tipe_approval, status_keputusan, catatan)
                 VALUES (:bid, :pid, 'Manual-Admin', 'Dibatalkan', :catatan)"
            );
            $stmtApp->execute([
                ':bid'     => $idBooking,
                ':pid'     => $adminId,
                ':catatan' => $alasan,
            ]);

            // Kirim notifikasi pembatalan ke pemohon
            $stmtNotif = $pdo->prepare(
                'INSERT INTO notifikasi (id_user, judul_notifikasi, pesan_notifikasi, tautan_tujuan)
                 VALUES (:uid, :judul, :pesan, :tautan)'
            );
            $stmtNotif->execute([
                ':uid'    => (int) $bk['id_user'],
                ':judul'  => 'Pembatalan Darurat Reservasi ' . $bk['nomor_booking'],
                ':pesan'  => 'Reservasi ruangan ' . $bk['kode_ruangan'] . ' tanggal ' . $bk['tanggal_booking'] . ' dibatalkan oleh Admin Sarpras. Alasan: ' . $alasan,
                ':tautan' => 'pages/riwayat_booking.php',
            ]);

            $pdo->commit();
            set_flash('success', 'Override pembatalan untuk ' . $bk['nomor_booking'] . ' berhasil dicatat dan notifikasi telah dikirim.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Error override cancel: ' . $e->getMessage());
            set_flash('danger', 'Gagal memproses pembatalan darurat.');
        }

        header('Location: ' . base_url('pages/admin_operasional.php'));
        exit;
    }
}

// Query helper untuk mengambil daftar booking lengkap dengan dokumen, slot, dan status kunci
$sqlBase = "
    SELECT br.id_booking, br.nomor_booking, br.tanggal_booking, br.tujuan_kegiatan,
           u.nama_lengkap AS pemohon, u.nomor_induk, u.nomor_telepon, rl.nama_role,
           r.kode_ruangan, r.nama_ruangan,
           sb.kode_status, sb.nama_status,
           stk.waktu_ambil_kunci, stk.waktu_kembali_kunci, stk.kondisi_ruang_pasca,
           MAX(dbk.jalur_file) AS jalur_file, MAX(dbk.nama_berkas) AS nama_berkas,
           GROUP_CONCAT(
               DISTINCT CONCAT(sw.kode_slot, ' (', TIME_FORMAT(sw.jam_mulai, '%H:%i'), '-', TIME_FORMAT(sw.jam_selesai, '%H:%i'), ')')
               ORDER BY sw.jam_mulai ASC SEPARATOR ', '
           ) AS daftar_slot
    FROM booking_ruangan br
    INNER JOIN users u ON br.id_user = u.id_user
    INNER JOIN roles rl ON u.id_role = rl.id_role
    INNER JOIN ruangan r ON br.id_ruangan = r.id_ruangan
    INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
    LEFT JOIN serah_terima_kunci stk ON br.id_booking = stk.id_booking
    LEFT JOIN dokumen_booking dbk ON br.id_booking = dbk.id_booking
    LEFT JOIN booking_detail_slot bds ON br.id_booking = bds.id_booking
    LEFT JOIN slot_waktu sw ON bds.id_slot_waktu = sw.id_slot_waktu
";

// 1. Booking aktif hari ini (Disetujui & Selesai hari ini)
$todayBookings = $pdo->query(
    $sqlBase . "
    WHERE br.tanggal_booking = CURDATE()
      AND sb.kode_status IN ('APPROVED', 'COMPLETED')
    GROUP BY br.id_booking
    ORDER BY FIELD(sb.kode_status, 'APPROVED', 'COMPLETED'), br.created_at ASC"
)->fetchAll();

// 2. Booking mendatang yang berstatus APPROVED (untuk keperluan Override darurat)
$upcomingBookings = $pdo->query(
    $sqlBase . "
    WHERE br.tanggal_booking > CURDATE()
      AND sb.kode_status = 'APPROVED'
    GROUP BY br.id_booking
    ORDER BY br.tanggal_booking ASC, br.created_at ASC
    LIMIT 25"
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Booking Aktif Hari Ini (<?= date('d M Y') ?>)</h2>
            <small style="color: var(--text-muted);">Kelola serah terima kunci (check-in / check-out), pratinjau dokumen izin, atau override darurat.</small>
        </div>
        <span class="badge badge-info"><?= count($todayBookings) ?> reservasi</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>No. Booking &amp; Pemohon</th>
                    <th>Ruangan &amp; Slot</th>
                    <th>Tujuan Kegiatan</th>
                    <th>Dokumen</th>
                    <th>Sirkulasi Kunci</th>
                    <th>Status</th>
                    <th>Aksi Operasional</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($todayBookings)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 28px; color: var(--text-muted);">
                            Tidak ada jadwal reservasi aktif untuk hari ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($todayBookings as $row): ?>
                        <?php
                        $bid = (int) $row['id_booking'];
                        $checkedIn  = !empty($row['waktu_ambil_kunci']);
                        $checkedOut = !empty($row['waktu_kembali_kunci']);
                        $isApproved = ($row['kode_status'] === 'APPROVED');
                        ?>
                        <tr>
                            <td>
                                <strong><code><?= e($row['nomor_booking']) ?></code></strong>
                                <div style="font-weight: 600; font-size: 13px;"><?= e($row['pemohon']) ?></div>
                                <div style="font-size: 11.5px; color: var(--text-muted);">
                                    <?= e($row['nama_role']) ?> &middot; <?= e($row['nomor_induk']) ?>
                                </div>
                            </td>
                            <td>
                                <strong><?= e($row['kode_ruangan']) ?></strong>
                                <div style="font-size: 12px; color: var(--text-secondary);"><?= e($row['daftar_slot'] ?: '-') ?></div>
                            </td>
                            <td style="max-width: 220px;"><?= e($row['tujuan_kegiatan']) ?></td>
                            <td>
                                <?php
                                $hasRealFile = !empty($row['jalur_file']) && is_file(__DIR__ . '/../' . ltrim((string) $row['jalur_file'], '/'));
                                ?>
                                <?php if ($hasRealFile): ?>
                                    <a href="<?= e(base_url($row['jalur_file'])) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">
                                        Pratinjau
                                    </a>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 12px;">Tanpa Berkas</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($checkedOut): ?>
                                    <span class="badge badge-info">Kembali</span>
                                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                                        Ambil: <?= e(date('H:i', strtotime($row['waktu_ambil_kunci']))) ?><br>
                                        Kembali: <?= e(date('H:i', strtotime($row['waktu_kembali_kunci']))) ?>
                                    </div>
                                <?php elseif ($checkedIn): ?>
                                    <span class="badge badge-warning">Kunci Dipinjam</span>
                                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                                        Diambil: <?= e(date('H:i', strtotime($row['waktu_ambil_kunci']))) ?> WIB
                                    </div>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Belum Diambil</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $isApproved ? 'badge-success' : 'badge-info' ?>">
                                    <?= e($row['nama_status']) ?>
                                </span>
                            </td>
                            <td>
                                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                    <?php if ($isApproved && !$checkedIn): ?>
                                        <form method="POST" action="" style="display: inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="checkin">
                                            <input type="hidden" name="id_booking" value="<?= $bid ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Check-in Kunci</button>
                                        </form>
                                    <?php elseif ($isApproved && $checkedIn && !$checkedOut): ?>
                                        <button type="button" class="btn btn-primary btn-sm btn-open-checkout"
                                                data-id="<?= $bid ?>"
                                                data-nomor="<?= e($row['nomor_booking']) ?>"
                                                data-ruang="<?= e($row['kode_ruangan']) ?>">
                                            Check-out Kunci
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($isApproved && !$checkedOut): ?>
                                        <button type="button" class="btn btn-outline btn-sm btn-open-override"
                                                style="color: var(--danger-text); border-color: #fecaca;"
                                                data-id="<?= $bid ?>"
                                                data-nomor="<?= e($row['nomor_booking']) ?>"
                                                data-ruang="<?= e($row['kode_ruangan']) ?>">
                                            Override Batal
                                        </button>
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
        <div>
            <h3 class="card-title">Reservasi Disetujui Mendatang (Untuk Override Darurat)</h3>
            <small style="color: var(--text-muted);">Daftar reservasi yang telah lolos auto-approval pada tanggal berikutnya.</small>
        </div>
        <span class="badge badge-neutral"><?= count($upcomingBookings) ?> reservasi</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>No. Booking</th>
                    <th>Tanggal &amp; Slot</th>
                    <th>Ruangan</th>
                    <th>Pemohon</th>
                    <th>Dokumen</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($upcomingBookings)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 24px; color: var(--text-muted);">
                            Belum ada reservasi disetujui pada hari mendatang.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($upcomingBookings as $row): ?>
                        <tr>
                            <td><code><?= e($row['nomor_booking']) ?></code></td>
                            <td>
                                <strong><?= e(date('d M Y', strtotime($row['tanggal_booking']))) ?></strong>
                                <div style="font-size: 12px; color: var(--text-secondary);"><?= e($row['daftar_slot'] ?: '-') ?></div>
                            </td>
                            <td><strong><?= e($row['kode_ruangan']) ?></strong></td>
                            <td>
                                <?= e($row['pemohon']) ?>
                                <div style="font-size: 11.5px; color: var(--text-muted);"><?= e($row['nama_role']) ?></div>
                            </td>
                            <td>
                                <?php
                                $hasRealFileUp = !empty($row['jalur_file']) && is_file(__DIR__ . '/../' . ltrim((string) $row['jalur_file'], '/'));
                                ?>
                                <?php if ($hasRealFileUp): ?>
                                    <a href="<?= e(base_url($row['jalur_file'])) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Pratinjau</a>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 12px;">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button type="button" class="btn btn-outline btn-sm btn-open-override"
                                        style="color: var(--danger-text); border-color: #fecaca;"
                                        data-id="<?= (int) $row['id_booking'] ?>"
                                        data-nomor="<?= e($row['nomor_booking']) ?>"
                                        data-ruang="<?= e($row['kode_ruangan']) ?>">
                                    Override Batal
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Check-out Kunci -->
<div id="checkoutModal" class="modal-backdrop" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true">
        <form method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="checkout">
            <input type="hidden" name="id_booking" id="checkoutBid" value="">

            <div class="modal-header">
                <h3 class="modal-title">Check-out Pengembalian Kunci</h3>
                <button type="button" class="modal-close" data-close-modal="checkoutModal">&times;</button>
            </div>
            <div class="modal-body">
                <p id="checkoutInfo" style="margin-top: 0; color: var(--text-secondary); font-size: 13.5px;"></p>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="kondisi_ruang_pasca" class="form-label">Kondisi Ruangan &amp; Fasilitas Pasca Pemakaian <span class="text-req">*</span></label>
                    <textarea id="kondisi_ruang_pasca" name="kondisi_ruang_pasca" class="form-control" rows="3" required
                              placeholder="Contoh: Ruangan bersih, AC dan proyektor sudah dimatikan, seluruh fasilitas lengkap."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal="checkoutModal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Check-out &amp; Selesaikan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Override Pembatalan Darurat -->
<div id="overrideModal" class="modal-backdrop" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true">
        <form method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="override_cancel">
            <input type="hidden" name="id_booking" id="overrideBid" value="">

            <div class="modal-header">
                <h3 class="modal-title" style="color: var(--danger-text);">Override / Pembatalan Darurat</h3>
                <button type="button" class="modal-close" data-close-modal="overrideModal">&times;</button>
            </div>
            <div class="modal-body">
                <p id="overrideInfo" style="margin-top: 0; color: var(--text-secondary); font-size: 13.5px;"></p>
                <div class="alert alert-warning" style="font-size: 12.5px;">
                    Tindakan ini akan membatalkan booking secara paksa, mencatat audit <code>Manual-Admin</code>, dan mengirim notifikasi ke pemohon.
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="overrideCatatan" class="form-label">Alasan Resmi Pembatalan <span class="text-req">*</span></label>
                    <textarea id="overrideCatatan" name="catatan" class="form-control" rows="3" required
                              placeholder="Contoh: Perbaikan darurat instalasi listrik / digunakan untuk kegiatan pimpinan fakultas."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal="overrideModal">Batal</button>
                <button type="submit" class="btn btn-primary" style="background-color: #b91c1c;">Konfirmasi Pembatalan</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    function openModal(id) {
        const el = document.getElementById(id);
        el.classList.add('open');
        el.setAttribute('aria-hidden', 'false');
    }
    function closeModal(id) {
        const el = document.getElementById(id);
        el.classList.remove('open');
        el.setAttribute('aria-hidden', 'true');
    }

    document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            closeModal(btn.getAttribute('data-close-modal'));
        });
    });

    document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
        backdrop.addEventListener('click', function (e) {
            if (e.target === backdrop) closeModal(backdrop.id);
        });
    });

    document.querySelectorAll('.btn-open-checkout').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('checkoutBid').value = btn.getAttribute('data-id');
            document.getElementById('checkoutInfo').textContent =
                'Konfirmasi pengembalian kunci untuk ' + btn.getAttribute('data-nomor') + ' (Ruangan ' + btn.getAttribute('data-ruang') + ').';
            openModal('checkoutModal');
        });
    });

    document.querySelectorAll('.btn-open-override').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('overrideBid').value = btn.getAttribute('data-id');
            document.getElementById('overrideInfo').textContent =
                'Anda akan membatalkan reservasi ' + btn.getAttribute('data-nomor') + ' pada ruangan ' + btn.getAttribute('data-ruang') + '.';
            openModal('overrideModal');
        });
    });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
