<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/layout.php';

if (is_logged_in()) {
    redirect('pages/dashboard.php');
}

$errors = [];
$emailValue = '';

if (is_post()) {
    require_csrf_or_abort();

    $emailValue = trim_input($_POST['email'] ?? '');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($emailValue === '') {
        $errors['email'] = 'Email wajib diisi.';
    } elseif (!is_valid_email($emailValue)) {
        $errors['email'] = 'Format email tidak valid.';
    }

    if ($password === '') {
        $errors['password'] = 'Kata sandi wajib diisi.';
    }

    if ($errors === []) {
        try {
            $result = attempt_login($emailValue, $password);
            if ($result['ok']) {
                clear_old_input();
                set_flash('success', 'Selamat datang kembali, ' . (string) ($result['user']['nama_lengkap'] ?? '') . '.');
                redirect('pages/dashboard.php');
            }
            $errors['general'] = $result['message'];
        } catch (Throwable) {
            $errors['general'] = 'Gagal memproses login. Pastikan basis data telah aktif dan terkonfigurasi.';
        }
    }
}

render_header('Masuk', null);
?>
<div class="auth-wrapper">
    <section class="card">
        <h1>Masuk ke <?= e(APP_NAME) ?></h1>
        <p class="muted">Gunakan email dan kata sandi akun Anda (Owner, Manager, Penyewa, atau Calon Penyewa).</p>

        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-danger" role="alert"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(base_url('pages/login.php')) ?>" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="email">Email</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                    value="<?= e($emailValue) ?>"
                    autocomplete="email"
                    required
                >
                <?php if (isset($errors['email'])): ?>
                    <div class="field-error"><?= e($errors['email']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="password">Kata Sandi</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                    autocomplete="current-password"
                    required
                >
                <?php if (isset($errors['password'])): ?>
                    <div class="field-error"><?= e($errors['password']) ?></div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Masuk</button>
        </form>

        <p class="form-hint" style="margin-top:16px;text-align:center;">
            Belum memiliki akun? <a href="<?= e(base_url('pages/register.php')) ?>">Daftar sebagai Calon Penyewa</a>
        </p>
    </section>
</div>
<?php
render_footer();
