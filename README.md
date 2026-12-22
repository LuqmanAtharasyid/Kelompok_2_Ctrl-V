# KosKita — Sistem Informasi Manajemen Sewa Kamar & Co-Living

Aplikasi web modular berbasis **PHP 8.2 Native + PDO (MySQL / MariaDB)** untuk pengelolaan sewa kamar & co-living multi-cabang (**3 cabang, 75 kamar**) dengan autentikasi sesi aman, proteksi CSRF, kontrol akses berbasis peran (**RBAC 4 peran**), **isolasi cabang ketat untuk Manager**, unggah bukti pembayaran tervalidasi, serta **REST API JSON** berbasis Bearer token (SHA-256) / sesi aktif.

---

## 1. Arsitektur Modular PABW & Struktur Folder

KosKita memisahkan konfigurasi, helper keamanan, akses basis data (repository), tampilan halaman web, dan endpoint REST API secara tegas. **Seluruh query SQL terpusat di dalam `repositories/` menggunakan PDO prepared statements (`ATTR_EMULATE_PREPARES => false`)** — tidak ada SQL mentah di `pages/` maupun `api/`.

```text
.
├── api/                         # Endpoint REST API JSON (stateless Bearer / session fallback)
│   ├── auth.php                 # POST login token, GET profil aktif, DELETE revoke token
│   ├── cabang.php               # CRUD JSON cabang + statistik kamar + isolasi cabang
│   ├── kamar.php                # CRUD JSON 75 kamar + filter cabang/status/pencarian
│   └── booking.php              # Daftar, pengajuan atomik, dan pembaruan status booking
├── assets/
│   ├── css/style.css            # Gaya antarmuka responsif
│   └── js/
│       ├── security.js          # Helper anti-XSS sisi klien (textContent, tanpa innerHTML)
│       └── upload.js            # Validasi klien bukti bayar (JPG/PNG/PDF <= 2 MB) & konfirmasi hapus
├── config/
│   ├── config.php               # Loader .env & konstanta aplikasi (tanpa rahasia hardcoded)
│   └── db.php                   # Singleton PDO MySQL/MariaDB + health check aman
├── database/
│   ├── schema.sql               # Skema 18 tabel InnoDB UTF8MB4 lengkap dengan FK & indeks
│   ├── seed.sql                 # Data contoh lokal: 4 peran, 3 cabang, 75 kamar, transaksi awal
│   └── koskita_xampp.sql        # Gabungan schema + seed siap impor 1-klik (XAMPP & Docker)
├── includes/
│   ├── api_helpers.php          # Response JSON standar, Bearer auth, RBAC & isolasi cabang API
│   ├── auth.php                 # Sesi aman, CSRF guard, RBAC 4 peran, isolasi cabang web
│   ├── helpers.php              # Escaping HTML e(), flash message, format Rupiah/tanggal, validator
│   ├── layout.php               # Header, navbar berbasis peran, security headers, footer
│   └── upload_helper.php        # Validasi unggah server-side (finfo + magic bytes + ekstensi + 2 MB)
├── pages/
│   ├── login.php                # Login sesi (password_verify + session_regenerate_id)
│   ├── register.php             # Registrasi akun Calon Penyewa (password_hash)
│   ├── logout.php               # Logout via POST + CSRF + hapus cookie sesi
│   ├── dashboard.php            # Ringkasan cabang sesuai RBAC & demo escaping anti-XSS
│   ├── owner_cabang.php         # Halaman kontrol lintas cabang khusus Owner (403 untuk peran lain)
│   ├── kamar.php                # CRUD & katalog kamar (terisolasi cabang untuk Manager)
│   ├── booking.php              # Pengajuan booking atomik & persetujuan/pembatalan
│   ├── pembayaran.php           # Daftar tagihan, unggah bukti bayar, dan verifikasi Manager/Owner
│   └── lihat_bukti.php          # Stream file bukti bayar terproteksi RBAC & anti path-traversal
├── repositories/
│   ├── api_token_repo.php       # Manajemen token Bearer SHA-256 (tabel api_tokens)
│   ├── cabang_repo.php          # Query PDO CRUD & agregasi cabang
│   ├── kamar_repo.php           # Query PDO CRUD kamar & tipe kamar
│   ├── booking_repo.php         # Query PDO transaksi booking atomik (SELECT ... FOR UPDATE)
│   ├── pembayaran_repo.php      # Query PDO tagihan, pembayaran & verifikasi atomik
│   └── user_repo.php            # Query PDO users, roles, audit_log & ringkasan cabang
├── uploads/bukti_bayar/         # Penyimpanan file bukti bayar (diblokir total via .htaccess; akses hanya via pages/lihat_bukti.php)
├── .dockerignore                # Mengecualikan .env, .git, dan unggahan lokal dari build image Docker
├── .env.example                 # Template konfigurasi aman (file .env diabaikan Git & Docker)
├── .htaccess                    # Teruskan Authorization, security headers, & blokir folder sensitif (403)
├── Dockerfile                   # Image PHP 8.2 Apache (pdo_mysql, mod_rewrite, mod_headers)
├── docker-compose.yml           # Orkestrasi koskita_web (8080:80) + koskita_db (MariaDB 12.3, ctrl_v)
└── index.php                    # Halaman beranda & ringkasan 3 cabang
```

### Skema Basis Data (18 Tabel)

1. `roles` — 4 peran RBAC (`owner`, `manager`, `penyewa`, `calon_penyewa`)
2. `cabang` — 3 cabang KosKita (`CBG-PST`, `CBG-KMP`, `CBG-STN`)
3. `users` — akun pengguna (Manager terikat ketat pada `cabang_id`)
4. `api_tokens` — hash SHA-256 token Bearer REST API (tidak menyimpan token mentah)
5. `tipe_kamar` — master tipe kamar (`STD`, `DLX`, `EXC`)
6. `fasilitas` — master fasilitas kamar/bersama/keamanan
7. `kamar` — 75 kamar (25 kamar per cabang)
8. `kamar_fasilitas` — tabel pivot fasilitas per kamar
9. `profil_penyewa` — identitas & kontak darurat penyewa
10. `booking` — pengajuan reservasi kamar
11. `kontrak_sewa` — kontrak sewa aktif/riwayat
12. `tagihan` — tagihan sewa bulanan
13. `pembayaran` — pembayaran & metadata file bukti bayar
14. `keluhan_perbaikan` — tiket keluhan & perbaikan kamar
15. `pengumuman` — pengumuman global maupun per cabang
16. `buku_tamu` — pencatatan kunjungan tamu co-living
17. `pengeluaran_operasional` — biaya operasional cabang
18. `audit_log` — jejak audit login, transaksi, dan penolakan akses lintas peran/cabang

---

## 2. Cara Menjalankan Aplikasi

### A. Menjalankan dengan Docker Compose (Jaringan `ctrl_v`, Port `8080:80`)

Konfigurasi di `docker-compose.yml` menjalankan dua layanan pada jaringan bridge **`ctrl_v`**:
- **`koskita_web`**: PHP 8.2 + Apache di `http://localhost:8080` (mapping `8080:80`).
- **`koskita_db`**: MariaDB 12.3 yang otomatis mengimpor `database/koskita_xampp.sql` (18 tabel, 3 cabang, 75 kamar) saat volume pertama kali diinisialisasi.

Langkah menjalankan:

1. **Salin template environment** `.env.example` menjadi `.env`:
   ```bash
   cp .env.example .env
   ```
   *(PowerShell Windows: `Copy-Item .env.example .env`)*

2. **Sesuaikan file `.env` lokal Anda** (jangan pernah commit `.env` ke Git):
   ```dotenv
   APP_ENV=local
   APP_DEBUG=false
   APP_URL=http://localhost:8080

   DB_HOST=koskita_db
   DB_PORT=3306
   DB_NAME=koskita
   DB_USER=koskita_user
   DB_PASS=ISI_PASSWORD_DB_LOKAL_ANDA
   DB_ROOT_PASS=ISI_ROOT_PASSWORD_LOKAL_ANDA
   MARIADB_IMAGE=mariadb:12.3
   APP_KEY=ISI_STRING_ACAK_32_KARAKTER
   ```

3. **Bangun dan jalankan container**:
   ```bash
   docker compose up -d --build
   ```

4. **Verifikasi container & status impor skema (3 cabang, 75 kamar)**:
   ```bash
   docker compose ps
   docker exec -i koskita_db mariadb -u root -p koskita -e "SHOW TABLES; SELECT COUNT(*) AS jml_cabang FROM cabang; SELECT COUNT(*) AS jml_kamar FROM kamar;"
   ```
   *(Jika volume database sudah ada sebelumnya dan ingin impor ulang skema + seed secara manual:)*
   ```bash
   docker exec -i koskita_db mariadb -u root -p koskita < database/schema.sql
   docker exec -i koskita_db mariadb -u root -p koskita < database/seed.sql
   ```

5. Buka aplikasi di browser: **`http://localhost:8080`**.

### B. Catatan Menjalankan di XAMPP (Lokal Tanpa Docker)

1. Salin atau letakkan folder proyek ke `htdocs/koskita` (atau arahkan DocumentRoot Apache ke root proyek).
2. Aktifkan layanan **Apache** dan **MySQL/MariaDB** di XAMPP Control Panel.
3. Salin `.env.example` menjadi `.env`, lalu sesuaikan untuk XAMPP:
   ```dotenv
   APP_URL=http://localhost/koskita
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=koskita
   DB_USER=root
   DB_PASS=
   ```
4. Impor `database/koskita_xampp.sql` melalui **phpMyAdmin** (tab *Import*) atau CLI:
   ```bash
   mysql -u root < database/koskita_xampp.sql
   ```
5. Pastikan modul Apache `mod_rewrite` aktif dan `AllowOverride All` diizinkan agar `.htaccess` meneruskan header `Authorization: Bearer <token>` ke PHP serta memblokir akses langsung ke folder `config/`, `includes/`, `repositories/`, `database/`, dan `.env`.

---

## 3. Akun & Peran Uji (Data Seed Pengembangan Lokal)

Seed `database/seed.sql` menyediakan akun contoh untuk menguji seluruh 4 peran RBAC dan isolasi cabang.

| Peran (`kode_role`) | Email Uji | Lingkup Akses |
|---|---|---|
| **Owner** (`owner`) | `owner@koskita.local` | Akses penuh lintas seluruh 3 cabang & 75 kamar (termasuk CRUD cabang) |
| **Manager Cabang 1** (`manager`) | `manager.pusat@koskita.local` | Terkunci/terisolasi ketat pada Cabang #1 (`CBG-PST`, 25 kamar) |
| **Manager Cabang 2** (`manager`) | `manager.kampus@koskita.local` | Terkunci/terisolasi ketat pada Cabang #2 (`CBG-KMP`, 25 kamar) |
| **Manager Cabang 3** (`manager`) | `manager.stasiun@koskita.local` | Terkunci/terisolasi ketat pada Cabang #3 (`CBG-STN`, 25 kamar) |
| **Penyewa** (`penyewa`) | `andi.penyewa@koskita.local` | Akses cabang sendiri, tagihan/pembayaran & booking miliknya sendiri |
| **Calon Penyewa** (`calon_penyewa`) | `calon1@koskita.local` | Katalog cabang aktif & kamar (read-only) + pengajuan booking miliknya |

> **Catatan Keamanan:**
> - Tidak ada kredensial produksi maupun token statis yang disimpan di repositori ini.
> - Hash bcrypt pada `database/seed.sql` menggunakan sandi contoh bawaan pengembangan lokal PHP/Laravel (ganti seluruh kata sandi akun lokal Anda sebelum lingkungan produksi atau demo publik).
> - Tabel `api_tokens` sengaja kosong saat inisialisasi; token Bearer selalu dibuat secara dinamis via `POST /api/auth.php` dan disimpan sebagai hash **SHA-256**.

---

## 4. Dokumentasi REST API JSON

Seluruh endpoint di folder `api/` mematuhi kontrak berikut:
- **Header respons**: `Content-Type: application/json; charset=utf-8`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Cache-Control: no-store, no-cache, must-revalidate`.
- **Autentikasi**: Header `Authorization: Bearer <token>` (diperoleh dari `POST /api/auth.php`), dengan fallback otomatis ke cookie sesi web aktif bila header `Authorization` tidak dikirim (untuk mutasi `POST`/`PUT`/`PATCH`/`DELETE` berbasis cookie sesi, wajib menyertakan header `X-CSRF-Token`).
- **Format respons konsisten**:
  - Sukses: `{"ok": true, "message": "...", "data": ..., "meta": {...}}`
  - Error: `{"ok": false, "message": "..."}`
  - Validasi (`422`): `{"ok": false, "message": "Validasi input gagal.", "rinci": {"kolom": "pesan"}}`
- **Status HTTP standar**:
  - `200 OK` — Permintaan baca/ubah/hapus berhasil
  - `201 Created` — Resource baru atau token Bearer berhasil dibuat
  - `400 Bad Request` — Format JSON rusak, parameter tidak valid, atau konflik relasi saat hapus
  - `401 Unauthorized` — Belum terautentikasi, kredensial salah, atau token tidak valid/dicabut/kedaluwarsa
  - `403 Forbidden` — Ditolak RBAC (peran tidak berwenang) atau pelanggaran isolasi cabang Manager
  - `404 Not Found` — Data dengan ID tersebut tidak ditemukan
  - `405 Method Not Allowed` — Metode HTTP tidak didukung (disertai header `Allow`)
  - `422 Unprocessable Entity` — Validasi kolom gagal (disertai kunci `rinci`)
  - `500 Internal Server Error` — Galat internal aman tanpa membocorkan stack trace maupun detail SQL

### Ringkasan Endpoint

| Endpoint | Metode | Akses Peran & Isolasi Cabang | Deskripsi |
|---|---|---|---|
| `/api/auth.php` | `POST` | Publik (kredensial valid) | Login & menerbitkan Bearer token (simpan SHA-256 ke `api_tokens`) |
| `/api/auth.php` | `GET` | Semua peran terautentikasi | Menampilkan profil akun & metadata autentikasi aktif |
| `/api/auth.php` | `DELETE` | Bearer token aktif | Mencabut (revoke) Bearer token aktif |
| `/api/cabang.php` | `GET` | Semua peran terautentikasi | Daftar / detail (`?id=`) cabang beserta statistik kamar (Manager & Penyewa terkunci di cabangnya; akses cabang lain -> `403`) |
| `/api/cabang.php` | `POST`, `PUT`, `PATCH`, `DELETE` | **Owner saja** | Tambah, ubah, dan hapus cabang (`403` untuk Manager/Penyewa/Calon) |
| `/api/kamar.php` | `GET` | Semua peran terautentikasi | Daftar / detail (`?id=`) kamar dengan filter `?cabang_id=&status=&q=` (Manager/Penyewa terkunci di cabangnya -> `403` lintas cabang) |
| `/api/kamar.php` | `POST`, `PUT`, `PATCH`, `DELETE` | **Owner & Manager** | CRUD kamar (Manager terkunci pada `cabang_id` miliknya; lintas cabang -> `403`) |
| `/api/booking.php` | `GET` | Semua peran terautentikasi | Daftar / detail (`?id=`) booking sesuai RBAC & isolasi cabang |
| `/api/booking.php` | `POST` | Semua peran terautentikasi | Pengajuan booking kamar tersedia secara atomik (`201`) |
| `/api/booking.php` | `PATCH`, `PUT` | Owner/Manager (cabang terkait) & Pemesan (batal saat menunggu) | Pembaruan status booking (`disetujui`, `ditolak`, `dibatalkan`, `selesai`) |

### Contoh Request & Response `curl` (`http://localhost:8080`)

#### 1) Login untuk Mendapatkan Bearer Token (`POST /api/auth.php`)
```bash
curl -s -X POST http://localhost:8080/api/auth.php \
  -H "Content-Type: application/json" \
  -d '{"email":"owner@koskita.local","password":"<PASSWORD_SEED_LOKAL>","nama_token":"demo-curl"}'
```
Contoh respons `201 Created`:
```json
{
  "ok": true,
  "message": "Autentikasi berhasil. Simpan token Bearer dengan aman.",
  "data": {
    "token_type": "Bearer",
    "token": "<64-hex-bearer-token>",
    "nama_token": "demo-curl",
    "expires_at": "2026-12-23 22:40:00",
    "user": {
      "id": 1,
      "role_id": 1,
      "kode_role": "owner",
      "nama_role": "Owner",
      "cabang_id": null,
      "kode_cabang": null,
      "nama_cabang": null,
      "nama_lengkap": "Budi Santoso (Owner)",
      "email": "owner@koskita.local",
      "no_hp": "081100000001"
    }
  }
}
```

#### 2) Verifikasi Akses Tanpa Token (`401 Unauthorized`)
```bash
curl -i http://localhost:8080/api/cabang.php
```
Respons `401 Unauthorized`:
```json
{
  "ok": false,
  "message": "Autentikasi diperlukan. Kirim header Authorization: Bearer <token> atau gunakan sesi login aktif."
}
```

#### 3) Daftar Cabang oleh Owner (`GET /api/cabang.php`)
```bash
curl -s http://localhost:8080/api/cabang.php \
  -H "Authorization: Bearer <TOKEN_OWNER>"
```
Contoh respons `200 OK`:
```json
{
  "ok": true,
  "message": "Daftar cabang berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "kode_cabang": "CBG-PST",
      "nama_cabang": "KosKita Sudirman Pusat",
      "alamat": "Jl. Jenderal Sudirman Kav. 45, Karet Semanggi",
      "kota": "Jakarta Pusat",
      "telepon": "021-5550101",
      "kapasitas_kamar": 25,
      "status": "aktif",
      "statistik_kamar": {
        "total": 25,
        "tersedia": 21,
        "terisi": 2,
        "dipesan": 1,
        "perbaikan": 1
      }
    }
  ],
  "meta": {
    "total": 3,
    "role": "owner",
    "branch_scope": null
  }
}
```

#### 4) Uji Isolasi Cabang Manager (`403 Forbidden`)
Login sebagai `manager.pusat@koskita.local` (Cabang #1), lalu coba akses Cabang #2:
```bash
curl -i "http://localhost:8080/api/cabang.php?id=2" \
  -H "Authorization: Bearer <TOKEN_MANAGER_CABANG_1>"
```
Respons `403 Forbidden`:
```json
{
  "ok": false,
  "message": "Akses lintas cabang ditolak. Akun Anda tidak diizinkan mengakses atau memodifikasi data cabang lain."
}
```

#### 5) Tambah Cabang Baru oleh Owner (`POST /api/cabang.php`) & Penolakan Manager (`403`)
```bash
curl -i -X POST http://localhost:8080/api/cabang.php \
  -H "Authorization: Bearer <TOKEN_OWNER>" \
  -H "Content-Type: application/json" \
  -d '{"kode_cabang":"CBG-BDG","nama_cabang":"KosKita Dago Bandung","alamat":"Jl. Ir. H. Juanda No. 88","kota":"Bandung","telepon":"022-5550404","kapasitas_kamar":25,"status":"aktif"}'
```

#### 6) Filter Kamar Tersedia & Tambah Kamar (`GET` & `POST /api/kamar.php`)
```bash
# Daftar kamar tersedia di Cabang #1
curl -s "http://localhost:8080/api/kamar.php?cabang_id=1&status=tersedia" \
  -H "Authorization: Bearer <TOKEN_OWNER>"

# Tambah kamar baru (201 Created)
curl -i -X POST http://localhost:8080/api/kamar.php \
  -H "Authorization: Bearer <TOKEN_MANAGER_CABANG_1>" \
  -H "Content-Type: application/json" \
  -d '{"tipe_kamar_id":1,"nomor_kamar":"A111","lantai":1,"harga_bulanan":1900000,"status":"tersedia","catatan":"Kamar baru via API"}'
```

#### 7) Uji Metode Tidak Diizinkan (`405`) & Cabut Token (`DELETE /api/auth.php`)
```bash
# Uji 405 Method Not Allowed
curl -i -X DELETE http://localhost:8080/api/booking.php \
  -H "Authorization: Bearer <TOKEN_OWNER>"

# Logout / Revoke Bearer token
curl -i -X DELETE http://localhost:8080/api/auth.php \
  -H "Authorization: Bearer <TOKEN_OWNER>"
```

---

## 5. Status Kejujuran Fitur (Progres KosKita)

| Modul / Fitur | Status | Keterangan |
|---|---|---|
| Fondasi PABW (`config/`, `includes/`, `.env.example`, Docker `ctrl_v`, PDO) | **Selesai** | Koneksi PDO prepared statement, anti-XSS (`e()` & `textContent`), proteksi `.htaccess` |
| Skema 18 Tabel & Seed 3 Cabang / 75 Kamar (`database/`) | **Selesai** | `schema.sql`, `seed.sql`, dan `koskita_xampp.sql` siap Docker & XAMPP |
| Autentikasi Sesi, Registrasi, CSRF, RBAC 4 Peran & Isolasi Cabang Manager | **Selesai** | `password_hash/verify`, `session_regenerate_id`, guard peran & cabang (`403`) |
| CRUD Kamar Web (`pages/kamar.php`) | **Selesai** | Create, Read + filter/pencarian, Update, Delete + proteksi relasi & isolasi cabang |
| Alur Booking End-to-End Web (`pages/booking.php`) | **Selesai** | Pengajuan atomik (`FOR UPDATE`) + persetujuan/tolak/selesai/batal |
| Tagihan, Upload Bukti Bayar & Verifikasi (`pages/pembayaran.php`, `lihat_bukti.php`) | **Selesai** | Validasi server `finfo` + magic bytes + ekstensi + batas 2 MB + stream terproteksi RBAC |
| REST API JSON (`api/auth.php`, `cabang.php`, `kamar.php`, `booking.php`) | **Selesai** | Bearer token SHA-256 + fallback sesi, RBAC, isolasi cabang, status HTTP lengkap, zero SQL di luar repository |
| Dokumentasi `README.md` | **Selesai** | Arsitektur, panduan Docker/XAMPP, kontrak API & contoh `curl` |
| Modul UI Web Tambahan (Keluhan Perbaikan, Pengumuman, Buku Tamu, Pengeluaran Operasional, Kontrak Sewa UI) | **Belum** | Tabel database & seed sudah tersedia di skema 18 tabel; antarmuka web & endpoint khusus direncanakan untuk iterasi berikutnya |
