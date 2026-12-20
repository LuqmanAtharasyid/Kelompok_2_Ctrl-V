<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/layout.php';

if (is_logged_in()) {
    redirect('pages/dashboard.php');
}

$errors = [];
$form = [
    'nama_lengkap' => '',
    'email'        => '',
    'no_hp'        => '',
];

if (is_post()) {
    require_csrf_or_abort();

    $form['nama_lengkap'] = trim_input($_POST['nama_lengkap'] ?? '');
    $form['email']        = strtolower(trim_input($_POST['email'] ?? ''));
    $form['no_hp']        = trim_input($_POST['no_hp'] ?? '');
    $password             = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $passwordConfirm      = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';

    if ($form['nama_lengkap'] === '') {
        $errors['nama_lengkap'] = 'Nama lengkap wajib diisi.';
    } elseif (mb_strlen($form['nama_lengkap']) < 3 || mb_strlen($form['nama_lengkap']) > 120) {
        $errors['nama_lengkap'] = 'Nama lengkap harus antara 3 hingga 120 karakter.';
    }

    if ($form['email'] === '') {
        $errors['email'] = 'Email wajib diisi.';
    } elseif (!is_valid_email($form['email'])) {
        $errors['email'] = 'Format email tidak valid.';
    }

    if ($form['no_hp'] !== '' && preg_match('/^[0-9+\-\s]{8,20}$/', $form['no_hp']) !== 1) {
        $errors['no_hp'] = 'Nomor HP harus 8-20 digit (hanya angka, +, -, spasi).';
    }

    if ($password === '') {
        $errors['password'] = 'Kata sandi wajib diisi.';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Kata sandi minimal 8 karakter.';
    }

    if ($passwordConfirm === '') {
        $errors['password_confirm'] = 'Konfirmasi kata sandi wajib diisi.';
    } elseif (!hash_equals($password, $passwordConfirm)) {
        $errors['password_confirm'] = 'Konfirmasi kata sandi tidak cocok.';
    }

    if ($errors === []) {
        try {
            if (user_find_by_email($form['email']) !== null) {
                $errors['email'] = 'Email sudah terdaftar. Silakan gunakan email lain atau login.';
            } else {
                $newUserId = user_register_calon_penyewa(
                    $form['nama_lengkap'],
                    $form['email'],
                    $form['no_hp'] !== '' ? $form['no_hp'] : null,
                    $password
                );

                audit_log_record(
                    $newUserId,
                    null,
                    'registrasi_calon_penyewa',
                    'users',
                    (string) $newUserId,
                    'Registrasi akun Calon Penyewa baru.',
                    client_ip_address()
                );

                set_flash('success', 'Registrasi berhasil! Silakan masuk dengan email dan kata sandi Anda.');
                redirect('pages/login.php');
            }
        } catch (Throwable) {
            $errors['general'] = 'Gagal memproses registrasi. Pastikan koneksi basis data aktif.';
        }
    }
}

render_header('Registrasi Calon Penyewa', null);
?>
<div class="auth-wrapper">
    <section class="card">
        <h1>Daftar Calon Penyewa</h1>
        <p class="muted">Buat akun baru dengan peran <strong>Calon Penyewa</strong> untuk memantau ketersediaan kamar KosKita.</p>

        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-danger" role="alert"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(base_url('pages/register.php')) ?>" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="nama_lengkap">Nama Lengkap</label>
                <input
                    type="text"
                    id="nama_lengkap"
                    name="nama_lengkap"
                    class="form-control<?= isset($errors['nama_lengkap']) ? ' is-invalid' : '' ?>"
                    value="<?= e($form['nama_lengkap']) ?>"
                    maxlength="120"
                    required
                >
                <?php if (isset($errors['nama_lengkap'])): ?>
                    <div class="field-error"><?= e($errors['nama_lengkap']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                    value="<?= e($form['email']) ?>"
                    autocomplete="email"
                    required
                >
                <?php if (isset($errors['email'])): ?>
                    <div class="field-error"><?= e($errors['email']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="no_hp">Nomor HP (Opsional)</label>
                <input
                    type="text"
                    id="no_hp"
                    name="no_hp"
                    class="form-control<?= isset($errors['no_hp']) ? ' is-invalid' : '' ?>"
                    value="<?= e($form['no_hp']) ?>"
                    placeholder="0812xxxxxxxx"
                >
                <?php if (isset($errors['no_hp'])): ?>
                    <div class="field-error"><?= e($errors['no_hp']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="password">Kata Sandi</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                    autocomplete="new-password"
                    required
                >
                <div class="form-hint">Minimal 8 karakter. Disimpan terenkripsi menggunakan <code>password_hash()</code>.</div>
                <?php if (isset($errors['password'])): ?>
                    <div class="field-error"><?= e($errors['password']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="password_confirm">Konfirmasi Kata Sandi</label>
                <input
                    type="password"
                    id="password_confirm"
                    name="password_confirm"
                    class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>"
                    autocomplete="new-password"
                    required
                >
                <?php if (isset($errors['password_confirm'])): ?>
                    <div class="field-error"><?= e($errors['password_confirm']) ?></div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Daftar Sekarang</button>
        </form>

        <p class="form-hint" style="margin-top:16px;text-align:center;">
            Sudah punya akun? <a href="<?= e(base_url('pages/login.php')) ?>">Masuk di sini</a>
        </p>
    </section>
</div>
<?php
render_footer();
