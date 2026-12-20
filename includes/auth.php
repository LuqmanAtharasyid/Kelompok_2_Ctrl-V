<?php
declare(strict_types=1);

/**
 * Autentikasi Sesi, Proteksi CSRF, RBAC 4 Peran, & Isolasi Cabang Ketat (KosKita).
 *
 * Peran didukung:
 * - owner         : akses penuh seluruh cabang
 * - manager       : terkunci/terisolasi ketat pada 1 cabang (cabang_id miliknya)
 * - penyewa       : akses data pribadi & kontrak/tagihan/keluhan miliknya
 * - calon_penyewa : melihat kamar tersedia & mengelola booking miliknya sendiri
 */

require_once __DIR__ . '/helpers.php';
require_once dirname(__DIR__) . '/repositories/user_repo.php';

if (!defined('ROLE_OWNER')) {
    define('ROLE_OWNER', 'owner');
    define('ROLE_MANAGER', 'manager');
    define('ROLE_PENYEWA', 'penyewa');
    define('ROLE_CALON_PENYEWA', 'calon_penyewa');
}

if (!function_exists('render_http_error')) {
    /**
     * Menampilkan halaman galat HTTP dengan kode status konsisten dan output ter-escape.
     */
    function render_http_error(int $statusCode, string $title, string $message): never
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: text/html; charset=utf-8');
        }

        $safeTitle = e($title);
        $safeMessage = e($message);
        $homeUrl = e(base_url('index.php'));
        $dashUrl = e(base_url('pages/dashboard.php'));

        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>' . $statusCode . ' - ' . $safeTitle . ' | ' . e(APP_NAME) . '</title>'
            . '<link rel="stylesheet" href="' . e(base_url('assets/css/style.css')) . '">'
            . '</head><body class="auth-body"><main class="error-card">'
            . '<span class="badge badge-danger">HTTP ' . $statusCode . '</span>'
            . '<h1>' . $safeTitle . '</h1>'
            . '<p>' . $safeMessage . '</p>'
            . '<div class="actions-row">'
            . '<a class="btn btn-primary" href="' . $dashUrl . '">Kembali ke Dashboard</a>'
            . '<a class="btn btn-secondary" href="' . $homeUrl . '">Beranda</a>'
            . '</div></main></body></html>';
        exit;
    }
}

if (!function_exists('require_csrf_or_abort')) {
    /**
     * Memvalidasi token CSRF pada request POST/aksi sesi; mengembalikan HTTP 403 jika tidak valid.
     */
    function require_csrf_or_abort(?string $token = null): void
    {
        $submitted = $token ?? (isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null);
        if (!verify_csrf_token($submitted)) {
            render_http_error(
                403,
                'Permintaan Ditolak (CSRF Tidak Valid)',
                'Token keamanan CSRF tidak cocok atau sesi telah kedaluwarsa. Muat ulang halaman lalu coba kembali.'
            );
        }
    }
}

if (!function_exists('login_user')) {
    /**
     * Membangun sesi pengguna secara aman dengan session_regenerate_id(true).
     * Tidak pernah menyimpan password_hash ke dalam $_SESSION.
     *
     * @param array<string, mixed> $userRow
     */
    function login_user(array $userRow): void
    {
        start_secure_session();
        session_regenerate_id(true);

        $_SESSION['auth_user'] = [
            'id'           => (int) $userRow['id'],
            'role_id'      => (int) $userRow['role_id'],
            'kode_role'    => (string) $userRow['kode_role'],
            'nama_role'    => (string) $userRow['nama_role'],
            'cabang_id'    => $userRow['cabang_id'] !== null ? (int) $userRow['cabang_id'] : null,
            'kode_cabang'  => $userRow['kode_cabang'] !== null ? (string) $userRow['kode_cabang'] : null,
            'nama_cabang'  => $userRow['nama_cabang'] !== null ? (string) $userRow['nama_cabang'] : null,
            'nama_lengkap' => (string) $userRow['nama_lengkap'],
            'email'        => (string) $userRow['email'],
            'no_hp'        => $userRow['no_hp'] !== null ? (string) $userRow['no_hp'] : null,
        ];

        // Putar ulang token CSRF setelah login
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
}

if (!function_exists('logout_user')) {
    /**
     * Menghapus seluruh sesi pengguna dan cookie sesi secara tuntas.
     */
    function logout_user(): void
    {
        start_secure_session();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?? '/',
                    'domain'   => $params['domain'] ?? '',
                    'secure'   => (bool) ($params['secure'] ?? false),
                    'httponly' => (bool) ($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        session_destroy();
    }
}

if (!function_exists('current_user')) {
    /**
     * Mengambil data pengguna yang sedang login dari sesi.
     *
     * @return array<string, mixed>|null
     */
    function current_user(bool $refreshFromDb = false): ?array
    {
        start_secure_session();
        if (empty($_SESSION['auth_user']) || !is_array($_SESSION['auth_user'])) {
            return null;
        }

        if ($refreshFromDb) {
            $fresh = user_find_by_id((int) $_SESSION['auth_user']['id']);
            if ($fresh === null || (int) $fresh['is_active'] !== 1) {
                logout_user();
                return null;
            }
            $_SESSION['auth_user'] = [
                'id'           => (int) $fresh['id'],
                'role_id'      => (int) $fresh['role_id'],
                'kode_role'    => (string) $fresh['kode_role'],
                'nama_role'    => (string) $fresh['nama_role'],
                'cabang_id'    => $fresh['cabang_id'] !== null ? (int) $fresh['cabang_id'] : null,
                'kode_cabang'  => $fresh['kode_cabang'] !== null ? (string) $fresh['kode_cabang'] : null,
                'nama_cabang'  => $fresh['nama_cabang'] !== null ? (string) $fresh['nama_cabang'] : null,
                'nama_lengkap' => (string) $fresh['nama_lengkap'],
                'email'        => (string) $fresh['email'],
                'no_hp'        => $fresh['no_hp'] !== null ? (string) $fresh['no_hp'] : null,
            ];
        }

        return $_SESSION['auth_user'];
    }
}

if (!function_exists('is_logged_in')) {
    function is_logged_in(): bool
    {
        return current_user() !== null;
    }
}

if (!function_exists('attempt_login')) {
    /**
     * Memverifikasi kredensial email & password dengan password_verify().
     *
     * @return array{ok: bool, message: string, user?: array<string, mixed>}
     */
    function attempt_login(string $email, string $password): array
    {
        $user = user_find_by_email($email);
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            return [
                'ok'      => false,
                'message' => 'Email atau kata sandi tidak sesuai.',
            ];
        }

        if ((int) $user['is_active'] !== 1) {
            return [
                'ok'      => false,
                'message' => 'Akun Anda sedang dinonaktifkan. Hubungi pengelola KosKita.',
            ];
        }

        if ((string) $user['kode_role'] === ROLE_MANAGER && $user['cabang_id'] === null) {
            return [
                'ok'      => false,
                'message' => 'Akun Manager belum terikat pada cabang manapun. Hubungi Owner.',
            ];
        }

        login_user($user);
        user_touch_last_login((int) $user['id']);
        audit_log_record(
            (int) $user['id'],
            $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null,
            'login_sesi',
            'users',
            (string) $user['id'],
            'Login sesi web berhasil untuk peran ' . $user['kode_role'],
            client_ip_address()
        );

        return [
            'ok'      => true,
            'message' => 'Login berhasil.',
            'user'    => current_user() ?? $user,
        ];
    }
}

if (!function_exists('has_role')) {
    /**
     * Policy RBAC murni (dapat dipakai ulang oleh sesi Web maupun REST API).
     *
     * @param array<string, mixed> $user
     * @param string[]             $allowedRoles
     */
    function has_role(array $user, array $allowedRoles): bool
    {
        $role = (string) ($user['kode_role'] ?? '');
        return in_array($role, $allowedRoles, true);
    }
}

if (!function_exists('can_access_branch')) {
    /**
     * Policy isolasi cabang murni:
     * - Owner: boleh mengakses seluruh cabang.
     * - Manager: WAJIB terkunci pada cabang_id miliknya sendiri.
     * - Penyewa: hanya cabang_id miliknya (bila terikat).
     * - Calon Penyewa: hanya boleh membaca katalog publik, bukan operasi pengelolaan cabang.
     *
     * @param array<string, mixed> $user
     */
    function can_access_branch(array $user, int $targetBranchId): bool
    {
        $role = (string) ($user['kode_role'] ?? '');
        if ($role === ROLE_OWNER) {
            return true;
        }

        if ($role === ROLE_MANAGER) {
            return isset($user['cabang_id']) && (int) $user['cabang_id'] === $targetBranchId;
        }

        if ($role === ROLE_PENYEWA) {
            return isset($user['cabang_id']) && (int) $user['cabang_id'] === $targetBranchId;
        }

        return false;
    }
}

if (!function_exists('require_login')) {
    /**
     * Guard wajib login untuk halaman web.
     *
     * @return array<string, mixed>
     */
    function require_login(): array
    {
        $user = current_user(true);
        if ($user === null) {
            set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
            redirect('pages/login.php');
        }

        return $user;
    }
}

if (!function_exists('require_role')) {
    /**
     * Guard RBAC untuk halaman web: menolak peran tidak berwenang dengan HTTP 403.
     *
     * @param string[] $allowedRoles
     * @return array<string, mixed>
     */
    function require_role(array $allowedRoles): array
    {
        $user = require_login();
        if (!has_role($user, $allowedRoles)) {
            audit_log_record(
                (int) $user['id'],
                $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null,
                'akses_role_ditolak',
                'rbac',
                (string) ($_SERVER['REQUEST_URI'] ?? ''),
                'Peran ' . $user['kode_role'] . ' mencoba mengakses halaman khusus: ' . implode(', ', $allowedRoles),
                client_ip_address()
            );
            render_http_error(
                403,
                'Akses Ditolak (RBAC)',
                'Peran Anda (' . (string) $user['nama_role'] . ') tidak memiliki izin untuk mengakses halaman ini.'
            );
        }

        return $user;
    }
}

if (!function_exists('assert_branch_access')) {
    /**
     * Guard isolasi cabang ketat untuk halaman web:
     * Manager yang mencoba mengakses cabang lain akan langsung ditolak dengan HTTP 403.
     *
     * @param array<string, mixed>|null $user
     */
    function assert_branch_access(int $targetBranchId, ?array $user = null): void
    {
        $actor = $user ?? require_login();

        if (!can_access_branch($actor, $targetBranchId)) {
            audit_log_record(
                (int) $actor['id'],
                $actor['cabang_id'] !== null ? (int) $actor['cabang_id'] : null,
                'akses_lintas_cabang_ditolak',
                'cabang',
                (string) $targetBranchId,
                'Upaya akses lintas cabang oleh peran ' . $actor['kode_role'] . ' ke cabang_id=' . $targetBranchId,
                client_ip_address()
            );
            render_http_error(
                403,
                'Akses Lintas Cabang Ditolak',
                'Isolasi cabang aktif: akun Anda tidak diizinkan mengakses atau memodifikasi data cabang lain.'
            );
        }
    }
}

if (!function_exists('resolve_branch_scope')) {
    /**
     * Menentukan cabang_id efektif untuk query sesuai peran:
     * - Owner   : boleh memilih cabang tertentu ($requestedBranchId) atau null (semua cabang).
     * - Manager : SELALU terkunci ke cabang_id miliknya; jika meminta cabang lain -> HTTP 403.
     * - Penyewa : terkunci ke cabang_id miliknya (bila ada); jika meminta cabang lain -> HTTP 403.
     * - Calon   : null (hanya tampilan publik/miliknya sendiri).
     *
     * @param array<string, mixed> $user
     */
    function resolve_branch_scope(array $user, ?int $requestedBranchId = null): ?int
    {
        $role = (string) ($user['kode_role'] ?? '');

        if ($role === ROLE_OWNER) {
            return $requestedBranchId;
        }

        if ($role === ROLE_MANAGER) {
            if (empty($user['cabang_id'])) {
                render_http_error(403, 'Cabang Manager Tidak Valid', 'Akun Manager belum terikat pada cabang.');
            }
            $lockedBranchId = (int) $user['cabang_id'];
            if ($requestedBranchId !== null && $requestedBranchId !== $lockedBranchId) {
                assert_branch_access($requestedBranchId, $user);
            }
            return $lockedBranchId;
        }

        if ($role === ROLE_PENYEWA) {
            $tenantBranchId = $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null;
            if ($requestedBranchId !== null && $tenantBranchId !== null && $requestedBranchId !== $tenantBranchId) {
                assert_branch_access($requestedBranchId, $user);
            }
            return $tenantBranchId;
        }

        return null;
    }
}

if (!function_exists('assert_owner_manager_or_self')) {
    /**
     * Memastikan data milik seorang pengguna hanya dapat diakses oleh Owner,
     * Manager cabang terkait, atau pengguna itu sendiri.
     *
     * @param array<string, mixed> $actor
     */
    function assert_owner_manager_or_self(array $actor, int $ownerUserId, ?int $resourceBranchId = null): void
    {
        $role = (string) ($actor['kode_role'] ?? '');

        if ($role === ROLE_OWNER) {
            return;
        }

        if ($role === ROLE_MANAGER) {
            if ($resourceBranchId !== null && can_access_branch($actor, $resourceBranchId)) {
                return;
            }
            render_http_error(403, 'Akses Lintas Cabang Ditolak', 'Manager hanya boleh mengakses data di cabangnya sendiri.');
        }

        if ((int) $actor['id'] === $ownerUserId) {
            return;
        }

        render_http_error(403, 'Akses Ditolak', 'Anda hanya dapat mengakses data milik akun Anda sendiri.');
    }
}
