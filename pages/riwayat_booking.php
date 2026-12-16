<?php
/**
 * File        : pages/riwayat_booking.php
 * Sistem      : MInjemPA
 * Deskripsi   : Halaman Riwayat Booking Pengguna. Menampilkan status reservasi,
 *               fitur pembatalan oleh pemohon, dan pengisian ulasan ruangan
 *               (hanya aktif jika status booking sudah Selesai).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role([ROLE_MAHASISWA, ROLE_DOSEN, ROLE_ADMIN]);

$pageTitle  = 'Riwayat Booking Saya';
$useSidebar = true;

$pdo  = getPDO();
$user = current_user();
$uid  = (int) $user['id_user'];

// Proses aksi POST: Pembatalan Booking atau Kirim Ulasan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan (CSRF) tidak valid. Silakan coba lagi.');
        header('Location: ' . base_url('pages/riwayat_booking.php'));
        exit;
    }

    $action    = $_POST['action'] ?? '';
    $idBooking = (int) ($_POST['id_booking'] ?? 0);

    if ($idBooking <= 0) {
        set_flash('danger', 'ID booking tidak valid.');
        header('Location: ' . base_url('pages/riwayat_booking.php'));
        exit;
    }

    // Pastikan booking milik pengguna yang login
    $stmtCheck = $pdo->prepare(
        'SELECT br.id_booking, br.nomor_booking, br.id_ruangan, sb.kode_status, sb.nama_status
         FROM booking_ruangan br
         INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
         WHERE br.id_booking = :bid AND br.id_user = :uid
         LIMIT 1'
    );
    $stmtCheck->execute([':bid' => $idBooking, ':uid' => $uid]);
    $booking = $stmtCheck->fetch();

    if (!$booking) {
        set_flash('danger', 'Data booking tidak ditemukan atau bukan milik Anda.');
        header('Location: ' . base_url('pages/riwayat_booking.php'));
        exit;
    }

    if ($action === 'cancel') {
        if (!in_array($booking['kode_status'], ['APPROVED', 'DRAFT'], true)) {
            set_flash('warning', 'Booking dengan status "' . $booking['nama_status'] . '" tidak dapat dibatalkan.');
            header('Location: ' . base_url('pages/riwayat_booking.php'));
            exit;
        }

        try {
            $idCancelled = (int) $pdo->query("SELECT id_status_booking FROM status_booking WHERE kode_status = 'CANCELLED' LIMIT 1")->fetchColumn();
            if ($idCancelled <= 0) {
                throw new RuntimeException('Status CANCELLED tidak ditemukan.');
            }

            sync_mysql_audit_context($pdo);
            $stmtCancel = $pdo->prepare('UPDATE booking_ruangan SET id_status_booking = :sid WHERE id_booking = :bid AND id_user = :uid');
            $stmtCancel->execute([
                ':sid' => $idCancelled,
                ':bid' => $idBooking,
                ':uid' => $uid,
            ]);

            set_flash('success', 'Reservasi ' . $booking['nomor_booking'] . ' berhasil dibatalkan.');
        } catch (Throwable $e) {
            error_log('Error cancel booking: ' . $e->getMessage());
            set_flash('danger', 'Gagal membatalkan reservasi. Silakan coba lagi.');
        }

        header('Location: ' . base_url('pages/riwayat_booking.php'));
        exit;
    }

    if ($action === 'review') {
        if ($booking['nama_status'] !== 'Selesai') {
            set_flash('warning', 'Ulasan hanya dapat diberikan jika status booking sudah Selesai.');
            header('Location: ' . base_url('pages/riwayat_booking.php'));
            exit;
        }

        $rating   = (int) ($_POST['rating'] ?? 0);
        $komentar = trim($_POST['komentar'] ?? '');

        if ($rating < 1 || $rating > 5) {
            set_flash('danger', 'Rating harus bernilai antara 1 hingga 5.');
            header('Location: ' . base_url('pages/riwayat_booking.php'));
            exit;
        }

        try {
            $stmtExist = $pdo->prepare('SELECT COUNT(*) FROM ulasan_ruangan WHERE id_booking = :bid');
            $stmtExist->execute([':bid' => $idBooking]);
            if ((int) $stmtExist->fetchColumn() > 0) {
                set_flash('info', 'Anda sudah memberikan ulasan untuk reservasi ' . $booking['nomor_booking'] . '.');
                header('Location: ' . base_url('pages/riwayat_booking.php'));
                exit;
            }

            $stmtUlasan = $pdo->prepare(
                'INSERT INTO ulasan_ruangan (id_booking, id_user, id_ruangan, rating, komentar_kebersihan_kenyamanan)
                 VALUES (:bid, :uid, :rid, :rating, :komentar)'
            );
            $stmtUlasan->execute([
                ':bid'      => $idBooking,
                ':uid'      => $uid,
                ':rid'      => (int) $booking['id_ruangan'],
                ':rating'   => $rating,
                ':komentar' => $komentar !== '' ? $komentar : null,
            ]);

            set_flash('success', 'Terima kasih! Ulasan untuk reservasi ' . $booking['nomor_booking'] . ' telah disimpan.');
        } catch (Throwable $e) {
            error_log('Error submit review: ' . $e->getMessage());
            set_flash('danger', 'Gagal menyimpan ulasan. Silakan coba lagi.');
        }

        header('Location: ' . base_url('pages/riwayat_booking.php'));
        exit;
    }
}

// Ambil seluruh riwayat booking milik pengguna
$stmtList = $pdo->prepare(
    "SELECT br.id_booking, br.nomor_booking, br.tanggal_booking, br.tujuan_kegiatan, br.created_at,
            r.kode_ruangan, r.nama_ruangan,
            kkg.nama_kategori_kegiatan,
            sb.kode_status, sb.nama_status,
            ur.id_ulasan, ur.rating AS ulasan_rating,
            GROUP_CONCAT(
                DISTINCT CONCAT(sw.kode_slot, ' (', TIME_FORMAT(sw.jam_mulai, '%H:%i'), '-', TIME_FORMAT(sw.jam_selesai, '%H:%i'), ')')
                ORDER BY sw.jam_mulai ASC SEPARATOR ', '
            ) AS daftar_slot,
            MAX(dbk.jalur_file) AS jalur_file,
            MAX(dbk.nama_berkas) AS nama_berkas
     FROM booking_ruangan br
     INNER JOIN ruangan r ON br.id_ruangan = r.id_ruangan
     INNER JOIN kategori_kegiatan kkg ON br.id_kategori_kegiatan = kkg.id_kategori_kegiatan
     INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
     LEFT JOIN booking_detail_slot bds ON br.id_booking = bds.id_booking
     LEFT JOIN slot_waktu sw ON bds.id_slot_waktu = sw.id_slot_waktu
     LEFT JOIN dokumen_booking dbk ON br.id_booking = dbk.id_booking
     LEFT JOIN ulasan_ruangan ur ON br.id_booking = ur.id_booking
     WHERE br.id_user = :uid
     GROUP BY br.id_booking
     ORDER BY br.tanggal_booking DESC, br.created_at DESC"
);
$stmtList->execute([':uid' => $uid]);
$bookings = $stmtList->fetchAll();

// Ambil fasilitas tambahan per booking jika ada
$fasilitasMap = [];
if (!empty($bookings)) {
    $ids = array_map(static fn(array $b): int => (int) $b['id_booking'], $bookings);
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $stmtFas = $pdo->prepare(
        "SELECT bft.id_booking, f.nama_fasilitas, bft.jumlah_pinjam
         FROM booking_fasilitas_tambahan bft
         INNER JOIN fasilitas f ON bft.id_fasilitas = f.id_fasilitas
         WHERE bft.id_booking IN ($ph)"
    );
    $stmtFas->execute($ids);
    foreach ($stmtFas->fetchAll() as $row) {
        $fasilitasMap[(int) $row['id_booking']][] = $row['nama_fasilitas'] . ' (' . $row['jumlah_pinjam'] . ')';
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Daftar Riwayat Reservasi Ruangan</h2>
            <small style="color: var(--text-muted);">Kelola pengajuan reservasi aktif, pembatalan, dan berikan ulasan setelah selesai.</small>
        </div>
        <a href="<?= e(base_url('pages/booking_form.php')) ?>" class="btn btn-primary btn-sm">+ Ajukan Reservasi Baru</a>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>No. Booking</th>
                    <th>Tanggal &amp; Slot</th>
                    <th>Ruangan</th>
                    <th>Kegiatan &amp; Fasilitas</th>
                    <th>Dokumen</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($bookings)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 32px; color: var(--text-muted);">
                            Belum ada riwayat pengajuan reservasi. <a href="<?= e(base_url('pages/matriks.php')) ?>">Cek matriks ketersediaan</a> untuk meminjam ruangan.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($bookings as $b): ?>
                        <?php
                        $bid = (int) $b['id_booking'];
                        $kodeStatus = $b['kode_status'];
                        $namaStatus = $b['nama_status'];

                        $badgeClass = 'badge-neutral';
                        if ($kodeStatus === 'APPROVED') {
                            $badgeClass = 'badge-success';
                        } elseif ($kodeStatus === 'COMPLETED') {
                            $badgeClass = 'badge-info';
                        } elseif ($kodeStatus === 'REJECTED') {
                            $badgeClass = 'badge-danger';
                        } elseif ($kodeStatus === 'DRAFT') {
                            $badgeClass = 'badge-warning';
                        }

                        $canCancel = in_array($kodeStatus, ['APPROVED', 'DRAFT'], true);
                        $isDone    = ($namaStatus === 'Selesai');
                        $hasReview = !empty($b['id_ulasan']);
                        ?>
                        <tr>
                            <td>
                                <strong><code><?= e($b['nomor_booking']) ?></code></strong>
                                <div style="font-size: 11.5px; color: var(--text-muted);"><?= e($b['nama_kategori_kegiatan']) ?></div>
                            </td>
                            <td>
                                <strong><?= e(date('d M Y', strtotime($b['tanggal_booking']))) ?></strong>
                                <div style="font-size: 12px; color: var(--text-secondary);"><?= e($b['daftar_slot'] ?: '-') ?></div>
                            </td>
                            <td>
                                <strong><?= e($b['kode_ruangan']) ?></strong>
                                <div style="font-size: 12px; color: var(--text-muted);"><?= e($b['nama_ruangan']) ?></div>
                            </td>
                            <td style="max-width: 260px;">
                                <div><?= e($b['tujuan_kegiatan']) ?></div>
                                <?php if (!empty($fasilitasMap[$bid])): ?>
                                    <div style="font-size: 11.5px; color: var(--text-secondary); margin-top: 3px;">
                                        Alat: <?= e(implode(', ', $fasilitasMap[$bid])) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $hasRealFile = !empty($b['jalur_file']) && is_file(__DIR__ . '/../' . ltrim((string) $b['jalur_file'], '/'));
                                ?>
                                <?php if ($hasRealFile): ?>
                                    <a href="<?= e(base_url($b['jalur_file'])) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">
                                        Lihat Berkas
                                    </a>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 12px;">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $badgeClass ?>"><?= e($namaStatus) ?></span>
                            </td>
                            <td>
                                <div style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                                    <?php if ($canCancel): ?>
                                        <form method="POST" action="" style="display: inline;"
                                              onsubmit="return confirm('Yakin ingin membatalkan reservasi <?= e($b['nomor_booking']) ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="id_booking" value="<?= $bid ?>">
                                            <button type="submit" class="btn btn-outline btn-sm" style="color: var(--danger-text); border-color: #fecaca;">
                                                Batalkan
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($isDone && !$hasReview): ?>
                                        <button type="button" class="btn btn-primary btn-sm btn-open-review"
                                                data-id="<?= $bid ?>"
                                                data-nomor="<?= e($b['nomor_booking']) ?>"
                                                data-ruang="<?= e($b['kode_ruangan']) ?>">
                                            Tulis Ulasan
                                        </button>
                                    <?php elseif ($hasReview): ?>
                                        <span class="badge badge-info">Diulas (<?= (int) $b['ulasan_rating'] ?>/5 &#9733;)</span>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-outline btn-sm" disabled
                                                title="Tombol ulasan hanya aktif jika status booking sudah Selesai"
                                                style="opacity: 0.5; cursor: not-allowed;">
                                            Tulis Ulasan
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

<!-- Modal Tulis Ulasan Ruangan -->
<div id="reviewModal" class="modal-backdrop" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="reviewModalTitle">
        <form method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="review">
            <input type="hidden" name="id_booking" id="reviewBookingId" value="">

            <div class="modal-header">
                <h3 class="modal-title" id="reviewModalTitle">Tulis Ulasan Ruangan</h3>
                <button type="button" class="modal-close" id="reviewCloseBtn" aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body">
                <p id="reviewSubtitle" style="margin-top: 0; color: var(--text-secondary); font-size: 13.5px;"></p>

                <div class="form-group">
                    <label for="reviewRating" class="form-label">Rating Kebersihan &amp; Kenyamanan <span class="text-req">*</span></label>
                    <select id="reviewRating" name="rating" class="form-control" required>
                        <option value="5">5 - Sangat Baik &amp; Nyaman</option>
                        <option value="4">4 - Baik</option>
                        <option value="3">3 - Cukup</option>
                        <option value="2">2 - Kurang</option>
                        <option value="1">1 - Buruk / Perlu Perbaikan</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="reviewKomentar" class="form-label">Komentar / Masukan</label>
                    <textarea id="reviewKomentar" name="komentar" class="form-control" rows="3"
                              placeholder="Tuliskan pengalaman kebersihan, AC, proyektor, atau kenyamanan ruangan..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" id="reviewCancelBtn">Batal</button>
                <button type="submit" class="btn btn-primary">Kirim Ulasan</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const modal       = document.getElementById('reviewModal');
    const elBid       = document.getElementById('reviewBookingId');
    const elSubtitle  = document.getElementById('reviewSubtitle');

    function closeModal() {
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    }

    document.querySelectorAll('.btn-open-review').forEach(function (btn) {
        btn.addEventListener('click', function () {
            elBid.value = btn.getAttribute('data-id');
            elSubtitle.textContent = 'Reservasi ' + btn.getAttribute('data-nomor') + ' — Ruangan ' + btn.getAttribute('data-ruang');
            modal.classList.add('open');
            modal.setAttribute('aria-hidden', 'false');
        });
    });

    document.getElementById('reviewCloseBtn').addEventListener('click', closeModal);
    document.getElementById('reviewCancelBtn').addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) {
        if (e.target === modal) closeModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('open')) closeModal();
    });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
