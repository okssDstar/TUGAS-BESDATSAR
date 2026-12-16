<?php
/**
 * File        : pages/login.php
 * Sistem      : MInjemPA
 * Deskripsi   : Halaman autentikasi pengguna multi-role menggunakan email atau
 *               NIM/NIP dengan verifikasi password_verify() dan proteksi CSRF.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

// Jika sudah login, langsung arahkan ke dasbor
if (is_logged_in()) {
    header('Location: ' . base_url('pages/dashboard.php'));
    exit;
}

$pageTitle  = 'Masuk ke Sistem';
$useSidebar = false;
$error      = '';
$identitas  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identitas = trim($_POST['identitas'] ?? '');
    $password  = $_POST['password'] ?? '';
    $csrf      = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($csrf)) {
        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } elseif ($identitas === '' || $password === '') {
        $error = 'Email/NIM/NIP dan kata sandi wajib diisi.';
    } else {
        $pdo  = getPDO();
        $stmt = $pdo->prepare(
            'SELECT u.id_user, u.id_role, r.nama_role, u.nama_lengkap, u.nomor_induk,
                    u.email, u.password_hash, u.is_aktif
             FROM users u
             INNER JOIN roles r ON u.id_role = r.id_role
             WHERE (u.email = :identitas_email OR u.nomor_induk = :identitas_induk)
             LIMIT 1'
        );
        $stmt->execute([
            ':identitas_email' => $identitas,
            ':identitas_induk' => $identitas,
        ]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Kombinasi Email/NIM/NIP atau kata sandi tidak sesuai.';
        } elseif ((int) $user['is_aktif'] !== 1) {
            $error = 'Akun Anda sedang dinonaktifkan. Hubungi Admin Sarpras FPMIPA.';
        } else {
            // Regenerasi ID sesi untuk mencegah session fixation
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id_user'      => (int) $user['id_user'],
                'id_role'      => (int) $user['id_role'],
                'nama_role'    => $user['nama_role'],
                'nama_lengkap' => $user['nama_lengkap'],
                'nomor_induk'  => $user['nomor_induk'],
                'email'        => $user['email'],
            ];

            set_flash('success', 'Selamat datang kembali, ' . $user['nama_lengkap'] . '.');
            header('Location: ' . base_url('pages/dashboard.php'));
            exit;
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrapper">
    <div class="card">
        <div class="card-header auth-card-header">
            <img src="<?= e(base_url('assets/img/' . rawurlencode('FPMIPA bitu.jpg'))) ?>" alt="Logo MInjemPA" class="auth-logo-img">
            <div>
                <h2 class="card-title">Masuk ke MInjemPA</h2>
                <small style="color: var(--text-muted);">Sistem Reservasi Ruangan FPMIPA UPI</small>
            </div>
        </div>
        <div class="card-body">
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="identitas" class="form-label">Email atau NIM / NIP</label>
                    <input type="text" id="identitas" name="identitas" class="form-control"
                           placeholder="contoh: daffa.ziyad@upi.edu atau 2508022"
                           value="<?= e($identitas) ?>" required autofocus>
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">Kata Sandi</label>
                    <input type="password" id="password" name="password" class="form-control"
                           placeholder="Masukkan kata sandi" required>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 6px;">
                    Masuk ke Dasbor
                </button>
            </form>

            <p style="margin: 16px 0 0; text-align: center; color: var(--text-secondary); font-size: 13px;">
                Belum memiliki akun? <a href="<?= e(base_url('pages/register.php')) ?>">Daftar sebagai Mahasiswa / Dosen</a>
            </p>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
