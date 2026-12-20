<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_login();
$role = (string) $user['kode_role'];

// Ambil parameter cabang_id opsional dari URL untuk menguji filter & isolasi cabang
$requestedBranchId = null;
if (isset($_GET['cabang_id']) && $_GET['cabang_id'] !== '') {
    if (!is_positive_int($_GET['cabang_id'])) {
        render_http_error(400, 'Parameter Tidak Valid', 'Parameter cabang_id harus berupa angka bulat positif.');
    }
    $requestedBranchId = (int) $_GET['cabang_id'];
}

// Terapkan isolasi cabang ketat: Manager/Penyewa yang mencoba cabang lain -> HTTP 403
$effectiveBranchId = resolve_branch_scope($user, $requestedBranchId);

$allBranchesForFilter = ($role === ROLE_OWNER) ? cabang_list_all_with_summary(null) : [];
$visibleBranches = cabang_list_all_with_summary($effectiveBranchId);

$totalKamar = 0;
$totalTersedia = 0;
$totalTerisi = 0;
foreach ($visibleBranches as $row) {
    $totalKamar += (int) $row['total_kamar'];
    $totalTersedia += (int) $row['kamar_tersedia'];
    $totalTerisi += (int) $row['kamar_terisi'];
}

// Input opsional uji escaping server-side (HTML htmlspecialchars / e())
$sampleXssInput = is_string($_GET['uji_xss'] ?? null) ? $_GET['uji_xss'] : '<b>Tebal</b>';

render_header('Dashboard', $user);
?>
<section class="card">
    <h1>Dashboard <?= e($user['nama_role']) ?></h1>
    <p class="muted">
        Halo, <strong><?= e($user['nama_lengkap']) ?></strong> (<?= e($user['email']) ?>).
        <?php if ($role === ROLE_OWNER): ?>
            Anda memiliki akses penuh ke seluruh 3 cabang KosKita.
        <?php elseif ($role === ROLE_MANAGER): ?>
            Isolasi cabang aktif: akun Anda terkunci khusus pada cabang
            <strong><?= e($user['nama_cabang'] ?? '-') ?></strong> (ID #<?= e((string) $user['cabang_id']) ?>).
        <?php elseif ($role === ROLE_PENYEWA): ?>
            Anda terdaftar sebagai penyewa pada cabang <strong><?= e($user['nama_cabang'] ?? '-') ?></strong>.
        <?php else: ?>
            Anda login sebagai Calon Penyewa. Anda dapat melihat ringkasan ketersediaan kamar lintas cabang.
        <?php endif; ?>
    </p>

    <?php if ($role === ROLE_OWNER): ?>
        <form method="get" action="<?= e(base_url('pages/dashboard.php')) ?>" class="actions-row">
            <label for="cabang_id"><strong>Filter Cabang (Khusus Owner):</strong></label>
            <select id="cabang_id" name="cabang_id" class="form-control" style="max-width:280px;">
                <option value="">Semua Cabang (3 Cabang)</option>
                <?php foreach ($allBranchesForFilter as $b): ?>
                    <option value="<?= e((string) $b['id']) ?>"<?= ($effectiveBranchId === (int) $b['id']) ? ' selected' : '' ?>>
                        <?= e($b['kode_cabang']) ?> — <?= e($b['nama_cabang']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
            <a class="btn btn-outline btn-sm" href="<?= e(base_url('pages/owner_cabang.php')) ?>">Halaman Khusus Owner</a>
        </form>
    <?php endif; ?>

    <div class="actions-row">
        <a class="btn btn-primary btn-sm" href="<?= e(base_url('pages/kamar.php')) ?>">Kelola / Lihat Kamar</a>
        <a class="btn btn-outline btn-sm" href="<?= e(base_url('pages/booking.php')) ?>">Booking Kamar</a>
        <?php if (in_array($role, [ROLE_OWNER, ROLE_MANAGER, ROLE_PENYEWA], true)): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(base_url('pages/pembayaran.php')) ?>">Tagihan &amp; Bukti Bayar</a>
        <?php endif; ?>
    </div>
</section>

<div class="grid-3">
    <div class="card stat-card">
        <h3>Total Kamar (Lingkup Aktif)</h3>
        <p class="stat-value"><?= e((string) $totalKamar) ?></p>
    </div>
    <div class="card stat-card">
        <h3>Kamar Tersedia</h3>
        <p class="stat-value"><?= e((string) $totalTersedia) ?></p>
    </div>
    <div class="card stat-card">
        <h3>Kamar Terisi</h3>
        <p class="stat-value"><?= e((string) $totalTerisi) ?></p>
    </div>
</div>

<section class="card">
    <h2>Data Cabang Sesuai Hak Akses RBAC</h2>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Cabang</th>
                    <th>Kota</th>
                    <th>Total Kamar</th>
                    <th>Tersedia</th>
                    <th>Terisi</th>
                    <th>Dipesan</th>
                    <th>Perbaikan</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($visibleBranches === []): ?>
                    <tr>
                        <td colspan="8" class="muted">Tidak ada data cabang pada lingkup ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($visibleBranches as $branch): ?>
                        <tr>
                            <td><code><?= e($branch['kode_cabang']) ?></code></td>
                            <td><?= e($branch['nama_cabang']) ?></td>
                            <td><?= e($branch['kota']) ?></td>
                            <td><?= e((string) $branch['total_kamar']) ?></td>
                            <td><?= e((string) $branch['kamar_tersedia']) ?></td>
                            <td><?= e((string) $branch['kamar_terisi']) ?></td>
                            <td><?= e((string) $branch['kamar_dipesan']) ?></td>
                            <td><?= e((string) $branch['kamar_perbaikan']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>Verifikasi Escaping Anti-XSS (PHP <code>e()</code> &amp; JS <code>textContent</code>)</h2>
    <p class="muted">
        Pengujian standar PABW: tag HTML seperti <code>&lt;b&gt;Tebal&lt;/b&gt;</code> harus tampil sebagai teks biasa, bukan huruf tebal.
    </p>
    <div class="form-group">
        <label>Output Server-Side PHP (<code>htmlspecialchars</code> via <code>e()</code>):</label>
        <div class="safe-preview-box"><?= e($sampleXssInput) ?></div>
    </div>
    <div class="form-group" style="margin-bottom:0;">
        <label for="xss_demo_input">Output Client-Side JS (<code>textContent</code> via <code>KosKitaSafe</code>):</label>
        <input
            type="text"
            id="xss_demo_input"
            class="form-control"
            data-xss-input
            value="<?= e($sampleXssInput) ?>"
            placeholder="Ketik <b>Tebal</b> atau <script>alert(1)</script>"
        >
        <div class="safe-preview-box" data-xss-output aria-live="polite"></div>
    </div>
</section>
<?php
render_footer();
