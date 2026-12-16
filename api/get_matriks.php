<?php
/**
 * File        : api/get_matriks.php
 * Sistem      : MInjemPA
 * Deskripsi   : Endpoint JSON untuk data Matriks Ketersediaan Ruangan
 *               berdasarkan tanggal (weekday/weekend), gedung, dan kategori ruangan.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Sesi berakhir. Silakan login kembali.']);
    exit;
}

$pdo = getPDO();

// Validasi parameter tanggal (default hari ini)
$tanggal = trim($_GET['tanggal'] ?? date('Y-m-d'));
$dt = DateTime::createFromFormat('Y-m-d', $tanggal);
if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Format tanggal tidak valid (gunakan YYYY-MM-DD).']);
    exit;
}

$kodeGedung  = trim($_GET['gedung'] ?? '');
$idKategori  = isset($_GET['kategori']) && $_GET['kategori'] !== '' ? (int) $_GET['kategori'] : null;

// Konversi hari PHP (0=Minggu .. 6=Sabtu) ke ENUM hari database
$hariMap = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$hariIndonesia = $hariMap[(int) $dt->format('w')];

try {
    // 1. Ambil seluruh slot waktu tatap muka (is_tatap_muka = 1)
    $slots = $pdo->query(
        "SELECT id_slot_waktu, kode_slot,
                TIME_FORMAT(jam_mulai, '%H:%i') AS jam_mulai,
                TIME_FORMAT(jam_selesai, '%H:%i') AS jam_selesai
         FROM slot_waktu
         WHERE is_tatap_muka = 1
         ORDER BY jam_mulai ASC"
    )->fetchAll();

    // 2. Ambil daftar ruangan beserta gedung, lantai, sayap, kategori, dan status fisik
    $sqlRuang = "
        SELECT r.id_ruangan, r.kode_ruangan, r.nama_ruangan, r.kapasitas,
               g.id_gedung, g.kode_gedung, g.nama_gedung,
               l.nomor_lantai, l.sayap_gedung,
               kr.id_kategori_ruangan, kr.nama_kategori,
               sr.nama_status AS status_fisik
        FROM ruangan r
        INNER JOIN lantai l ON r.id_lantai = l.id_lantai
        INNER JOIN gedung g ON l.id_gedung = g.id_gedung
        INNER JOIN kategori_ruangan kr ON r.id_kategori_ruangan = kr.id_kategori_ruangan
        INNER JOIN status_ruangan sr ON r.id_status_ruangan = sr.id_status_ruangan
        WHERE 1=1
    ";
    $paramsRuang = [];

    if ($kodeGedung !== '') {
        $sqlRuang .= ' AND g.kode_gedung = :gedung';
        $paramsRuang[':gedung'] = $kodeGedung;
    }

    if ($idKategori !== null && $idKategori > 0) {
        $sqlRuang .= ' AND kr.id_kategori_ruangan = :kategori';
        $paramsRuang[':kategori'] = $idKategori;
    }

    $sqlRuang .= "
        ORDER BY g.kode_gedung ASC,
                 FIELD(l.sayap_gedung, 'East', 'South', 'North', 'West', 'Central', 'None'),
                 l.nomor_lantai ASC,
                 r.kode_ruangan ASC
    ";

    $stmtRuang = $pdo->prepare($sqlRuang);
    $stmtRuang->execute($paramsRuang);
    $rooms = $stmtRuang->fetchAll();

    if (empty($rooms)) {
        echo json_encode([
            'success' => true,
            'tanggal' => $tanggal,
            'hari'    => $hariIndonesia,
            'slots'   => $slots,
            'rooms'   => [],
        ]);
        exit;
    }

    $roomIds = array_map(static fn(array $r): int => (int) $r['id_ruangan'], $rooms);
    $placeholders = implode(',', array_fill(0, count($roomIds), '?'));

    // 3. Ambil fasilitas tetap per ruangan dari ruangan_fasilitas
    $stmtFas = $pdo->prepare(
        "SELECT rf.id_ruangan, f.nama_fasilitas, f.kode_fasilitas,
                rf.jumlah, rf.kondisi_baik, rf.kondisi_rusak
         FROM ruangan_fasilitas rf
         INNER JOIN fasilitas f ON rf.id_fasilitas = f.id_fasilitas
         WHERE rf.id_ruangan IN ($placeholders)
           AND f.tipe_inventaris = 'Tetap'
         ORDER BY f.nama_fasilitas ASC"
    );
    $stmtFas->execute($roomIds);
    $fasilitasByRoom = [];
    foreach ($stmtFas->fetchAll() as $f) {
        $fasilitasByRoom[(int) $f['id_ruangan']][] = [
            'kode_fasilitas' => $f['kode_fasilitas'],
            'nama_fasilitas' => $f['nama_fasilitas'],
            'jumlah'         => (int) $f['jumlah'],
            'kondisi_baik'   => (int) $f['kondisi_baik'],
            'kondisi_rusak'  => (int) $f['kondisi_rusak'],
        ];
    }

    // 4. Ambil jadwal kuliah tetap pada hari tersebut (tahun akademik aktif, tatap muka)
    $stmtJadwal = $pdo->prepare(
        "SELECT jk.id_ruangan, jk.id_slot_waktu,
                mk.kode_mk, mk.nama_mk, kk.nama_kelas, u.nama_lengkap AS nama_dosen
         FROM jadwal_kuliah jk
         INNER JOIN kelas_kuliah kk ON jk.id_kelas_kuliah = kk.id_kelas_kuliah
         INNER JOIN tahun_akademik ta ON kk.id_tahun_akademik = ta.id_tahun_akademik
         INNER JOIN mata_kuliah mk ON kk.id_mata_kuliah = mk.id_mata_kuliah
         INNER JOIN dosen d ON kk.id_dosen = d.id_dosen
         INNER JOIN users u ON d.id_user = u.id_user
         INNER JOIN slot_waktu sw ON jk.id_slot_waktu = sw.id_slot_waktu
         WHERE jk.id_ruangan IN ($placeholders)
           AND jk.hari = ?
           AND ta.is_aktif = 1
           AND sw.is_tatap_muka = 1"
    );
    $stmtJadwal->execute(array_merge($roomIds, [$hariIndonesia]));
    $jadwalMap = [];
    foreach ($stmtJadwal->fetchAll() as $j) {
        $jadwalMap[(int) $j['id_ruangan']][(int) $j['id_slot_waktu']] = $j;
    }

    // 5. Ambil booking yang disetujui (APPROVED) pada tanggal tersebut
    $stmtBooking = $pdo->prepare(
        "SELECT br.id_ruangan, bds.id_slot_waktu,
                br.nomor_booking, br.tujuan_kegiatan,
                u.nama_lengkap AS pemohon, kkg.nama_kategori_kegiatan
         FROM booking_ruangan br
         INNER JOIN status_booking sb ON br.id_status_booking = sb.id_status_booking
         INNER JOIN booking_detail_slot bds ON br.id_booking = bds.id_booking
         INNER JOIN users u ON br.id_user = u.id_user
         INNER JOIN kategori_kegiatan kkg ON br.id_kategori_kegiatan = kkg.id_kategori_kegiatan
         WHERE br.id_ruangan IN ($placeholders)
           AND br.tanggal_booking = ?
           AND sb.kode_status = 'APPROVED'"
    );
    $stmtBooking->execute(array_merge($roomIds, [$tanggal]));
    $bookingMap = [];
    foreach ($stmtBooking->fetchAll() as $b) {
        $bookingMap[(int) $b['id_ruangan']][(int) $b['id_slot_waktu']] = $b;
    }

    // 6. Susun struktur respons sel per ruangan
    $resultRooms = [];
    foreach ($rooms as $r) {
        $rid = (int) $r['id_ruangan'];
        $cells = [];

        foreach ($slots as $s) {
            $sid = (int) $s['id_slot_waktu'];

            if ($r['status_fisik'] !== 'Tersedia') {
                $cells[$sid] = [
                    'status' => 'unavailable',
                    'label'  => $r['status_fisik'],
                    'detail' => 'Ruangan berstatus ' . $r['status_fisik'] . ' dan tidak dapat dipinjam.',
                ];
            } elseif (isset($jadwalMap[$rid][$sid])) {
                $j = $jadwalMap[$rid][$sid];
                $cells[$sid] = [
                    'status' => 'jadwal',
                    'label'  => $j['kode_mk'],
                    'detail' => $j['kode_mk'] . ' - ' . $j['nama_mk'] . ' (' . $j['nama_kelas'] . ') · ' . $j['nama_dosen'],
                ];
            } elseif (isset($bookingMap[$rid][$sid])) {
                $b = $bookingMap[$rid][$sid];
                $cells[$sid] = [
                    'status' => 'booked',
                    'label'  => 'Terbooking',
                    'detail' => $b['nomor_booking'] . ' · ' . $b['tujuan_kegiatan'] . ' (Pemohon: ' . $b['pemohon'] . ')',
                ];
            } else {
                $cells[$sid] = [
                    'status' => 'available',
                    'label'  => 'Kosong',
                    'detail' => 'Tersedia untuk dipinjam pada slot ' . $s['kode_slot'] . ' (' . $s['jam_mulai'] . ' - ' . $s['jam_selesai'] . ')',
                ];
            }
        }

        $resultRooms[] = [
            'id_ruangan'    => $rid,
            'kode_ruangan'  => $r['kode_ruangan'],
            'nama_ruangan'  => $r['nama_ruangan'],
            'kapasitas'     => (int) $r['kapasitas'],
            'kode_gedung'   => $r['kode_gedung'],
            'nama_gedung'   => format_nama_gedung((string) $r['nama_gedung'], (string) $r['kode_gedung']),
            'nomor_lantai'  => (int) $r['nomor_lantai'],
            'sayap_gedung'  => $r['sayap_gedung'],
            'nama_kategori' => $r['nama_kategori'],
            'status_fisik'  => $r['status_fisik'],
            'fasilitas'     => $fasilitasByRoom[$rid] ?? [],
            'cells'         => $cells,
        ];
    }

    echo json_encode([
        'success' => true,
        'tanggal' => $tanggal,
        'hari'    => $hariIndonesia,
        'slots'   => $slots,
        'rooms'   => $resultRooms,
    ]);
} catch (Throwable $e) {
    error_log('Error get_matriks: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal memuat data matriks ketersediaan.']);
}
