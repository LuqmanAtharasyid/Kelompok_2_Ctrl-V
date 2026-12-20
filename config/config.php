<?php
declare(strict_types=1);

/**
 * Konfigurasi utama aplikasi KosKita.
 * Membaca variabel lingkungan dari sistem (Docker) atau file .env lokal.
 * Jangan pernah menuliskan password asli atau token rahasia di file ini.
 */

if (defined('KOSKITA_CONFIG_LOADED')) {
    return;
}
define('KOSKITA_CONFIG_LOADED', true);
define('KOSKITA_ROOT', dirname(__DIR__));

if (!function_exists('koskita_load_env')) {
    function koskita_load_env(string $filePath): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $eqPos = strpos($line, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            $value = trim(substr($line, $eqPos + 1));

            if ($key === '') {
                continue;
            }

            // Hapus tanda kutip pembungkus jika ada
            if (
                strlen($value) >= 2 &&
                (
                    ($value[0] === '"' && $value[strlen($value) - 1] === '"') ||
                    ($value[0] === "'" && $value[strlen($value) - 1] === "'")
                )
            ) {
                $value = substr($value, 1, -1);
            }

            // Prioritaskan variabel lingkungan dari OS / Docker jika sudah disetel
            if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
                putenv("{$key}={$value}");
            }
        }
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }

        $val = getenv($key);
        if ($val !== false) {
            return $val;
        }

        if (array_key_exists($key, $_SERVER)) {
            return $_SERVER[$key];
        }

        return $default;
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $key, bool $default = false): bool
    {
        $raw = env($key, null);
        if ($raw === null || $raw === '') {
            return $default;
        }
        if (is_bool($raw)) {
            return $raw;
        }

        return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
    }
}

// Muat file .env dari root proyek bila tersedia
koskita_load_env(KOSKITA_ROOT . DIRECTORY_SEPARATOR . '.env');

// Pengaturan Aplikasi
define('APP_NAME', (string) env('APP_NAME', 'KosKita'));
define('APP_ENV', (string) env('APP_ENV', 'local'));
define('APP_DEBUG', env_bool('APP_DEBUG', false));
define('APP_URL', rtrim((string) env('APP_URL', 'http://localhost:8080'), '/'));
define('APP_TIMEZONE', (string) env('APP_TIMEZONE', 'Asia/Jakarta'));

// Pengaturan Basis Data (XAMPP lokal atau MariaDB 12.3 jaringan ctrl_v)
define('DB_HOST', (string) env('DB_HOST', '127.0.0.1'));
define('DB_PORT', (string) env('DB_PORT', '3306'));
define('DB_NAME', (string) env('DB_NAME', 'koskita'));
define('DB_USER', (string) env('DB_USER', 'root'));
define('DB_PASS', (string) env('DB_PASS', ''));
define('DB_CHARSET', (string) env('DB_CHARSET', 'utf8mb4'));

// Pengaturan Sesi
define('SESSION_NAME', (string) env('SESSION_NAME', 'koskita_session'));
define('SESSION_LIFETIME', max(300, (int) env('SESSION_LIFETIME', 7200)));

// Pengaturan Unggah Bukti Bayar (JPG/PNG/PDF maks 2 MB)
define('UPLOAD_MAX_BYTES', (int) env('UPLOAD_MAX_BYTES', 2097152));
define('UPLOAD_BUKTI_DIR', KOSKITA_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'bukti_bayar');
define('UPLOAD_ALLOWED_MIMES', [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'application/pdf' => 'pdf',
]);

date_default_timezone_set(APP_TIMEZONE);

// Hindari kebocoran error sensitif di lingkungan non-lokal
error_reporting(E_ALL);
ini_set('display_errors', (APP_DEBUG && APP_ENV === 'local') ? '1' : '0');
ini_set('log_errors', '1');
