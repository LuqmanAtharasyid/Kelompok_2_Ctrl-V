<?php
declare(strict_types=1);

/**
 * REST API Autentikasi Bearer Token KosKita (/api/auth.php)
 *
 * - POST   /api/auth.php : Login email & password -> menerbitkan Bearer token (SHA-256 disimpan di api_tokens)
 * - GET    /api/auth.php : Melihat profil pengguna yang sedang terautentikasi (Bearer token atau sesi web)
 * - DELETE /api/auth.php : Mencabut (revoke) Bearer token yang sedang digunakan
 */

require_once dirname(__DIR__) . '/includes/api_helpers.php';

api_register_error_handlers();

try {
    $method = api_require_method(['GET', 'POST', 'DELETE']);

    if ($method === 'POST') {
        $body = api_get_json_body();
        $email = strtolower(trim_input($body['email'] ?? ''));
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        $namaToken = trim_input($body['nama_token'] ?? 'api-client');
        $ttlHoursRaw = $body['ttl_hours'] ?? 24;

        $rinci = [];
        if ($email === '') {
            $rinci['email'] = 'Email wajib diisi.';
        } elseif (!is_valid_email($email)) {
            $rinci['email'] = 'Format email tidak valid.';
        }

        if ($password === '') {
            $rinci['password'] = 'Kata sandi wajib diisi.';
        }

        if (mb_strlen($namaToken) > 100) {
            $rinci['nama_token'] = 'Nama token maksimal 100 karakter.';
        }

        if (!is_positive_int($ttlHoursRaw) || (int) $ttlHoursRaw > 720) {
            $rinci['ttl_hours'] = 'Masa berlaku token (ttl_hours) harus antara 1 sampai 720 jam.';
        }

        if ($rinci !== []) {
            api_validation_error($rinci);
        }

        $user = user_find_by_email($email);
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            api_error('Email atau kata sandi tidak sesuai.', 401);
        }

        if ((int) $user['is_active'] !== 1) {
            api_error('Akun Anda sedang dinonaktifkan. Hubungi pengelola KosKita.', 403);
        }

        if ((string) $user['kode_role'] === ROLE_MANAGER && $user['cabang_id'] === null) {
            api_error('Akun Manager belum terikat pada cabang manapun. Hubungi Owner.', 403);
        }

        $ttlSeconds = ((int) $ttlHoursRaw) * 3600;
        $issued = api_token_create((int) $user['id'], $namaToken !== '' ? $namaToken : 'api-client', $ttlSeconds);
        user_touch_last_login((int) $user['id']);

        audit_log_record(
            (int) $user['id'],
            $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null,
            'api_login_token',
            'api_tokens',
            (string) $issued['token_id'],
            'Penerbitan Bearer token "' . $issued['nama_token'] . '" untuk peran ' . $user['kode_role'],
            client_ip_address()
        );

        api_success([
            'token_type' => 'Bearer',
            'token'      => $issued['token'],
            'nama_token' => $issued['nama_token'],
            'expires_at' => $issued['expires_at'],
            'user'       => api_user_public_payload($user),
        ], 'Autentikasi berhasil. Simpan token Bearer dengan aman.', 201);
    }

    if ($method === 'GET') {
        $user = api_require_auth();
        $data = [
            'auth_via' => (string) ($user['auth_via'] ?? 'bearer'),
            'user'     => api_user_public_payload($user),
        ];

        if (($user['auth_via'] ?? '') === 'bearer') {
            $data['token_meta'] = [
                'id'         => (int) $user['token_id'],
                'nama_token' => (string) $user['token_nama'],
                'expires_at' => (string) $user['token_expires_at'],
            ];
        }

        api_success($data, 'Profil autentikasi berhasil dimuat.');
    }

    // DELETE /api/auth.php -> mencabut token Bearer aktif
    $plainToken = api_get_bearer_token();
    if ($plainToken === null) {
        api_error('Header Authorization: Bearer <token> diperlukan untuk mencabut token.', 401);
    }

    $user = api_require_auth();
    $revoked = api_token_revoke_by_hash(api_hash_token($plainToken));

    if (!$revoked) {
        api_error('Token tidak ditemukan atau sudah dicabut sebelumnya.', 404);
    }

    audit_log_record(
        (int) $user['id'],
        $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null,
        'api_logout_token',
        'api_tokens',
        isset($user['token_id']) ? (string) $user['token_id'] : null,
        'Pencabutan Bearer token berhasil.',
        client_ip_address()
    );

    api_success(['revoked' => true], 'Token Bearer berhasil dicabut.');
} catch (Throwable $e) {
    api_handle_exception($e);
}
