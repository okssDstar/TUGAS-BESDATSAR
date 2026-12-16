<?php
/**
 * File        : api/submit_booking.php
 * Sistem      : MInjemPA
 * Deskripsi   : Endpoint pemrosesan pengajuan reservasi ruangan 24 jam (Auto-Booking).
 *               Memvalidasi aturan wajib dokumen, memanggil SP `sp_cek_bentrok_ruangan`
 *               untuk tiap slot dalam satu transaksi ACID, dan menyimpan detail slot,
 *               fasilitas tambahan, serta berkas izin kegiatan.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode permintaan tidak diizinkan.']);
    exit;
}

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Sesi Anda telah berakhir. Silakan login kembali.']);
    exit;
}

$role = current_role();
if (!in_array($role, [ROLE_MAHASISWA, ROLE_DOSEN, ROLE_ADMIN], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Peran Anda tidak memiliki izin mengajukan reservasi.']);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token keamanan (CSRF) tidak valid. Silakan muat ulang halaman.']);
    exit;
}

$pdo    = getPDO();
$user   = current_user();
$userId = (int) $user['id_user'];

// Ambil dan bersihkan input dasar
$idRuangan          = (int) ($_POST['id_ruangan'] ?? 0);
$idKategoriKegiatan = (int) ($_POST['id_kategori_kegiatan'] ?? 0);
$tanggalBooking     = trim($_POST['tanggal_booking'] ?? '');
$tujuanKegiatan     = trim($_POST['tujuan_kegiatan'] ?? '');
$rawSlots           = $_POST['slots'] ?? [];
$rawFasilitas       = $_POST['fasilitas_tambahan'] ?? []; // array [id_fasilitas => jumlah]

// Validasi tanggal
$dt = DateTime::createFromFormat('Y-m-d', $tanggalBooking);
if (!$dt || $dt->format('Y-m-d') !== $tanggalBooking) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Format tanggal booking tidak valid.']);
    exit;
}

if ($idRuangan <= 0 || $idKategoriKegiatan <= 0 || $tujuanKegiatan === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Ruangan, kategori kegiatan, dan tujuan kegiatan wajib diisi.']);
    exit;
}

if (!is_array($rawSlots) || count($rawSlots) === 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Pilih minimal satu slot waktu untuk reservasi.']);
    exit;
}

$slotIds = array_values(array_unique(array_filter(array_map('intval', $rawSlots), static fn(int $v): bool => $v > 0)));
if (count($slotIds) === 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Pilihan slot waktu tidak valid.']);
    exit;
}

// Validasi keberadaan ruangan
$stmtRoom = $pdo->prepare('SELECT id_ruangan, kode_ruangan, nama_ruangan FROM ruangan WHERE id_ruangan = :id LIMIT 1');
$stmtRoom->execute([':id' => $idRuangan]);
$roomRow = $stmtRoom->fetch();
if (!$roomRow) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Data ruangan tidak ditemukan.']);
    exit;
}

// Validasi kategori kegiatan & cek aturan wajib dokumen
$stmtKat = $pdo->prepare('SELECT id_kategori_kegiatan, nama_kategori_kegiatan, wajib_dokumen FROM kategori_kegiatan WHERE id_kategori_kegiatan = :id LIMIT 1');
$stmtKat->execute([':id' => $idKategoriKegiatan]);
$katRow = $stmtKat->fetch();
if (!$katRow) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Kategori kegiatan tidak ditemukan.']);
    exit;
}

// Validasi seluruh slot waktu yang dipilih merupakan slot tatap muka yang sah
$slotPlaceholders = implode(',', array_fill(0, count($slotIds), '?'));
$stmtSlots = $pdo->prepare(
    "SELECT id_slot_waktu, kode_slot, TIME_FORMAT(jam_mulai, '%H:%i') AS jam_mulai, TIME_FORMAT(jam_selesai, '%H:%i') AS jam_selesai
     FROM slot_waktu
     WHERE id_slot_waktu IN ($slotPlaceholders) AND is_tatap_muka = 1"
);
$stmtSlots->execute($slotIds);
$validSlots = $stmtSlots->fetchAll();
if (count($validSlots) !== count($slotIds)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Sebagian slot waktu tidak valid atau bukan slot tatap muka.']);
    exit;
}
$slotInfoMap = [];
foreach ($validSlots as $vs) {
    $slotInfoMap[(int) $vs['id_slot_waktu']] = $vs;
}

// Validasi fasilitas tambahan bergerak (hanya tipe_inventaris = 'Pinjaman' dengan jumlah > 0)
$fasilitasToInsert = [];
if (is_array($rawFasilitas)) {
    $validPinjamanStmt = $pdo->query("SELECT id_fasilitas FROM fasilitas WHERE tipe_inventaris = 'Pinjaman'");
    $validPinjamanIds = array_map('intval', $validPinjamanStmt->fetchAll(PDO::FETCH_COLUMN));

    foreach ($rawFasilitas as $fid => $qty) {
        $fidInt = (int) $fid;
        $qtyInt = (int) $qty;
        if ($qtyInt > 0 && in_array($fidInt, $validPinjamanIds, true)) {
            $fasilitasToInsert[$fidInt] = $qtyInt;
        }
    }
}

// Aturan Bisnis Wajib Dokumen:
// Kolom unggah berkas hanya tampil & wajib diisi apabila kategori yang dipilih adalah acara Himpunan / Ormawa
$isWajibDokumen = (
    stripos((string) $katRow['nama_kategori_kegiatan'], 'Ormawa') !== false ||
    stripos((string) $katRow['nama_kategori_kegiatan'], 'Himpunan') !== false
);
$uploadedFile   = $_FILES['dokumen_izin'] ?? null;
$hasUpload      = $uploadedFile && isset($uploadedFile['error']) && $uploadedFile['error'] !== UPLOAD_ERR_NO_FILE;

if ($isWajibDokumen && !$hasUpload) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Pengajuan diblokir: Acara Himpunan / Ormawa wajib mengunggah dokumen izin kegiatan (PDF/Gambar).',
    ]);
    exit;
}

$storedFileMeta = null;
$destAbsPath    = null;

if ($hasUpload) {
    if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Gagal mengunggah berkas dokumen (kode error: ' . (int) $uploadedFile['error'] . ').']);
        exit;
    }

    // Validasi ukuran maksimal 5 MB
    $maxBytes = 5 * 1024 * 1024;
    if ((int) $uploadedFile['size'] <= 0 || (int) $uploadedFile['size'] > $maxBytes) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Ukuran berkas harus antara 1 byte hingga maksimal 5 MB.']);
        exit;
    }

    // Validasi tipe file asli (MIME type) agar file berbahaya tidak bisa disamarkan sebagai PDF/gambar
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($uploadedFile['tmp_name']);
    $allowedMimes = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
    ];

    if (!isset($allowedMimes[$mimeType])) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Tipe berkas tidak didukung. Unggah berkas PDF, JPG, PNG, atau WEBP.']);
        exit;
    }

    $uploadDir = __DIR__ . '/../uploads/dokumen';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Direktori penyimpanan dokumen tidak tersedia.']);
        exit;
    }

    $ext          = $allowedMimes[$mimeType];
    $safeBaseName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) $uploadedFile['name']));
    $uniqueName   = 'dok_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destAbsPath  = $uploadDir . '/' . $uniqueName;

    if (!move_uploaded_file($uploadedFile['tmp_name'], $destAbsPath)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal menyimpan berkas dokumen ke server.']);
        exit;
    }

    $storedFileMeta = [
        'nama_berkas' => $safeBaseName ?: $uniqueName,
        'jalur_file'  => 'uploads/dokumen/' . $uniqueName,
        'tipe_berkas' => $mimeType,
    ];
}

// Mulai transaksi database ACID (jika satu langkah gagal/bentrok, semua dibatalkan otomatis)
try {
    $pdo->beginTransaction();

    // Panggil Stored Procedure sp_cek_bentrok_ruangan untuk tiap slot yang dipilih
    // closeCursor() wajib dipanggil setelah CALL agar query SELECT @p_is_bentrok berikutnya tidak error
    $stmtSp = $pdo->prepare('CALL sp_cek_bentrok_ruangan(:id_ruangan, :tanggal, :id_slot, @p_is_bentrok)');
    $bentrokSlots = [];

    foreach ($slotIds as $sid) {
        $stmtSp->execute([
            ':id_ruangan' => $idRuangan,
            ':tanggal'    => $tanggalBooking,
            ':id_slot'    => $sid,
        ]);
        $stmtSp->closeCursor();

        $isBentrok = (bool) $pdo->query('SELECT @p_is_bentrok')->fetchColumn();
        if ($isBentrok) {
            $info = $slotInfoMap[$sid];
            $bentrokSlots[] = $info['kode_slot'] . ' (' . $info['jam_mulai'] . '-' . $info['jam_selesai'] . ')';
        }
    }

    // Jika ditemukan minimal 1 slot bentrok, batalkan transaksi & hapus berkas yang terlanjur diunggah
    if (!empty($bentrokSlots)) {
        $pdo->rollBack();
        if ($destAbsPath !== null && file_exists($destAbsPath)) {
            @unlink($destAbsPath);
        }
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Bentrok terdeteksi atau ruangan tidak tersedia pada slot: ' . implode(', ', $bentrokSlots) . '. Silakan pilih slot lain.',
        ]);
        exit;
    }

    // Ambil id_status_booking untuk 'APPROVED' (Disetujui)
    $idStatusApproved = (int) $pdo->query("SELECT id_status_booking FROM status_booking WHERE kode_status = 'APPROVED' LIMIT 1")->fetchColumn();
    if ($idStatusApproved <= 0) {
        throw new RuntimeException('Status booking APPROVED tidak ditemukan di master status_booking.');
    }

    // Buat nomor booking unik (format: BK-YYYYMM-XXXXXX)
    $nomorBooking = 'BK-' . date('Ym') . '-' . strtoupper(bin2hex(random_bytes(3)));

    // Simpan transaksi utama ke booking_ruangan
    // Trigger trg_after_booking_insert_auto_approval akan otomatis mencatat ke approval_booking
    $stmtInsertBooking = $pdo->prepare(
        'INSERT INTO booking_ruangan (nomor_booking, id_user, id_ruangan, id_kategori_kegiatan, id_status_booking, tanggal_booking, tujuan_kegiatan)
         VALUES (:nomor, :uid, :rid, :kid, :sid, :tgl, :tujuan)'
    );
    $stmtInsertBooking->execute([
        ':nomor'  => $nomorBooking,
        ':uid'    => $userId,
        ':rid'    => $idRuangan,
        ':kid'    => $idKategoriKegiatan,
        ':sid'    => $idStatusApproved,
        ':tgl'    => $tanggalBooking,
        ':tujuan' => $tujuanKegiatan,
    ]);
    $idBooking = (int) $pdo->lastInsertId();

    // Simpan detail multi-sesi ke booking_detail_slot
    $stmtInsertSlot = $pdo->prepare('INSERT INTO booking_detail_slot (id_booking, id_slot_waktu) VALUES (:bid, :sid)');
    foreach ($slotIds as $sid) {
        $stmtInsertSlot->execute([
            ':bid' => $idBooking,
            ':sid' => $sid,
        ]);
    }

    // Simpan fasilitas tambahan bergerak ke booking_fasilitas_tambahan
    if (!empty($fasilitasToInsert)) {
        $stmtInsertFas = $pdo->prepare(
            'INSERT INTO booking_fasilitas_tambahan (id_booking, id_fasilitas, jumlah_pinjam) VALUES (:bid, :fid, :qty)'
        );
        foreach ($fasilitasToInsert as $fid => $qty) {
            $stmtInsertFas->execute([
                ':bid' => $idBooking,
                ':fid' => $fid,
                ':qty' => $qty,
            ]);
        }
    }

    // Simpan metadata berkas ke dokumen_booking jika ada
    if ($storedFileMeta !== null) {
        $stmtInsertDok = $pdo->prepare(
            'INSERT INTO dokumen_booking (id_booking, nama_berkas, jalur_file, tipe_berkas) VALUES (:bid, :nama, :jalur, :tipe)'
        );
        $stmtInsertDok->execute([
            ':bid'   => $idBooking,
            ':nama'  => $storedFileMeta['nama_berkas'],
            ':jalur' => $storedFileMeta['jalur_file'],
            ':tipe'  => $storedFileMeta['tipe_berkas'],
        ]);
    }

    // Catat log aktivitas AUTO_BOOK
    $stmtLog = $pdo->prepare(
        "INSERT INTO log_aktivitas (id_user, nama_modul, jenis_aksi, keterangan_aktivitas, alamat_ip)
         VALUES (:uid, 'Booking & Persetujuan', 'AUTO_BOOK', :ket, :ip)"
    );
    $stmtLog->execute([
        ':uid' => $userId,
        ':ket' => 'Auto-booking disetujui: ' . $nomorBooking . ' untuk ruangan ' . $roomRow['kode_ruangan'] . ' pada ' . $tanggalBooking,
        ':ip'  => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
    ]);

    $pdo->commit();

    set_flash('success', 'Reservasi ' . $nomorBooking . ' untuk ruangan ' . $roomRow['kode_ruangan'] . ' berhasil disetujui secara otomatis!');
    echo json_encode([
        'success'       => true,
        'nomor_booking' => $nomorBooking,
        'message'       => 'Reservasi berhasil dibuat dan langsung disetujui oleh sistem.',
        'redirect'      => base_url('pages/riwayat_booking.php'),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($destAbsPath !== null && file_exists($destAbsPath)) {
        @unlink($destAbsPath);
    }
    error_log('Error submit_booking: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Terjadi kesalahan saat menyimpan reservasi. Silakan coba kembali.',
    ]);
}
