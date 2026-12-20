<?php
declare(strict_types=1);

/**
 * Repository Pengguna, Peran, Cabang, & Audit Log (KosKita).
 * Seluruh query WAJIB menggunakan PDO prepared statements.
 */

require_once dirname(__DIR__) . '/config/db.php';

if (!function_exists('user_find_by_email')) {
    /**
     * Mencari pengguna berdasarkan email beserta metadata role dan cabang.
     *
     * @return array<string, mixed>|null
     */
    function user_find_by_email(string $email): ?array
    {
        $pdo = get_db();
        $sql = 'SELECT u.id, u.role_id, u.cabang_id, u.nama_lengkap, u.email, u.no_hp,
                       u.password_hash, u.is_active, u.last_login_at,
                       r.kode_role, r.nama_role,
                       c.kode_cabang, c.nama_cabang
                FROM users u
                INNER JOIN roles r ON r.id = u.role_id
                LEFT JOIN cabang c ON c.id = u.cabang_id
                WHERE u.email = :email
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':email' => strtolower(trim($email))]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('user_find_by_id')) {
    /**
     * Mengambil data pengguna aman (tanpa password_hash) berdasarkan ID.
     *
     * @return array<string, mixed>|null
     */
    function user_find_by_id(int $userId): ?array
    {
        $pdo = get_db();
        $sql = 'SELECT u.id, u.role_id, u.cabang_id, u.nama_lengkap, u.email, u.no_hp,
                       u.is_active, u.last_login_at,
                       r.kode_role, r.nama_role,
                       c.kode_cabang, c.nama_cabang
                FROM users u
                INNER JOIN roles r ON r.id = u.role_id
                LEFT JOIN cabang c ON c.id = u.cabang_id
                WHERE u.id = :id
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('role_find_id_by_code')) {
    function role_find_id_by_code(string $kodeRole): ?int
    {
        $pdo = get_db();
        $stmt = $pdo->prepare('SELECT id FROM roles WHERE kode_role = :kode LIMIT 1');
        $stmt->execute([':kode' => $kodeRole]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }
}

if (!function_exists('user_register_calon_penyewa')) {
    /**
     * Mendaftarkan akun Calon Penyewa baru dengan password_hash().
     *
     * @return int ID pengguna baru
     */
    function user_register_calon_penyewa(
        string $namaLengkap,
        string $email,
        ?string $noHp,
        string $plainPassword
    ): int {
        $roleId = role_find_id_by_code('calon_penyewa');
        if ($roleId === null) {
            throw new RuntimeException('Role calon_penyewa tidak ditemukan di basis data.');
        }

        $passwordHash = password_hash($plainPassword, PASSWORD_DEFAULT);
        $pdo = get_db();

        $sql = 'INSERT INTO users (role_id, cabang_id, nama_lengkap, email, no_hp, password_hash, is_active)
                VALUES (:role_id, NULL, :nama_lengkap, :email, :no_hp, :password_hash, 1)';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':role_id'       => $roleId,
            ':nama_lengkap'  => trim($namaLengkap),
            ':email'         => strtolower(trim($email)),
            ':no_hp'         => ($noHp !== null && trim($noHp) !== '') ? trim($noHp) : null,
            ':password_hash' => $passwordHash,
        ]);

        return (int) $pdo->lastInsertId();
    }
}

if (!function_exists('user_touch_last_login')) {
    function user_touch_last_login(int $userId): void
    {
        $pdo = get_db();
        $stmt = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $userId]);
    }
}

if (!function_exists('audit_log_record')) {
    function audit_log_record(
        ?int $userId,
        ?int $cabangId,
        string $aksi,
        string $entitas,
        ?string $entitasId = null,
        ?string $detail = null,
        ?string $ipAddress = null
    ): void {
        try {
            $pdo = get_db();
            $sql = 'INSERT INTO audit_log (user_id, cabang_id, aksi, entitas, entitas_id, detail, ip_address)
                    VALUES (:user_id, :cabang_id, :aksi, :entitas, :entitas_id, :detail, :ip_address)';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':user_id'    => $userId,
                ':cabang_id'  => $cabangId,
                ':aksi'       => $aksi,
                ':entitas'    => $entitas,
                ':entitas_id' => $entitasId,
                ':detail'     => $detail,
                ':ip_address' => $ipAddress,
            ]);
        } catch (Throwable $e) {
            error_log('[KosKita Audit] Gagal mencatat audit_log: ' . $e->getMessage());
        }
    }
}

if (!function_exists('cabang_list_all_with_summary')) {
    /**
     * Mengambil ringkasan cabang & statistik kamar (dapat difilter cabang tertentu untuk isolasi Manager).
     *
     * @return array<int, array<string, mixed>>
     */
    function cabang_list_all_with_summary(?int $cabangId = null): array
    {
        $pdo = get_db();
        $sql = "SELECT c.id, c.kode_cabang, c.nama_cabang, c.kota, c.status, c.kapasitas_kamar,
                       COUNT(k.id) AS total_kamar,
                       SUM(CASE WHEN k.status = 'tersedia' THEN 1 ELSE 0 END) AS kamar_tersedia,
                       SUM(CASE WHEN k.status = 'terisi' THEN 1 ELSE 0 END) AS kamar_terisi,
                       SUM(CASE WHEN k.status = 'dipesan' THEN 1 ELSE 0 END) AS kamar_dipesan,
                       SUM(CASE WHEN k.status = 'perbaikan' THEN 1 ELSE 0 END) AS kamar_perbaikan
                FROM cabang c
                LEFT JOIN kamar k ON k.cabang_id = c.id";

        $params = [];
        if ($cabangId !== null) {
            $sql .= ' WHERE c.id = :cabang_id';
            $params[':cabang_id'] = $cabangId;
        }

        $sql .= ' GROUP BY c.id, c.kode_cabang, c.nama_cabang, c.kota, c.status, c.kapasitas_kamar
                  ORDER BY c.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}

if (!function_exists('cabang_exists')) {
    function cabang_exists(int $cabangId): bool
    {
        $pdo = get_db();
        $stmt = $pdo->prepare('SELECT 1 FROM cabang WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $cabangId]);
        return $stmt->fetchColumn() !== false;
    }
}

if (!function_exists('cabang_list_with_managers')) {
    /**
     * Daftar cabang beserta Manager yang terkunci pada tiap cabang (untuk kontrol Owner).
     *
     * @return array<int, array<string, mixed>>
     */
    function cabang_list_with_managers(): array
    {
        $pdo = get_db();
        $stmt = $pdo->prepare(
            "SELECT c.id, c.kode_cabang, c.nama_cabang, c.kota, c.status,
                    u.nama_lengkap AS nama_manager, u.email AS email_manager
             FROM cabang c
             LEFT JOIN users u ON u.cabang_id = c.id
                AND u.role_id = (SELECT id FROM roles WHERE kode_role = :manager_role LIMIT 1)
             ORDER BY c.id ASC"
        );
        $stmt->execute([':manager_role' => 'manager']);
        return $stmt->fetchAll();
    }
}
