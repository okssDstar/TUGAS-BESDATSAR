<?php
/**
 * File        : pages/lapor_kerusakan.php
 * Sistem      : MInjemPA
 * Deskripsi   : Form pelaporan kerusakan fasilitas ruangan oleh Mahasiswa, Dosen,
 *               maupun Admin Sarpras, beserta daftar riwayat tiket pelapor.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role([ROLE_MAHASISWA, ROLE_DOSEN, ROLE_ADMIN]);

$pageTitle  = 'Lapor Kerusakan Fasilitas';
$useSidebar = true;

$pdo  = getPDO();
$user = current_user();
$uid  = (int) $user['id_user'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan (CSRF) tidak valid. Silakan coba lagi.');
        header('Location: ' . base_url('pages/lapor_kerusakan.php'));
        exit;
    }

    $idRuangan   = (int) ($_POST['id_ruangan'] ?? 0);
    $idFasilitas = isset($_POST['id_fasilitas']) && $_POST['id_fasilitas'] !== '' ? (int) $_POST['id_fasilitas'] : null;
    $judul       = trim($_POST['judul_laporan'] ?? '');
    $urgensi     = $_POST['tingkat_urgensi'] ?? 'Sedang';
    $deskripsi   = trim($_POST['deskripsi'] ?? '');

    $allowedUrgensi = ['Rendah', 'Sedang', 'Tinggi', 'Darurat'];
    if ($idRuangan <= 0 || $judul === '' || $deskripsi === '' || !in_array($urgensi, $allowedUrgensi, true)) {
        set_flash('danger', 'Ruangan, judul laporan, tingkat urgensi, dan deskripsi kerusakan wajib diisi.');
        header('Location: ' . base_url('pages/lapor_kerusakan.php'));
        exit;
    }

    try {
        $stmtIns = $pdo->prepare(
            "INSERT INTO laporan_kerusakan (id_ruangan, id_fasilitas, id_pelapor, judul_laporan, deskripsi, tingkat_urgensi, status_laporan)
             VALUES (:rid, :fid, :uid, :judul, :desk, :urg, 'Menunggu')"
        );
        $stmtIns->execute([
            ':rid'   => $idRuangan,
            ':fid'   => $idFasilitas,
            ':uid'   => $uid,
            ':judul' => $judul,
            ':desk'  => $deskripsi,
            ':urg'   => $urgensi,
        ]);

        set_flash('success', 'Laporan kerusakan berhasil dikirim dan masuk antrean penanganan Sarpras.');
    } catch (Throwable $e) {
        error_log('Error lapor_kerusakan: ' . $e->getMessage());
        set_flash('danger', 'Gagal mengirim laporan kerusakan.');
    }

    header('Location: ' . base_url('pages/lapor_kerusakan.php'));
    exit;
}

$rooms = $pdo->query(
    'SELECT r.id_ruangan, r.kode_ruangan, r.nama_ruangan, g.kode_gedung, g.nama_gedung
     FROM ruangan r
     INNER JOIN lantai l ON r.id_lantai = l.id_lantai
     INNER JOIN gedung g ON l.id_gedung = g.id_gedung
     ORDER BY g.kode_gedung ASC, r.kode_ruangan ASC'
)->fetchAll();

$fasilitasList = $pdo->query(
    'SELECT id_fasilitas, kode_fasilitas, nama_fasilitas, tipe_inventaris
     FROM fasilitas
     ORDER BY nama_fasilitas ASC'
)->fetchAll();

$stmtMy = $pdo->prepare(
    'SELECT lk.*, r.kode_ruangan, f.nama_fasilitas
     FROM laporan_kerusakan lk
     INNER JOIN ruangan r ON lk.id_ruangan = r.id_ruangan
     LEFT JOIN fasilitas f ON lk.id_fasilitas = f.id_fasilitas
     WHERE lk.id_pelapor = :uid
     ORDER BY lk.waktu_lapor DESC'
);
$stmtMy->execute([':uid' => $uid]);
$myReports = $stmtMy->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Buat Tiket Laporan Kerusakan</h2>
            <small style="color: var(--text-muted);">Laporkan gangguan AC, proyektor, listrik, atau sarana ruangan agar segera ditangani teknisi Sarpras.</small>
        </div>
    </div>
    <div class="card-body">
        <form method="POST" action="">
            <?= csrf_field() ?>

            <div class="form-row">
                <div class="form-group">
                    <label for="id_ruangan" class="form-label">Ruangan <span class="text-req">*</span></label>
                    <select id="id_ruangan" name="id_ruangan" class="form-control" required>
                        <option value="">-- Pilih Ruangan --</option>
                        <?php foreach ($rooms as $r): ?>
                            <option value="<?= (int) $r['id_ruangan'] ?>">
                                <?= e($r['kode_ruangan'] . ' — ' . $r['nama_ruangan'] . ' (' . format_nama_gedung((string) $r['nama_gedung'], (string) $r['kode_gedung']) . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="id_fasilitas" class="form-label">Fasilitas Terkait (Opsional)</label>
                    <select id="id_fasilitas" name="id_fasilitas" class="form-control">
                        <option value="">-- Umum / Lainnya --</option>
                        <?php foreach ($fasilitasList as $f): ?>
                            <option value="<?= (int) $f['id_fasilitas'] ?>">
                                <?= e($f['nama_fasilitas'] . ' (' . $f['tipe_inventaris'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="judul_laporan" class="form-label">Judul Singkat Gangguan <span class="text-req">*</span></label>
                    <input type="text" id="judul_laporan" name="judul_laporan" class="form-control" maxlength="150"
                           placeholder="Contoh: Proyektor Infocus tidak menampilkan gambar" required>
                </div>

                <div class="form-group">
                    <label for="tingkat_urgensi" class="form-label">Tingkat Urgensi <span class="text-req">*</span></label>
                    <select id="tingkat_urgensi" name="tingkat_urgensi" class="form-control" required>
                        <option value="Rendah">Rendah</option>
                        <option value="Sedang" selected>Sedang</option>
                        <option value="Tinggi">Tinggi</option>
                        <option value="Darurat">Darurat</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="deskripsi" class="form-label">Deskripsi Detail Kerusakan <span class="text-req">*</span></label>
                <textarea id="deskripsi" name="deskripsi" class="form-control" rows="3"
                          placeholder="Jelaskan kondisi gangguan yang ditemukan agar teknisi mudah mendiagnosis..." required></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end;">
                <button type="submit" class="btn btn-primary">Kirim Laporan Kerusakan</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Riwayat Laporan Saya</h3>
        <span class="badge badge-neutral"><?= count($myReports) ?> tiket</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu Lapor</th>
                    <th>Ruangan</th>
                    <th>Judul &amp; Fasilitas</th>
                    <th>Urgensi</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($myReports)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 28px; color: var(--text-muted);">
                            Anda belum pernah mengirimkan laporan kerusakan.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($myReports as $rep): ?>
                        <?php
                        $stBadge = 'badge-warning';
                        if ($rep['status_laporan'] === 'Proses') {
                            $stBadge = 'badge-info';
                        } elseif ($rep['status_laporan'] === 'Selesai') {
                            $stBadge = 'badge-success';
                        }

                        $urgBadge = 'badge-neutral';
                        if ($rep['tingkat_urgensi'] === 'Tinggi') {
                            $urgBadge = 'badge-warning';
                        } elseif ($rep['tingkat_urgensi'] === 'Darurat') {
                            $urgBadge = 'badge-danger';
                        }
                        ?>
                        <tr>
                            <td style="white-space: nowrap;"><?= e(date('d M Y H:i', strtotime($rep['waktu_lapor']))) ?></td>
                            <td><strong><?= e($rep['kode_ruangan']) ?></strong></td>
                            <td>
                                <strong><?= e($rep['judul_laporan']) ?></strong>
                                <div style="font-size: 12px; color: var(--text-secondary);">
                                    <?= e($rep['nama_fasilitas'] ?? 'Umum / Sarana Ruangan') ?>
                                </div>
                            </td>
                            <td><span class="badge <?= $urgBadge ?>"><?= e($rep['tingkat_urgensi']) ?></span></td>
                            <td><span class="badge <?= $stBadge ?>"><?= e($rep['status_laporan']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
