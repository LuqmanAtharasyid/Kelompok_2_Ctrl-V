<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = current_user();
if ($user !== null) {
    redirect('pages/dashboard.php');
}

$cabangSummary = [];
$dbReady = true;
try {
    $cabangSummary = cabang_list_all_with_summary(null);
} catch (Throwable) {
    $dbReady = false;
}

render_header('Beranda', null);
?>
<section class="card">
    <h1>Selamat Datang di <?= e(APP_NAME) ?></h1>
    <p class="muted">
        Sistem Informasi Manajemen Sewa Kamar &amp; Co-Living untuk 3 cabang (75 kamar) dengan autentikasi sesi aman,
        proteksi CSRF, RBAC 4 peran, dan isolasi data cabang.
    </p>
    <div class="actions-row">
        <a class="btn btn-primary" href="<?= e(base_url('pages/login.php')) ?>">Masuk ke Akun</a>
        <a class="btn btn-outline" href="<?= e(base_url('pages/register.php')) ?>">Daftar Calon Penyewa</a>
    </div>
</section>

<?php if (!$dbReady): ?>
    <div class="alert alert-warning">
        Basis data belum terhubung atau belum diimpor. Salin <code>.env.example</code> menjadi <code>.env</code> lalu impor
        <code>database/koskita_xampp.sql</code>.
    </div>
<?php else: ?>
    <section class="card">
        <h2>Ringkasan 3 Cabang KosKita</h2>
        <div class="grid-3">
            <?php foreach ($cabangSummary as $cabang): ?>
                <div class="card stat-card" style="margin-bottom:0;">
                    <h3><?= e($cabang['kode_cabang']) ?> — <?= e($cabang['nama_cabang']) ?></h3>
                    <p class="stat-value"><?= e((string) $cabang['kamar_tersedia']) ?> <small class="muted" style="font-size:0.9rem;font-weight:500;">/ <?= e((string) $cabang['total_kamar']) ?> tersedia</small></p>
                    <p class="muted" style="margin:6px 0 0;"><?= e($cabang['kota']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
<?php
render_footer();
