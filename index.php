<?php
/**
 * File        : index.php
 * Sistem      : MInjemPA — Manajemen & Peminjaman Ruangan FPMIPA UPI
 * Deskripsi   : Landing page publik dengan Hero Banner Gedung FPMIPA dan
 *               eksplorasi status ketersediaan ruangan hari ini berbasis
 *               Database View `v_status_ruangan_hari_ini` bergaya seat-map interaktif.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pageTitle  = 'Beranda & Status Ruangan Hari Ini';
$useSidebar = false;
$customBody = true;

$pdo = getPDO();

// Ambil daftar gedung aktif (FPMIPA A, B, C) untuk filter
$gedungList = $pdo->query("SELECT kode_gedung, nama_gedung FROM gedung WHERE kode_gedung NOT IN ('LAB-SAINS', 'PKO-MIPA') ORDER BY kode_gedung ASC")->fetchAll();

// Ambil seluruh data dari View v_status_ruangan_hari_ini secara dinamis
$ruanganHariIni = $pdo->query(
    'SELECT * FROM v_status_ruangan_hari_ini
     ORDER BY kode_gedung ASC, FIELD(sayap_gedung, "East", "South", "North", "West", "Central", "None"), nomor_lantai ASC, kode_ruangan ASC'
)->fetchAll();

// Ambil fasilitas tetap dari ruangan_fasilitas agar modal & inspektor detail dinamis
$fasilitasRows = $pdo->query(
    "SELECT rf.id_ruangan, f.nama_fasilitas, rf.jumlah, rf.kondisi_baik, rf.kondisi_rusak
     FROM ruangan_fasilitas rf
     INNER JOIN fasilitas f ON rf.id_fasilitas = f.id_fasilitas
     WHERE f.tipe_inventaris = 'Tetap'
     ORDER BY f.nama_fasilitas ASC"
)->fetchAll();

$fasilitasByRoom = [];
foreach ($fasilitasRows as $fr) {
    $fasilitasByRoom[(int) $fr['id_ruangan']][] = [
        'nama'  => $fr['nama_fasilitas'],
        'jml'   => (int) $fr['jumlah'],
        'baik'  => (int) $fr['kondisi_baik'],
        'rusak' => (int) $fr['kondisi_rusak'],
    ];
}

// Hitung ringkasan statistik awal dari View
$totalRuang    = count($ruanganHariIni);
$totalKosong   = 0;
$totalTerpakai = 0;
$totalGangguan = 0;

$roomsPayload = [];
foreach ($ruanganHariIni as $row) {
    $status = $row['status_pemakaian_saat_ini'];
    $catKey = 'gangguan';
    if ($status === 'Kosong / Siap Dipinjam') {
        $totalKosong++;
        $catKey = 'kosong';
    } elseif ($status === 'Terpakai (Kuliah Tetap)') {
        $totalTerpakai++;
        $catKey = 'kuliah';
    } elseif ($status === 'Terpakai (Reservasi)') {
        $totalTerpakai++;
        $catKey = 'booking';
    } else {
        $totalGangguan++;
    }

    $rid = (int) $row['id_ruangan'];
    $roomsPayload[] = [
        'id_ruangan'      => $rid,
        'kode_ruangan'    => $row['kode_ruangan'],
        'nama_ruangan'    => $row['nama_ruangan'],
        'kapasitas'       => (int) $row['kapasitas'],
        'kategori'        => $row['kategori_ruangan'],
        'kode_gedung'     => $row['kode_gedung'],
        'nama_gedung'     => format_nama_gedung((string) $row['nama_gedung'], (string) $row['kode_gedung']),
        'nomor_lantai'    => (int) $row['nomor_lantai'],
        'sayap_gedung'    => $row['sayap_gedung'],
        'status_sarana'   => $row['status_kelayakan_sarana'],
        'status_pakai'    => $status,
        'status_key'      => $catKey,
        'fasilitas'       => $fasilitasByRoom[$rid] ?? [],
    ];
}

$heroBgUrl  = base_url('assets/img/' . rawurlencode('FPMIPA depan.jpg'));
$canBook    = is_logged_in() && in_array(current_role(), [ROLE_MAHASISWA, ROLE_DOSEN, ROLE_ADMIN], true);
$bookingUrl = base_url('pages/booking_form.php');
$matriksUrl = base_url('pages/matriks.php');
$loginUrl   = base_url('pages/login.php');

$bulanIndo = [
    1 => 'JAN', 2 => 'FEB', 3 => 'MAR', 4 => 'APR', 5 => 'MEI', 6 => 'JUN',
    7 => 'JUL', 8 => 'AGU', 9 => 'SEP', 10 => 'OKT', 11 => 'NOV', 12 => 'DES',
];
$hariNum   = date('d');
$bulanStr  = $bulanIndo[(int) date('n')] . ' ' . date('Y');

require __DIR__ . '/includes/header.php';
?>

<!-- HERO BANNER GEDUNG FPMIPA -->
<section class="hero-banner" style="background-image: url('<?= e($heroBgUrl) ?>');">
    <div class="hero-overlay">
        <div class="hero-inner">
            <div class="hero-copy">
                <span class="hero-eyebrow">Universitas Pendidikan Indonesia &middot; FPMIPA</span>
                <h1 class="hero-title">MInjemPA — Manajemen &amp; Peminjaman Ruangan</h1>
                <p class="hero-subtitle">
                    Pantau ketersediaan ruang perkuliahan dan laboratorium Gedung A, B, dan C secara
                    <em>real-time</em>. Layanan reservasi daring beroperasi 24 jam dengan verifikasi bentrok otomatis.
                </p>
                <div class="hero-cta-group">
                    <?php if (is_logged_in()): ?>
                        <a href="<?= e($matriksUrl) ?>" class="btn btn-hero-primary">Buka Matriks 24 Jam</a>
                        <a href="<?= e(base_url('pages/dashboard.php')) ?>" class="btn btn-hero-outline">Ke Dasbor Utama</a>
                    <?php else: ?>
                        <a href="<?= e($loginUrl) ?>" class="btn btn-hero-primary">Ajukan Peminjaman (Masuk)</a>
                        <a href="<?= e(base_url('pages/register.php')) ?>" class="btn btn-hero-outline">Daftar Akun Civitas</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="hero-kpi-strip">
                <div class="hero-kpi-item">
                    <div class="hero-kpi-num" id="kpiTotal"><?= $totalRuang ?></div>
                    <div class="hero-kpi-label">Total Ruang</div>
                </div>
                <div class="hero-kpi-item">
                    <div class="hero-kpi-num" style="color: #6EE7B7;" id="kpiKosong"><?= $totalKosong ?></div>
                    <div class="hero-kpi-label">Siap Dipinjam</div>
                </div>
                <div class="hero-kpi-item">
                    <div class="hero-kpi-num" style="color: #93C5FD;" id="kpiTerpakai"><?= $totalTerpakai ?></div>
                    <div class="hero-kpi-label">Terpakai</div>
                </div>
                <div class="hero-kpi-item">
                    <div class="hero-kpi-num" style="color: #FCA5A5;" id="kpiGangguan"><?= $totalGangguan ?></div>
                    <div class="hero-kpi-label">Maintenance</div>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="public-container">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <!-- Filter Bar Instan -->
    <div class="card">
        <div class="card-body" style="padding: 16px 20px;">
            <div class="matriks-filters">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="liveSearch" class="form-label">Cari Ruangan</label>
                    <input type="text" id="liveSearch" class="form-control" placeholder="Ketik kode / nama ruang (misal: E-301)...">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="liveGedung" class="form-label">Gedung</label>
                    <select id="liveGedung" class="form-control">
                        <option value="">Semua Lokasi</option>
                        <?php foreach ($gedungList as $g): ?>
                            <option value="<?= e($g['kode_gedung']) ?>"><?= e(format_nama_gedung((string) $g['nama_gedung'], (string) $g['kode_gedung'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="liveStatus" class="form-label">Status Jam Berjalan</label>
                    <select id="liveStatus" class="form-control">
                        <option value="">Semua Status</option>
                        <option value="kosong">Kosong / Siap Dipinjam</option>
                        <option value="kuliah">Terpakai (Kuliah Tetap)</option>
                        <option value="booking">Terpakai (Reservasi)</option>
                        <option value="gangguan">Maintenance / Ditutup</option>
                    </select>
                </div>
                <div style="display: flex; gap: 8px; align-items: flex-end;">
                    <button type="button" id="btnToggleView" class="btn btn-outline" style="flex: 1;">Tampilan Tabel</button>
                    <button type="button" id="btnResetFilter" class="btn btn-outline">Reset</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Workspace 3-Kolom Gaya Referensi Seat-Map -->
    <div class="seatmap-workspace">
        <!-- Kolom Kiri: Inspektor Ruangan Terpilih -->
        <aside class="seatmap-left-panel">
            <div class="panel-head">
                <h2 class="panel-head-title">Inspektor Ruangan</h2>
                <span class="badge badge-neutral" id="inspectorBadge">Pilih Tile</span>
            </div>
            <div class="panel-inner" id="inspectorBody">
                <p style="margin: 0 0 12px; color: var(--text-secondary); font-size: 13px;">
                    Klik salah satu blok ruangan pada denah di samping untuk melihat kapasitas, fasilitas tetap, dan status penggunaan saat ini.
                </p>
                <div style="border-top: 1px solid var(--border-color); padding-top: 12px; font-size: 12.5px; color: var(--text-muted);">
                    <div><strong><?= $totalKosong ?> ruangan</strong> sedang kosong dan siap dipinjam pada jam ini.</div>
                </div>
            </div>
        </aside>

        <!-- Kolom Tengah: Denah Blok Ruangan / Tabel -->
        <section class="seatmap-center-panel">
            <div class="map-stage-bar">
                Denah Status Ruangan FPMIPA &mdash; Jam Berjalan (<?= date('H:i') ?> WIB)
            </div>
            <div id="seatmapContent"></div>
            <div id="tableContent" class="table-responsive" style="display: none;"></div>
        </section>

        <!-- Kolom Kanan: Konteks Tanggal & Legenda -->
        <aside class="seatmap-right-panel">
            <div class="meta-block">
                <div class="meta-eyebrow">Tanggal</div>
                <div class="meta-date-box">
                    <span class="meta-day-num"><?= e($hariNum) ?></span>
                    <span class="meta-day-month"><?= e($bulanStr) ?></span>
                </div>
            </div>
            <div class="meta-block">
                <div class="meta-eyebrow">Waktu Server</div>
                <div class="meta-value"><?= date('H:i') ?> WIB</div>
            </div>
            <div class="meta-block">
                <div class="meta-eyebrow">Ditampilkan</div>
                <div class="meta-value" id="metaShownCount"><?= $totalRuang ?> Ruangan</div>
            </div>
            <div class="meta-block">
                <div class="meta-eyebrow">Keterangan Warna</div>
                <div style="display: flex; flex-direction: column; gap: 7px; margin-top: 6px; font-size: 12px;">
                    <span class="legend-item"><span class="legend-dot cell-available"></span> Kosong / Siap</span>
                    <span class="legend-item"><span class="legend-dot cell-jadwal"></span> Kuliah Tetap</span>
                    <span class="legend-item"><span class="legend-dot cell-booked"></span> Reservasi</span>
                    <span class="legend-item"><span class="legend-dot cell-unavailable"></span> Maintenance</span>
                </div>
            </div>
        </aside>
    </div>
</div>

<!-- Modal Detail Ruangan Publik -->
<div id="publicRoomModal" class="modal-backdrop" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true">
        <div class="modal-header">
            <h3 class="modal-title" id="pubModalTitle">Detail Ruangan</h3>
            <button type="button" class="modal-close" id="pubModalClose">&times;</button>
        </div>
        <div class="modal-body" id="pubModalBody"></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" id="pubModalCancel">Tutup</button>
            <a href="#" id="pubModalAction" class="btn btn-primary" style="display: none;">Pinjam Ruangan Ini</a>
        </div>
    </div>
</div>

<script>
(function () {
    // Ambil daftar ruangan dari view v_status_ruangan_hari_ini untuk filter langsung di browser
    const roomsData  = <?= json_encode($roomsPayload, JSON_UNESCAPED_UNICODE) ?>;
    const isLoggedIn = <?= is_logged_in() ? 'true' : 'false' ?>;
    const canBook    = <?= $canBook ? 'true' : 'false' ?>;
    const bookingUrl = <?= json_encode($bookingUrl) ?>;
    const matriksUrl = <?= json_encode($matriksUrl) ?>;
    const loginUrl   = <?= json_encode($loginUrl) ?>;

    const elSearch   = document.getElementById('liveSearch');
    const elGedung   = document.getElementById('liveGedung');
    const elStatus   = document.getElementById('liveStatus');
    const elToggle   = document.getElementById('btnToggleView');
    const elReset    = document.getElementById('btnResetFilter');
    const elSeatmap  = document.getElementById('seatmapContent');
    const elTable    = document.getElementById('tableContent');
    const elInspBody = document.getElementById('inspectorBody');
    const elInspBadg = document.getElementById('inspectorBadge');
    const elMetaCnt  = document.getElementById('metaShownCount');

    const elModal    = document.getElementById('publicRoomModal');
    const elModTitle = document.getElementById('pubModalTitle');
    const elModBody  = document.getElementById('pubModalBody');
    const elModAct   = document.getElementById('pubModalAction');

    let viewMode = 'map'; // 'map' | 'table'
    let selectedRoomId = null;

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function statusShort(key) {
        if (key === 'kosong') return 'Kosong';
        if (key === 'kuliah') return 'Kuliah';
        if (key === 'booking') return 'Reservasi';
        return 'Maintenance';
    }

    function statusBadgeClass(key) {
        if (key === 'kosong') return 'badge-success';
        if (key === 'kuliah') return 'badge-info';
        if (key === 'booking') return 'badge-warning';
        return 'badge-danger';
    }

    // Saring daftar ruangan secara instan tanpa memuat ulang halaman
    function getFilteredRooms() {
        const kw = elSearch.value.trim().toLowerCase();
        const gd = elGedung.value;
        const st = elStatus.value;

        return roomsData.filter(function (r) {
            if (gd && r.kode_gedung !== gd) return false;
            if (st && r.status_key !== st) return false;
            if (kw) {
                const hay = (r.kode_ruangan + ' ' + r.nama_ruangan + ' ' + r.kategori + ' ' + r.nama_gedung).toLowerCase();
                if (!hay.includes(kw)) return false;
            }
            return true;
        });
    }

    // Tampilkan detail kapasitas, fasilitas tetap, dan tombol pinjam pada panel inspektor kiri
    function renderInspector(room) {
        if (!room) return;
        selectedRoomId = room.id_ruangan;
        elInspBadg.className = 'badge ' + statusBadgeClass(room.status_key);
        elInspBadg.textContent = statusShort(room.status_key);

        const sayap = (room.sayap_gedung && room.sayap_gedung !== 'None') ? ' · ' + room.sayap_gedung : '';
        let fasRows = '';
        if (room.fasilitas.length > 0) {
            room.fasilitas.forEach(function (f) {
                fasRows += '<div class="selection-row">' +
                    '<div class="selection-row-main">' +
                        '<span class="selection-row-code">' + esc(f.nama) + '</span>' +
                        '<span class="selection-row-sub">' + f.baik + ' baik' + (f.rusak > 0 ? ', ' + f.rusak + ' rusak' : '') + '</span>' +
                    '</div>' +
                    '<span class="badge badge-neutral">' + f.jml + 'x</span>' +
                '</div>';
            });
        } else {
            fasRows = '<p style="font-size:12px;color:var(--text-muted);margin:0;">Tidak ada inventaris tetap.</p>';
        }

        let actionHtml = '';
        if (room.status_sarana === 'Tersedia') {
            const targetUrl = canBook
                ? bookingUrl + '?id_ruangan=' + room.id_ruangan
                : (isLoggedIn ? matriksUrl : loginUrl);
            const btnLabel = canBook ? 'Pinjam Ruang Ini' : (isLoggedIn ? 'Buka Matriks' : 'Masuk untuk Pinjam');
            actionHtml = '<a href="' + targetUrl + '" class="btn btn-primary" style="width:100%;">' + btnLabel + '</a>';
        } else {
            actionHtml = '<button type="button" class="btn btn-outline" style="width:100%;" disabled>Sedang ' + esc(room.status_sarana) + '</button>';
        }

        elInspBody.innerHTML =
            '<div style="margin-bottom: 12px;">' +
                '<div style="font-size: 18px; font-weight: 800; color: var(--primary);">' + esc(room.kode_ruangan) + '</div>' +
                '<div style="font-size: 13px; font-weight: 600;">' + esc(room.nama_ruangan) + '</div>' +
                '<div style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">' +
                    esc(room.nama_gedung) + ' &middot; Lt. ' + room.nomor_lantai + esc(sayap) +
                '</div>' +
            '</div>' +
            '<div class="selection-summary-total">' +
                '<span>Kapasitas</span><strong>' + room.kapasitas + ' Kursi</strong>' +
            '</div>' +
            '<div class="meta-eyebrow" style="margin-bottom: 6px;">Fasilitas Tetap</div>' +
            '<div class="selection-list">' + fasRows + '</div>' +
            '<div style="display:flex;flex-direction:column;gap:8px;">' +
                actionHtml +
                '<button type="button" id="btnOpenPubModal" class="btn btn-outline btn-sm" style="width:100%;">Perbesar Detail</button>' +
            '</div>';

        document.getElementById('btnOpenPubModal').addEventListener('click', function () {
            openRoomModal(room);
        });
    }

    function openRoomModal(room) {
        elModTitle.textContent = room.kode_ruangan + ' — ' + room.nama_ruangan;
        const sayap = (room.sayap_gedung && room.sayap_gedung !== 'None') ? ' · ' + room.sayap_gedung : '';

        let fasHtml = '<p style="color:var(--text-muted);margin:0;">Tidak ada fasilitas tetap tercatat.</p>';
        if (room.fasilitas.length > 0) {
            fasHtml = '<ul class="fasilitas-list">';
            room.fasilitas.forEach(function (f) {
                fasHtml += '<li><strong>' + esc(f.nama) + '</strong>: ' + f.jml + ' unit (' + f.baik + ' baik' + (f.rusak > 0 ? ', ' + f.rusak + ' rusak' : '') + ')</li>';
            });
            fasHtml += '</ul>';
        }

        elModBody.innerHTML =
            '<div class="detail-grid">' +
                '<div><div class="detail-label">Lokasi</div><div>' + esc(room.nama_gedung) + ' Lt. ' + room.nomor_lantai + esc(sayap) + '</div></div>' +
                '<div><div class="detail-label">Kategori</div><div>' + esc(room.kategori) + '</div></div>' +
                '<div><div class="detail-label">Kapasitas</div><div><strong>' + room.kapasitas + ' orang</strong></div></div>' +
                '<div><div class="detail-label">Status Jam Berjalan</div><div><span class="badge ' + statusBadgeClass(room.status_key) + '">' + esc(room.status_pakai) + '</span></div></div>' +
            '</div>' +
            '<div style="margin-top: 14px;">' +
                '<div class="detail-label" style="margin-bottom: 6px;">Inventaris Fasilitas Tetap</div>' +
                fasHtml +
            '</div>';

        if (room.status_sarana === 'Tersedia') {
            elModAct.href = canBook ? (bookingUrl + '?id_ruangan=' + room.id_ruangan) : (isLoggedIn ? matriksUrl : loginUrl);
            elModAct.textContent = canBook ? 'Pinjam Ruangan Ini' : (isLoggedIn ? 'Cek Matriks 24 Jam' : 'Masuk untuk Pinjam');
            elModAct.style.display = 'inline-flex';
        } else {
            elModAct.style.display = 'none';
        }

        elModal.classList.add('open');
        elModal.setAttribute('aria-hidden', 'false');
    }

    function closeRoomModal() {
        elModal.classList.remove('open');
        elModal.setAttribute('aria-hidden', 'true');
    }

    function renderAll() {
        const list = getFilteredRooms();
        elMetaCnt.textContent = list.length + ' Ruangan';

        // Update KPI strip dynamically
        let kKosong = 0, kTerpakai = 0, kGangguan = 0;
        list.forEach(function (r) {
            if (r.status_key === 'kosong') kKosong++;
            else if (r.status_key === 'kuliah' || r.status_key === 'booking') kTerpakai++;
            else kGangguan++;
        });
        document.getElementById('kpiTotal').textContent    = list.length;
        document.getElementById('kpiKosong').textContent   = kKosong;
        document.getElementById('kpiTerpakai').textContent = kTerpakai;
        document.getElementById('kpiGangguan').textContent = kGangguan;

        if (!list.length) {
            const emptyMsg = '<div style="padding: 36px; text-align: center; color: var(--text-muted);">Tidak ada ruangan yang cocok dengan filter pencarian.</div>';
            elSeatmap.innerHTML = emptyMsg;
            elTable.innerHTML   = emptyMsg;
            return;
        }

        // 1. Render Spatial Seat-Map
        const groups = {};
        list.forEach(function (r) {
            const sayap = (r.sayap_gedung && r.sayap_gedung !== 'None') ? ' · ' + r.sayap_gedung : '';
            const key = r.nama_gedung + sayap + ' · Lantai ' + r.nomor_lantai;
            if (!groups[key]) groups[key] = [];
            groups[key].push(r);
        });

        let mapHtml = '';
        Object.keys(groups).forEach(function (gName) {
            const items = groups[gName];
            mapHtml += '<div class="building-section">' +
                '<div class="building-section-title"><span>' + esc(gName) + '</span><span class="badge badge-neutral">' + items.length + ' ruang</span></div>' +
                '<div class="room-tile-grid">';
            items.forEach(function (r) {
                const selCls = (selectedRoomId === r.id_ruangan) ? ' selected' : '';
                mapHtml += '<button type="button" class="room-tile tile-' + r.status_key + selCls + '" data-rid="' + r.id_ruangan + '">' +
                    '<span class="room-tile-code">' + esc(r.kode_ruangan) + '</span>' +
                    '<span class="room-tile-meta">' + esc(r.kategori) + ' &middot; ' + r.kapasitas + ' org</span>' +
                    '<span class="room-tile-status">' + statusShort(r.status_key) + '</span>' +
                '</button>';
            });
            mapHtml += '</div></div>';
        });
        elSeatmap.innerHTML = mapHtml;

        // 2. Render Table View
        let tblHtml = '<table class="data-table"><thead><tr>' +
            '<th>Kode</th><th>Nama Ruangan</th><th>Lokasi</th><th>Kategori</th><th>Kapasitas</th><th>Status Jam Berjalan</th>' +
            '</tr></thead><tbody>';
        list.forEach(function (r) {
            const sayap = (r.sayap_gedung && r.sayap_gedung !== 'None') ? ' - ' + r.sayap_gedung : '';
            tblHtml += '<tr data-rid="' + r.id_ruangan + '" style="cursor:pointer;">' +
                '<td><strong>' + esc(r.kode_ruangan) + '</strong></td>' +
                '<td>' + esc(r.nama_ruangan) + '</td>' +
                '<td>' + esc(r.nama_gedung) + ' (Lt. ' + r.nomor_lantai + esc(sayap) + ')</td>' +
                '<td>' + esc(r.kategori) + '</td>' +
                '<td>' + r.kapasitas + ' kursi</td>' +
                '<td><span class="badge ' + statusBadgeClass(r.status_key) + '">' + esc(r.status_pakai) + '</span></td>' +
            '</tr>';
        });
        tblHtml += '</tbody></table>';
        elTable.innerHTML = tblHtml;

        // Bind click events
        const byId = {};
        list.forEach(function (r) { byId[r.id_ruangan] = r; });

        elSeatmap.querySelectorAll('.room-tile').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const rid = Number(btn.getAttribute('data-rid'));
                const rm = byId[rid];
                if (!rm) return;
                elSeatmap.querySelectorAll('.room-tile.selected').forEach(function (el) { el.classList.remove('selected'); });
                btn.classList.add('selected');
                renderInspector(rm);
                if (window.showToast) window.showToast('Ruangan ' + rm.kode_ruangan + ' dipilih (' + statusShort(rm.status_key) + ').', 'info');
            });
        });

        elTable.querySelectorAll('tbody tr[data-rid]').forEach(function (tr) {
            tr.addEventListener('click', function () {
                const rid = Number(tr.getAttribute('data-rid'));
                const rm = byId[rid];
                if (rm) {
                    renderInspector(rm);
                    openRoomModal(rm);
                }
            });
        });
    }

    elSearch.addEventListener('input', renderAll);
    elGedung.addEventListener('change', function () {
        renderAll();
        if (window.showToast) window.showToast('Filter gedung diperbarui.', 'info');
    });
    elStatus.addEventListener('change', renderAll);

    elToggle.addEventListener('click', function () {
        viewMode = (viewMode === 'map') ? 'table' : 'map';
        elSeatmap.style.display = (viewMode === 'map') ? 'block' : 'none';
        elTable.style.display   = (viewMode === 'table') ? 'block' : 'none';
        elToggle.textContent    = (viewMode === 'map') ? 'Tampilan Tabel' : 'Tampilan Denah';
    });

    elReset.addEventListener('click', function () {
        elSearch.value = '';
        elGedung.value = '';
        elStatus.value = '';
        renderAll();
        if (window.showToast) window.showToast('Filter pencarian direset.', 'info');
    });

    document.getElementById('pubModalClose').addEventListener('click', closeRoomModal);
    document.getElementById('pubModalCancel').addEventListener('click', closeRoomModal);
    elModal.addEventListener('click', function (e) { if (e.target === elModal) closeRoomModal(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && elModal.classList.contains('open')) closeRoomModal(); });

    renderAll();
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
