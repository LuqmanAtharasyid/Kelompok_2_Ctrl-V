<?php
declare(strict_types=1);

/**
 * Koneksi Basis Data PDO (MySQL / MariaDB) untuk KosKita.
 * Menggunakan prepared statement asli (ATTR_EMULATE_PREPARES => false).
 */

require_once __DIR__ . '/config.php';

if (!function_exists('get_db')) {
    /**
     * Mengembalikan instance PDO tunggal (singleton).
     *
     * @throws RuntimeException Jika koneksi basis data gagal.
     */
    function get_db(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
            $options[PDO::MYSQL_ATTR_INIT_COMMAND] = 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci';
        }

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            return $pdo;
        } catch (PDOException $e) {
            error_log('[KosKita DB] Gagal terhubung ke basis data: ' . $e->getMessage());

            if (APP_DEBUG && APP_ENV === 'local') {
                throw new RuntimeException(
                    'Koneksi basis data gagal. Pastikan MySQL/MariaDB aktif dan konfigurasi .env sesuai. Detail: ' . $e->getMessage(),
                    0,
                    $e
                );
            }

            throw new RuntimeException('Layanan basis data sedang tidak tersedia.');
        }
    }
}

if (!function_exists('db_health_check')) {
    /**
     * Pemeriksaan singkat status koneksi DB tanpa membocorkan kredensial.
     *
     * @return array{ok: bool, database: string, server_version: ?string, error: ?string}
     */
    function db_health_check(): array
    {
        try {
            $pdo = get_db();
            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

            return [
                'ok'             => true,
                'database'       => DB_NAME,
                'server_version' => $version,
                'error'          => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok'             => false,
                'database'       => DB_NAME,
                'server_version' => null,
                'error'          => (APP_DEBUG && APP_ENV === 'local')
                    ? $e->getMessage()
                    : 'Koneksi basis data gagal.',
            ];
        }
    }
}
