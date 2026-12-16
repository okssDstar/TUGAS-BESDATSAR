<?php
/**
 * File        : pages/matriks.php
 * Sistem      : MInjemPA — Manajemen & Peminjaman Ruangan FPMIPA UPI
 * Deskripsi   : Halaman Matriks Ketersediaan Ruangan visual interaktif.
 *               Slot waktu disusun menurun (grid 4 kolom x 2 baris per ruangan)
 *               agar seluruh slot langsung terlihat tanpa perlu scroll horizontal.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_login(); // Wajib login agar hanya civitas/admin yang bisa mengakses matriks

$pageTitle  = 'Matriks Ketersediaan Ruangan';
$useSidebar = true;

$pdo     = getPDO();
$role    = current_role();
// Hanya Mahasiswa/Ormawa, Dosen, dan Admin Sarpras yang memiliki tombol pinjam
$canBook = in_array($role, [ROLE_MAHASISWA, ROLE_DOSEN, ROLE_ADMIN], true);
$today   = date('Y-m-d');

// Ambil daftar gedung utama (tanpa Lab-Sains & Pusat Ormawa) dan kategori untuk dropdown filter
$gedungList   = $pdo->query("SELECT kode_gedung, nama_gedung FROM gedung WHERE kode_gedung NOT IN ('LAB-SAINS', 'PKO-MIPA') ORDER BY kode_gedung ASC")->fetchAll();
$kategoriList = $pdo->query('SELECT id_kategori_ruangan, nama_kategori FROM kategori_ruangan ORDER BY nama_kategori ASC')->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<!-- Bilah Tahapan Pengajuan (tanpa angka) -->
<div class="step-bar">
    <div class="step-item active">
        <span>Pilih Ruangan &amp; Slot</span>
    </div>
    <div class="step-item">
        <span>Formulir &amp; Berkas Izin</span>
    </div>
    <div class="step-item">
        <span>Auto-Approval &amp; Tiket</span>
    </div>
</div>

<!-- Bilah Filter Matriks (Tanggal, Lokasi, Kategori, dan Pencarian Cepat) -->
<div class="card">
    <div class="card-body" style="padding: 16px 20px;">
        <form id="filterForm" class="matriks-filters" onsubmit="return false;">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="filterTanggal" class="form-label">Tanggal (Weekday / Weekend)</label>
                <input type="date" id="filterTanggal" class="form-control" value="<?= e($today) ?>">
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="filterGedung" class="form-label">Lokasi</label>
                <select id="filterGedung" class="form-control">
                    <option value="">Semua Lokasi</option>
                    <?php foreach ($gedungList as $g): ?>
                        <option value="<?= e($g['kode_gedung']) ?>"><?= e(format_nama_gedung((string) $g['nama_gedung'], (string) $g['kode_gedung'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="filterKategori" class="form-label">Kategori Ruangan</label>
                <select id="filterKategori" class="form-control">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($kategoriList as $k): ?>
                        <option value="<?= (int) $k['id_kategori_ruangan'] ?>"><?= e($k['nama_kategori']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="filterKeyword" class="form-label">Cari Cepat Ruang</label>
                <input type="text" id="filterKeyword" class="form-control" placeholder="Kode ruang (misal: C-102)...">
            </div>
            <div style="display: flex; align-items: flex-end;">
                <button type="button" id="btnReset" class="btn btn-outline" style="width: 100%;">Reset Hari Ini</button>
            </div>
        </form>
    </div>
</div>

<!-- Tata Letak 2 Kolom: Panel Ringkasan Kiri + Matriks Grid Menurun di Kanan (Tanpa Scroll Horizontal) -->
<div class="matriks-workspace">
    <!-- Kolom Kiri: Info Tanggal, Daftar Slot Terpilih, & Legenda Warna -->
    <aside class="matriks-side-stack">
        <!-- Kartu Tanggal & Jumlah Ruangan -->
        <div class="seatmap-right-panel">
            <div class="meta-block" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                <div>
                    <div class="meta-eyebrow">Tanggal Dipilih</div>
                    <div style="font-size: 15px; font-weight: 700; color: var(--text-primary);" id="metaDayName">-</div>
                    <div style="font-size: 12px; color: var(--text-muted);" id="matriksCount">- ruangan</div>
                </div>
                <div class="meta-date-box" style="margin-top: 0;">
                    <span class="meta-day-num" id="metaDayNum"><?= date('d') ?></span>
                    <span class="meta-day-month" id="metaMonthYear"><?= date('M Y') ?></span>
                </div>
            </div>
        </div>

        <!-- Panel Pilihan Multi-Sesi -->
        <div class="seatmap-left-panel">
            <div class="panel-head">
                <h2 class="panel-head-title">Slot Terpilih</h2>
                <span class="badge badge-neutral" id="selRoomBadge">Belum ada</span>
            </div>
            <div class="panel-inner">
                <div id="selectionList" class="selection-list">
                    <p style="margin: 0; color: var(--text-muted); font-size: 12.5px;">
                        Klik sel berwarna <strong>Hijau</strong> pada daftar ruangan untuk melihat detail atau memilih beberapa slot waktu sekaligus.
                    </p>
                </div>

                <div class="selection-summary-total">
                    <span>Total Sesi</span>
                    <strong id="selTotalCount">0 Sesi</strong>
                </div>

                <div class="selection-actions">
                    <button type="button" id="btnClearSelection" class="btn btn-outline btn-sm" disabled>Batal</button>
                    <a href="#" id="btnProceedBooking" class="btn btn-primary btn-sm" style="pointer-events: none; opacity: 0.5;">Lanjut</a>
                </div>
            </div>
        </div>

        <!-- Legenda Warna Status -->
        <div class="seatmap-right-panel">
            <div class="meta-block">
                <div class="meta-eyebrow">Legenda Status</div>
                <div style="display: flex; flex-direction: column; gap: 7px; margin-top: 8px; font-size: 12px;">
                    <span class="legend-item"><span class="legend-dot cell-available"></span> Kosong / Tersedia</span>
                    <span class="legend-item"><span class="legend-dot cell-selected"></span> Terpilih Anda</span>
                    <span class="legend-item"><span class="legend-dot cell-jadwal"></span> Jadwal Kuliah Tetap</span>
                    <span class="legend-item"><span class="legend-dot cell-booked"></span> Booking Disetujui</span>
                    <span class="legend-item"><span class="legend-dot cell-unavailable"></span> Maintenance / Tutup</span>
                </div>
            </div>
        </div>
    </aside>

    <!-- Kolom Utama: Matriks Ruangan & Slot Menurun (Zero Horizontal Scroll) -->
    <section class="seatmap-center-panel" style="min-width: 0;">
        <div class="map-stage-bar" id="matriksHeading">
            Memuat Matriks Ketersediaan...
        </div>
        <div id="matriksContainer">
            <div style="padding: 36px; text-align: center; color: var(--text-muted);">
                Sedang memuat data matriks ketersediaan ruangan...
            </div>
        </div>
    </section>
</div>

<!-- Modal Detail Ruangan & Slot -->
<div id="roomModal" class="modal-backdrop" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-header">
            <h3 class="modal-title" id="modalTitle">Detail Ruangan</h3>
            <button type="button" class="modal-close" id="modalCloseBtn" aria-label="Tutup">&times;</button>
        </div>
        <div class="modal-body" id="modalBody"></div>
        <div class="modal-footer" id="modalFooter">
            <button type="button" class="btn btn-outline" id="modalCancelBtn">Tutup</button>
            <button type="button" class="btn btn-outline" id="modalToggleSlotBtn" style="display: none;">+ Tambah ke Pilihan</button>
            <a href="#" id="modalBookBtn" class="btn btn-primary" style="display: none;">Pinjam Ruangan Ini</a>
        </div>
    </div>
</div>

<script>
(function () {
    // Konfigurasi endpoint API dan URL tujuan form booking
    const apiUrl      = <?= json_encode(base_url('api/get_matriks.php')) ?>;
    const bookingUrl  = <?= json_encode(base_url('pages/booking_form.php')) ?>;
    const canBook     = <?= $canBook ? 'true' : 'false' ?>;
    const todayStr    = <?= json_encode($today) ?>;
    const bulanIndo   = ['JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES'];

    // Referensi elemen DOM filter & panel informasi
    const elTanggal   = document.getElementById('filterTanggal');
    const elGedung    = document.getElementById('filterGedung');
    const elKategori  = document.getElementById('filterKategori');
    const elKeyword   = document.getElementById('filterKeyword');
    const elBtnReset  = document.getElementById('btnReset');
    const elHeading   = document.getElementById('matriksHeading');
    const elCount     = document.getElementById('matriksCount');
    const elContainer = document.getElementById('matriksContainer');

    const elMetaDay   = document.getElementById('metaDayNum');
    const elMetaMon   = document.getElementById('metaMonthYear');
    const elMetaNama  = document.getElementById('metaDayName');

    const elSelBadge  = document.getElementById('selRoomBadge');
    const elSelList   = document.getElementById('selectionList');
    const elSelCount  = document.getElementById('selTotalCount');
    const elBtnClear  = document.getElementById('btnClearSelection');
    const elBtnNext   = document.getElementById('btnProceedBooking');

    const elModal     = document.getElementById('roomModal');
    const elModalTit  = document.getElementById('modalTitle');
    const elModalBody = document.getElementById('modalBody');
    const elModalTog  = document.getElementById('modalToggleSlotBtn');
    const elModalBook = document.getElementById('modalBookBtn');

    // State data matriks dan slot yang sedang dipilih pengguna
    let currentData = null;
    let selectedRoom = null;
    let selectedSlots = [];
    let activeModalCtx = null;

    // Helper escape HTML agar terhindar dari XSS saat merender string dinamis
    function esc(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    // Format label grup lokasi tanpa kata "Gedung" dan "Sayap"
    function formatGroupLabel(room) {
        let label = room.nama_gedung;
        if (room.sayap_gedung && room.sayap_gedung !== 'None') {
            label += ' · ' + room.sayap_gedung;
        }
        label += ' · Lantai ' + room.nomor_lantai;
        return label;
    }

    // Cek apakah kombinasi ruangan & slot tertentu sedang dipilih user
    function isSlotSelected(rid, sid) {
        return selectedRoom && selectedRoom.id_ruangan === rid &&
            selectedSlots.some(function (s) { return s.id_slot_waktu === sid; });
    }

    // Perbarui isi panel kiri "Slot Terpilih" dan tautan "Lanjut" ke form booking
    function updateSelectionPanel() {
        if (!selectedRoom || selectedSlots.length === 0) {
            elSelBadge.className = 'badge badge-neutral';
            elSelBadge.textContent = 'Belum ada';
            elSelList.innerHTML = '<p style="margin:0;color:var(--text-muted);font-size:12.5px;">Klik sel berwarna <strong>Hijau</strong> pada daftar ruangan untuk melihat detail atau memilih beberapa slot waktu sekaligus.</p>';
            elSelCount.textContent = '0 Sesi';
            elBtnClear.disabled = true;
            elBtnNext.style.pointerEvents = 'none';
            elBtnNext.style.opacity = '0.5';
            elBtnNext.href = '#';
            return;
        }

        elSelBadge.className = 'badge badge-info';
        elSelBadge.textContent = selectedRoom.kode_ruangan;

        let rowsHtml = '';
        // Urutkan slot terpilih berdasarkan jam mulai
        selectedSlots.sort(function (a, b) { return a.jam_mulai.localeCompare(b.jam_mulai); });
        selectedSlots.forEach(function (s) {
            rowsHtml += '<div class="selection-row">' +
                '<div class="selection-row-main">' +
                    '<span class="selection-row-code">' + esc(selectedRoom.kode_ruangan) + ' &middot; ' + esc(s.kode_slot) + '</span>' +
                    '<span class="selection-row-sub">' + esc(s.jam_mulai + ' - ' + s.jam_selesai) + '</span>' +
                '</div>' +
                '<button type="button" class="selection-remove-btn" data-remove-sid="' + s.id_slot_waktu + '" title="Hapus slot">&times;</button>' +
            '</div>';
        });
        elSelList.innerHTML = rowsHtml;

        // Tombol hapus (x) per item slot di panel kiri
        elSelList.querySelectorAll('[data-remove-sid]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const sid = Number(btn.getAttribute('data-remove-sid'));
                selectedSlots = selectedSlots.filter(function (s) { return s.id_slot_waktu !== sid; });
                if (selectedSlots.length === 0) selectedRoom = null;
                updateSelectionPanel();
                renderMatriks();
            });
        });

        elSelCount.textContent = selectedSlots.length + ' Sesi';
        elBtnClear.disabled = false;

        // Rangkai URL menuju formulir booking lengkap dengan daftar ID slot terpilih
        const slotIds = selectedSlots.map(function (s) { return s.id_slot_waktu; }).join(',');
        const params = new URLSearchParams({
            id_ruangan: selectedRoom.id_ruangan,
            tanggal: currentData.tanggal,
            slots: slotIds
        });
        elBtnNext.href = bookingUrl + '?' + params.toString();
        elBtnNext.style.pointerEvents = 'auto';
        elBtnNext.style.opacity = '1';
    }

    // Tambah atau hapus slot dari daftar pilihan (1 transaksi booking hanya untuk 1 ruangan)
    function toggleSlotSelection(room, slot) {
        if (!selectedRoom || selectedRoom.id_ruangan !== room.id_ruangan) {
            if (selectedRoom && selectedSlots.length > 0 && window.showToast) {
                window.showToast('Pilihan dialihkan ke ruangan ' + room.kode_ruangan + '.', 'info');
            }
            selectedRoom = room;
            selectedSlots = [slot];
        } else {
            const exists = selectedSlots.some(function (s) { return s.id_slot_waktu === slot.id_slot_waktu; });
            if (exists) {
                selectedSlots = selectedSlots.filter(function (s) { return s.id_slot_waktu !== slot.id_slot_waktu; });
                if (selectedSlots.length === 0) selectedRoom = null;
            } else {
                selectedSlots.push(slot);
                if (window.showToast) {
                    window.showToast(room.kode_ruangan + ' slot ' + slot.kode_slot + ' ditambahkan.', 'success');
                }
            }
        }
        updateSelectionPanel();
        renderMatriks();
    }

    // Buka modal detail kapasitas, fasilitas tetap, dan status slot
    function openModal(room, slot, cell) {
        activeModalCtx = { room: room, slot: slot, cell: cell };
        elModalTit.textContent = room.kode_ruangan + ' — ' + room.nama_ruangan;

        let statusBadge = '';
        if (cell.status === 'available') {
            statusBadge = '<span class="badge badge-success">Kosong / Tersedia</span>';
        } else if (cell.status === 'jadwal') {
            statusBadge = '<span class="badge badge-info">Jadwal Kuliah Tetap</span>';
        } else if (cell.status === 'booked') {
            statusBadge = '<span class="badge badge-warning">Booking Disetujui</span>';
        } else {
            statusBadge = '<span class="badge badge-danger">' + esc(cell.label) + '</span>';
        }

        let fasHtml = '';
        if (room.fasilitas && room.fasilitas.length > 0) {
            fasHtml = '<ul class="fasilitas-list">';
            room.fasilitas.forEach(function (f) {
                const rusakInfo = f.kondisi_rusak > 0
                    ? ' <span class="badge badge-danger">' + f.kondisi_rusak + ' rusak</span>'
                    : '';
                fasHtml += '<li><strong>' + esc(f.nama_fasilitas) + '</strong>: ' +
                    f.jumlah + ' unit (' + f.kondisi_baik + ' baik)' + rusakInfo + '</li>';
            });
            fasHtml += '</ul>';
        } else {
            fasHtml = '<p style="color: var(--text-muted); margin: 0;">Tidak ada data fasilitas tetap.</p>';
        }

        elModalBody.innerHTML =
            '<div class="detail-grid">' +
                '<div><div class="detail-label">Lokasi</div><div>' + esc(formatGroupLabel(room)) + '</div></div>' +
                '<div><div class="detail-label">Kategori</div><div>' + esc(room.nama_kategori) + '</div></div>' +
                '<div><div class="detail-label">Kapasitas</div><div><strong>' + room.kapasitas + ' orang</strong></div></div>' +
                '<div><div class="detail-label">Tanggal &amp; Slot</div><div>' +
                    esc(currentData.hari + ', ' + currentData.tanggal) + '<br>' +
                    '<code>' + esc(slot.kode_slot) + '</code> (' + esc(slot.jam_mulai + ' - ' + slot.jam_selesai) + ')' +
                '</div></div>' +
            '</div>' +
            '<div style="margin: 14px 0;">' +
                '<div class="detail-label" style="margin-bottom: 4px;">Status Slot</div>' +
                '<div style="margin-bottom: 6px;">' + statusBadge + '</div>' +
                '<div style="font-size: 13px; color: var(--text-secondary);">' + esc(cell.detail) + '</div>' +
            '</div>' +
            '<div style="margin-top: 14px;">' +
                '<div class="detail-label" style="margin-bottom: 6px;">Fasilitas Tetap Ruangan</div>' +
                fasHtml +
            '</div>';

        // Tombol aksi hanya muncul jika slot kosong (hijau) dan user punya hak booking
        if (cell.status === 'available' && canBook) {
            const picked = isSlotSelected(room.id_ruangan, slot.id_slot_waktu);
            elModalTog.textContent = picked ? 'Hapus dari Pilihan' : '+ Pilih Slot Ini';
            elModalTog.style.display = 'inline-flex';

            const params = new URLSearchParams({
                id_ruangan: room.id_ruangan,
                tanggal: currentData.tanggal,
                slot: slot.id_slot_waktu
            });
            elModalBook.href = bookingUrl + '?' + params.toString();
            elModalBook.style.display = 'inline-flex';
        } else {
            elModalTog.style.display  = 'none';
            elModalBook.style.display = 'none';
        }

        elModal.classList.add('open');
        elModal.setAttribute('aria-hidden', 'false');
    }

    function closeModal() {
        elModal.classList.remove('open');
        elModal.setAttribute('aria-hidden', 'true');
    }

    elModalTog.addEventListener('click', function () {
        if (!activeModalCtx) return;
        toggleSlotSelection(activeModalCtx.room, activeModalCtx.slot);
        closeModal();
    });

    document.getElementById('modalCloseBtn').addEventListener('click', closeModal);
    document.getElementById('modalCancelBtn').addEventListener('click', closeModal);
    elModal.addEventListener('click', function (e) { if (e.target === elModal) closeModal(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && elModal.classList.contains('open')) closeModal(); });

    elBtnClear.addEventListener('click', function () {
        selectedRoom = null;
        selectedSlots = [];
        updateSelectionPanel();
        renderMatriks();
        if (window.showToast) window.showToast('Pilihan slot dikosongkan.', 'info');
    });

    // Render daftar ruangan beserta seluruh slot waktunya dalam tata letak menurun (tanpa scroll samping)
    function renderMatriks() {
        if (!currentData) return;

        // Filter instan di sisi klien berdasarkan kata kunci kode/nama ruang
        const kw = elKeyword.value.trim().toLowerCase();
        const filteredRooms = currentData.rooms.filter(function (r) {
            if (!kw) return true;
            return (r.kode_ruangan + ' ' + r.nama_ruangan + ' ' + r.nama_kategori).toLowerCase().includes(kw);
        });

        elHeading.textContent = 'MATRIKS KETERSEDIAAN — ' + currentData.hari.toUpperCase() + ', ' + currentData.tanggal;
        elCount.textContent = filteredRooms.length + ' ruangan';

        // Perbarui kotak tanggal di kolom kiri
        const parts = currentData.tanggal.split('-');
        if (parts.length === 3) {
            elMetaDay.textContent = parts[2];
            elMetaMon.textContent = (bulanIndo[Number(parts[1]) - 1] || '') + ' ' + parts[0];
        }
        elMetaNama.textContent = currentData.hari;

        if (!filteredRooms.length) {
            elContainer.innerHTML = '<div style="padding: 36px; text-align: center; color: var(--text-muted);">Tidak ada ruangan yang sesuai dengan filter yang dipilih.</div>';
            return;
        }

        let html = '';
        let lastGroup = '';

        filteredRooms.forEach(function (room) {
            const groupLabel = formatGroupLabel(room);
            // Tampilkan pemisah grup lokasi setiap kali gedung/sayap/lantai berubah
            if (groupLabel !== lastGroup) {
                lastGroup = groupLabel;
                html += '<div class="matriks-group-banner">' + esc(groupLabel) + '</div>';
            }

            html += '<div class="matriks-room-block">';
            html += '<div class="matriks-room-head">' +
                        '<div class="matriks-room-title">' +
                            '<span class="room-code">' + esc(room.kode_ruangan) + '</span>' +
                            '<span class="matriks-room-name">' + esc(room.nama_ruangan) + '</span>' +
                        '</div>' +
                        '<div class="room-sub">' + esc(room.nama_kategori) + ' &middot; Kapasitas ' + room.kapasitas + ' org</div>' +
                    '</div>';

            // Grid slot 4 kolom x 2 baris per ruangan agar tidak ada scroll horizontal
            html += '<div class="matriks-slot-grid">';
            currentData.slots.forEach(function (s) {
                const cell   = room.cells[s.id_slot_waktu];
                const picked = isSlotSelected(room.id_ruangan, s.id_slot_waktu);
                const cls    = 'matriks-slot-btn ' + (picked ? 'cell-selected' : ('cell-' + cell.status));
                const txt    = picked ? 'Dipilih' : cell.label;

                html += '<button type="button" class="' + cls + '" ' +
                            'data-room="' + room.id_ruangan + '" ' +
                            'data-slot="' + s.id_slot_waktu + '" ' +
                            'title="' + esc(cell.detail) + '">' +
                            '<div class="matriks-slot-top">' +
                                '<span class="matriks-slot-code">' + esc(s.kode_slot) + '</span>' +
                                '<span class="matriks-slot-time">' + esc(s.jam_mulai) + '-' + esc(s.jam_selesai) + '</span>' +
                            '</div>' +
                            '<div class="matriks-slot-status">' + esc(txt) + '</div>' +
                        '</button>';
            });
            html += '</div></div>';
        });

        elContainer.innerHTML = html;

        // Pasang event klik untuk membuka modal detail ruangan & slot
        const roomById = {};
        filteredRooms.forEach(function (r) { roomById[r.id_ruangan] = r; });
        const slotById = {};
        currentData.slots.forEach(function (s) { slotById[s.id_slot_waktu] = s; });

        elContainer.querySelectorAll('.matriks-slot-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const rid = Number(btn.getAttribute('data-room'));
                const sid = Number(btn.getAttribute('data-slot'));
                const room = roomById[rid];
                const slot = slotById[sid];
                if (room && slot) {
                    openModal(room, slot, room.cells[sid]);
                }
            });
        });
    }

    // Muat ulang data ketersediaan dari endpoint JSON sesuai filter tanggal/lokasi/kategori
    async function loadMatriks() {
        selectedRoom = null;
        selectedSlots = [];
        updateSelectionPanel();

        const params = new URLSearchParams({
            tanggal: elTanggal.value || todayStr,
            gedung: elGedung.value,
            kategori: elKategori.value
        });

        elContainer.innerHTML = '<div style="padding: 36px; text-align: center; color: var(--text-muted);">Memuat data matriks...</div>';

        try {
            const resp = await fetch(apiUrl + '?' + params.toString(), {
                headers: { 'Accept': 'application/json' }
            });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                throw new Error(data.message || 'Gagal memuat matriks.');
            }
            currentData = data;
            renderMatriks();
        } catch (err) {
            elContainer.innerHTML = '<div class="alert alert-danger" style="margin: 16px;">' + esc(err.message) + '</div>';
        }
    }

    elTanggal.addEventListener('change', loadMatriks);
    elGedung.addEventListener('change', loadMatriks);
    elKategori.addEventListener('change', loadMatriks);
    elKeyword.addEventListener('input', renderMatriks);
    elBtnReset.addEventListener('click', function () {
        elTanggal.value = todayStr;
        elGedung.value = '';
        elKategori.value = '';
        elKeyword.value = '';
        loadMatriks();
        if (window.showToast) window.showToast('Matriks direset ke hari ini.', 'info');
    });

    loadMatriks();
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
