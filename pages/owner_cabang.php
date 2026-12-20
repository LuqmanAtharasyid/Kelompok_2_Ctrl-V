<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/layout.php';

// Guard RBAC ketat: HANYA Owner yang boleh mengakses halaman ini (peran lain -> HTTP 403)
$user = require_role([ROLE_OWNER]);
$rows = cabang_list_with_managers();

render_header('Kontrol Cabang (Owner)', $user);
?>
<section class="card">
    <h1>Kontrol Lintas Cabang — Khusus Owner</h1>
    <p class="muted">
        Halaman ini dilindungi oleh <code>require_role([ROLE_OWNER])</code>. Manager, Penyewa, maupun Calon Penyewa
        akan otomatis menerima respons <strong>HTTP 403 Forbidden</strong> bila mencoba mengakses halaman ini.
    </p>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Kode Cabang</th>
                    <th>Nama Cabang</th>
                    <th>Kota</th>
                    <th>Status</th>
                    <th>Manager Terkunci</th>
                    <th>Email Manager</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= e((string) $row['id']) ?></td>
                        <td><code><?= e($row['kode_cabang']) ?></code></td>
                        <td><?= e($row['nama_cabang']) ?></td>
                        <td><?= e($row['kota']) ?></td>
                        <td><span class="badge badge-branch"><?= e($row['status']) ?></span></td>
                        <td><?= e($row['nama_manager'] ?? 'Belum ditugaskan') ?></td>
                        <td><?= e($row['email_manager'] ?? '-') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="actions-row">
        <a class="btn btn-outline" href="<?= e(base_url('pages/dashboard.php')) ?>">Kembali ke Dashboard</a>
    </div>
</section>
<?php
render_footer();
