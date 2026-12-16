<?php
/**
 * File        : pages/operator_jadwal.php
 * Sistem      : MInjemPA
 * Deskripsi   : Panel Operator Akademik Prodi (dan Admin Sarpras) untuk mengelola
 *               Tahun Akademik, Mata Kuliah, Kelas Kuliah (Team Teaching), serta
 *               pemetaan Jadwal Kuliah Tetap (termasuk slot non-tatap muka 22:20 -).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role([ROLE_OPERATOR, ROLE_ADMIN]);

$pageTitle  = 'Panel Akademik & Jadwal Kuliah';
$useSidebar = true;

$pdo = getPDO();
$activeTab = $_GET['tab'] ?? 'jadwal';
if (!in_array($activeTab, ['jadwal', 'kelas', 'mk', 'ta'], true)) {
    $activeTab = 'jadwal';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan (CSRF) tidak valid.');
        header('Location: ' . base_url('pages/operator_jadwal.php?tab=' . urlencode($activeTab)));
        exit;
    }

    $action = $_POST['action'] ?? '';
    $redirectTab = $_POST['redirect_tab'] ?? 'jadwal';

    try {
        // --- A. TAHUN AKADEMIK ---
        if ($action === 'create_ta') {
            $kodeTa   = trim($_POST['kode_tahun'] ?? '');
            $semester = $_POST['semester'] ?? '';
            if ($kodeTa === '' || !in_array($semester, ['Ganjil', 'Genap'], true)) {
                set_flash('danger', 'Kode tahun dan semester wajib diisi.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO tahun_akademik (kode_tahun, semester, is_aktif) VALUES (:k, :s, 0)');
                $stmt->execute([':k' => $kodeTa, ':s' => $semester]);
                set_flash('success', 'Periode ' . $kodeTa . ' ' . $semester . ' berhasil ditambahkan.');
            }
        } elseif ($action === 'activate_ta') {
            $idTa = (int) ($_POST['id_tahun_akademik'] ?? 0);
            if ($idTa > 0) {
                $pdo->beginTransaction();
                $pdo->exec('UPDATE tahun_akademik SET is_aktif = 0');
                $stmt = $pdo->prepare('UPDATE tahun_akademik SET is_aktif = 1 WHERE id_tahun_akademik = :id');
                $stmt->execute([':id' => $idTa]);
                $pdo->commit();
                set_flash('success', 'Tahun akademik aktif berhasil diperbarui.');
            }
        }

        // --- B. MATA KULIAH ---
        elseif ($action === 'create_mk') {
            $idProdi = (int) ($_POST['id_prodi'] ?? 0);
            $kodeMk  = strtoupper(trim($_POST['kode_mk'] ?? ''));
            $namaMk  = trim($_POST['nama_mk'] ?? '');
            $sksT    = max(0, (int) ($_POST['sks_teori'] ?? 0));
            $sksP    = max(0, (int) ($_POST['sks_praktik'] ?? 0));

            if ($idProdi <= 0 || $kodeMk === '' || $namaMk === '' || ($sksT + $sksP) <= 0) {
                set_flash('danger', 'Prodi, kode MK, nama MK, dan minimal 1 SKS wajib diisi.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO mata_kuliah (id_prodi, kode_mk, nama_mk, sks_teori, sks_praktik)
                     VALUES (:p, :k, :n, :t, :pr)'
                );
                $stmt->execute([':p' => $idProdi, ':k' => $kodeMk, ':n' => $namaMk, ':t' => $sksT, ':pr' => $sksP]);
                set_flash('success', 'Mata kuliah ' . $kodeMk . ' berhasil ditambahkan.');
            }
        } elseif ($action === 'delete_mk') {
            $idMk = (int) ($_POST['id_mata_kuliah'] ?? 0);
            if ($idMk > 0) {
                $stmt = $pdo->prepare('DELETE FROM mata_kuliah WHERE id_mata_kuliah = :id');
                $stmt->execute([':id' => $idMk]);
                set_flash('success', 'Mata kuliah berhasil dihapus.');
            }
        }

        // --- C. KELAS KULIAH (TEAM TEACHING) ---
        elseif ($action === 'create_kelas') {
            $idTa   = (int) ($_POST['id_tahun_akademik'] ?? 0);
            $idMk   = (int) ($_POST['id_mata_kuliah'] ?? 0);
            $idDsn1 = (int) ($_POST['id_dosen'] ?? 0);
            $idDsn2 = isset($_POST['id_dosen_pendamping']) && $_POST['id_dosen_pendamping'] !== ''
                ? (int) $_POST['id_dosen_pendamping'] : null;
            $kodeKl = strtoupper(trim($_POST['kode_kelas'] ?? ''));
            $namaKl = trim($_POST['nama_kelas'] ?? '');

            if ($idTa <= 0 || $idMk <= 0 || $idDsn1 <= 0 || $kodeKl === '' || $namaKl === '') {
                set_flash('danger', 'Tahun akademik, mata kuliah, dosen utama, kode kelas, dan nama kelas wajib diisi.');
            } elseif ($idDsn2 !== null && $idDsn2 === $idDsn1) {
                set_flash('danger', 'Dosen pendamping tidak boleh sama dengan dosen utama.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO kelas_kuliah (id_tahun_akademik, id_mata_kuliah, id_dosen, id_dosen_pendamping, kode_kelas, nama_kelas)
                     VALUES (:ta, :mk, :d1, :d2, :kode, :nama)'
                );
                $stmt->execute([
                    ':ta'   => $idTa,
                    ':mk'   => $idMk,
                    ':d1'   => $idDsn1,
                    ':d2'   => $idDsn2,
                    ':kode' => $kodeKl,
                    ':nama' => $namaKl,
                ]);
                set_flash('success', 'Kelas kuliah ' . $namaKl . ' berhasil ditambahkan.');
            }
        } elseif ($action === 'delete_kelas') {
            $idKl = (int) ($_POST['id_kelas_kuliah'] ?? 0);
            if ($idKl > 0) {
                $stmt = $pdo->prepare('DELETE FROM kelas_kuliah WHERE id_kelas_kuliah = :id');
                $stmt->execute([':id' => $idKl]);
                set_flash('success', 'Kelas kuliah berhasil dihapus.');
            }
        }

        // --- D. JADWAL KULIAH TETAP ---
        elseif ($action === 'create_jadwal') {
            $idKelas = (int) ($_POST['id_kelas_kuliah'] ?? 0);
            $idRuang = (int) ($_POST['id_ruangan'] ?? 0);
            $idSlot  = (int) ($_POST['id_slot_waktu'] ?? 0);
            $hari    = $_POST['hari'] ?? '';
            $allowedHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

            if ($idKelas <= 0 || $idRuang <= 0 || $idSlot <= 0 || !in_array($hari, $allowedHari, true)) {
                set_flash('danger', 'Kelas, ruangan, slot waktu, dan hari wajib dipilih.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO jadwal_kuliah (id_kelas_kuliah, id_ruangan, id_slot_waktu, hari)
                     VALUES (:k, :r, :s, :h)'
                );
                $stmt->execute([':k' => $idKelas, ':r' => $idRuang, ':s' => $idSlot, ':h' => $hari]);
                set_flash('success', 'Jadwal kuliah tetap berhasil dipetakan.');
            }
        } elseif ($action === 'delete_jadwal') {
            $idJadwal = (int) ($_POST['id_jadwal'] ?? 0);
            if ($idJadwal > 0) {
                $stmt = $pdo->prepare('DELETE FROM jadwal_kuliah WHERE id_jadwal = :id');
                $stmt->execute([':id' => $idJadwal]);
                set_flash('success', 'Slot jadwal kuliah berhasil dihapus.');
            }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getCode() === '23000') {
            set_flash('danger', 'Data duplikat atau masih terhubung dengan entitas lain (bentrok ruangan/slot/hari atau kode sudah ada).');
        } else {
            error_log('Error operator_jadwal: ' . $e->getMessage());
            set_flash('danger', 'Terjadi kesalahan saat memproses data akademik.');
        }
    }

    header('Location: ' . base_url('pages/operator_jadwal.php?tab=' . urlencode($redirectTab)));
    exit;
}

// Ambil master data
$prodiList = $pdo->query('SELECT id_prodi, kode_prodi, nama_prodi, jenjang FROM program_studi ORDER BY nama_prodi ASC')->fetchAll();
$taList    = $pdo->query('SELECT * FROM tahun_akademik ORDER BY kode_tahun DESC, semester DESC')->fetchAll();
$mkList    = $pdo->query(
    'SELECT mk.*, ps.nama_prodi, ps.jenjang
     FROM mata_kuliah mk
     INNER JOIN program_studi ps ON mk.id_prodi = ps.id_prodi
     ORDER BY mk.kode_mk ASC'
)->fetchAll();
$dosenList = $pdo->query(
    'SELECT d.id_dosen, d.kode_dosen, u.nama_lengkap
     FROM dosen d
     INNER JOIN users u ON d.id_user = u.id_user
     ORDER BY u.nama_lengkap ASC'
)->fetchAll();
$kelasList = $pdo->query(
    'SELECT kk.*, ta.kode_tahun, ta.semester, ta.is_aktif,
            mk.kode_mk, mk.nama_mk,
            u1.nama_lengkap AS dosen_utama, u2.nama_lengkap AS dosen_pendamping
     FROM kelas_kuliah kk
     INNER JOIN tahun_akademik ta ON kk.id_tahun_akademik = ta.id_tahun_akademik
     INNER JOIN mata_kuliah mk ON kk.id_mata_kuliah = mk.id_mata_kuliah
     INNER JOIN dosen d1 ON kk.id_dosen = d1.id_dosen
     INNER JOIN users u1 ON d1.id_user = u1.id_user
     LEFT JOIN dosen d2 ON kk.id_dosen_pendamping = d2.id_dosen
     LEFT JOIN users u2 ON d2.id_user = u2.id_user
     ORDER BY ta.is_aktif DESC, mk.kode_mk ASC, kk.nama_kelas ASC'
)->fetchAll();
$rooms = $pdo->query('SELECT id_ruangan, kode_ruangan, nama_ruangan FROM ruangan ORDER BY kode_ruangan ASC')->fetchAll();
$slots = $pdo->query(
    "SELECT id_slot_waktu, kode_slot, TIME_FORMAT(jam_mulai, '%H:%i') AS jam_mulai,
            TIME_FORMAT(jam_selesai, '%H:%i') AS jam_selesai, is_tatap_muka
     FROM slot_waktu ORDER BY jam_mulai ASC"
)->fetchAll();
$jadwalList = $pdo->query(
    "SELECT jk.id_jadwal, jk.hari, r.kode_ruangan,
            sw.kode_slot, TIME_FORMAT(sw.jam_mulai, '%H:%i') AS jam_mulai,
            TIME_FORMAT(sw.jam_selesai, '%H:%i') AS jam_selesai, sw.is_tatap_muka,
            mk.kode_mk, mk.nama_mk, kk.nama_kelas,
            u1.nama_lengkap AS dosen_utama, u2.nama_lengkap AS dosen_pendamping,
            ta.kode_tahun, ta.semester, ta.is_aktif
     FROM jadwal_kuliah jk
     INNER JOIN kelas_kuliah kk ON jk.id_kelas_kuliah = kk.id_kelas_kuliah
     INNER JOIN tahun_akademik ta ON kk.id_tahun_akademik = ta.id_tahun_akademik
     INNER JOIN mata_kuliah mk ON kk.id_mata_kuliah = mk.id_mata_kuliah
     INNER JOIN dosen d1 ON kk.id_dosen = d1.id_dosen
     INNER JOIN users u1 ON d1.id_user = u1.id_user
     LEFT JOIN dosen d2 ON kk.id_dosen_pendamping = d2.id_dosen
     LEFT JOIN users u2 ON d2.id_user = u2.id_user
     INNER JOIN ruangan r ON jk.id_ruangan = r.id_ruangan
     INNER JOIN slot_waktu sw ON jk.id_slot_waktu = sw.id_slot_waktu
     ORDER BY FIELD(jk.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'), sw.jam_mulai ASC, r.kode_ruangan ASC"
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="tab-nav">
    <a href="?tab=jadwal" class="tab-link <?= $activeTab === 'jadwal' ? 'active' : '' ?>">Pemetaan Jadwal Kuliah</a>
    <a href="?tab=kelas" class="tab-link <?= $activeTab === 'kelas' ? 'active' : '' ?>">Kelas Kuliah (Team Teaching)</a>
    <a href="?tab=mk" class="tab-link <?= $activeTab === 'mk' ? 'active' : '' ?>">Master Mata Kuliah</a>
    <a href="?tab=ta" class="tab-link <?= $activeTab === 'ta' ? 'active' : '' ?>">Periode Tahun Akademik</a>
</div>

<?php if ($activeTab === 'jadwal'): ?>
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Tambah Pemetaan Jadwal Kuliah Tetap</h2>
                <small style="color: var(--text-muted);">Mendukung slot reguler tatap muka maupun slot non-tatap muka (22:20 -).</small>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="?tab=jadwal" class="matriks-filters">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_jadwal">
                <input type="hidden" name="redirect_tab" value="jadwal">

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="jKelas" class="form-label">Kelas Kuliah</label>
                    <select id="jKelas" name="id_kelas_kuliah" class="form-control" required>
                        <option value="">-- Pilih Kelas --</option>
                        <?php foreach ($kelasList as $kl): ?>
                            <option value="<?= (int) $kl['id_kelas_kuliah'] ?>">
                                <?= e($kl['kode_mk'] . ' ' . $kl['nama_kelas'] . ' (' . $kl['kode_tahun'] . ' ' . $kl['semester'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="jRuang" class="form-label">Ruangan</label>
                    <select id="jRuang" name="id_ruangan" class="form-control" required>
                        <option value="">-- Pilih Ruangan --</option>
                        <?php foreach ($rooms as $r): ?>
                            <option value="<?= (int) $r['id_ruangan'] ?>"><?= e($r['kode_ruangan'] . ' — ' . $r['nama_ruangan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="jHari" class="form-label">Hari</label>
                    <select id="jHari" name="hari" class="form-control" required>
                        <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $h): ?>
                            <option value="<?= $h ?>"><?= $h ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="jSlot" class="form-label">Slot Waktu</label>
                    <select id="jSlot" name="id_slot_waktu" class="form-control" required>
                        <?php foreach ($slots as $s): ?>
                            <option value="<?= (int) $s['id_slot_waktu'] ?>">
                                <?= e($s['kode_slot'] . ' (' . $s['jam_mulai'] . ' - ' . ($s['jam_selesai'] ?: 'Selesai') . ')' . ((int) $s['is_tatap_muka'] === 0 ? ' [Non-Tatap Muka]' : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary">Petakan Jadwal</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Daftar Jadwal Kuliah Terpetakan</h3>
            <span class="badge badge-neutral"><?= count($jadwalList) ?> jadwal</span>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Hari &amp; Slot</th>
                        <th>Ruangan</th>
                        <th>Mata Kuliah &amp; Kelas</th>
                        <th>Dosen Pengampu</th>
                        <th>Periode</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jadwalList as $j): ?>
                        <tr>
                            <td>
                                <strong><?= e($j['hari']) ?></strong>
                                <div style="font-size: 12px; color: var(--text-secondary);">
                                    <code><?= e($j['kode_slot']) ?></code> <?= e($j['jam_mulai']) ?> - <?= e($j['jam_selesai'] ?: '') ?>
                                    <?php if ((int) $j['is_tatap_muka'] === 0): ?>
                                        <span class="badge badge-neutral">Non-TM</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><strong><?= e($j['kode_ruangan']) ?></strong></td>
                            <td>
                                <strong><?= e($j['kode_mk']) ?></strong> &mdash; <?= e($j['nama_mk']) ?>
                                <div style="font-size: 12px; color: var(--text-muted);">Kelas: <?= e($j['nama_kelas']) ?></div>
                            </td>
                            <td>
                                <?= e($j['dosen_utama']) ?>
                                <?php if (!empty($j['dosen_pendamping'])): ?>
                                    <div style="font-size: 11.5px; color: var(--text-secondary);">+ <?= e($j['dosen_pendamping']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($j['kode_tahun'] . ' ' . $j['semester']) ?>
                                <?= (int) $j['is_aktif'] === 1 ? '<span class="badge badge-success">Aktif</span>' : '' ?>
                            </td>
                            <td>
                                <form method="POST" action="?tab=jadwal" style="display: inline;" onsubmit="return confirm('Hapus jadwal ini?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_jadwal">
                                    <input type="hidden" name="redirect_tab" value="jadwal">
                                    <input type="hidden" name="id_jadwal" value="<?= (int) $j['id_jadwal'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm" style="color: var(--danger-text);">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'kelas'): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Tambah Kelas Kuliah (Mendukung Team Teaching)</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="?tab=kelas">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_kelas">
                <input type="hidden" name="redirect_tab" value="kelas">

                <div class="form-row">
                    <div class="form-group">
                        <label for="kTa" class="form-label">Tahun Akademik</label>
                        <select id="kTa" name="id_tahun_akademik" class="form-control" required>
                            <?php foreach ($taList as $ta): ?>
                                <option value="<?= (int) $ta['id_tahun_akademik'] ?>" <?= (int) $ta['is_aktif'] === 1 ? 'selected' : '' ?>>
                                    <?= e($ta['kode_tahun'] . ' ' . $ta['semester'] . ((int) $ta['is_aktif'] === 1 ? ' (Aktif)' : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="kMk" class="form-label">Mata Kuliah</label>
                        <select id="kMk" name="id_mata_kuliah" class="form-control" required>
                            <?php foreach ($mkList as $mk): ?>
                                <option value="<?= (int) $mk['id_mata_kuliah'] ?>"><?= e($mk['kode_mk'] . ' — ' . $mk['nama_mk']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="kKode" class="form-label">Kode Kelas</label>
                        <input type="text" id="kKode" name="kode_kelas" class="form-control" maxlength="30" placeholder="Contoh: 2610001299" required>
                    </div>
                    <div class="form-group">
                        <label for="kNama" class="form-label">Nama Kelas</label>
                        <input type="text" id="kNama" name="nama_kelas" class="form-control" maxlength="50" placeholder="Contoh: ILKOM-3C" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="kD1" class="form-label">Dosen Utama</label>
                        <select id="kD1" name="id_dosen" class="form-control" required>
                            <?php foreach ($dosenList as $d): ?>
                                <option value="<?= (int) $d['id_dosen'] ?>"><?= e($d['nama_lengkap'] . ' (' . $d['kode_dosen'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="kD2" class="form-label">Dosen Pendamping (Opsional / Team Teaching)</label>
                        <select id="kD2" name="id_dosen_pendamping" class="form-control">
                            <option value="">-- Tidak Ada --</option>
                            <?php foreach ($dosenList as $d): ?>
                                <option value="<?= (int) $d['id_dosen'] ?>"><?= e($d['nama_lengkap'] . ' (' . $d['kode_dosen'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Simpan Kelas Kuliah</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Daftar Kelas Kuliah</h3></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Kode &amp; Nama Kelas</th>
                        <th>Mata Kuliah</th>
                        <th>Dosen Utama &amp; Pendamping</th>
                        <th>Periode</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kelasList as $kl): ?>
                        <tr>
                            <td><code><?= e($kl['kode_kelas']) ?></code><br><strong><?= e($kl['nama_kelas']) ?></strong></td>
                            <td><?= e($kl['kode_mk'] . ' — ' . $kl['nama_mk']) ?></td>
                            <td>
                                <?= e($kl['dosen_utama']) ?>
                                <?php if (!empty($kl['dosen_pendamping'])): ?>
                                    <div style="font-size: 12px; color: var(--text-secondary);">Pendamping: <?= e($kl['dosen_pendamping']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($kl['kode_tahun'] . ' ' . $kl['semester']) ?></td>
                            <td>
                                <form method="POST" action="?tab=kelas" style="display: inline;" onsubmit="return confirm('Hapus kelas kuliah ini?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_kelas">
                                    <input type="hidden" name="redirect_tab" value="kelas">
                                    <input type="hidden" name="id_kelas_kuliah" value="<?= (int) $kl['id_kelas_kuliah'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm" style="color: var(--danger-text);">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'mk'): ?>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Tambah Mata Kuliah</h2></div>
        <div class="card-body">
            <form method="POST" action="?tab=mk" class="matriks-filters">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_mk">
                <input type="hidden" name="redirect_tab" value="mk">

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="mProdi" class="form-label">Program Studi</label>
                    <select id="mProdi" name="id_prodi" class="form-control" required>
                        <?php foreach ($prodiList as $p): ?>
                            <option value="<?= (int) $p['id_prodi'] ?>"><?= e($p['jenjang'] . ' ' . $p['nama_prodi']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="mKode" class="form-label">Kode MK</label>
                    <input type="text" id="mKode" name="kode_mk" class="form-control" maxlength="20" placeholder="IK401" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="mNama" class="form-label">Nama Mata Kuliah</label>
                    <input type="text" id="mNama" name="nama_mk" class="form-control" maxlength="150" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="mSksT" class="form-label">SKS Teori</label>
                    <input type="number" id="mSksT" name="sks_teori" class="form-control" min="0" value="2" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="mSksP" class="form-label">SKS Praktik</label>
                    <input type="number" id="mSksP" name="sks_praktik" class="form-control" min="0" value="1" required>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">Tambah MK</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Daftar Mata Kuliah</h3></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Mata Kuliah</th>
                        <th>Program Studi</th>
                        <th>SKS (T / P)</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mkList as $mk): ?>
                        <tr>
                            <td><code><?= e($mk['kode_mk']) ?></code></td>
                            <td><strong><?= e($mk['nama_mk']) ?></strong></td>
                            <td><?= e($mk['jenjang'] . ' ' . $mk['nama_prodi']) ?></td>
                            <td><?= (int) $mk['sks_teori'] ?>T / <?= (int) $mk['sks_praktik'] ?>P</td>
                            <td>
                                <form method="POST" action="?tab=mk" style="display: inline;" onsubmit="return confirm('Hapus mata kuliah ini?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_mk">
                                    <input type="hidden" name="redirect_tab" value="mk">
                                    <input type="hidden" name="id_mata_kuliah" value="<?= (int) $mk['id_mata_kuliah'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm" style="color: var(--danger-text);">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Tambah Periode Tahun Akademik</h2></div>
        <div class="card-body">
            <form method="POST" action="?tab=ta" class="matriks-filters">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_ta">
                <input type="hidden" name="redirect_tab" value="ta">

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="taKode" class="form-label">Tahun Akademik</label>
                    <input type="text" id="taKode" name="kode_tahun" class="form-control" placeholder="Contoh: 2026/2027" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="taSem" class="form-label">Semester</label>
                    <select id="taSem" name="semester" class="form-control" required>
                        <option value="Ganjil">Ganjil</option>
                        <option value="Genap">Genap</option>
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">Tambah Periode</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Daftar Tahun Akademik</h3></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Tahun Akademik</th>
                        <th>Semester</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($taList as $ta): ?>
                        <tr>
                            <td><strong><?= e($ta['kode_tahun']) ?></strong></td>
                            <td><?= e($ta['semester']) ?></td>
                            <td>
                                <?= (int) $ta['is_aktif'] === 1
                                    ? '<span class="badge badge-success">Aktif</span>'
                                    : '<span class="badge badge-neutral">Non-Aktif</span>' ?>
                            </td>
                            <td>
                                <?php if ((int) $ta['is_aktif'] === 0): ?>
                                    <form method="POST" action="?tab=ta" style="display: inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="activate_ta">
                                        <input type="hidden" name="redirect_tab" value="ta">
                                        <input type="hidden" name="id_tahun_akademik" value="<?= (int) $ta['id_tahun_akademik'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm">Set Aktif</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
