<?php
/**
 * File        : pages/booking_form.php
 * Sistem      : MInjemPA
 * Deskripsi   : Formulir pengajuan reservasi ruangan 24 jam dengan dukungan
 *               multi-sesi, fasilitas bergerak tambahan, dan unggah dokumen izin wajib.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role([ROLE_MAHASISWA, ROLE_DOSEN, ROLE_ADMIN]);

$pageTitle  = 'Ajukan Reservasi Ruangan';
$useSidebar = true;

$pdo  = getPDO();
$role = current_role();
$isMahasiswa = ($role === ROLE_MAHASISWA);

// Parameter pra-pilih dari Matriks Ketersediaan
$preRuangan = isset($_GET['id_ruangan']) ? (int) $_GET['id_ruangan'] : 0;
$preTanggal = trim($_GET['tanggal'] ?? date('Y-m-d'));
$dtCheck    = DateTime::createFromFormat('Y-m-d', $preTanggal);
if (!$dtCheck || $dtCheck->format('Y-m-d') !== $preTanggal) {
    $preTanggal = date('Y-m-d');
}
$preSlot  = isset($_GET['slot']) ? (int) $_GET['slot'] : 0;
$preSlots = [];
if ($preSlot > 0) {
    $preSlots[] = $preSlot;
}
if (!empty($_GET['slots'])) {
    foreach (explode(',', (string) $_GET['slots']) as $sVal) {
        $sInt = (int) trim($sVal);
        if ($sInt > 0 && !in_array($sInt, $preSlots, true)) {
            $preSlots[] = $sInt;
        }
    }
}

// Ambil daftar ruangan beserta status fisiknya
$rooms = $pdo->query(
    "SELECT r.id_ruangan, r.kode_ruangan, r.nama_ruangan, r.kapasitas,
            g.kode_gedung, g.nama_gedung, l.nomor_lantai, l.sayap_gedung,
            kr.nama_kategori, sr.nama_status AS status_fisik
     FROM ruangan r
     INNER JOIN lantai l ON r.id_lantai = l.id_lantai
     INNER JOIN gedung g ON l.id_gedung = g.id_gedung
     INNER JOIN kategori_ruangan kr ON r.id_kategori_ruangan = kr.id_kategori_ruangan
     INNER JOIN status_ruangan sr ON r.id_status_ruangan = sr.id_status_ruangan
     ORDER BY g.kode_gedung ASC, l.nomor_lantai ASC, r.kode_ruangan ASC"
)->fetchAll();

// Ambil daftar slot tatap muka
$slots = $pdo->query(
    "SELECT id_slot_waktu, kode_slot,
            TIME_FORMAT(jam_mulai, '%H:%i') AS jam_mulai,
            TIME_FORMAT(jam_selesai, '%H:%i') AS jam_selesai
     FROM slot_waktu
     WHERE is_tatap_muka = 1
     ORDER BY jam_mulai ASC"
)->fetchAll();

// Ambil kategori kegiatan
$kategoriList = $pdo->query(
    'SELECT id_kategori_kegiatan, nama_kategori_kegiatan, wajib_dokumen
     FROM kategori_kegiatan
     ORDER BY id_kategori_kegiatan ASC'
)->fetchAll();

// Ambil fasilitas pinjaman bergerak
$fasilitasPinjaman = $pdo->query(
    "SELECT f.id_fasilitas, f.kode_fasilitas, f.nama_fasilitas, kf.nama_kategori
     FROM fasilitas f
     INNER JOIN kategori_fasilitas kf ON f.id_kategori_fasilitas = kf.id_kategori_fasilitas
     WHERE f.tipe_inventaris = 'Pinjaman'
     ORDER BY f.nama_fasilitas ASC"
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="step-bar">
    <div class="step-item">
        <span>Pilih Ruangan &amp; Slot</span>
    </div>
    <div class="step-item active">
        <span>Formulir &amp; Berkas Izin</span>
    </div>
    <div class="step-item">
        <span>Auto-Approval &amp; Tiket</span>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Formulir Reservasi Ruangan (Auto-Booking 24 Jam)</h2>
            <small style="color: var(--text-muted);">
                Sistem memverifikasi bentrok jadwal kuliah tetap dan reservasi lain secara otomatis.
            </small>
        </div>
        <a href="<?= e(base_url('pages/matriks.php')) ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Matriks</a>
    </div>
    <div class="card-body">
        <div id="formAlert" class="alert" style="display: none;"></div>

        <form id="bookingForm" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>

            <div class="form-row">
                <div class="form-group">
                    <label for="id_ruangan" class="form-label">Ruangan <span class="text-req">*</span></label>
                    <select id="id_ruangan" name="id_ruangan" class="form-control" required>
                        <option value="">-- Pilih Ruangan --</option>
                        <?php foreach ($rooms as $r): ?>
                            <?php
                            $rid = (int) $r['id_ruangan'];
                            $disabled = ($r['status_fisik'] !== 'Tersedia');
                            $gedungLabel = format_nama_gedung((string) $r['nama_gedung'], (string) $r['kode_gedung']);
                            $sayap = ($r['sayap_gedung'] !== 'None') ? ' (' . $r['sayap_gedung'] . ')' : '';
                            $label = $r['kode_ruangan'] . ' — ' . $gedungLabel . $sayap . ' Lt.' . $r['nomor_lantai'] . ' [Kap. ' . $r['kapasitas'] . ']';
                            if ($disabled) {
                                $label .= ' — [' . $r['status_fisik'] . ']';
                            }
                            ?>
                            <option value="<?= $rid ?>"
                                <?= $rid === $preRuangan ? 'selected' : '' ?>
                                <?= $disabled ? 'disabled' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="tanggal_booking" class="form-label">Tanggal Pemakaian <span class="text-req">*</span></label>
                    <input type="date" id="tanggal_booking" name="tanggal_booking" class="form-control"
                           value="<?= e($preTanggal) ?>" required>
                    <div class="form-hint">Mendukung peminjaman hari kerja maupun akhir pekan (Sabtu/Minggu).</div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Pilih Slot Waktu (Bisa Multi-Sesi) <span class="text-req">*</span></label>
                <div class="slot-checkbox-grid">
                    <?php foreach ($slots as $s): ?>
                        <?php $sid = (int) $s['id_slot_waktu']; ?>
                        <label class="slot-chip">
                            <input type="checkbox" name="slots[]" value="<?= $sid ?>"
                                <?= in_array($sid, $preSlots, true) ? 'checked' : '' ?>>
                            <span>
                                <strong><?= e($s['kode_slot']) ?></strong>
                                <small><?= e($s['jam_mulai']) ?> - <?= e($s['jam_selesai']) ?></small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="id_kategori_kegiatan" class="form-label">Kategori Kegiatan <span class="text-req">*</span></label>
                    <select id="id_kategori_kegiatan" name="id_kategori_kegiatan" class="form-control" required>
                        <option value="">-- Pilih Kategori Kegiatan --</option>
                        <?php foreach ($kategoriList as $kat): ?>
                            <?php
                            $isHimpunan = (
                                stripos($kat['nama_kategori_kegiatan'], 'Ormawa') !== false ||
                                stripos($kat['nama_kategori_kegiatan'], 'Himpunan') !== false
                            );
                            ?>
                            <option value="<?= (int) $kat['id_kategori_kegiatan'] ?>"
                                    data-is-himpunan="<?= $isHimpunan ? '1' : '0' ?>">
                                <?= e($kat['nama_kategori_kegiatan']) ?>
                                <?= $isHimpunan ? ' (Wajib Dokumen)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" id="dokUploadGroup" style="display: none;">
                    <label for="dokumen_izin" class="form-label">
                        Dokumen Izin / Proposal Acara Himpunan
                        <span class="badge badge-danger">Wajib</span>
                    </label>
                    <input type="file" id="dokumen_izin" name="dokumen_izin" class="form-control"
                           accept=".pdf,application/pdf,image/jpeg,image/png,image/webp">
                    <div class="form-hint" id="dokHint">
                        Wajib untuk acara Himpunan / Ormawa. Format: PDF, JPG, PNG, atau WEBP (maks. 5 MB).
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label for="tujuan_kegiatan" class="form-label">Tujuan / Nama Kegiatan <span class="text-req">*</span></label>
                <textarea id="tujuan_kegiatan" name="tujuan_kegiatan" class="form-control" rows="3"
                          placeholder="Contoh: Kuliah Pengganti Basis Data Relasional / Rapat Kerja HIMAKOM" required></textarea>
            </div>

            <?php if (!empty($fasilitasPinjaman)): ?>
                <div class="form-group">
                    <label class="form-label">Fasilitas Tambahan Bergerak (Opsional)</label>
                    <div class="fasilitas-addon-grid">
                        <?php foreach ($fasilitasPinjaman as $fp): ?>
                            <?php $fid = (int) $fp['id_fasilitas']; ?>
                            <div class="addon-card">
                                <div>
                                    <div style="font-weight: 600; font-size: 13.5px;"><?= e($fp['nama_fasilitas']) ?></div>
                                    <div style="font-size: 12px; color: var(--text-muted);"><?= e($fp['kode_fasilitas']) ?> &middot; <?= e($fp['nama_kategori']) ?></div>
                                </div>
                                <div style="display: flex; align-items: center; gap: 6px;">
                                    <label for="fas_<?= $fid ?>" style="font-size: 12px; color: var(--text-secondary);">Jml:</label>
                                    <input type="number" id="fas_<?= $fid ?>" name="fasilitas_tambahan[<?= $fid ?>]"
                                           class="form-control" style="width: 78px; padding: 5px 8px;"
                                           min="0" max="20" value="0">
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px; border-top: 1px solid var(--border-color); padding-top: 16px;">
                <a href="<?= e(base_url('pages/matriks.php')) ?>" class="btn btn-outline">Batal</a>
                <button type="submit" id="btnSubmit" class="btn btn-primary">Ajukan &amp; Verifikasi Otomatis</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const submitUrl   = <?= json_encode(base_url('api/submit_booking.php')) ?>;

    const form        = document.getElementById('bookingForm');
    const elKat       = document.getElementById('id_kategori_kegiatan');
    const elDokGroup  = document.getElementById('dokUploadGroup');
    const elDokInput  = document.getElementById('dokumen_izin');
    const elAlert     = document.getElementById('formAlert');
    const elBtnSubmit = document.getElementById('btnSubmit');

    // Cek apakah kategori kegiatan yang dipilih adalah acara Himpunan / Ormawa
    function isDocRequired() {
        const opt = elKat.options[elKat.selectedIndex];
        return Boolean(opt && opt.getAttribute('data-is-himpunan') === '1');
    }

    // Tampilkan kolom upload hanya untuk acara Himpunan/Ormawa, sembunyikan & reset untuk kategori lain
    function updateDocRequirementUI() {
        const showUpload = isDocRequired();
        elDokGroup.style.display = showUpload ? 'block' : 'none';
        if (!showUpload) {
            elDokInput.value = '';
        }
    }

    function showAlert(type, msg) {
        elAlert.className = 'alert alert-' + type;
        elAlert.textContent = msg;
        elAlert.style.display = 'block';
        elAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    elKat.addEventListener('change', updateDocRequirementUI);
    updateDocRequirementUI();

    // Kirim form secara asynchronous (FormData) agar file PDF/gambar ikut terkirim tanpa reload penuh
    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        elAlert.style.display = 'none';

        const checkedSlots = form.querySelectorAll('input[name="slots[]"]:checked');
        if (checkedSlots.length === 0) {
            showAlert('danger', 'Silakan pilih minimal satu slot waktu pemakaian.');
            return;
        }

        if (isDocRequired() && (!elDokInput.files || elDokInput.files.length === 0)) {
            showAlert('danger', 'Pengajuan diblokir: Anda wajib mengunggah dokumen izin kegiatan (PDF/Gambar).');
            return;
        }

        elBtnSubmit.disabled = true;
        elBtnSubmit.textContent = 'Memproses & Cek Bentrok...';

        try {
            const formData = new FormData(form);
            const resp = await fetch(submitUrl, {
                method: 'POST',
                body: formData
            });
            const data = await resp.json();

            if (!resp.ok || !data.success) {
                showAlert('danger', data.message || 'Gagal mengajukan reservasi.');
                elBtnSubmit.disabled = false;
                elBtnSubmit.textContent = 'Ajukan & Verifikasi Otomatis';
                return;
            }

            window.location.href = data.redirect;
        } catch (err) {
            showAlert('danger', 'Terjadi gangguan jaringan saat mengirim pengajuan.');
            elBtnSubmit.disabled = false;
            elBtnSubmit.textContent = 'Ajukan & Verifikasi Otomatis';
        }
    });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
