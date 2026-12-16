<?php
/**
 * File        : pages/admin_ruangan.php
 * Sistem      : MInjemPA
 * Deskripsi   : CRUD Master Ruangan, perubahan status fisik ruangan
 *               (Tersedia / Maintenance / Ditutup), dan pengelolaan
 *               inventaris fasilitas tetap per ruangan.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role([ROLE_ADMIN]);

$pageTitle  = 'Master Ruangan & Inventaris';
$useSidebar = true;

$pdo = getPDO();

// Proses aksi POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan (CSRF) tidak valid.');
        header('Location: ' . base_url('pages/admin_ruangan.php'));
        exit;
    }

    $action = $_POST['action'] ?? '';

    // 1. Ubah Status Fisik Cepat
    if ($action === 'update_status') {
        $idRuangan = (int) ($_POST['id_ruangan'] ?? 0);
        $idStatus  = (int) ($_POST['id_status_ruangan'] ?? 0);

        if ($idRuangan > 0 && $idStatus > 0) {
            try {
                $stmt = $pdo->prepare('UPDATE ruangan SET id_status_ruangan = :sid WHERE id_ruangan = :rid');
                $stmt->execute([':sid' => $idStatus, ':rid' => $idRuangan]);
                set_flash('success', 'Status fisik ruangan berhasil diperbarui.');
            } catch (Throwable $e) {
                error_log('Error update_status ruangan: ' . $e->getMessage());
                set_flash('danger', 'Gagal memperbarui status fisik ruangan.');
            }
        }
        header('Location: ' . base_url('pages/admin_ruangan.php'));
        exit;
    }

    // 2. Tambah Ruangan Baru
    if ($action === 'create_room') {
        $kode     = strtoupper(trim($_POST['kode_ruangan'] ?? ''));
        $nama     = trim($_POST['nama_ruangan'] ?? '');
        $idLantai = (int) ($_POST['id_lantai'] ?? 0);
        $idKat    = (int) ($_POST['id_kategori_ruangan'] ?? 0);
        $idStat   = (int) ($_POST['id_status_ruangan'] ?? 0);
        $kap      = (int) ($_POST['kapasitas'] ?? 0);

        if ($kode === '' || $nama === '' || $idLantai <= 0 || $idKat <= 0 || $idStat <= 0 || $kap <= 0) {
            set_flash('danger', 'Seluruh kolom master ruangan wajib diisi dengan nilai valid.');
            header('Location: ' . base_url('pages/admin_ruangan.php'));
            exit;
        }

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO ruangan (id_lantai, id_kategori_ruangan, id_status_ruangan, kode_ruangan, nama_ruangan, kapasitas)
                 VALUES (:lan, :kat, :stat, :kode, :nama, :kap)'
            );
            $stmt->execute([
                ':lan'  => $idLantai,
                ':kat'  => $idKat,
                ':stat' => $idStat,
                ':kode' => $kode,
                ':nama' => $nama,
                ':kap'  => $kap,
            ]);
            set_flash('success', 'Ruangan ' . $kode . ' berhasil ditambahkan.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                set_flash('danger', 'Kode ruangan "' . $kode . '" sudah terdaftar.');
            } else {
                error_log('Error create_room: ' . $e->getMessage());
                set_flash('danger', 'Gagal menambahkan ruangan baru.');
            }
        }
        header('Location: ' . base_url('pages/admin_ruangan.php'));
        exit;
    }

    // 3. Edit Ruangan
    if ($action === 'update_room') {
        $idRuangan = (int) ($_POST['id_ruangan'] ?? 0);
        $kode      = strtoupper(trim($_POST['kode_ruangan'] ?? ''));
        $nama      = trim($_POST['nama_ruangan'] ?? '');
        $idLantai  = (int) ($_POST['id_lantai'] ?? 0);
        $idKat     = (int) ($_POST['id_kategori_ruangan'] ?? 0);
        $idStat    = (int) ($_POST['id_status_ruangan'] ?? 0);
        $kap       = (int) ($_POST['kapasitas'] ?? 0);

        if ($idRuangan <= 0 || $kode === '' || $nama === '' || $idLantai <= 0 || $idKat <= 0 || $idStat <= 0 || $kap <= 0) {
            set_flash('danger', 'Data pembaruan ruangan tidak lengkap.');
            header('Location: ' . base_url('pages/admin_ruangan.php'));
            exit;
        }

        try {
            $stmt = $pdo->prepare(
                'UPDATE ruangan
                 SET id_lantai = :lan, id_kategori_ruangan = :kat, id_status_ruangan = :stat,
                     kode_ruangan = :kode, nama_ruangan = :nama, kapasitas = :kap
                 WHERE id_ruangan = :rid'
            );
            $stmt->execute([
                ':lan'  => $idLantai,
                ':kat'  => $idKat,
                ':stat' => $idStat,
                ':kode' => $kode,
                ':nama' => $nama,
                ':kap'  => $kap,
                ':rid'  => $idRuangan,
            ]);
            set_flash('success', 'Data ruangan ' . $kode . ' berhasil diperbarui.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                set_flash('danger', 'Kode ruangan "' . $kode . '" bentrok dengan ruangan lain.');
            } else {
                error_log('Error update_room: ' . $e->getMessage());
                set_flash('danger', 'Gagal memperbarui data ruangan.');
            }
        }
        header('Location: ' . base_url('pages/admin_ruangan.php'));
        exit;
    }

    // 4. Hapus Ruangan
    if ($action === 'delete_room') {
        $idRuangan = (int) ($_POST['id_ruangan'] ?? 0);
        if ($idRuangan > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM ruangan WHERE id_ruangan = :rid');
                $stmt->execute([':rid' => $idRuangan]);
                set_flash('success', 'Ruangan berhasil dihapus.');
            } catch (PDOException $e) {
                set_flash('danger', 'Ruangan tidak dapat dihapus karena masih memiliki riwayat jadwal kuliah, reservasi, atau laporan kerusakan.');
            }
        }
        header('Location: ' . base_url('pages/admin_ruangan.php'));
        exit;
    }

    // 5. Simpan / Perbarui Inventaris Tetap Ruangan
    if ($action === 'save_inventory') {
        $idRuangan   = (int) ($_POST['id_ruangan'] ?? 0);
        $idFasilitas = (int) ($_POST['id_fasilitas'] ?? 0);
        $baik        = max(0, (int) ($_POST['kondisi_baik'] ?? 0));
        $rusak       = max(0, (int) ($_POST['kondisi_rusak'] ?? 0));
        $jumlah      = $baik + $rusak;

        if ($idRuangan <= 0 || $idFasilitas <= 0 || $jumlah <= 0) {
            set_flash('danger', 'Pilih fasilitas dan pastikan total unit (baik + rusak) minimal 1.');
            header('Location: ' . base_url('pages/admin_ruangan.php?inv=' . $idRuangan));
            exit;
        }

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO ruangan_fasilitas (id_ruangan, id_fasilitas, jumlah, kondisi_baik, kondisi_rusak)
                 VALUES (:rid, :fid, :jml, :baik, :rusak)
                 ON DUPLICATE KEY UPDATE
                    jumlah = VALUES(jumlah),
                    kondisi_baik = VALUES(kondisi_baik),
                    kondisi_rusak = VALUES(kondisi_rusak)'
            );
            $stmt->execute([
                ':rid'   => $idRuangan,
                ':fid'   => $idFasilitas,
                ':jml'   => $jumlah,
                ':baik'  => $baik,
                ':rusak' => $rusak,
            ]);
            set_flash('success', 'Inventaris ruangan berhasil disimpan.');
        } catch (Throwable $e) {
            error_log('Error save_inventory: ' . $e->getMessage());
            set_flash('danger', 'Gagal menyimpan inventaris ruangan.');
        }

        header('Location: ' . base_url('pages/admin_ruangan.php?inv=' . $idRuangan));
        exit;
    }

    // 6. Hapus Item Inventaris Ruangan
    if ($action === 'delete_inventory') {
        $idRf      = (int) ($_POST['id_ruangan_fasilitas'] ?? 0);
        $idRuangan = (int) ($_POST['id_ruangan'] ?? 0);
        if ($idRf > 0) {
            $stmt = $pdo->prepare('DELETE FROM ruangan_fasilitas WHERE id_ruangan_fasilitas = :id');
            $stmt->execute([':id' => $idRf]);
            set_flash('success', 'Item inventaris berhasil dihapus dari ruangan.');
        }
        header('Location: ' . base_url('pages/admin_ruangan.php?inv=' . $idRuangan));
        exit;
    }
}

// Data master untuk dropdown (kecualikan Lab-Sains & Pusat Ormawa)
$lantaiList = $pdo->query(
    "SELECT l.id_lantai, g.kode_gedung, g.nama_gedung, l.nomor_lantai, l.sayap_gedung
     FROM lantai l
     INNER JOIN gedung g ON l.id_gedung = g.id_gedung
     WHERE g.kode_gedung NOT IN ('LAB-SAINS', 'PKO-MIPA')
     ORDER BY g.kode_gedung ASC, l.nomor_lantai ASC, l.sayap_gedung ASC"
)->fetchAll();

$kategoriList = $pdo->query('SELECT id_kategori_ruangan, nama_kategori FROM kategori_ruangan ORDER BY nama_kategori ASC')->fetchAll();
$statusList   = $pdo->query('SELECT id_status_ruangan, nama_status FROM status_ruangan ORDER BY id_status_ruangan ASC')->fetchAll();
$fasilitasTetap = $pdo->query("SELECT id_fasilitas, kode_fasilitas, nama_fasilitas FROM fasilitas WHERE tipe_inventaris = 'Tetap' ORDER BY nama_fasilitas ASC")->fetchAll();

// Daftar seluruh ruangan
$rooms = $pdo->query(
    "SELECT r.*, g.kode_gedung, g.nama_gedung, l.nomor_lantai, l.sayap_gedung,
            kr.nama_kategori, sr.nama_status,
            (SELECT COUNT(*) FROM ruangan_fasilitas rf WHERE rf.id_ruangan = r.id_ruangan) AS total_jenis_fasilitas
     FROM ruangan r
     INNER JOIN lantai l ON r.id_lantai = l.id_lantai
     INNER JOIN gedung g ON l.id_gedung = g.id_gedung
     INNER JOIN kategori_ruangan kr ON r.id_kategori_ruangan = kr.id_kategori_ruangan
     INNER JOIN status_ruangan sr ON r.id_status_ruangan = sr.id_status_ruangan
     ORDER BY g.kode_gedung ASC, l.nomor_lantai ASC, r.kode_ruangan ASC"
)->fetchAll();

// Jika ada parameter ?inv=<id_ruangan>, muat panel kelola inventaris
$manageInvId = isset($_GET['inv']) ? (int) $_GET['inv'] : 0;
$selectedRoomInv = null;
$roomInventories = [];
if ($manageInvId > 0) {
    foreach ($rooms as $rm) {
        if ((int) $rm['id_ruangan'] === $manageInvId) {
            $selectedRoomInv = $rm;
            break;
        }
    }
    if ($selectedRoomInv) {
        $stmtInv = $pdo->prepare(
            'SELECT rf.*, f.kode_fasilitas, f.nama_fasilitas
             FROM ruangan_fasilitas rf
             INNER JOIN fasilitas f ON rf.id_fasilitas = f.id_fasilitas
             WHERE rf.id_ruangan = :rid
             ORDER BY f.nama_fasilitas ASC'
        );
        $stmtInv->execute([':rid' => $manageInvId]);
        $roomInventories = $stmtInv->fetchAll();
    }
}

require __DIR__ . '/../includes/header.php';
?>

<?php if ($selectedRoomInv): ?>
    <div class="card" style="border-left: 4px solid var(--primary);">
        <div class="card-header">
            <div>
                <h2 class="card-title">Kelola Inventaris Tetap: <?= e($selectedRoomInv['kode_ruangan'] . ' — ' . $selectedRoomInv['nama_ruangan']) ?></h2>
                <small style="color: var(--text-muted);">Atur jumlah unit baik dan rusak untuk fasilitas tetap di ruangan ini.</small>
            </div>
            <a href="<?= e(base_url('pages/admin_ruangan.php')) ?>" class="btn btn-outline btn-sm">Tutup Panel Inventaris</a>
        </div>
        <div class="card-body">
            <form method="POST" action="" class="matriks-filters" style="margin-bottom: 18px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_inventory">
                <input type="hidden" name="id_ruangan" value="<?= (int) $selectedRoomInv['id_ruangan'] ?>">

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="invFas" class="form-label">Fasilitas Tetap</label>
                    <select id="invFas" name="id_fasilitas" class="form-control" required>
                        <option value="">-- Pilih Fasilitas --</option>
                        <?php foreach ($fasilitasTetap as $ft): ?>
                            <option value="<?= (int) $ft['id_fasilitas'] ?>"><?= e($ft['nama_fasilitas'] . ' (' . $ft['kode_fasilitas'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="invBaik" class="form-label">Unit Kondisi Baik</label>
                    <input type="number" id="invBaik" name="kondisi_baik" class="form-control" min="0" value="1" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="invRusak" class="form-label">Unit Kondisi Rusak</label>
                    <input type="number" id="invRusak" name="kondisi_rusak" class="form-control" min="0" value="0" required>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">Simpan / Perbarui</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Fasilitas</th>
                            <th>Total Unit</th>
                            <th>Kondisi Baik</th>
                            <th>Kondisi Rusak</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($roomInventories)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: var(--text-muted);">Belum ada inventaris tetap tercatat di ruangan ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($roomInventories as $inv): ?>
                                <tr>
                                    <td><code><?= e($inv['kode_fasilitas']) ?></code></td>
                                    <td><strong><?= e($inv['nama_fasilitas']) ?></strong></td>
                                    <td><?= (int) $inv['jumlah'] ?></td>
                                    <td><span class="badge badge-success"><?= (int) $inv['kondisi_baik'] ?></span></td>
                                    <td>
                                        <?php if ((int) $inv['kondisi_rusak'] > 0): ?>
                                            <span class="badge badge-danger"><?= (int) $inv['kondisi_rusak'] ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral">0</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" action="" style="display: inline;" onsubmit="return confirm('Hapus item inventaris ini?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_inventory">
                                            <input type="hidden" name="id_ruangan_fasilitas" value="<?= (int) $inv['id_ruangan_fasilitas'] ?>">
                                            <input type="hidden" name="id_ruangan" value="<?= (int) $selectedRoomInv['id_ruangan'] ?>">
                                            <button type="submit" class="btn btn-outline btn-sm" style="color: var(--danger-text);">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Master Data Ruangan &amp; Status Fisik</h2>
            <small style="color: var(--text-muted);">Kelola daftar ruangan, ubah status fisik (Tersedia / Maintenance / Ditutup), dan atur inventaris.</small>
        </div>
        <button type="button" class="btn btn-primary btn-sm" id="btnAddRoom">+ Tambah Ruangan</button>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Ruangan</th>
                    <th>Lokasi (Gedung / Lantai / Sayap)</th>
                    <th>Kategori</th>
                    <th>Kapasitas</th>
                    <th>Status Fisik</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rooms as $r): ?>
                    <?php $rid = (int) $r['id_ruangan']; ?>
                    <tr>
                        <td><strong><code><?= e($r['kode_ruangan']) ?></code></strong></td>
                        <td>
                            <?= e($r['nama_ruangan']) ?>
                            <div style="font-size: 11.5px; color: var(--text-muted);"><?= (int) $r['total_jenis_fasilitas'] ?> jenis fasilitas tetap</div>
                        </td>
                        <td>
                            <?= e(format_nama_gedung((string) $r['nama_gedung'], (string) $r['kode_gedung'])) ?>
                            <div style="font-size: 12px; color: var(--text-secondary);">
                                Lantai <?= (int) $r['nomor_lantai'] ?>
                                <?= $r['sayap_gedung'] !== 'None' ? ' &middot; ' . e($r['sayap_gedung']) : '' ?>
                            </div>
                        </td>
                        <td><?= e($r['nama_kategori']) ?></td>
                        <td><?= (int) $r['kapasitas'] ?> org</td>
                        <td>
                            <form method="POST" action="" style="display: inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="id_ruangan" value="<?= $rid ?>">
                                <select name="id_status_ruangan" class="form-control" style="padding: 4px 8px; font-size: 12.5px; width: auto;" onchange="this.form.submit()">
                                    <?php foreach ($statusList as $st): ?>
                                        <option value="<?= (int) $st['id_status_ruangan'] ?>" <?= (int) $r['id_status_ruangan'] === (int) $st['id_status_ruangan'] ? 'selected' : '' ?>>
                                            <?= e($st['nama_status']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </td>
                        <td>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <a href="<?= e(base_url('pages/admin_ruangan.php?inv=' . $rid)) ?>" class="btn btn-outline btn-sm">Inventaris</a>
                                <button type="button" class="btn btn-outline btn-sm btn-edit-room"
                                        data-id="<?= $rid ?>"
                                        data-kode="<?= e($r['kode_ruangan']) ?>"
                                        data-nama="<?= e($r['nama_ruangan']) ?>"
                                        data-lantai="<?= (int) $r['id_lantai'] ?>"
                                        data-kategori="<?= (int) $r['id_kategori_ruangan'] ?>"
                                        data-status="<?= (int) $r['id_status_ruangan'] ?>"
                                        data-kapasitas="<?= (int) $r['kapasitas'] ?>">
                                    Edit
                                </button>
                                <form method="POST" action="" style="display: inline;"
                                      onsubmit="return confirm('Hapus ruangan <?= e($r['kode_ruangan']) ?>?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_room">
                                    <input type="hidden" name="id_ruangan" value="<?= $rid ?>">
                                    <button type="submit" class="btn btn-outline btn-sm" style="color: var(--danger-text); border-color: #fecaca;">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah / Edit Ruangan -->
<div id="roomFormModal" class="modal-backdrop" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true">
        <form method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="rfAction" value="create_room">
            <input type="hidden" name="id_ruangan" id="rfId" value="">

            <div class="modal-header">
                <h3 class="modal-title" id="rfTitle">Tambah Ruangan Baru</h3>
                <button type="button" class="modal-close" id="rfCloseBtn">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="rfKode" class="form-label">Kode Ruangan <span class="text-req">*</span></label>
                        <input type="text" id="rfKode" name="kode_ruangan" class="form-control" maxlength="20" placeholder="Contoh: E-302" required>
                    </div>
                    <div class="form-group">
                        <label for="rfKap" class="form-label">Kapasitas (Orang) <span class="text-req">*</span></label>
                        <input type="number" id="rfKap" name="kapasitas" class="form-control" min="1" value="40" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="rfNama" class="form-label">Nama Ruangan <span class="text-req">*</span></label>
                    <input type="text" id="rfNama" name="nama_ruangan" class="form-control" maxlength="100" placeholder="Contoh: Ruang Kuliah E-302" required>
                </div>

                <div class="form-group">
                    <label for="rfLantai" class="form-label">Gedung, Lantai &amp; Sayap <span class="text-req">*</span></label>
                    <select id="rfLantai" name="id_lantai" class="form-control" required>
                        <option value="">-- Pilih Lokasi Lantai --</option>
                        <?php foreach ($lantaiList as $l): ?>
                            <option value="<?= (int) $l['id_lantai'] ?>">
                                <?= e(format_nama_gedung((string) $l['nama_gedung'], (string) $l['kode_gedung']) . ' — Lantai ' . $l['nomor_lantai'] . ($l['sayap_gedung'] !== 'None' ? ' (' . $l['sayap_gedung'] . ')' : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="rfKat" class="form-label">Kategori Ruangan <span class="text-req">*</span></label>
                        <select id="rfKat" name="id_kategori_ruangan" class="form-control" required>
                            <?php foreach ($kategoriList as $k): ?>
                                <option value="<?= (int) $k['id_kategori_ruangan'] ?>"><?= e($k['nama_kategori']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="rfStat" class="form-label">Status Fisik <span class="text-req">*</span></label>
                        <select id="rfStat" name="id_status_ruangan" class="form-control" required>
                            <?php foreach ($statusList as $st): ?>
                                <option value="<?= (int) $st['id_status_ruangan'] ?>"><?= e($st['nama_status']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" id="rfCancelBtn">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Ruangan</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('roomFormModal');
    const elAct = document.getElementById('rfAction');
    const elId  = document.getElementById('rfId');
    const elTit = document.getElementById('rfTitle');

    function openModal() {
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
    }
    function closeModal() {
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    }

    document.getElementById('btnAddRoom').addEventListener('click', function () {
        elAct.value = 'create_room';
        elId.value  = '';
        elTit.textContent = 'Tambah Ruangan Baru';
        document.getElementById('rfKode').value = '';
        document.getElementById('rfNama').value = '';
        document.getElementById('rfKap').value  = '40';
        openModal();
    });

    document.querySelectorAll('.btn-edit-room').forEach(function (btn) {
        btn.addEventListener('click', function () {
            elAct.value = 'update_room';
            elId.value  = btn.getAttribute('data-id');
            elTit.textContent = 'Edit Ruangan: ' + btn.getAttribute('data-kode');
            document.getElementById('rfKode').value   = btn.getAttribute('data-kode');
            document.getElementById('rfNama').value   = btn.getAttribute('data-nama');
            document.getElementById('rfLantai').value = btn.getAttribute('data-lantai');
            document.getElementById('rfKat').value    = btn.getAttribute('data-kategori');
            document.getElementById('rfStat').value   = btn.getAttribute('data-status');
            document.getElementById('rfKap').value    = btn.getAttribute('data-kapasitas');
            openModal();
        });
    });

    document.getElementById('rfCloseBtn').addEventListener('click', closeModal);
    document.getElementById('rfCancelBtn').addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) {
        if (e.target === modal) closeModal();
    });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
