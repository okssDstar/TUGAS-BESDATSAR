<?php
/**
 * File        : pages/register.php
 * Sistem      : MInjemPA
 * Deskripsi   : Halaman pendaftaran akun mandiri untuk Mahasiswa/Ormawa dan Dosen.
 *               Menyimpan data ke tabel `users` dan tabel profil (`mahasiswa` atau
 *               `dosen`) secara atomik menggunakan transaksi PDO.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    header('Location: ' . base_url('pages/dashboard.php'));
    exit;
}

$pageTitle  = 'Pendaftaran Akun';
$useSidebar = false;
$pdo        = getPDO();

// Ambil daftar program studi FPMIPA untuk dropdown
$prodiList = $pdo->query(
    'SELECT id_prodi, kode_prodi, nama_prodi, jenjang FROM program_studi ORDER BY jenjang ASC, nama_prodi ASC'
)->fetchAll();

$error = '';
$form  = [
    'tipe_akun'     => $_POST['tipe_akun'] ?? 'Mahasiswa/Ormawa',
    'nama_lengkap'  => trim($_POST['nama_lengkap'] ?? ''),
    'nomor_induk'   => trim($_POST['nomor_induk'] ?? ''),
    'email'         => trim($_POST['email'] ?? ''),
    'nomor_telepon' => trim($_POST['nomor_telepon'] ?? ''),
    'id_prodi'      => (int) ($_POST['id_prodi'] ?? 0),
    'angkatan'      => (int) ($_POST['angkatan'] ?? date('Y')),
    'nidn'          => trim($_POST['nidn'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password        = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';
    $csrf            = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($csrf)) {
        $error = 'Token keamanan tidak valid. Silakan coba lagi.';
    } elseif (!in_array($form['tipe_akun'], [ROLE_MAHASISWA, ROLE_DOSEN], true)) {
        $error = 'Jenis akun yang dipilih tidak valid.';
    } elseif ($form['nama_lengkap'] === '' || $form['nomor_induk'] === '' || $form['email'] === '' || $form['id_prodi'] <= 0) {
        $error = 'Seluruh kolom wajib bertanda bintang harus diisi.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Format alamat email tidak valid.';
    } elseif (strlen($password) < 6) {
        $error = 'Kata sandi minimal terdiri dari 6 karakter.';
    } elseif ($password !== $passwordConfirm) {
        $error = 'Konfirmasi kata sandi tidak cocok.';
    } else {
        // Cek duplikasi email atau nomor induk
        $cek = $pdo->prepare('SELECT id_user FROM users WHERE email = :email OR nomor_induk = :induk LIMIT 1');
        $cek->execute([
            ':email' => $form['email'],
            ':induk' => $form['nomor_induk'],
        ]);

        if ($cek->fetch()) {
            $error = 'Email atau NIM/NIP sudah terdaftar pada sistem.';
        } else {
            // Ambil id_role sesuai pilihan tipe akun
            $stmtRole = $pdo->prepare('SELECT id_role FROM roles WHERE nama_role = :role LIMIT 1');
            $stmtRole->execute([':role' => $form['tipe_akun']]);
            $roleRow = $stmtRole->fetch();

            if (!$roleRow) {
                $error = 'Konfigurasi role pada basis data tidak ditemukan.';
            } else {
                try {
                    $pdo->beginTransaction();

                    // 1. Insert ke tabel users
                    $stmtUser = $pdo->prepare(
                        'INSERT INTO users (id_role, nama_lengkap, nomor_induk, email, password_hash, nomor_telepon, is_aktif)
                         VALUES (:id_role, :nama, :induk, :email, :hash, :telp, 1)'
                    );
                    $stmtUser->execute([
                        ':id_role' => (int) $roleRow['id_role'],
                        ':nama'    => $form['nama_lengkap'],
                        ':induk'   => $form['nomor_induk'],
                        ':email'   => $form['email'],
                        ':hash'    => password_hash($password, PASSWORD_BCRYPT),
                        ':telp'    => $form['nomor_telepon'] !== '' ? $form['nomor_telepon'] : null,
                    ]);
                    $newUserId = (int) $pdo->lastInsertId();

                    // 2. Insert ke tabel profil spesifik (mahasiswa atau dosen)
                    if ($form['tipe_akun'] === ROLE_MAHASISWA) {
                        $stmtMhs = $pdo->prepare(
                            'INSERT INTO mahasiswa (id_user, id_prodi, angkatan, status_akademik)
                             VALUES (:id_user, :id_prodi, :angkatan, :status)'
                        );
                        $stmtMhs->execute([
                            ':id_user'  => $newUserId,
                            ':id_prodi' => $form['id_prodi'],
                            ':angkatan' => $form['angkatan'],
                            ':status'   => 'Aktif',
                        ]);
                    } else {
                        $kodeDosen = 'DSN-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $form['nomor_induk']), -6));
                        $stmtDsn = $pdo->prepare(
                            'INSERT INTO dosen (id_user, id_prodi, kode_dosen, nidn, status_ikatan)
                             VALUES (:id_user, :id_prodi, :kode_dosen, :nidn, :status)'
                        );
                        $stmtDsn->execute([
                            ':id_user'    => $newUserId,
                            ':id_prodi'   => $form['id_prodi'],
                            ':kode_dosen' => $kodeDosen,
                            ':nidn'       => $form['nidn'] !== '' ? $form['nidn'] : null,
                            ':status'     => 'Tetap',
                        ]);
                    }

                    $pdo->commit();
                    set_flash('success', 'Pendaftaran berhasil! Silakan masuk menggunakan akun baru Anda.');
                    header('Location: ' . base_url('pages/login.php'));
                    exit;
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Register Error: ' . $e->getMessage());
                    $error = 'Terjadi kesalahan saat menyimpan data pendaftaran.';
                }
            }
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrapper wide">
    <div class="card">
        <div class="card-header auth-card-header">
            <img src="<?= e(base_url('assets/img/' . rawurlencode('FPMIPA bitu.jpg'))) ?>" alt="Logo MInjemPA" class="auth-logo-img">
            <div>
                <h2 class="card-title">Pendaftaran Akun MInjemPA</h2>
                <small style="color: var(--text-muted);">Civitas Akademika FPMIPA UPI</small>
            </div>
        </div>
        <div class="card-body">
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <?= csrf_field() ?>

                <div class="form-row">
                    <div class="form-group">
                        <label for="tipe_akun" class="form-label">Peran Akun *</label>
                        <select id="tipe_akun" name="tipe_akun" class="form-control" onchange="toggleRoleFields()">
                            <option value="Mahasiswa/Ormawa" <?= $form['tipe_akun'] === 'Mahasiswa/Ormawa' ? 'selected' : '' ?>>Mahasiswa / Ormawa</option>
                            <option value="Dosen" <?= $form['tipe_akun'] === 'Dosen' ? 'selected' : '' ?>>Dosen</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="id_prodi" class="form-label">Program Studi *</label>
                        <select id="id_prodi" name="id_prodi" class="form-control" required>
                            <option value="">-- Pilih Program Studi --</option>
                            <?php foreach ($prodiList as $p): ?>
                                <option value="<?= (int) $p['id_prodi'] ?>" <?= $form['id_prodi'] === (int) $p['id_prodi'] ? 'selected' : '' ?>>
                                    [<?= e($p['jenjang']) ?>] <?= e($p['nama_prodi']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="nama_lengkap" class="form-label">Nama Lengkap *</label>
                    <input type="text" id="nama_lengkap" name="nama_lengkap" class="form-control"
                           value="<?= e($form['nama_lengkap']) ?>" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="nomor_induk" class="form-label">NIM / NIP *</label>
                        <input type="text" id="nomor_induk" name="nomor_induk" class="form-control"
                               value="<?= e($form['nomor_induk']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="nomor_telepon" class="form-label">Nomor Telepon / WA</label>
                        <input type="text" id="nomor_telepon" name="nomor_telepon" class="form-control"
                               value="<?= e($form['nomor_telepon']) ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="email" class="form-label">Email Aktif *</label>
                        <input type="email" id="email" name="email" class="form-control"
                               placeholder="nama@upi.edu" value="<?= e($form['email']) ?>" required>
                    </div>
                    <div class="form-group" id="group-angkatan">
                        <label for="angkatan" class="form-label">Tahun Angkatan</label>
                        <input type="number" id="angkatan" name="angkatan" class="form-control"
                               min="2015" max="2035" value="<?= (int) $form['angkatan'] ?>">
                    </div>
                    <div class="form-group" id="group-nidn" style="display: none;">
                        <label for="nidn" class="form-label">NIDN (Opsional)</label>
                        <input type="text" id="nidn" name="nidn" class="form-control"
                               value="<?= e($form['nidn']) ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password" class="form-label">Kata Sandi *</label>
                        <input type="password" id="password" name="password" class="form-control"
                               placeholder="Minimal 6 karakter" required>
                    </div>
                    <div class="form-group">
                        <label for="password_confirm" class="form-label">Konfirmasi Kata Sandi *</label>
                        <input type="password" id="password_confirm" name="password_confirm" class="form-control"
                               placeholder="Ulangi kata sandi" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 6px;">
                    Daftarkan Akun
                </button>
            </form>

            <p style="margin: 16px 0 0; text-align: center; color: var(--text-secondary); font-size: 13px;">
                Sudah punya akun? <a href="<?= e(base_url('pages/login.php')) ?>">Masuk di sini</a>
            </p>
        </div>
    </div>
</div>

<script>
function toggleRoleFields() {
    var tipe = document.getElementById('tipe_akun').value;
    document.getElementById('group-angkatan').style.display = (tipe === 'Mahasiswa/Ormawa') ? 'block' : 'none';
    document.getElementById('group-nidn').style.display     = (tipe === 'Dosen') ? 'block' : 'none';
}
toggleRoleFields();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
