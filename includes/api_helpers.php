<?php
declare(strict_types=1);

/**
 * Helper REST API JSON KosKita (PABW).
 * Menjamin konsistensi format respons JSON, header keamanan, parsing Bearer token,
 * serta kontrak kode status HTTP (200, 201, 400, 401, 403, 404, 405, 422, 500).
 */

require_once dirname(__DIR__) . '/config/config.php';

if (!function_exists('api_set_headers')) {
    function api_set_headers(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }
    }
}

if (!function_exists('api_json')) {
    function api_json(array $payload, int $status = 200): never
    {
        api_set_headers();
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('api_success')) {
    /**
     * Respons sukses standar (200 OK / 201 Created).
     */
    function api_success(mixed $data = null, string $message = 'OK', int $status = 200, array $meta = []): never
    {
        $payload = [
            'ok'      => true,
            'message' => $message,
            'data'    => $data,
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        api_json($payload, $status);
    }
}

if (!function_exists('api_error')) {
    /**
     * Respons galat standar (400, 401, 403, 404, 405, 500, dll.).
     */
    function api_error(string $message, int $status = 400, array $extra = []): never
    {
        $payload = array_merge([
            'ok'      => false,
            'message' => $message,
        ], $extra);

        api_json($payload, $status);
    }
}

if (!function_exists('api_validation_error')) {
    /**
     * Respons validasi input per kolom dengan kode status 422 dan kunci "rinci" sesuai standar PABW.
     *
     * @param array<string, string> $rinci Peta nama_kolom => pesan error
     */
    function api_validation_error(array $rinci, string $message = 'Validasi input gagal.'): never
    {
        api_json([
            'ok'      => false,
            'message' => $message,
            'rinci'   => $rinci,
        ], 422);
    }
}

if (!function_exists('api_require_method')) {
    /**
     * Memastikan metode HTTP diizinkan; mengembalikan 405 Method Not Allowed jika tidak.
     *
     * @param string[] $allowedMethods
     */
    function api_require_method(array $allowedMethods): string
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $normalized = array_map('strtoupper', $allowedMethods);

        if (!in_array($method, $normalized, true)) {
            if (!headers_sent()) {
                header('Allow: ' . implode(', ', $normalized));
            }
            api_error('Metode HTTP tidak diizinkan.', 405, [
                'allowed' => $normalized,
            ]);
        }

        return $method;
    }
}

if (!function_exists('api_get_json_body')) {
    /**
     * Membaca dan mem-parsing body JSON; mengembalikan 400 Bad Request jika JSON tidak valid.
     *
     * @return array<string, mixed>
     */
    function api_get_json_body(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            api_error('Format JSON pada body permintaan tidak valid.', 400);
        }

        if (!is_array($decoded)) {
            api_error('Body JSON harus berupa objek key-value.', 400);
        }

        return $decoded;
    }
}

if (!function_exists('api_get_bearer_token')) {
    /**
     * Mengekstrak Bearer token dari header Authorization (kompatibel Apache/XAMPP & Nginx/Docker).
     */
    function api_get_bearer_token(): ?string
    {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? null;

        if ($authHeader === null && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            if (is_array($headers)) {
                foreach ($headers as $key => $value) {
                    if (strcasecmp((string) $key, 'Authorization') === 0) {
                        $authHeader = (string) $value;
                        break;
                    }
                }
            }
        }

        if (!is_string($authHeader) || trim($authHeader) === '') {
            return null;
        }

        if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $authHeader, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }
}

if (!function_exists('api_hash_token')) {
    /**
     * Mengubah token Bearer mentah menjadi hash SHA-256 untuk pencocokan di database.
     */
    function api_hash_token(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}

if (!function_exists('api_handle_exception')) {
    /**
     * Penanganan error tak terduga (500) tanpa membocorkan informasi sensitif.
     */
    function api_handle_exception(Throwable $e): never
    {
        error_log('[KosKita API] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

        $extra = [];
        if (APP_DEBUG && APP_ENV === 'local') {
            $extra['debug'] = $e->getMessage();
        }

        api_error('Terjadi kesalahan internal pada server.', 500, $extra);
    }
}
