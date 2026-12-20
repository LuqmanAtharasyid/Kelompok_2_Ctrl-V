-- ============================================================================
-- KosKita Full SQL Dump (Siap Impor 1-Klik: XAMPP phpMyAdmin & MariaDB 12.3)
-- Mencakup: 18 Tabel, 3 Cabang, 75 Kamar, 4 Peran RBAC, dan Data Contoh Lokal
-- ============================================================================

CREATE DATABASE IF NOT EXISTS koskita
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE koskita;
-- ============================================================================
-- KosKita Database Schema (18 Tabel)
-- Sistem Informasi Manajemen Sewa Kamar & Co-Living (3 Cabang, 75 Kamar)
-- Kompatibel: XAMPP (MySQL/MariaDB 10.4+) & Container MariaDB 12.3 (ctrl_v)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Master Peran (RBAC: owner, manager, penyewa, calon_penyewa)
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS pengeluaran_operasional;
DROP TABLE IF EXISTS buku_tamu;
DROP TABLE IF EXISTS pengumuman;
DROP TABLE IF EXISTS keluhan_perbaikan;
DROP TABLE IF EXISTS pembayaran;
DROP TABLE IF EXISTS tagihan;
DROP TABLE IF EXISTS kontrak_sewa;
DROP TABLE IF EXISTS booking;
DROP TABLE IF EXISTS profil_penyewa;
DROP TABLE IF EXISTS kamar_fasilitas;
DROP TABLE IF EXISTS kamar;
DROP TABLE IF EXISTS fasilitas;
DROP TABLE IF EXISTS tipe_kamar;
DROP TABLE IF EXISTS api_tokens;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS cabang;
DROP TABLE IF EXISTS roles;

CREATE TABLE roles (
    id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode_role VARCHAR(32) NOT NULL,
    nama_role VARCHAR(64) NOT NULL,
    deskripsi VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_kode (kode_role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Master Cabang (3 Cabang KosKita)
CREATE TABLE cabang (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode_cabang VARCHAR(20) NOT NULL,
    nama_cabang VARCHAR(100) NOT NULL,
    alamat TEXT NOT NULL,
    kota VARCHAR(64) NOT NULL,
    telepon VARCHAR(30) DEFAULT NULL,
    kapasitas_kamar SMALLINT UNSIGNED NOT NULL DEFAULT 25,
    status ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cabang_kode (kode_cabang),
    KEY idx_cabang_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Pengguna (Owner, Manager terkunci per cabang, Penyewa, Calon Penyewa)
CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id TINYINT UNSIGNED NOT NULL,
    cabang_id INT UNSIGNED DEFAULT NULL COMMENT 'Wajib terisi untuk manager (isolasi cabang) dan penyewa aktif; NULL untuk owner/calon_penyewa',
    nama_lengkap VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL,
    no_hp VARCHAR(30) DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role_id),
    KEY idx_users_cabang (cabang_id),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_users_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Token REST API (menyimpan SHA-256 hash token, BUKAN token mentah)
CREATE TABLE api_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    nama_token VARCHAR(100) NOT NULL DEFAULT 'default',
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    last_used_at DATETIME DEFAULT NULL,
    revoked_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_api_tokens_hash (token_hash),
    KEY idx_api_tokens_user (user_id),
    KEY idx_api_tokens_expires (expires_at),
    CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tipe Kamar
CREATE TABLE tipe_kamar (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode_tipe VARCHAR(20) NOT NULL,
    nama_tipe VARCHAR(80) NOT NULL,
    luas_m2 DECIMAL(5,2) NOT NULL,
    harga_bulanan DECIMAL(12,2) NOT NULL,
    deposit_standar DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    deskripsi TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tipe_kamar_kode (kode_tipe)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Master Fasilitas
CREATE TABLE fasilitas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama_fasilitas VARCHAR(80) NOT NULL,
    kategori ENUM('kamar', 'bersama', 'keamanan') NOT NULL DEFAULT 'kamar',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fasilitas_nama (nama_fasilitas)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Kamar (Total 75 Kamar: 25 per Cabang x 3 Cabang)
CREATE TABLE kamar (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cabang_id INT UNSIGNED NOT NULL,
    tipe_kamar_id INT UNSIGNED NOT NULL,
    nomor_kamar VARCHAR(20) NOT NULL,
    lantai TINYINT UNSIGNED NOT NULL DEFAULT 1,
    harga_bulanan DECIMAL(12,2) NOT NULL,
    status ENUM('tersedia', 'dipesan', 'terisi', 'perbaikan') NOT NULL DEFAULT 'tersedia',
    catatan VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kamar_cabang_nomor (cabang_id, nomor_kamar),
    KEY idx_kamar_cabang_status (cabang_id, status),
    KEY idx_kamar_tipe (tipe_kamar_id),
    CONSTRAINT fk_kamar_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_kamar_tipe FOREIGN KEY (tipe_kamar_id) REFERENCES tipe_kamar (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Pivot Fasilitas per Kamar
CREATE TABLE kamar_fasilitas (
    kamar_id INT UNSIGNED NOT NULL,
    fasilitas_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (kamar_id, fasilitas_id),
    KEY idx_kf_fasilitas (fasilitas_id),
    CONSTRAINT fk_kf_kamar FOREIGN KEY (kamar_id) REFERENCES kamar (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_kf_fasilitas FOREIGN KEY (fasilitas_id) REFERENCES fasilitas (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Profil Identitas Penyewa
CREATE TABLE profil_penyewa (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    nik VARCHAR(20) NOT NULL,
    pekerjaan VARCHAR(80) DEFAULT NULL,
    instansi VARCHAR(120) DEFAULT NULL,
    kontak_darurat_nama VARCHAR(120) NOT NULL,
    kontak_darurat_hp VARCHAR(30) NOT NULL,
    alamat_asal TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_profil_user (user_id),
    UNIQUE KEY uq_profil_nik (nik),
    CONSTRAINT fk_profil_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Pengajuan Booking / Reservasi Kamar
CREATE TABLE booking (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode_booking VARCHAR(32) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    cabang_id INT UNSIGNED NOT NULL,
    kamar_id INT UNSIGNED NOT NULL,
    tanggal_rencana_masuk DATE NOT NULL,
    durasi_bulan SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    catatan TEXT DEFAULT NULL,
    status ENUM('menunggu', 'disetujui', 'ditolak', 'dibatalkan', 'selesai') NOT NULL DEFAULT 'menunggu',
    diproses_oleh INT UNSIGNED DEFAULT NULL,
    diproses_pada DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_booking_kode (kode_booking),
    KEY idx_booking_cabang_status (cabang_id, status),
    KEY idx_booking_user (user_id),
    KEY idx_booking_kamar (kamar_id),
    CONSTRAINT fk_booking_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_booking_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_booking_kamar FOREIGN KEY (kamar_id) REFERENCES kamar (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_booking_processor FOREIGN KEY (diproses_oleh) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Kontrak Sewa Kamar
CREATE TABLE kontrak_sewa (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomor_kontrak VARCHAR(32) NOT NULL,
    booking_id INT UNSIGNED DEFAULT NULL,
    penyewa_id INT UNSIGNED NOT NULL,
    cabang_id INT UNSIGNED NOT NULL,
    kamar_id INT UNSIGNED NOT NULL,
    tanggal_mulai DATE NOT NULL,
    tanggal_selesai DATE NOT NULL,
    harga_sewa_bulanan DECIMAL(12,2) NOT NULL,
    deposit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('aktif', 'akan_berakhir', 'berakhir', 'dibatalkan') NOT NULL DEFAULT 'aktif',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kontrak_nomor (nomor_kontrak),
    KEY idx_kontrak_cabang_status (cabang_id, status),
    KEY idx_kontrak_penyewa (penyewa_id),
    KEY idx_kontrak_kamar (kamar_id),
    CONSTRAINT fk_kontrak_booking FOREIGN KEY (booking_id) REFERENCES booking (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_kontrak_penyewa FOREIGN KEY (penyewa_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_kontrak_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_kontrak_kamar FOREIGN KEY (kamar_id) REFERENCES kamar (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Tagihan Sewa Bulanan
CREATE TABLE tagihan (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomor_tagihan VARCHAR(32) NOT NULL,
    kontrak_id INT UNSIGNED NOT NULL,
    cabang_id INT UNSIGNED NOT NULL,
    penyewa_id INT UNSIGNED NOT NULL,
    periode_bulan CHAR(7) NOT NULL COMMENT 'Format YYYY-MM',
    nominal_sewa DECIMAL(12,2) NOT NULL,
    biaya_tambahan DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    denda DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_tagihan DECIMAL(12,2) NOT NULL,
    jatuh_tempo DATE NOT NULL,
    status ENUM('belum_bayar', 'menunggu_verifikasi', 'lunas', 'terlambat', 'dibatalkan') NOT NULL DEFAULT 'belum_bayar',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tagihan_nomor (nomor_tagihan),
    UNIQUE KEY uq_tagihan_kontrak_periode (kontrak_id, periode_bulan),
    KEY idx_tagihan_cabang_status (cabang_id, status),
    KEY idx_tagihan_penyewa (penyewa_id),
    CONSTRAINT fk_tagihan_kontrak FOREIGN KEY (kontrak_id) REFERENCES kontrak_sewa (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_tagihan_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_tagihan_penyewa FOREIGN KEY (penyewa_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Pembayaran & Bukti Bayar (JPG/PNG/PDF maks 2 MB)
CREATE TABLE pembayaran (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tagihan_id INT UNSIGNED NOT NULL,
    cabang_id INT UNSIGNED NOT NULL,
    penyewa_id INT UNSIGNED NOT NULL,
    metode_bayar ENUM('transfer_bank', 'qris', 'va', 'tunai') NOT NULL DEFAULT 'transfer_bank',
    nominal_bayar DECIMAL(12,2) NOT NULL,
    tanggal_bayar DATETIME NOT NULL,
    bukti_file VARCHAR(255) DEFAULT NULL,
    bukti_mime VARCHAR(64) DEFAULT NULL,
    bukti_size INT UNSIGNED DEFAULT NULL,
    status_verifikasi ENUM('menunggu', 'valid', 'ditolak') NOT NULL DEFAULT 'menunggu',
    catatan_verifikasi VARCHAR(255) DEFAULT NULL,
    diverifikasi_oleh INT UNSIGNED DEFAULT NULL,
    diverifikasi_pada DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pembayaran_tagihan (tagihan_id),
    KEY idx_pembayaran_cabang_status (cabang_id, status_verifikasi),
    KEY idx_pembayaran_penyewa (penyewa_id),
    CONSTRAINT fk_pembayaran_tagihan FOREIGN KEY (tagihan_id) REFERENCES tagihan (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pembayaran_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pembayaran_penyewa FOREIGN KEY (penyewa_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pembayaran_verifikator FOREIGN KEY (diverifikasi_oleh) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Keluhan & Tiket Perbaikan Kamar
CREATE TABLE keluhan_perbaikan (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode_tiket VARCHAR(32) NOT NULL,
    cabang_id INT UNSIGNED NOT NULL,
    kamar_id INT UNSIGNED NOT NULL,
    pelapor_id INT UNSIGNED NOT NULL,
    kategori ENUM('listrik', 'air', 'ac', 'internet', 'furnitur', 'lainnya') NOT NULL DEFAULT 'lainnya',
    judul VARCHAR(150) NOT NULL,
    deskripsi TEXT NOT NULL,
    prioritas ENUM('rendah', 'sedang', 'tinggi', 'darurat') NOT NULL DEFAULT 'sedang',
    status ENUM('baru', 'diproses', 'selesai', 'ditolak') NOT NULL DEFAULT 'baru',
    ditangani_oleh INT UNSIGNED DEFAULT NULL,
    selesai_pada DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_keluhan_kode (kode_tiket),
    KEY idx_keluhan_cabang_status (cabang_id, status),
    KEY idx_keluhan_kamar (kamar_id),
    KEY idx_keluhan_pelapor (pelapor_id),
    CONSTRAINT fk_keluhan_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_keluhan_kamar FOREIGN KEY (kamar_id) REFERENCES kamar (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_keluhan_pelapor FOREIGN KEY (pelapor_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_keluhan_handler FOREIGN KEY (ditangani_oleh) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Pengumuman Co-Living (Global atau Per Cabang)
CREATE TABLE pengumuman (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cabang_id INT UNSIGNED DEFAULT NULL COMMENT 'NULL berarti berlaku untuk seluruh cabang',
    judul VARCHAR(160) NOT NULL,
    isi TEXT NOT NULL,
    dibuat_oleh INT UNSIGNED NOT NULL,
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    published_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pengumuman_cabang (cabang_id),
    KEY idx_pengumuman_published (is_published, published_at),
    CONSTRAINT fk_pengumuman_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_pengumuman_author FOREIGN KEY (dibuat_oleh) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Buku Tamu Co-Living
CREATE TABLE buku_tamu (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cabang_id INT UNSIGNED NOT NULL,
    kamar_id INT UNSIGNED NOT NULL,
    penyewa_id INT UNSIGNED NOT NULL,
    nama_tamu VARCHAR(120) NOT NULL,
    identitas_tamu VARCHAR(60) DEFAULT NULL,
    keperluan VARCHAR(160) NOT NULL,
    waktu_masuk DATETIME NOT NULL,
    waktu_keluar DATETIME DEFAULT NULL,
    dicatat_oleh INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_buku_tamu_cabang (cabang_id, waktu_masuk),
    KEY idx_buku_tamu_kamar (kamar_id),
    CONSTRAINT fk_buku_tamu_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_buku_tamu_kamar FOREIGN KEY (kamar_id) REFERENCES kamar (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_buku_tamu_penyewa FOREIGN KEY (penyewa_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_buku_tamu_petugas FOREIGN KEY (dicatat_oleh) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Pengeluaran Operasional Cabang
CREATE TABLE pengeluaran_operasional (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cabang_id INT UNSIGNED NOT NULL,
    kategori ENUM('listrik', 'air', 'internet', 'perawatan', 'kebersihan', 'lainnya') NOT NULL,
    deskripsi VARCHAR(255) NOT NULL,
    nominal DECIMAL(12,2) NOT NULL,
    tanggal_pengeluaran DATE NOT NULL,
    dicatat_oleh INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pengeluaran_cabang_tgl (cabang_id, tanggal_pengeluaran),
    CONSTRAINT fk_pengeluaran_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pengeluaran_petugas FOREIGN KEY (dicatat_oleh) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Audit Log Aktivitas Sistem
CREATE TABLE audit_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED DEFAULT NULL,
    cabang_id INT UNSIGNED DEFAULT NULL,
    aksi VARCHAR(80) NOT NULL,
    entitas VARCHAR(64) NOT NULL,
    entitas_id VARCHAR(64) DEFAULT NULL,
    detail TEXT DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_user (user_id),
    KEY idx_audit_cabang_created (cabang_id, created_at),
    KEY idx_audit_entitas (entitas, entitas_id),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_audit_cabang FOREIGN KEY (cabang_id) REFERENCES cabang (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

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
