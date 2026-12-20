<?php
declare(strict_types=1);

/**
 * Layout parsial HTML KosKita (Header, Navbar RBAC, Flash Banner, Footer).
 * Seluruh teks dinamis WAJIB melalui fungsi e() (htmlspecialchars).
 */

require_once __DIR__ . '/helpers.php';

if (!function_exists('send_security_headers')) {
    function send_security_headers(): void
    {
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: strict-origin-when-cross-origin');
        }
    }
}

if (!function_exists('render_header')) {
    /**
     * @param array<string, mixed>|null $user
     */
    function render_header(string $title, ?array $user = null): void
    {
        send_security_headers();
        $pageTitle = e($title) . ' — ' . e(APP_NAME);
        ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?></title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body>
<header class="topbar">
    <div class="container topbar-inner">
        <a class="brand" href="<?= e(base_url('index.php')) ?>">
            <span class="brand-mark">KK</span>
            <span><?= e(APP_NAME) ?> <small>Co-Living</small></span>
        </a>
        <nav class="nav-links" aria-label="Navigasi utama">
            <?php if ($user !== null): ?>
                <a href="<?= e(base_url('pages/dashboard.php')) ?>">Dashboard</a>
                <a href="<?= e(base_url('pages/kamar.php')) ?>">Kamar</a>
                <a href="<?= e(base_url('pages/booking.php')) ?>">Booking</a>
                <?php if (in_array(($user['kode_role'] ?? ''), ['owner', 'manager', 'penyewa'], true)): ?>
                    <a href="<?= e(base_url('pages/pembayaran.php')) ?>">Pembayaran</a>
                <?php endif; ?>
                <?php if (($user['kode_role'] ?? '') === 'owner'): ?>
                    <a href="<?= e(base_url('pages/owner_cabang.php')) ?>">Kontrol Owner</a>
                <?php endif; ?>
                <span class="user-pill">
                    <strong><?= e($user['nama_lengkap'] ?? '') ?></strong>
                    <span class="badge badge-role"><?= e($user['nama_role'] ?? '') ?></span>
                    <?php if (!empty($user['nama_cabang'])): ?>
                        <span class="badge badge-branch"><?= e($user['nama_cabang']) ?></span>
                    <?php endif; ?>
                </span>
                <form method="post" action="<?= e(base_url('pages/logout.php')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline">Keluar</button>
                </form>
            <?php else: ?>
                <a href="<?= e(base_url('pages/login.php')) ?>">Masuk</a>
                <a class="btn btn-sm btn-primary" href="<?= e(base_url('pages/register.php')) ?>">Daftar Calon Penyewa</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="container page-content">
        <?php
        render_flash();
    }
}

if (!function_exists('render_flash')) {
    function render_flash(): void
    {
        $flash = get_flash();
        if ($flash === null) {
            return;
        }
        $allowedTypes = ['success', 'danger', 'warning', 'info'];
        $type = in_array($flash['type'], $allowedTypes, true) ? $flash['type'] : 'info';
        echo '<div class="alert alert-' . e($type) . '" role="alert">' . e($flash['message']) . '</div>';
    }
}

if (!function_exists('render_footer')) {
    /**
     * @param string[] $extraScripts Path relatif dari root proyek, mis. ['assets/js/app.js']
     */
    function render_footer(array $extraScripts = []): void
    {
        ?>
</main>
<footer class="site-footer">
    <div class="container">
        <p>&copy; <?= e(date('Y')) ?> <?= e(APP_NAME) ?> — Sistem Informasi Manajemen Sewa Kamar &amp; Co-Living (3 Cabang, 75 Kamar).</p>
    </div>
</footer>
<script src="<?= e(base_url('assets/js/security.js')) ?>"></script>
<?php foreach ($extraScripts as $script): ?>
<script src="<?= e(base_url($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
        <?php
    }
}
