<?php
declare(strict_types=1);

/**
 * Repository Token REST API (tabel api_tokens) untuk KosKita.
 * Menyimpan dan mencocokkan hanya SHA-256 hash token (tidak pernah menyimpan token mentah di DB).
 * Seluruh query menggunakan PDO prepared statements.
 */

require_once dirname(__DIR__) . '/config/db.php';

if (!function_exists('api_token_create')) {
    /**
     * Membuat token Bearer baru untuk pengguna dan menyimpan hash SHA-256 ke tabel api_tokens.
     *
     * @return array{token_id: int, token: string, nama_token: string, expires_at: string}
     */
    function api_token_create(int $userId, string $namaToken = 'api-client', int $ttlSeconds = 86400): array
    {
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $safeName = trim($namaToken) !== '' ? mb_substr(trim($namaToken), 0, 100) : 'api-client';
        $ttl = max(300, min($ttlSeconds, 2592000)); // 5 menit s.d. 30 hari
        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

        $pdo = get_db();
        $sql = 'INSERT INTO api_tokens (user_id, nama_token, token_hash, expires_at)
                VALUES (:user_id, :nama_token, :token_hash, :expires_at)';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id'    => $userId,
            ':nama_token' => $safeName,
            ':token_hash' => $tokenHash,
            ':expires_at' => $expiresAt,
        ]);

        return [
            'token_id'   => (int) $pdo->lastInsertId(),
            'token'      => $plainToken,
            'nama_token' => $safeName,
            'expires_at' => $expiresAt,
        ];
    }
}

if (!function_exists('api_token_find_valid_user')) {
    /**
     * Mencari pengguna aktif yang terkait dengan hash token Bearer yang valid (belum kedaluwarsa & belum dicabut).
     * Tidak mengembalikan kolom password_hash.
     *
     * @return array<string, mixed>|null
     */
    function api_token_find_valid_user(string $tokenHash): ?array
    {
        $pdo = get_db();
        $sql = 'SELECT t.id AS token_id, t.nama_token, t.expires_at AS token_expires_at,
                       u.id, u.role_id, u.cabang_id, u.nama_lengkap, u.email, u.no_hp,
                       u.is_active, u.last_login_at,
                       r.kode_role, r.nama_role,
                       c.kode_cabang, c.nama_cabang
                FROM api_tokens t
                INNER JOIN users u ON u.id = t.user_id
                INNER JOIN roles r ON r.id = u.role_id
                LEFT JOIN cabang c ON c.id = u.cabang_id
                WHERE t.token_hash = :token_hash
                  AND t.revoked_at IS NULL
                  AND t.expires_at > NOW()
                  AND u.is_active = 1
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':token_hash' => $tokenHash]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('api_token_touch_last_used')) {
    function api_token_touch_last_used(int $tokenId): void
    {
        $pdo = get_db();
        $stmt = $pdo->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $tokenId]);
    }
}

if (!function_exists('api_token_revoke_by_hash')) {
    /**
     * Mencabut (revoke) token Bearer berdasarkan hash SHA-256.
     */
    function api_token_revoke_by_hash(string $tokenHash): bool
    {
        $pdo = get_db();
        $stmt = $pdo->prepare(
            'UPDATE api_tokens
             SET revoked_at = NOW()
             WHERE token_hash = :token_hash AND revoked_at IS NULL'
        );
        $stmt->execute([':token_hash' => $tokenHash]);

        return $stmt->rowCount() > 0;
    }
}
