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
