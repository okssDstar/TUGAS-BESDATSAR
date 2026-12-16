<?php
/**
 * File        : pages/laporan_eksekutif.php
 * Sistem      : MInjemPA
 * Deskripsi   : Halaman 3 Laporan Manajerial Eksekutif untuk Admin Sarpras
 *               dengan filter rentang tanggal dinamis dan dukungan cetak (@media print).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role([ROLE_ADMIN]);

$pageTitle  = 'Laporan Manajerial Eksekutif';
$useSidebar = true;

$pdo = getPDO();

$startDate = trim($_GET['start_date'] ?? date('Y-m-01'));
$endDate   = trim($_GET['end_date'] ?? date('Y-m-t'));

$dtS = DateTime::createFromFormat('Y-m-d', $startDate);
$dtE = DateTime::createFromFormat('Y-m-d', $endDate);
if (!$dtS || $dtS->format('Y-m-d') !== $startDate) {
    $startDate = date('Y-m-01');
}
if (!$dtE || $dtE->format('Y-m-d') !== $endDate) {
    $endDate = date('Y-m-t');
}
if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

// Laporan 1: Utilisasi Penggunaan Ruangan (COUNT DISTINCT id_booking & COUNT id_slot_waktu per gedung & ruangan)
$stmtLap1 = $pdo->prepare(
    "SELECT g.kode_gedung, g.nama_gedung,
            r.kode_ruangan, r.nama_ruangan, r.kapasitas,
            COUNT(DISTINCT CASE WHEN sb.kode_status IN ('APPROVED', 'COMPLETED') THEN br.id_booking END) AS total_booking,
            COUNT(CASE WHEN sb.kode_status IN ('APPROVED', 'COMPLETED') THEN bds.id_slot_waktu END) AS total_slot_terpakai
     FROM ruangan r
     INNER JOIN lantai l ON r.id_lantai = l.id_lantai
     INNER JOIN gedung g ON l.id_gedung = g.id_gedung
     LEFT JOIN booking_ruangan br
            ON r.id_ruangan = br.id_ruangan
           AND br.tanggal_booking BETWEEN :s1 AND :e1
     LEFT JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
     LEFT JOIN booking_detail_slot bds ON br.id_booking = bds.id_booking
     GROUP BY g.id_gedung, g.kode_gedung, g.nama_gedung, r.id_ruangan, r.kode_ruangan, r.nama_ruangan, r.kapasitas
     ORDER BY total_slot_terpakai DESC, total_booking DESC, g.kode_gedung ASC, r.kode_ruangan ASC"
);
$stmtLap1->execute([':s1' => $startDate, ':e1' => $endDate]);
$lap1 = $stmtLap1->fetchAll();

// Laporan 2: Rekapitulasi Peminjaman per Program Studi & Kategori Kegiatan
$stmtLap2 = $pdo->prepare(
    "SELECT COALESCE(ps_m.nama_prodi, ps_d.nama_prodi, 'Unit / Fakultas') AS nama_prodi,
            kkg.nama_kategori_kegiatan,
            COUNT(br.id_booking) AS total_pengajuan,
            SUM(CASE WHEN sb.kode_status IN ('APPROVED', 'COMPLETED') THEN 1 ELSE 0 END) AS total_disetujui,
            SUM(CASE WHEN sb.kode_status = 'CANCELLED' THEN 1 ELSE 0 END) AS total_dibatalkan
     FROM booking_ruangan br
     INNER JOIN kategori_kegiatan kkg ON br.id_kategori_kegiatan = kkg.id_kategori_kegiatan
     INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
     INNER JOIN users u ON br.id_user = u.id_user
     LEFT JOIN mahasiswa m ON u.id_user = m.id_user
     LEFT JOIN program_studi ps_m ON m.id_prodi = ps_m.id_prodi
     LEFT JOIN dosen d ON u.id_user = d.id_user
     LEFT JOIN program_studi ps_d ON d.id_prodi = ps_d.id_prodi
     WHERE br.tanggal_booking BETWEEN :s2 AND :e2
     GROUP BY COALESCE(ps_m.nama_prodi, ps_d.nama_prodi, 'Unit / Fakultas'), kkg.id_kategori_kegiatan, kkg.nama_kategori_kegiatan
     ORDER BY total_pengajuan DESC, nama_prodi ASC"
);
$stmtLap2->execute([':s2' => $startDate, ':e2' => $endDate]);
$lap2 = $stmtLap2->fetchAll();

// Laporan 3: Rekapitulasi Pemeliharaan Sarana & Total Biaya Kerusakan per Gedung
$stmtLap3 = $pdo->prepare(
    "SELECT g.kode_gedung, g.nama_gedung,
            COUNT(rm.id_maintenance) AS total_kasus,
            COALESCE(SUM(rm.biaya_perbaikan), 0) AS total_biaya
     FROM gedung g
     LEFT JOIN lantai l ON g.id_gedung = l.id_gedung
     LEFT JOIN ruangan r ON l.id_lantai = r.id_lantai
     LEFT JOIN riwayat_maintenance rm
            ON r.id_ruangan = rm.id_ruangan
           AND rm.tanggal_perbaikan BETWEEN :s3 AND :e3
     WHERE g.kode_gedung NOT IN ('LAB-SAINS', 'PKO-MIPA')
     GROUP BY g.id_gedung, g.kode_gedung, g.nama_gedung
     ORDER BY total_biaya DESC, total_kasus DESC, g.kode_gedung ASC"
);
$stmtLap3->execute([':s3' => $startDate, ':e3' => $endDate]);
$lap3 = $stmtLap3->fetchAll();

$grandBiaya = array_sum(array_map(static fn(array $r): float => (float) $r['total_biaya'], $lap3));
$grandKasus = array_sum(array_map(static fn(array $r): int => (int) $r['total_kasus'], $lap3));

require __DIR__ . '/../includes/header.php';
?>

<div class="card no-print">
    <div class="card-header">
        <div>
            <h2 class="card-title">Filter Periode Laporan Eksekutif</h2>
            <small style="color: var(--text-muted);">Pilih rentang tanggal untuk mengagregasi data utilisasi, peminjaman prodi, dan biaya pemeliharaan.</small>
        </div>
        <button type="button" onclick="window.print()" class="btn btn-primary">Cetak Laporan (Print / PDF)</button>
    </div>
    <div class="card-body">
        <form method="GET" action="" class="matriks-filters">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="start_date" class="form-label">Dari Tanggal</label>
                <input type="date" id="start_date" name="start_date" class="form-control" value="<?= e($startDate) ?>" required>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="end_date" class="form-label">Sampai Tanggal</label>
                <input type="date" id="end_date" name="end_date" class="form-control" value="<?= e($endDate) ?>" required>
            </div>
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary">Terapkan Periode</button>
                <a href="<?= e(base_url('pages/laporan_eksekutif.php')) ?>" class="btn btn-outline">Bulan Ini</a>
            </div>
        </form>
    </div>
</div>

<div class="print-header">
    <h2>LAPORAN MANAJERIAL EKSEKUTIF — MInjemPA FPMIPA UPI</h2>
    <p>Periode Evaluasi: <?= e(date('d M Y', strtotime($startDate))) ?> s.d. <?= e(date('d M Y', strtotime($endDate))) ?> &middot; Dicetak: <?= date('d M Y H:i') ?> WIB</p>
</div>

<!-- LAPORAN 1 -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">1. Laporan Utilisasi Penggunaan Ruangan per Gedung</h3>
        <span class="badge badge-info"><?= count($lap1) ?> ruangan</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Gedung</th>
                    <th>Kode &amp; Nama Ruangan</th>
                    <th>Kapasitas</th>
                    <th>Jumlah Transaksi Booking</th>
                    <th>Total Slot Sesi Terpakai</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lap1 as $r): ?>
                    <tr>
                        <td><?= e(format_nama_gedung((string) $r['nama_gedung'], (string) $r['kode_gedung'])) ?></td>
                        <td><strong><code><?= e($r['kode_ruangan']) ?></code></strong> &mdash; <?= e($r['nama_ruangan']) ?></td>
                        <td><?= (int) $r['kapasitas'] ?> org</td>
                        <td><?= (int) $r['total_booking'] ?> transaksi</td>
                        <td><strong><?= (int) $r['total_slot_terpakai'] ?> slot</strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- LAPORAN 2 -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">2. Rekapitulasi Peminjaman per Program Studi &amp; Kategori Kegiatan</h3>
        <span class="badge badge-info"><?= count($lap2) ?> kelompok</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Program Studi / Unit</th>
                    <th>Kategori Kegiatan</th>
                    <th>Total Pengajuan</th>
                    <th>Disetujui / Selesai</th>
                    <th>Dibatalkan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($lap2)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 24px; color: var(--text-muted);">
                            Tidak ada data peminjaman pada rentang tanggal terpilih.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($lap2 as $r): ?>
                        <tr>
                            <td><strong><?= e($r['nama_prodi']) ?></strong></td>
                            <td><?= e($r['nama_kategori_kegiatan']) ?></td>
                            <td><?= (int) $r['total_pengajuan'] ?></td>
                            <td><span class="badge badge-success"><?= (int) $r['total_disetujui'] ?></span></td>
                            <td><span class="badge badge-neutral"><?= (int) $r['total_dibatalkan'] ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- LAPORAN 3 -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">3. Rekapitulasi Pemeliharaan Sarana &amp; Total Biaya Kerusakan per Gedung</h3>
        <span class="badge badge-warning">Total: Rp <?= number_format($grandBiaya, 0, ',', '.') ?></span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kode Gedung</th>
                    <th>Nama Gedung</th>
                    <th>Jumlah Kasus Perbaikan</th>
                    <th>Total Biaya Pemeliharaan</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lap3 as $r): ?>
                    <tr>
                        <td><code><?= e($r['kode_gedung']) ?></code></td>
                        <td><strong><?= e(format_nama_gedung((string) $r['nama_gedung'], (string) $r['kode_gedung'])) ?></strong></td>
                        <td><?= (int) $r['total_kasus'] ?> kasus</td>
                        <td><strong>Rp <?= number_format((float) $r['total_biaya'], 0, ',', '.') ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="background-color: #f8fafc; font-weight: 700;">
                    <td colspan="2">TOTAL KESELURUHAN</td>
                    <td><?= $grandKasus ?> kasus</td>
                    <td>Rp <?= number_format($grandBiaya, 0, ',', '.') ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
