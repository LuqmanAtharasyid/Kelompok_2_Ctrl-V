<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/includes/upload_helper.php';
require_once dirname(__DIR__) . '/repositories/pembayaran_repo.php';

// Hanya Owner, Manager, dan Penyewa yang dapat mengakses modul Tagihan & Pembayaran
$user = require_role([ROLE_OWNER, ROLE_MANAGER, ROLE_PENYEWA]);
$role = (string) $user['kode_role'];
$canVerify = has_role($user, [ROLE_OWNER, ROLE_MANAGER]);

$requestedBranchId = null;
if (isset($_GET['cabang_id']) && $_GET['cabang_id'] !== '') {
    if (!is_positive_int($_GET['cabang_id'])) {
        render_http_error(400, 'Parameter Tidak Valid', 'cabang_id harus berupa angka positif.');
    }
    $requestedBranchId = (int) $_GET['cabang_id'];
}
$branchScope = resolve_branch_scope($user, $requestedBranchId);

$allowedMethods = [
    'transfer_bank' => 'Transfer Bank',
    'qris'          => 'QRIS',
    'va'            => 'Virtual Account',
    'tunai'         => 'Tunai',
];

$errors = [];
$form = [
    'tagihan_id'    => '',
    'metode_bayar'  => 'transfer_bank',
    'nominal_bayar' => '',
    'tanggal_bayar' => date('Y-m-d\TH:i'),
];

if (is_post()) {
    require_csrf_or_abort();
    $action = trim_input($_POST['action'] ?? '');

    if ($action === 'upload_bukti') {
        $form['tagihan_id']    = trim_input($_POST['tagihan_id'] ?? '');
        $form['metode_bayar']  = trim_input($_POST['metode_bayar'] ?? '');
        $form['nominal_bayar'] = trim_input($_POST['nominal_bayar'] ?? '');
        $form['tanggal_bayar'] = trim_input($_POST['tanggal_bayar'] ?? '');

        $targetTagihan = null;
        if (!is_positive_int($form['tagihan_id'])) {
            $errors['tagihan_id'] = 'Silakan pilih tagihan yang akan dibayar.';
        } else {
            $targetTagihan = tagihan_find_by_id((int) $form['tagihan_id']);
            if ($targetTagihan === null) {
                $errors['tagihan_id'] = 'Tagihan tidak ditemukan.';
            } else {
                // Tegakkan RBAC & isolasi cabang: Penyewa hanya tagihannya sendiri, Manager hanya cabangnya
                assert_owner_manager_or_self($user, (int) $targetTagihan['penyewa_id'], (int) $targetTagihan['cabang_id']);
                if ((string) $targetTagihan['status'] === 'lunas' || (string) $targetTagihan['status'] === 'dibatalkan') {
                    $errors['tagihan_id'] = 'Tagihan ini sudah berstatus ' . $targetTagihan['status'] . '.';
                }
            }
        }

        if (!array_key_exists($form['metode_bayar'], $allowedMethods)) {
            $errors['metode_bayar'] = 'Metode pembayaran tidak valid.';
        }

        if ($form['nominal_bayar'] === '' || !is_numeric($form['nominal_bayar']) || (float) $form['nominal_bayar'] <= 0) {
            $errors['nominal_bayar'] = 'Nominal bayar harus berupa angka lebih dari 0.';
        }

        $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $form['tanggal_bayar']);
        if ($parsedDate === false) {
            $errors['tanggal_bayar'] = 'Tanggal & waktu bayar tidak valid.';
        }

        $uploadResult = null;
        if ($errors === []) {
            $uploadResult = handle_bukti_bayar_upload($_FILES['bukti_bayar'] ?? null);
            if (!$uploadResult['ok']) {
                $errors['bukti_bayar'] = $uploadResult['error'] ?? 'Gagal memvalidasi bukti bayar.';
            }
        }

        if ($errors === [] && $targetTagihan !== null && $uploadResult !== null && $uploadResult['ok']) {
            try {
                $payId = pembayaran_create([
                    'tagihan_id'    => (int) $targetTagihan['id'],
                    'cabang_id'     => (int) $targetTagihan['cabang_id'],
                    'penyewa_id'    => (int) $targetTagihan['penyewa_id'],
                    'metode_bayar'  => $form['metode_bayar'],
                    'nominal_bayar' => (float) $form['nominal_bayar'],
                    'tanggal_bayar' => $parsedDate->format('Y-m-d H:i:s'),
                    'bukti_file'    => (string) $uploadResult['filename'],
                    'bukti_mime'    => (string) $uploadResult['mime'],
                    'bukti_size'    => (int) $uploadResult['size'],
                ]);

                audit_log_record(
                    (int) $user['id'],
                    (int) $targetTagihan['cabang_id'],
                    'unggah_bukti_bayar',
                    'pembayaran',
                    (string) $payId,
                    'Unggah bukti bayar untuk tagihan ' . $targetTagihan['nomor_tagihan'],
                    client_ip_address()
                );

                set_flash('success', 'Bukti pembayaran berhasil diunggah dan sedang menunggu verifikasi.');
                redirect('pages/pembayaran.php');
            } catch (Throwable) {
                delete_bukti_bayar_file((string) $uploadResult['filename']);
                $errors['general'] = 'Gagal menyimpan data pembayaran ke basis data.';
            }
        }
    } elseif ($action === 'verify_payment') {
        require_role([ROLE_OWNER, ROLE_MANAGER]);

        $payIdRaw = $_POST['pembayaran_id'] ?? '';
        $decision = trim_input($_POST['status_verifikasi'] ?? '');
        $catatan = trim_input($_POST['catatan_verifikasi'] ?? '');

        if (!is_positive_int($payIdRaw) || !in_array($decision, ['valid', 'ditolak'], true)) {
            render_http_error(400, 'Permintaan Verifikasi Tidak Valid', 'Parameter verifikasi pembayaran tidak valid.');
        }

        $pay = pembayaran_find_by_id((int) $payIdRaw);
        if ($pay === null) {
            render_http_error(404, 'Pembayaran Tidak Ditemukan', 'Data pembayaran tidak ditemukan.');
        }

        assert_branch_access((int) $pay['cabang_id'], $user);

        if (mb_strlen($catatan) > 255) {
            set_flash('danger', 'Catatan verifikasi maksimal 255 karakter.');
            redirect('pages/pembayaran.php');
        }

        pembayaran_verify((int) $pay['id'], $decision, $catatan, (int) $user['id']);
        audit_log_record(
            (int) $user['id'],
            (int) $pay['cabang_id'],
            'verifikasi_pembayaran',
            'pembayaran',
            (string) $pay['id'],
            'Pembayaran tagihan ' . $pay['nomor_tagihan'] . ' diverifikasi: ' . $decision,
            client_ip_address()
        );

        set_flash('success', 'Pembayaran tagihan ' . $pay['nomor_tagihan'] . ' telah diverifikasi (' . $decision . ').');
        redirect('pages/pembayaran.php');
    } else {
        render_http_error(400, 'Aksi Tidak Dikenali', 'Aksi formulir pembayaran tidak valid.');
    }
}

$tagihanList = tagihan_list_for_actor($user, $branchScope);
$payableTagihan = array_values(array_filter(
    $tagihanList,
    static fn(array $t): bool => in_array((string) $t['status'], ['belum_bayar', 'terlambat', 'menunggu_verifikasi'], true)
));
$pembayaranList = pembayaran_list_for_actor($user, $branchScope);

render_header('Tagihan & Bukti Pembayaran', $user);
?>
<section class="card">
    <h1>Unggah Bukti Pembayaran</h1>
    <p class="muted">
        Validasi ketat sisi server (<code>finfo</code> + magic bytes + ekstensi + batas 2 MB) dan sisi klien:
        hanya menerima <strong>JPG, PNG, atau PDF</strong> maksimal <strong>2 MB</strong>.
    </p>

    <?php if (!empty($errors['general'])): ?>
        <div class="alert alert-danger" role="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <?php if ($payableTagihan === []): ?>
        <div class="alert alert-info">Saat ini tidak ada tagihan aktif yang perlu dibayar pada lingkup akun Anda.</div>
    <?php else: ?>
        <form method="post" action="<?= e(base_url('pages/pembayaran.php')) ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_bukti">

            <div class="form-grid">
                <div class="form-group">
                    <label for="tagihan_id">Tagihan</label>
                    <select id="tagihan_id" name="tagihan_id" class="form-control<?= isset($errors['tagihan_id']) ? ' is-invalid' : '' ?>" required>
                        <option value="">-- Pilih Tagihan --</option>
                        <?php foreach ($payableTagihan as $t): ?>
                            <option value="<?= e((string) $t['id']) ?>"<?= ($form['tagihan_id'] === (string) $t['id']) ? ' selected' : '' ?>>
                                <?= e($t['nomor_tagihan']) ?> | <?= e($t['penyewa_nama']) ?> (Kamar <?= e($t['nomor_kamar']) ?>) — <?= e(format_rupiah($t['total_tagihan'])) ?> [<?= e($t['status']) ?>]
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['tagihan_id'])): ?>
                        <div class="field-error"><?= e($errors['tagihan_id']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="metode_bayar">Metode Bayar</label>
                    <select id="metode_bayar" name="metode_bayar" class="form-control<?= isset($errors['metode_bayar']) ? ' is-invalid' : '' ?>" required>
                        <?php foreach ($allowedMethods as $code => $label): ?>
                            <option value="<?= e($code) ?>"<?= ($form['metode_bayar'] === $code) ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['metode_bayar'])): ?>
                        <div class="field-error"><?= e($errors['metode_bayar']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="nominal_bayar">Nominal Bayar (Rp)</label>
                    <input
                        type="number"
                        id="nominal_bayar"
                        name="nominal_bayar"
                        min="1000"
                        step="1000"
                        class="form-control<?= isset($errors['nominal_bayar']) ? ' is-invalid' : '' ?>"
                        value="<?= e($form['nominal_bayar']) ?>"
                        placeholder="Contoh: 1850000"
                        required
                    >
                    <?php if (isset($errors['nominal_bayar'])): ?>
                        <div class="field-error"><?= e($errors['nominal_bayar']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="tanggal_bayar">Tanggal &amp; Waktu Bayar</label>
                    <input
                        type="datetime-local"
                        id="tanggal_bayar"
                        name="tanggal_bayar"
                        class="form-control<?= isset($errors['tanggal_bayar']) ? ' is-invalid' : '' ?>"
                        value="<?= e($form['tanggal_bayar']) ?>"
                        required
                    >
                    <?php if (isset($errors['tanggal_bayar'])): ?>
                        <div class="field-error"><?= e($errors['tanggal_bayar']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-group">
                <label for="bukti_bayar">File Bukti Bayar (JPG / PNG / PDF, maks 2 MB)</label>
                <input
                    type="file"
                    id="bukti_bayar"
                    name="bukti_bayar"
                    accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                    class="form-control<?= isset($errors['bukti_bayar']) ? ' is-invalid' : '' ?>"
                    data-bukti-input
                    required
                >
                <div class="form-hint" data-bukti-feedback aria-live="polite">
                    Format diizinkan: JPG, PNG, atau PDF (maksimal 2 MB).
                </div>
                <?php if (isset($errors['bukti_bayar'])): ?>
                    <div class="field-error"><?= e($errors['bukti_bayar']) ?></div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary">Kirim Bukti Pembayaran</button>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Daftar Tagihan (<?= e((string) count($tagihanList)) ?> data)</h2>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>No. Tagihan</th>
                    <th>Cabang &amp; Kamar</th>
                    <th>Penyewa</th>
                    <th>Periode</th>
                    <th>Total</th>
                    <th>Jatuh Tempo</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($tagihanList === []): ?>
                    <tr><td colspan="7" class="muted">Belum ada tagihan pada lingkup akun Anda.</td></tr>
                <?php else: ?>
                    <?php foreach ($tagihanList as $t): ?>
                        <?php
                        $tClass = match ((string) $t['status']) {
                            'lunas'               => 'badge-branch',
                            'menunggu_verifikasi' => 'badge-warning',
                            'belum_bayar'         => 'badge-role',
                            default               => 'badge-danger',
                        };
                        ?>
                        <tr>
                            <td><code><?= e($t['nomor_tagihan']) ?></code></td>
                            <td><code><?= e($t['kode_cabang']) ?></code> — <strong><?= e($t['nomor_kamar']) ?></strong></td>
                            <td><?= e($t['penyewa_nama']) ?></td>
                            <td><?= e($t['periode_bulan']) ?></td>
                            <td><?= e(format_rupiah($t['total_tagihan'])) ?></td>
                            <td><?= e(format_tanggal((string) $t['jatuh_tempo'])) ?></td>
                            <td><span class="badge <?= e($tClass) ?>"><?= e(str_replace('_', ' ', (string) $t['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>Riwayat Pembayaran &amp; Verifikasi (<?= e((string) count($pembayaranList)) ?> data)</h2>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Tagihan</th>
                    <th>Penyewa &amp; Cabang</th>
                    <th>Metode &amp; Nominal</th>
                    <th>Tanggal Bayar</th>
                    <th>Bukti</th>
                    <th>Verifikasi</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($pembayaranList === []): ?>
                    <tr><td colspan="7" class="muted">Belum ada riwayat pembayaran.</td></tr>
                <?php else: ?>
                    <?php foreach ($pembayaranList as $p): ?>
                        <?php
                        $vClass = match ((string) $p['status_verifikasi']) {
                            'valid'    => 'badge-branch',
                            'menunggu' => 'badge-warning',
                            default    => 'badge-danger',
                        };
                        ?>
                        <tr>
                            <td><code><?= e($p['nomor_tagihan']) ?></code><br><small class="muted"><?= e($p['periode_bulan']) ?></small></td>
                            <td><?= e($p['penyewa_nama']) ?><br><small class="muted"><?= e($p['kode_cabang']) ?> — <?= e($p['nama_cabang']) ?></small></td>
                            <td><?= e($allowedMethods[(string) $p['metode_bayar']] ?? (string) $p['metode_bayar']) ?><br><strong><?= e(format_rupiah($p['nominal_bayar'])) ?></strong></td>
                            <td><?= e(format_tanggal((string) $p['tanggal_bayar'], 'd M Y H:i')) ?></td>
                            <td>
                                <?php if (!empty($p['bukti_file'])): ?>
                                    <a class="btn btn-sm btn-outline" target="_blank" rel="noopener noreferrer" href="<?= e(base_url('pages/lihat_bukti.php?id=' . $p['id'])) ?>">
                                        Lihat Bukti
                                    </a>
                                    <div class="muted" style="font-size:0.78rem;margin-top:3px;">
                                        <?= e((string) ($p['bukti_mime'] ?? '')) ?>
                                        <?php if (!empty($p['bukti_size'])): ?>
                                            (<?= e((string) round(((int) $p['bukti_size']) / 1024, 1)) ?> KB)
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="muted">Tanpa lampiran</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($vClass) ?>"><?= e(ucfirst((string) $p['status_verifikasi'])) ?></span>
                                <?php if (!empty($p['catatan_verifikasi'])): ?>
                                    <div class="muted" style="font-size:0.8rem;margin-top:4px;"><?= e($p['catatan_verifikasi']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($canVerify && (string) $p['status_verifikasi'] === 'menunggu'): ?>
                                    <form method="post" action="<?= e(base_url('pages/pembayaran.php')) ?>" class="verify-box">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="verify_payment">
                                        <input type="hidden" name="pembayaran_id" value="<?= e((string) $p['id']) ?>">
                                        <input
                                            type="text"
                                            name="catatan_verifikasi"
                                            class="form-control form-control-sm"
                                            placeholder="Catatan verifikasi..."
                                            maxlength="255"
                                        >
                                        <div class="table-actions" style="margin-top:6px;">
                                            <button type="submit" name="status_verifikasi" value="valid" class="btn btn-sm btn-primary">Valid</button>
                                            <button type="submit" name="status_verifikasi" value="ditolak" class="btn btn-sm btn-danger">Tolak</button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <span class="muted"><?= e($p['verifikator_nama'] ? 'Oleh ' . $p['verifikator_nama'] : '-') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php
render_footer(['assets/js/upload.js']);
