<?php
declare(strict_types=1);

/**
 * Helper umum aplikasi web KosKita (PABW).
 * Mencakup escaping output HTML, sesi aman, proteksi CSRF, flash message,
 * format angka/tanggal, serta helper validasi dasar.
 */

require_once dirname(__DIR__) . '/config/config.php';

if (!function_exists('e')) {
    /**
     * Escape output HTML agar string seperti <b>Tebal</b> tampil sebagai teks biasa (anti-XSS).
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('is_https_request')) {
    function is_https_request(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }
}

if (!function_exists('start_secure_session')) {
    /**
     * Memulai sesi PHP dengan flag cookie aman (HttpOnly, SameSite=Lax, Strict Mode).
     */
    function start_secure_session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (headers_sent()) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);

        session_name(SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => '/',
            'domain'   => '',
            'secure'   => is_https_request(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }
}

if (!function_exists('csrf_token')) {
    /**
     * Mengambil atau membuat token CSRF per sesi.
     */
    function csrf_token(): string
    {
        start_secure_session();

        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    /**
     * Menghasilkan input hidden CSRF untuk form HTML.
     */
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('verify_csrf_token')) {
    /**
     * Memverifikasi token CSRF menggunakan perbandingan constant-time.
     */
    function verify_csrf_token(?string $token): bool
    {
        start_secure_session();

        if (empty($_SESSION['_csrf_token']) || !is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($_SESSION['_csrf_token'], $token);
    }
}

if (!function_exists('set_flash')) {
    function set_flash(string $type, string $message): void
    {
        start_secure_session();
        $_SESSION['_flash'] = [
            'type'    => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('get_flash')) {
    /**
     * @return array{type: string, message: string}|null
     */
    function get_flash(): ?array
    {
        start_secure_session();
        if (!isset($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
            return null;
        }

        $flash = $_SESSION['_flash'];
        unset($_SESSION['_flash']);

        return [
            'type'    => (string) ($flash['type'] ?? 'info'),
            'message' => (string) ($flash['message'] ?? ''),
        ];
    }
}

if (!function_exists('base_url')) {
    function base_url(string $path = ''): string
    {
        $configured = env('APP_URL', null);
        if (is_string($configured) && trim($configured) !== '') {
            $root = rtrim(trim($configured), '/');
        } elseif (!empty($_SERVER['HTTP_HOST'])) {
            $scheme = is_https_request() ? 'https' : 'http';
            $docRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
            $appRoot = realpath(KOSKITA_ROOT);
            $subPath = '';
            if ($docRoot !== false && $appRoot !== false) {
                $normDoc = str_replace('\\', '/', $docRoot);
                $normApp = str_replace('\\', '/', $appRoot);
                if (str_starts_with($normApp, $normDoc)) {
                    $subPath = rtrim(substr($normApp, strlen($normDoc)), '/');
                }
            }
            $root = $scheme . '://' . $_SERVER['HTTP_HOST'] . $subPath;
        } else {
            $root = APP_URL;
        }

        $cleanPath = ltrim($path, '/');
        return $cleanPath === '' ? $root : $root . '/' . $cleanPath;
    }
}

if (!function_exists('set_old_input')) {
    /**
     * Simpan nilai input form sementara (JANGAN pernah menyimpan field password).
     *
     * @param array<string, mixed> $input
     */
    function set_old_input(array $input): void
    {
        start_secure_session();
        unset($input['password'], $input['password_confirm'], $input['csrf_token']);
        $_SESSION['_old_input'] = $input;
    }
}

if (!function_exists('old')) {
    function old(string $key, string $default = ''): string
    {
        start_secure_session();
        if (!isset($_SESSION['_old_input']) || !is_array($_SESSION['_old_input'])) {
            return $default;
        }
        $val = $_SESSION['_old_input'][$key] ?? $default;
        return is_scalar($val) ? (string) $val : $default;
    }
}

if (!function_exists('clear_old_input')) {
    function clear_old_input(): void
    {
        start_secure_session();
        unset($_SESSION['_old_input']);
    }
}

if (!function_exists('client_ip_address')) {
    function client_ip_address(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        return is_string($ip) && $ip !== '' ? substr($ip, 0, 45) : '127.0.0.1';
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): never
    {
        $target = preg_match('#^https?://#i', $path) ? $path : base_url($path);
        header('Location: ' . $target, true, 302);
        exit;
    }
}

if (!function_exists('is_post')) {
    function is_post(): bool
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
    }
}

if (!function_exists('format_rupiah')) {
    function format_rupiah(int|float|string $amount): string
    {
        $numeric = is_numeric($amount) ? (float) $amount : 0.0;
        return 'Rp ' . number_format($numeric, 0, ',', '.');
    }
}

if (!function_exists('format_tanggal')) {
    function format_tanggal(?string $dateStr, string $format = 'd M Y'): string
    {
        if ($dateStr === null || trim($dateStr) === '') {
            return '-';
        }
        $ts = strtotime($dateStr);
        return $ts === false ? e($dateStr) : date($format, $ts);
    }
}

if (!function_exists('trim_input')) {
    function trim_input(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}

if (!function_exists('is_valid_email')) {
    function is_valid_email(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

if (!function_exists('is_valid_date')) {
    function is_valid_date(string $date, string $format = 'Y-m-d'): bool
    {
        $dt = DateTimeImmutable::createFromFormat($format, $date);
        return $dt !== false && $dt->format($format) === $date;
    }
}

if (!function_exists('is_positive_int')) {
    function is_positive_int(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }
}
