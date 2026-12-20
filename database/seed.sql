-- ============================================================================
-- KosKita Seed Data (Data Contoh Pengembangan Lokal)
-- 3 Cabang, 75 Kamar (25 kamar per cabang), 4 Peran RBAC, Akun & Transaksi Contoh
--
-- CATATAN KEAMANAN:
-- - Hash password di bawah adalah hash bcrypt contoh khusus pengembangan lokal.
--   WAJIB ganti seluruh password sebelum deployment produksi.
-- - Tabel api_tokens sengaja dikosongkan agar tidak ada token rahasia statis
--   yang tersimpan di repositori Git. Token dibuat dinamis saat login API.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Master Roles (4 Peran)
INSERT INTO roles (id, kode_role, nama_role, deskripsi) VALUES
(1, 'owner', 'Owner', 'Pemilik seluruh cabang KosKita dengan akses penuh lintas cabang'),
(2, 'manager', 'Manager Cabang', 'Pengelola operasional yang terkunci/terisolasi pada satu cabang'),
(3, 'penyewa', 'Penyewa', 'Penghuni aktif kamar KosKita'),
(4, 'calon_penyewa', 'Calon Penyewa', 'Pengguna terdaftar yang dapat melihat kamar dan mengajukan booking');

-- 2. Master Cabang (3 Cabang x 25 Kamar = 75 Kamar)
INSERT INTO cabang (id, kode_cabang, nama_cabang, alamat, kota, telepon, kapasitas_kamar, status) VALUES
(1, 'CBG-PST', 'KosKita Sudirman Pusat', 'Jl. Jenderal Sudirman Kav. 45, Karet Semanggi', 'Jakarta Pusat', '021-5550101', 25, 'aktif'),
(2, 'CBG-KMP', 'KosKita Margonda Kampus', 'Jl. Margonda Raya No. 112, Pondok Cina', 'Depok', '021-5550202', 25, 'aktif'),
(3, 'CBG-STN', 'KosKita Tebet Stasiun', 'Jl. Tebet Barat Dalam Raya No. 28', 'Jakarta Selatan', '021-5550303', 25, 'aktif');

-- 3. Akun Contoh (4 Peran)
-- Hash bcrypt valid untuk pengujian lokal (tidak menggunakan kredensial produksi)
INSERT INTO users (id, role_id, cabang_id, nama_lengkap, email, no_hp, password_hash, is_active) VALUES
(1, 1, NULL, 'Budi Santoso (Owner)', 'owner@koskita.local', '081100000001', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(2, 2, 1, 'Rina Wijaya (Manager Pusat)', 'manager.pusat@koskita.local', '081100000002', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(3, 2, 2, 'Dimas Pratama (Manager Kampus)', 'manager.kampus@koskita.local', '081100000003', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(4, 2, 3, 'Sari Kartika (Manager Stasiun)', 'manager.stasiun@koskita.local', '081100000004', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(5, 3, 1, 'Andi Saputra', 'andi.penyewa@koskita.local', '081200000101', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(6, 3, 1, 'Nadia Putri', 'nadia.penyewa@koskita.local', '081200000102', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(7, 3, 2, 'Rafi Mahendra', 'rafi.penyewa@koskita.local', '081200000201', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(8, 3, 2, 'Citra Lestari', 'citra.penyewa@koskita.local', '081200000202', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(9, 3, 3, 'Fajar Nugroho', 'fajar.penyewa@koskita.local', '081200000301', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(10, 3, 3, 'Laila Rahmawati', 'laila.penyewa@koskita.local', '081200000302', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(11, 4, NULL, 'Hendra Gunawan', 'calon1@koskita.local', '081300000401', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
(12, 4, NULL, 'Tania Maharani', 'calon2@koskita.local', '081300000402', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1);

-- 4. Tipe Kamar
INSERT INTO tipe_kamar (id, kode_tipe, nama_tipe, luas_m2, harga_bulanan, deposit_standar, deskripsi) VALUES
(1, 'STD', 'Standard Single', 12.00, 1800000.00, 1000000.00, 'Kamar nyaman untuk 1 penghuni dengan AC, meja kerja, dan Wi-Fi cepat.'),
(2, 'DLX', 'Deluxe Queen', 16.50, 2400000.00, 1500000.00, 'Kamar lebih luas dengan kamar mandi dalam, water heater, dan jendela besar.'),
(3, 'EXC', 'Executive Co-Living Suite', 22.00, 3200000.00, 2000000.00, 'Suite premium dengan balkon pribadi, kulkas mini, dan akses lounge kerja.');

-- 5. Master Fasilitas
INSERT INTO fasilitas (id, nama_fasilitas, kategori) VALUES
(1, 'AC Inverter', 'kamar'),
(2, 'Wi-Fi Fiber 100 Mbps', 'bersama'),
(3, 'Kamar Mandi Dalam', 'kamar'),
(4, 'Water Heater', 'kamar'),
(5, 'Meja Kerja & Kursi Ergonomis', 'kamar'),
(6, 'Balkon Pribadi', 'kamar'),
(7, 'Dapur Bersama & Dispenser', 'bersama'),
(8, 'Co-Working Lounge', 'bersama'),
(9, 'CCTV 24 Jam & Akses Kartu', 'keamanan'),
(10, 'Parkir Motor & Mobil', 'bersama');

-- 6. Data 75 Kamar (25 Kamar per Cabang x 3 Cabang)
-- Cabang 1: KosKita Sudirman Pusat (ID 1..25)
INSERT INTO kamar (id, cabang_id, tipe_kamar_id, nomor_kamar, lantai, harga_bulanan, status, catatan) VALUES
(1, 1, 1, 'A101', 1, 1850000.00, 'terisi', 'Kontrak aktif'),
(2, 1, 1, 'A102', 1, 1850000.00, 'terisi', 'Kontrak aktif'),
(3, 1, 1, 'A103', 1, 1850000.00, 'dipesan', 'Menunggu konfirmasi booking'),
(4, 1, 1, 'A104', 1, 1850000.00, 'tersedia', 'Siap huni'),
(5, 1, 1, 'A105', 1, 1850000.00, 'tersedia', 'Siap huni'),
(6, 1, 1, 'A106', 1, 1850000.00, 'tersedia', 'Siap huni'),
(7, 1, 1, 'A107', 1, 1850000.00, 'tersedia', 'Siap huni'),
(8, 1, 1, 'A108', 1, 1850000.00, 'tersedia', 'Siap huni'),
(9, 1, 1, 'A109', 1, 1850000.00, 'perbaikan', 'Servis AC berkala'),
(10, 1, 1, 'A110', 1, 1850000.00, 'tersedia', 'Siap huni'),
(11, 1, 2, 'A201', 2, 2450000.00, 'tersedia', 'Hadap taman'),
(12, 1, 2, 'A202', 2, 2450000.00, 'tersedia', 'Siap huni'),
(13, 1, 2, 'A203', 2, 2450000.00, 'tersedia', 'Siap huni'),
(14, 1, 2, 'A204', 2, 2450000.00, 'tersedia', 'Siap huni'),
(15, 1, 2, 'A205', 2, 2450000.00, 'tersedia', 'Siap huni'),
(16, 1, 2, 'A206', 2, 2450000.00, 'tersedia', 'Siap huni'),
(17, 1, 2, 'A207', 2, 2450000.00, 'tersedia', 'Siap huni'),
(18, 1, 2, 'A208', 2, 2450000.00, 'tersedia', 'Siap huni'),
(19, 1, 2, 'A209', 2, 2450000.00, 'tersedia', 'Siap huni'),
(20, 1, 2, 'A210', 2, 2450000.00, 'tersedia', 'Siap huni'),
(21, 1, 3, 'A301', 3, 3300000.00, 'tersedia', 'Balkon pemandangan kota'),
(22, 1, 3, 'A302', 3, 3300000.00, 'tersedia', 'Siap huni'),
(23, 1, 3, 'A303', 3, 3300000.00, 'tersedia', 'Siap huni'),
(24, 1, 3, 'A304', 3, 3300000.00, 'tersedia', 'Siap huni'),
(25, 1, 3, 'A305', 3, 3300000.00, 'tersedia', 'Siap huni'),
-- Cabang 2: KosKita Margonda Kampus (ID 26..50)
(26, 2, 1, 'B101', 1, 1750000.00, 'terisi', 'Kontrak aktif'),
(27, 2, 1, 'B102', 1, 1750000.00, 'terisi', 'Kontrak aktif'),
(28, 2, 1, 'B103', 1, 1750000.00, 'dipesan', 'Menunggu konfirmasi booking'),
(29, 2, 1, 'B104', 1, 1750000.00, 'tersedia', 'Dekat gerbang utama'),
(30, 2, 1, 'B105', 1, 1750000.00, 'tersedia', 'Siap huni'),
(31, 2, 1, 'B106', 1, 1750000.00, 'tersedia', 'Siap huni'),
(32, 2, 1, 'B107', 1, 1750000.00, 'tersedia', 'Siap huni'),
(33, 2, 1, 'B108', 1, 1750000.00, 'tersedia', 'Siap huni'),
(34, 2, 1, 'B109', 1, 1750000.00, 'tersedia', 'Siap huni'),
(35, 2, 1, 'B110', 1, 1750000.00, 'tersedia', 'Siap huni'),
(36, 2, 2, 'B201', 2, 2300000.00, 'tersedia', 'Siap huni'),
(37, 2, 2, 'B202', 2, 2300000.00, 'tersedia', 'Siap huni'),
(38, 2, 2, 'B203', 2, 2300000.00, 'tersedia', 'Siap huni'),
(39, 2, 2, 'B204', 2, 2300000.00, 'perbaikan', 'Penggantian kran air'),
(40, 2, 2, 'B205', 2, 2300000.00, 'tersedia', 'Siap huni'),
(41, 2, 2, 'B206', 2, 2300000.00, 'tersedia', 'Siap huni'),
(42, 2, 2, 'B207', 2, 2300000.00, 'tersedia', 'Siap huni'),
(43, 2, 2, 'B208', 2, 2300000.00, 'tersedia', 'Siap huni'),
(44, 2, 2, 'B209', 2, 2300000.00, 'tersedia', 'Siap huni'),
(45, 2, 2, 'B210', 2, 2300000.00, 'tersedia', 'Siap huni'),
(46, 2, 3, 'B301', 3, 3050000.00, 'tersedia', 'Cocok untuk mahasiswa pascasarjana'),
(47, 2, 3, 'B302', 3, 3050000.00, 'tersedia', 'Siap huni'),
(48, 2, 3, 'B303', 3, 3050000.00, 'tersedia', 'Siap huni'),
(49, 2, 3, 'B304', 3, 3050000.00, 'tersedia', 'Siap huni'),
(50, 2, 3, 'B305', 3, 3050000.00, 'tersedia', 'Siap huni'),
-- Cabang 3: KosKita Tebet Stasiun (ID 51..75)
(51, 3, 1, 'C101', 1, 1800000.00, 'terisi', 'Kontrak aktif'),
(52, 3, 1, 'C102', 1, 1800000.00, 'terisi', 'Kontrak aktif'),
(53, 3, 1, 'C103', 1, 1800000.00, 'tersedia', '5 menit ke Stasiun Tebet'),
(54, 3, 1, 'C104', 1, 1800000.00, 'tersedia', 'Siap huni'),
(55, 3, 1, 'C105', 1, 1800000.00, 'tersedia', 'Siap huni'),
(56, 3, 1, 'C106', 1, 1800000.00, 'tersedia', 'Siap huni'),
(57, 3, 1, 'C107', 1, 1800000.00, 'tersedia', 'Siap huni'),
(58, 3, 1, 'C108', 1, 1800000.00, 'tersedia', 'Siap huni'),
(59, 3, 1, 'C109', 1, 1800000.00, 'tersedia', 'Siap huni'),
(60, 3, 1, 'C110', 1, 1800000.00, 'tersedia', 'Siap huni'),
(61, 3, 2, 'C201', 2, 2400000.00, 'tersedia', 'Siap huni'),
(62, 3, 2, 'C202', 2, 2400000.00, 'tersedia', 'Siap huni'),
(63, 3, 2, 'C203', 2, 2400000.00, 'tersedia', 'Siap huni'),
(64, 3, 2, 'C204', 2, 2400000.00, 'tersedia', 'Siap huni'),
(65, 3, 2, 'C205', 2, 2400000.00, 'tersedia', 'Siap huni'),
(66, 3, 2, 'C206', 2, 2400000.00, 'perbaikan', 'Pengecatan ulang dinding'),
(67, 3, 2, 'C207', 2, 2400000.00, 'tersedia', 'Siap huni'),
(68, 3, 2, 'C208', 2, 2400000.00, 'tersedia', 'Siap huni'),
(69, 3, 2, 'C209', 2, 2400000.00, 'tersedia', 'Siap huni'),
(70, 3, 2, 'C210', 2, 2400000.00, 'tersedia', 'Siap huni'),
(71, 3, 3, 'C301', 3, 3200000.00, 'tersedia', 'Akses langsung rooftop lounge'),
(72, 3, 3, 'C302', 3, 3200000.00, 'tersedia', 'Siap huni'),
(73, 3, 3, 'C303', 3, 3200000.00, 'tersedia', 'Siap huni'),
(74, 3, 3, 'C304', 3, 3200000.00, 'tersedia', 'Siap huni'),
(75, 3, 3, 'C305', 3, 3200000.00, 'tersedia', 'Siap huni');

-- 7. Relasi Fasilitas Kamar (contoh pemetaan fasilitas inti untuk kamar aktif & unggulan)
INSERT INTO kamar_fasilitas (kamar_id, fasilitas_id) VALUES
(1, 1), (1, 2), (1, 5), (1, 9),
(2, 1), (2, 2), (2, 5), (2, 9),
(11, 1), (11, 2), (11, 3), (11, 4), (11, 5),
(21, 1), (21, 2), (21, 3), (21, 4), (21, 5), (21, 6), (21, 8),
(26, 1), (26, 2), (26, 5), (26, 9),
(27, 1), (27, 2), (27, 5), (27, 9),
(46, 1), (46, 2), (46, 3), (46, 4), (46, 6), (46, 8),
(51, 1), (51, 2), (51, 5), (51, 9),
(52, 1), (52, 2), (52, 5), (52, 9),
(71, 1), (71, 2), (71, 3), (71, 4), (71, 6), (71, 8);

-- 8. Profil Penyewa
INSERT INTO profil_penyewa (id, user_id, nik, pekerjaan, instansi, kontak_darurat_nama, kontak_darurat_hp, alamat_asal) VALUES
(1, 5, '3171010101980001', 'Software Engineer', 'PT Nusantara Digital', 'Slamet Saputra', '081299990001', 'Semarang, Jawa Tengah'),
(2, 6, '3171020202990002', 'UI/UX Designer', 'Studio Kreatif Jakarta', 'Dewi Putri', '081299990002', 'Bandung, Jawa Barat'),
(3, 7, '3276030303020003', 'Mahasiswa', 'Universitas Indonesia', 'Harto Mahendra', '081299990003', 'Yogyakarta'),
(4, 8, '3276040404030004', 'Mahasiswa', 'Politeknik Negeri Jakarta', 'Sri Lestari', '081299990004', 'Surabaya, Jawa Timur'),
(5, 9, '3174050505970005', 'Analis Keuangan', 'Bank Mandiri Tbk', 'Bambang Nugroho', '081299990005', 'Solo, Jawa Tengah'),
(6, 10, '3174060606980006', 'Content Strategist', 'Media Karya Indonesia', 'Aminah Rahmawati', '081299990006', 'Malang, Jawa Timur');

-- 9. Contoh Booking
INSERT INTO booking (id, kode_booking, user_id, cabang_id, kamar_id, tanggal_rencana_masuk, durasi_bulan, catatan, status, diproses_oleh, diproses_pada) VALUES
(1, 'BKG-202612-001', 11, 1, 3, '2027-01-05', 6, 'Mohon konfirmasi ketersediaan parkir motor.', 'menunggu', NULL, NULL),
(2, 'BKG-202612-002', 12, 2, 28, '2027-01-10', 12, 'Rencana mulai semester genap.', 'menunggu', NULL, NULL),
(3, 'BKG-202611-003', 5, 1, 1, '2026-11-01', 6, 'Pindah kerja area Sudirman.', 'selesai', 2, '2026-10-25 10:15:00');

-- 10. Contoh Kontrak Sewa Aktif (2 Penyewa per Cabang)
INSERT INTO kontrak_sewa (id, nomor_kontrak, booking_id, penyewa_id, cabang_id, kamar_id, tanggal_mulai, tanggal_selesai, harga_sewa_bulanan, deposit, status) VALUES
(1, 'KTR-PST-2026-001', 3, 5, 1, 1, '2026-11-01', '2027-04-30', 1850000.00, 1000000.00, 'aktif'),
(2, 'KTR-PST-2026-002', NULL, 6, 1, 2, '2026-10-01', '2027-03-31', 1850000.00, 1000000.00, 'aktif'),
(3, 'KTR-KMP-2026-001', NULL, 7, 2, 26, '2026-09-01', '2027-02-28', 1750000.00, 1000000.00, 'aktif'),
(4, 'KTR-KMP-2026-002', NULL, 8, 2, 27, '2026-11-01', '2027-04-30', 1750000.00, 1000000.00, 'aktif'),
(5, 'KTR-STN-2026-001', NULL, 9, 3, 51, '2026-10-01', '2027-03-31', 1800000.00, 1000000.00, 'aktif'),
(6, 'KTR-STN-2026-002', NULL, 10, 3, 52, '2026-11-01', '2027-04-30', 1800000.00, 1000000.00, 'aktif');

-- 11. Contoh Tagihan Bulanan (Periode 2026-12)
INSERT INTO tagihan (id, nomor_tagihan, kontrak_id, cabang_id, penyewa_id, periode_bulan, nominal_sewa, biaya_tambahan, denda, total_tagihan, jatuh_tempo, status) VALUES
(1, 'INV-202612-001', 1, 1, 5, '2026-12', 1850000.00, 50000.00, 0.00, 1900000.00, '2026-12-10', 'lunas'),
(2, 'INV-202612-002', 2, 1, 6, '2026-12', 1850000.00, 0.00, 0.00, 1850000.00, '2026-12-25', 'menunggu_verifikasi'),
(3, 'INV-202612-003', 3, 2, 7, '2026-12', 1750000.00, 0.00, 0.00, 1750000.00, '2026-12-10', 'lunas'),
(4, 'INV-202612-004', 4, 2, 8, '2026-12', 1750000.00, 25000.00, 0.00, 1775000.00, '2026-12-28', 'belum_bayar'),
(5, 'INV-202612-005', 5, 3, 9, '2026-12', 1800000.00, 0.00, 0.00, 1800000.00, '2026-12-10', 'lunas'),
(6, 'INV-202612-006', 6, 3, 10, '2026-12', 1800000.00, 0.00, 50000.00, 1850000.00, '2026-12-15', 'terlambat');

-- 12. Contoh Pembayaran
INSERT INTO pembayaran (id, tagihan_id, cabang_id, penyewa_id, metode_bayar, nominal_bayar, tanggal_bayar, bukti_file, bukti_mime, bukti_size, status_verifikasi, catatan_verifikasi, diverifikasi_oleh, diverifikasi_pada) VALUES
(1, 1, 1, 5, 'transfer_bank', 1900000.00, '2026-12-08 09:30:00', NULL, NULL, NULL, 'valid', 'Mutasi bank cocok', 2, '2026-12-08 11:00:00'),
(2, 2, 1, 6, 'qris', 1850000.00, '2026-12-19 14:20:00', NULL, NULL, NULL, 'menunggu', NULL, NULL, NULL),
(3, 3, 2, 7, 'va', 1750000.00, '2026-12-09 16:45:00', NULL, NULL, NULL, 'valid', 'Pembayaran VA terkonfirmasi', 3, '2026-12-09 17:10:00'),
(4, 5, 3, 9, 'transfer_bank', 1800000.00, '2026-12-07 13:15:00', NULL, NULL, NULL, 'valid', 'Lunas tepat waktu', 4, '2026-12-07 15:00:00');

-- 13. Contoh Keluhan Perbaikan
INSERT INTO keluhan_perbaikan (id, kode_tiket, cabang_id, kamar_id, pelapor_id, kategori, judul, deskripsi, prioritas, status, ditangani_oleh, selesai_pada) VALUES
(1, 'TKT-PST-001', 1, 1, 5, 'ac', 'AC kurang dingin pada malam hari', 'Suhu AC terasa tidak turun di bawah 26 derajat sejak kemarin malam.', 'sedang', 'diproses', 2, NULL),
(2, 'TKT-KMP-001', 2, 26, 7, 'internet', 'Sinyal Wi-Fi lantai 1 lambat', 'Kecepatan unduh turun saat jam belajar malam hari.', 'tinggi', 'baru', NULL, NULL),
(3, 'TKT-STN-001', 3, 51, 9, 'air', 'Shower kamar mandi sedikit bocor', 'Sambungan selang shower menetes saat kran ditutup.', 'rendah', 'selesai', 4, '2026-12-15 16:30:00');

-- 14. Contoh Pengumuman
INSERT INTO pengumuman (id, cabang_id, judul, isi, dibuat_oleh, is_published, published_at) VALUES
(1, NULL, 'Pemeliharaan Jaringan Wi-Fi Seluruh Cabang', 'Akan dilakukan pembaruan router berkala pada Minggu pukul 02.00-03.00 WIB.', 1, 1, '2026-12-18 09:00:00'),
(2, 1, 'Jadwal Pembersihan Area Dapur Cabang Sudirman', 'Pembersihan menyeluruh dapur bersama dilaksanakan setiap Rabu pukul 10.00 WIB.', 2, 1, '2026-12-19 08:30:00'),
(3, 2, 'Jam Tenang Ujian Akhir Semester Cabang Margonda', 'Mohon menjaga ketenangan area koridor mulai pukul 21.00 WIB selama masa UAS.', 3, 1, '2026-12-19 10:00:00');

-- 15. Contoh Buku Tamu
INSERT INTO buku_tamu (id, cabang_id, kamar_id, penyewa_id, nama_tamu, identitas_tamu, keperluan, waktu_masuk, waktu_keluar, dicatat_oleh) VALUES
(1, 1, 1, 5, 'Rizky Ramadhan', 'KTP-3171xxxx', 'Diskusi proyek kantor', '2026-12-19 15:00:00', '2026-12-19 18:15:00', 2),
(2, 2, 26, 7, 'Bagas Prakoso', 'KTM-2206xxxx', 'Belajar kelompok', '2026-12-20 10:30:00', NULL, 3);

-- 16. Contoh Pengeluaran Operasional
INSERT INTO pengeluaran_operasional (id, cabang_id, kategori, deskripsi, nominal, tanggal_pengeluaran, dicatat_oleh) VALUES
(1, 1, 'listrik', 'Tagihan listrik PLN bulan Desember 2026', 6450000.00, '2026-12-05', 2),
(2, 2, 'internet', 'Langganan internet fiber dedicated Cabang Margonda', 1850000.00, '2026-12-06', 3),
(3, 3, 'perawatan', 'Pembelian cat dan perlengkapan perbaikan kamar C206', 920000.00, '2026-12-14', 4);

-- 17. Contoh Audit Log
INSERT INTO audit_log (user_id, cabang_id, aksi, entitas, entitas_id, detail, ip_address) VALUES
(1, NULL, 'seed_init', 'system', '0', 'Inisialisasi skema 18 tabel dan data contoh 3 cabang, 75 kamar KosKita.', '127.0.0.1'),
(2, 1, 'verifikasi_pembayaran', 'pembayaran', '1', 'Pembayaran tagihan INV-202612-001 dinyatakan valid.', '127.0.0.1');
