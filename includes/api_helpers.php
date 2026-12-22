<?php
declare(strict_types=1);

/**
 * Helper REST API JSON KosKita (PABW).
 * Menjamin konsistensi format respons JSON, header keamanan, parsing Bearer token,
 * autentikasi ganda (Bearer token SHA-256 / sesi web), RBAC 4 peran, isolasi cabang Manager,
 * serta kontrak kode status HTTP (200, 201, 400, 401, 403, 404, 405, 422, 500)
 * tanpa membocorkan stack trace maupun pesan SQL.
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/auth.php';
require_once dirname(__DIR__) . '/repositories/api_token_repo.php';

if (!function_exists('api_set_headers')) {
    function api_set_headers(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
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

if (!function_exists('api_handle_exception')) {
    /**
     * Penanganan error tak terduga (500) secara aman.
     * Detail error & stack trace HANYA dicatat ke error_log server, TIDAK pernah dikirim ke klien JSON.
     */
    function api_handle_exception(Throwable $e): never
    {
        error_log(
            '[KosKita API] ' . get_class($e) . ': ' . $e->getMessage()
            . ' in ' . $e->getFile() . ':' . $e->getLine()
        );

        api_error('Terjadi kesalahan internal pada server.', 500);
    }
}

if (!function_exists('api_register_error_handlers')) {
    /**
     * Memastikan endpoint API selalu mengeluarkan JSON aman dan tidak pernah mencetak HTML error/stack trace.
     */
    function api_register_error_handlers(): void
    {
        ini_set('display_errors', '0');
        ini_set('html_errors', '0');
        api_set_headers();

        set_exception_handler(static function (Throwable $e): void {
            api_handle_exception($e);
        });

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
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
            $probe = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
            if (!($probe instanceof stdClass)) {
                api_error('Body JSON harus berupa objek key-value.', 400);
            }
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

if (!function_exists('api_get_authorization_header')) {
    /**
     * Membaca nilai mentah header Authorization (kompatibel Apache/XAMPP & Docker PHP-Apache).
     */
    function api_get_authorization_header(): ?string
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

        return trim($authHeader);
    }
}

if (!function_exists('api_get_bearer_token')) {
    /**
     * Mengekstrak Bearer token dari header Authorization.
     */
    function api_get_bearer_token(): ?string
    {
        $authHeader = api_get_authorization_header();
        if ($authHeader === null) {
            return null;
        }

        if (preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $matches) === 1) {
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

if (!function_exists('api_user_public_payload')) {
    /**
     * Menyusun representasi pengguna yang aman untuk respons JSON (tanpa password_hash).
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    function api_user_public_payload(array $user): array
    {
        return [
            'id'           => (int) $user['id'],
            'role_id'      => (int) $user['role_id'],
            'kode_role'    => (string) $user['kode_role'],
            'nama_role'    => (string) $user['nama_role'],
            'cabang_id'    => isset($user['cabang_id']) && $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null,
            'kode_cabang'  => $user['kode_cabang'] !== null ? (string) $user['kode_cabang'] : null,
            'nama_cabang'  => $user['nama_cabang'] !== null ? (string) $user['nama_cabang'] : null,
            'nama_lengkap' => (string) $user['nama_lengkap'],
            'email'        => (string) $user['email'],
            'no_hp'        => $user['no_hp'] !== null ? (string) $user['no_hp'] : null,
        ];
    }
}

if (!function_exists('api_authenticate')) {
    /**
     * Mengautentikasi permintaan REST API via:
     * 1) Header Authorization: Bearer <token> (divalidasi dengan hash SHA-256 di tabel api_tokens)
     * 2) Sesi web aktif (fallback bila tidak ada header Authorization)
     *
     * @return array<string, mixed>|null
     */
    function api_authenticate(): ?array
    {
        $rawAuthHeader = api_get_authorization_header();
        if ($rawAuthHeader !== null) {
            $plainToken = api_get_bearer_token();
            if ($plainToken === null) {
                api_error('Format header Authorization harus menggunakan skema Bearer <token>.', 401);
            }

            $tokenHash = api_hash_token($plainToken);
            $userRow = api_token_find_valid_user($tokenHash);
            if ($userRow === null) {
                api_error('Token Bearer tidak valid, sudah dicabut, atau kedaluwarsa.', 401);
            }

            if ((string) $userRow['kode_role'] === ROLE_MANAGER && $userRow['cabang_id'] === null) {
                api_error('Akun Manager belum terikat pada cabang manapun.', 403);
            }

            api_token_touch_last_used((int) $userRow['token_id']);

            return [
                'id'               => (int) $userRow['id'],
                'role_id'          => (int) $userRow['role_id'],
                'kode_role'        => (string) $userRow['kode_role'],
                'nama_role'        => (string) $userRow['nama_role'],
                'cabang_id'        => $userRow['cabang_id'] !== null ? (int) $userRow['cabang_id'] : null,
                'kode_cabang'      => $userRow['kode_cabang'] !== null ? (string) $userRow['kode_cabang'] : null,
                'nama_cabang'      => $userRow['nama_cabang'] !== null ? (string) $userRow['nama_cabang'] : null,
                'nama_lengkap'     => (string) $userRow['nama_lengkap'],
                'email'            => (string) $userRow['email'],
                'no_hp'            => $userRow['no_hp'] !== null ? (string) $userRow['no_hp'] : null,
                'auth_via'         => 'bearer',
                'token_id'         => (int) $userRow['token_id'],
                'token_nama'       => (string) $userRow['nama_token'],
                'token_expires_at' => (string) $userRow['token_expires_at'],
            ];
        }

        // Fallback ke sesi web yang sudah login (jika cookie sesi ada)
        if (!empty($_COOKIE[SESSION_NAME])) {
            $sessionUser = current_user(true);
            if ($sessionUser !== null) {
                if ((string) $sessionUser['kode_role'] === ROLE_MANAGER && empty($sessionUser['cabang_id'])) {
                    api_error('Akun Manager belum terikat pada cabang manapun.', 403);
                }

                // Defense-in-depth anti-CSRF: mutasi API via cookie sesi WAJIB menyertakan header X-CSRF-Token
                $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
                if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
                    if (!is_string($csrfHeader) || !verify_csrf_token($csrfHeader)) {
                        api_error(
                            'Token CSRF (header X-CSRF-Token) wajib valid untuk permintaan mutasi berbasis sesi.',
                            403
                        );
                    }
                }

                $sessionUser['auth_via'] = 'session';
                return $sessionUser;
            }
        }

        return null;
    }
}

if (!function_exists('api_require_auth')) {
    /**
     * Guard wajib autentikasi untuk endpoint API; mengembalikan 401 Unauthorized jika belum login.
     *
     * @return array<string, mixed>
     */
    function api_require_auth(): array
    {
        $user = api_authenticate();
        if ($user === null) {
            api_error(
                'Autentikasi diperlukan. Kirim header Authorization: Bearer <token> atau gunakan sesi login aktif.',
                401
            );
        }

        return $user;
    }
}

if (!function_exists('api_require_role')) {
    /**
     * Guard RBAC untuk REST API; mengembalikan 403 Forbidden jika peran tidak berwenang.
     *
     * @param array<string, mixed> $user
     * @param string[]             $allowedRoles
     */
    function api_require_role(array $user, array $allowedRoles): void
    {
        if (!has_role($user, $allowedRoles)) {
            audit_log_record(
                (int) $user['id'],
                $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null,
                'api_akses_role_ditolak',
                'api_rbac',
                (string) ($_SERVER['REQUEST_URI'] ?? ''),
                'Peran ' . $user['kode_role'] . ' ditolak pada endpoint khusus: ' . implode(', ', $allowedRoles),
                client_ip_address()
            );
            api_error(
                'Akses ditolak. Peran Anda (' . (string) $user['nama_role'] . ') tidak memiliki izin untuk operasi ini.',
                403
            );
        }
    }
}

if (!function_exists('api_assert_branch_access')) {
    /**
     * Guard isolasi cabang ketat untuk REST API; menolak akses lintas cabang dengan 403 Forbidden.
     *
     * @param array<string, mixed> $user
     */
    function api_assert_branch_access(array $user, int $targetBranchId): void
    {
        if (!can_access_branch($user, $targetBranchId)) {
            audit_log_record(
                (int) $user['id'],
                $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null,
                'api_akses_lintas_cabang_ditolak',
                'cabang',
                (string) $targetBranchId,
                'Upaya akses API lintas cabang oleh peran ' . $user['kode_role'] . ' ke cabang_id=' . $targetBranchId,
                client_ip_address()
            );
            api_error(
                'Akses lintas cabang ditolak. Akun Anda tidak diizinkan mengakses atau memodifikasi data cabang lain.',
                403
            );
        }
    }
}

if (!function_exists('api_resolve_branch_scope')) {
    /**
     * Menentukan cabang_id efektif untuk query REST API sesuai peran & isolasi cabang:
     * - Owner        : bebas memilih $requestedBranchId atau null (semua cabang).
     * - Manager      : wajib terkunci pada cabang_id miliknya; meminta cabang lain -> 403 Forbidden.
     * - Penyewa      : terkunci pada cabang_id miliknya; meminta cabang lain -> 403 Forbidden.
     * - Calon Penyewa: boleh membaca katalog publik semua/pilihan cabang jika $allowCalonAll=true.
     *
     * @param array<string, mixed> $user
     */
    function api_resolve_branch_scope(array $user, ?int $requestedBranchId = null, bool $allowCalonAll = false): ?int
    {
        $role = (string) ($user['kode_role'] ?? '');

        if ($role === ROLE_OWNER) {
            return $requestedBranchId;
        }

        if ($role === ROLE_MANAGER) {
            if (empty($user['cabang_id'])) {
                api_error('Akun Manager belum terikat pada cabang manapun.', 403);
            }
            $lockedBranchId = (int) $user['cabang_id'];
            if ($requestedBranchId !== null && $requestedBranchId !== $lockedBranchId) {
                api_assert_branch_access($user, $requestedBranchId);
            }
            return $lockedBranchId;
        }

        if ($role === ROLE_PENYEWA) {
            $tenantBranchId = $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null;
            if ($requestedBranchId !== null && $tenantBranchId !== null && $requestedBranchId !== $tenantBranchId) {
                api_assert_branch_access($user, $requestedBranchId);
            }
            return $tenantBranchId;
        }

        return $allowCalonAll ? $requestedBranchId : null;
    }
}

if (!function_exists('api_parse_positive_int')) {
    function api_parse_positive_int(mixed $value, string $paramName = 'id'): int
    {
        if (!is_positive_int($value)) {
            api_error("Parameter {$paramName} harus berupa bilangan bulat positif.", 400);
        }
        return (int) $value;
    }
}

if (!function_exists('api_parse_optional_positive_int')) {
    function api_parse_optional_positive_int(mixed $value, string $paramName): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        return api_parse_positive_int($value, $paramName);
    }
}
