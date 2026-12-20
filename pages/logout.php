<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

if (!is_post()) {
    render_http_error(405, 'Metode Tidak Diizinkan', 'Logout harus dilakukan melalui formulir POST dengan token CSRF.');
}

require_csrf_or_abort();

$user = current_user();
if ($user !== null) {
    audit_log_record(
        (int) $user['id'],
        $user['cabang_id'] !== null ? (int) $user['cabang_id'] : null,
        'logout_sesi',
        'users',
        (string) $user['id'],
        'Pengguna keluar dari sesi web.',
        client_ip_address()
    );
}

logout_user();
set_flash('info', 'Anda telah keluar dari sesi KosKita.');
redirect('pages/login.php');
