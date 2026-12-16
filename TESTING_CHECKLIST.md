# Checklist Pengujian Final — SIRUANG FPMIPA

Dokumen ini berisi skenario uji coba end-to-end untuk persiapan demonstrasi Sistem Informasi Reservasi & Manajemen Ruangan FPMIPA.

> **Akun Uji (Password semua akun: `Fpmipa2026!`)**
> - **Admin Sarpras**: `sarpras@fpmipa.upi.edu`
> - **Operator Prodi**: `operator.ik@fpmipa.upi.edu`
> - **Dosen**: `ahmad.fauzi@fpmipa.upi.edu`
> - **Mahasiswa/Ormawa**: `daffa.ziyad@upi.edu` atau `himakom@upi.edu`

---

## 1. Simulasi Deteksi Bentrok (`sp_cek_bentrok_ruangan`)
- [ ] Login sebagai **Dosen** (`ahmad.fauzi@fpmipa.upi.edu`), buka `pages/matriks.php`.
- [ ] Pilih tanggal hari **Senin** (misal `2026-12-21`) dan periksa sel ruangan `E-301` pada slot `S-01` & `S-02` (berwarna **Biru** — Jadwal Kuliah Tetap).
- [ ] Buka `pages/booking_form.php`, pilih ruangan `E-301`, tanggal Senin tersebut, dan centang slot `S-01`, lalu klik **Ajukan & Verifikasi Otomatis**.
- [ ] **Hasil yang diharapkan**: Pengajuan ditolak dengan pesan bentrok dari `sp_cek_bentrok_ruangan` (HTTP 409), dan tidak ada baris baru yang masuk ke `booking_ruangan`.
- [ ] Uji juga bentrok dengan **Booking Disetujui (Kuning)** pada tanggal yang sama (misal `C-105` tanggal `2026-12-17` slot `S-03`) serta ruangan berstatus **Maintenance (Merah)** (`C-309`).

## 2. Booking Weekend 24 Jam & Auto-Approval Trigger
- [ ] Login sebagai **Dosen** (`ahmad.fauzi@fpmipa.upi.edu`), buka `pages/matriks.php`.
- [ ] Ubah filter **Tanggal** ke hari **Sabtu** atau **Minggu** (misal `2026-12-26`).
- [ ] Klik sel berwarna **Hijau** (Kosong) pada salah satu ruangan (misal `S-301`), periksa modal detail kapasitas & fasilitas tetap (`ruangan_fasilitas`), lalu klik **Pinjam Ruangan Ini**.
- [ ] Centang **2–3 slot waktu** sekaligus (multi-sesi) dan tambahkan fasilitas bergerak (misal `Mikrofon Nirkabel` jumlah `2`), isi tujuan kegiatan, lalu submit.
- [ ] **Hasil yang diharapkan**:
  - Transaksi tersimpan dengan status **Disetujui** (`APPROVED`).
  - Trigger `trg_after_booking_insert_auto_approval` otomatis mencatat entri `Sistem-Auto` di tabel `approval_booking`.
  - Sel pada `pages/matriks.php` untuk ruangan & slot tersebut berubah menjadi **Kuning** (`Terbooking`).

## 3. Validasi Wajib Dokumen (Mahasiswa/Ormawa & Kategori Wajib)
- [ ] Login sebagai **Mahasiswa/Ormawa** (`daffa.ziyad@upi.edu`), buka `pages/booking_form.php`.
- [ ] Pilih ruangan kosong, tanggal, slot waktu, dan isi tujuan kegiatan **tanpa** melampirkan file dokumen izin. Klik submit.
- [ ] **Hasil yang diharapkan**: Pengajuan diblokir di sisi klien maupun server (`api/submit_booking.php` mengembalikan error bahwa dokumen izin kegiatan wajib diunggah).
- [ ] Coba unggah file non-PDF/gambar (misal `.txt` atau `.exe`) — **harus ditolak** oleh validasi MIME `finfo`.
- [ ] Unggah berkas PDF/JPG/PNG valid (< 5 MB) dan submit.
- [ ] **Hasil yang diharapkan**: Reservasi berhasil disetujui, file tersimpan di `uploads/dokumen/`, dan metadata tercatat di `dokumen_booking`.

## 4. Siklus Operasional Sarpras, Ulasan & Trigger Audit Log
- [ ] Login sebagai **Admin Sarpras** (`sarpras@fpmipa.upi.edu`), buka `pages/admin_operasional.php`.
- [ ] Pada daftar booking aktif hari ini, klik **Pratinjau** dokumen untuk memastikan berkas dapat dibuka.
- [ ] Klik **Check-in Kunci** pada salah satu booking aktif, lalu klik **Check-out Kunci** dan isi kondisi ruang pasca-pakai.
- [ ] **Hasil yang diharapkan**:
  - Status booking berubah menjadi **Selesai** (`COMPLETED`).
  - Buka `pages/admin_log.php`: pastikan muncul rekaman `UPDATE` otomatis dari trigger `trg_after_booking_status_update_log` yang mencatat nomor booking, status lama (`Disetujui`), status baru (`Selesai`), aktor Admin, dan IP.
- [ ] Login kembali sebagai pemohon booking tersebut, buka `pages/riwayat_booking.php`: pastikan tombol **Tulis Ulasan** kini aktif untuk booking berstatus `Selesai` (sedangkan booking yang belum `Selesai` tombol ulasannya non-aktif), lalu kirim rating & komentar.
- [ ] Uji **Override Batal** di `pages/admin_operasional.php` dengan alasan resmi; pastikan status berubah `Dibatalkan`, tercatat di `approval_booking` sebagai `Manual-Admin`, dan muncul di `notifikasi` pemohon.

## 5. Pemeliharaan, Operator Prodi & 3 Laporan Eksekutif
- [ ] Login sebagai **Mahasiswa/Dosen**, kirim tiket di `pages/lapor_kerusakan.php`.
- [ ] Login sebagai **Admin Sarpras**, buka `pages/admin_maintenance.php`, ubah status tiket ke `Proses`, lalu `Selesai` dengan mengisi teknisi, tindakan, dan biaya ke `riwayat_maintenance`.
- [ ] Buka `pages/admin_ruangan.php`, uji pengubahan status fisik ruangan (`Tersedia` <-> `Maintenance`) dan cek efeknya di `pages/matriks.php`.
- [ ] Login sebagai **Operator Prodi** (`operator.ik@fpmipa.upi.edu`), buka `pages/operator_jadwal.php`, uji penambahan kelas team teaching dan pemetaan jadwal slot `22:20 -` (`is_tatap_muka = 0`).
- [ ] Login sebagai **Admin Sarpras**, buka `pages/laporan_eksekutif.php`, uji filter rentang tanggal, pastikan ke-3 tabel agregasi (Utilisasi Ruangan, Rekapitulasi Prodi & Kategori, Biaya Maintenance per Gedung) tampil akurat, dan klik **Cetak Laporan** untuk memeriksa tata letak `@media print`.
