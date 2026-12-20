<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/repositories/kamar_repo.php';

$user = require_login();
$role = (string) $user['kode_role'];
$canManage = has_role($user, [ROLE_OWNER, ROLE_MANAGER]);

$allowedStatuses = ['tersedia', 'dipesan', 'terisi', 'perbaikan'];
$cabangList = cabang_list_all_with_summary($role === ROLE_MANAGER ? (int) $user['cabang_id'] : null);
$tipeList = tipe_kamar_list_all();

$errors = [];
$formMode = 'create';
$formData = [
    'id'            => '',
    'cabang_id'     => $role === ROLE_MANAGER ? (string) $user['cabang_id'] : (string) ($cabangList[0]['id'] ?? 1),
    'tipe_kamar_id' => (string) ($tipeList[0]['id'] ?? 1),
    'nomor_kamar'   => '',
    'lantai'        => '1',
    'harga_bulanan' => '1850000',
    'status'        => 'tersedia',
    'catatan'       => '',
];

// Proses aksi CRUD (Create, Update, Delete) — khusus Owner & Manager
if (is_post()) {
    require_role([ROLE_OWNER, ROLE_MANAGER]);
    require_csrf_or_abort();

    $action = trim_input($_POST['action'] ?? '');

    if ($action === 'delete') {
        $deleteId = $_POST['id'] ?? '';
        if (!is_positive_int($deleteId)) {
            set_flash('danger', 'ID kamar untuk dihapus tidak valid.');
            redirect('pages/kamar.php');
        }

        $targetRoom = kamar_find_by_id((int) $deleteId);
        if ($targetRoom === null) {
            set_flash('danger', 'Data kamar tidak ditemukan.');
            redirect('pages/kamar.php');
        }

        // Penegakan isolasi cabang ketat untuk Manager
        assert_branch_access((int) $targetRoom['cabang_id'], $user);

        if (kamar_has_relations((int) $targetRoom['id'])) {
            set_flash(
                'warning',
                'Kamar ' . $targetRoom['nomor_kamar'] . ' tidak dapat dihapus karena masih memiliki riwayat booking, kontrak, keluhan, atau buku tamu.'
            );
            redirect('pages/kamar.php');
        }

        kamar_delete((int) $targetRoom['id']);
        audit_log_record(
            (int) $user['id'],
            (int) $targetRoom['cabang_id'],
            'hapus_kamar',
            'kamar',
            (string) $targetRoom['id'],
            'Menghapus kamar ' . $targetRoom['nomor_kamar'] . ' di cabang #' . $targetRoom['cabang_id'],
            client_ip_address()
        );
        set_flash('success', 'Kamar ' . $targetRoom['nomor_kamar'] . ' berhasil dihapus.');
        redirect('pages/kamar.php');
    }

    if ($action === 'create' || $action === 'update') {
        $formMode = $action;
        $editId = null;

        if ($action === 'update') {
            $rawId = $_POST['id'] ?? '';
            if (!is_positive_int($rawId)) {
                render_http_error(400, 'ID Kamar Tidak Valid', 'ID kamar yang akan diperbarui tidak valid.');
            }
            $editId = (int) $rawId;
            $existingRoom = kamar_find_by_id($editId);
            if ($existingRoom === null) {
                render_http_error(404, 'Kamar Tidak Ditemukan', 'Data kamar yang dimaksud tidak ditemukan.');
            }
            // Pastikan Manager hanya dapat mengubah kamar pada cabangnya sendiri
            assert_branch_access((int) $existingRoom['cabang_id'], $user);
        }

        // Ambil input cabang_id (Manager selalu divalidasi terhadap cabangnya)
        $submittedCabangId = ($role === ROLE_MANAGER)
            ? (isset($_POST['cabang_id']) && $_POST['cabang_id'] !== '' ? trim_input($_POST['cabang_id']) : (string) $user['cabang_id'])
            : trim_input($_POST['cabang_id'] ?? '');

        $formData = [
            'id'            => $editId !== null ? (string) $editId : '',
            'cabang_id'     => $submittedCabangId,
            'tipe_kamar_id' => trim_input($_POST['tipe_kamar_id'] ?? ''),
            'nomor_kamar'   => strtoupper(trim_input($_POST['nomor_kamar'] ?? '')),
            'lantai'        => trim_input($_POST['lantai'] ?? ''),
            'harga_bulanan' => trim_input($_POST['harga_bulanan'] ?? ''),
            'status'        => trim_input($_POST['status'] ?? ''),
            'catatan'       => trim_input($_POST['catatan'] ?? ''),
        ];

        // Validasi per kolom
        if (!is_positive_int($formData['cabang_id'])) {
            $errors['cabang_id'] = 'Cabang wajib dipilih.';
        } else {
            $targetCabangId = (int) $formData['cabang_id'];
            // Isolasi cabang ketat: jika Manager mencoba mengirim cabang_id lain -> HTTP 403
            assert_branch_access($targetCabangId, $user);
            if (!cabang_exists($targetCabangId)) {
                $errors['cabang_id'] = 'Cabang yang dipilih tidak ditemukan.';
            }
        }

        if (!is_positive_int($formData['tipe_kamar_id']) || !tipe_kamar_exists((int) $formData['tipe_kamar_id'])) {
            $errors['tipe_kamar_id'] = 'Tipe kamar wajib dipilih dan valid.';
        }

        if ($formData['nomor_kamar'] === '') {
            $errors['nomor_kamar'] = 'Nomor kamar wajib diisi (contoh: A111).';
        } elseif (preg_match('/^[A-Z0-9\-]{2,20}$/', $formData['nomor_kamar']) !== 1) {
            $errors['nomor_kamar'] = 'Nomor kamar harus 2-20 karakter (huruf kapital, angka, atau tanda hubung).';
        } elseif (!isset($errors['cabang_id']) && kamar_exists_number((int) $formData['cabang_id'], $formData['nomor_kamar'], $editId)) {
            $errors['nomor_kamar'] = 'Nomor kamar sudah digunakan pada cabang ini.';
        }

        if (!is_positive_int($formData['lantai']) || (int) $formData['lantai'] > 20) {
            $errors['lantai'] = 'Lantai harus berupa bilangan bulat antara 1 sampai 20.';
        }

        if ($formData['harga_bulanan'] === '' || !is_numeric($formData['harga_bulanan']) || (float) $formData['harga_bulanan'] < 100000) {
            $errors['harga_bulanan'] = 'Harga bulanan harus berupa angka minimal Rp 100.000.';
        }

        if (!in_array($formData['status'], $allowedStatuses, true)) {
            $errors['status'] = 'Status kamar tidak valid.';
        }

        if (mb_strlen($formData['catatan']) > 255) {
            $errors['catatan'] = 'Catatan maksimal 255 karakter.';
        }

        if ($errors === []) {
            $payload = [
                'cabang_id'     => (int) $formData['cabang_id'],
                'tipe_kamar_id' => (int) $formData['tipe_kamar_id'],
                'nomor_kamar'   => $formData['nomor_kamar'],
                'lantai'        => (int) $formData['lantai'],
                'harga_bulanan' => (float) $formData['harga_bulanan'],
                'status'        => $formData['status'],
                'catatan'       => $formData['catatan'] !== '' ? $formData['catatan'] : null,
            ];

            if ($action === 'create') {
                $newId = kamar_create($payload);
                audit_log_record(
                    (int) $user['id'],
                    $payload['cabang_id'],
                    'tambah_kamar',
                    'kamar',
                    (string) $newId,
                    'Menambahkan kamar ' . $payload['nomor_kamar'],
                    client_ip_address()
                );
                set_flash('success', 'Kamar ' . $payload['nomor_kamar'] . ' berhasil ditambahkan.');
                redirect('pages/kamar.php');
            } else {
                kamar_update((int) $editId, $payload);
                audit_log_record(
                    (int) $user['id'],
                    $payload['cabang_id'],
                    'ubah_kamar',
                    'kamar',
                    (string) $editId,
                    'Memperbarui kamar ' . $payload['nomor_kamar'] . ' (status: ' . $payload['status'] . ')',
                    client_ip_address()
                );
                set_flash('success', 'Data kamar ' . $payload['nomor_kamar'] . ' berhasil diperbarui.');
                redirect('pages/kamar.php');
            }
        }
    } else {
        render_http_error(400, 'Aksi Tidak Dikenali', 'Aksi formulir kamar tidak valid.');
    }
}

// Mode edit via GET ?edit_id=... (khusus Owner/Manager + isolasi cabang)
if (!is_post() && isset($_GET['edit_id']) && $_GET['edit_id'] !== '') {
    require_role([ROLE_OWNER, ROLE_MANAGER]);
    if (!is_positive_int($_GET['edit_id'])) {
        render_http_error(400, 'Parameter Tidak Valid', 'edit_id harus berupa bilangan bulat positif.');
    }
    $roomToEdit = kamar_find_by_id((int) $_GET['edit_id']);
    if ($roomToEdit === null) {
        render_http_error(404, 'Kamar Tidak Ditemukan', 'Kamar yang diminta tidak ada.');
    }
    assert_branch_access((int) $roomToEdit['cabang_id'], $user);

    $formMode = 'update';
    $formData = [
        'id'            => (string) $roomToEdit['id'],
        'cabang_id'     => (string) $roomToEdit['cabang_id'],
        'tipe_kamar_id' => (string) $roomToEdit['tipe_kamar_id'],
        'nomor_kamar'   => (string) $roomToEdit['nomor_kamar'],
        'lantai'        => (string) $roomToEdit['lantai'],
        'harga_bulanan' => (string) (int) $roomToEdit['harga_bulanan'],
        'status'        => (string) $roomToEdit['status'],
        'catatan'       => (string) ($roomToEdit['catatan'] ?? ''),
    ];
}

// Filter daftar kamar (terapkan isolasi cabang untuk Manager/Penyewa)
$requestedBranchId = null;
if (isset($_GET['cabang_id']) && $_GET['cabang_id'] !== '') {
    if (!is_positive_int($_GET['cabang_id'])) {
        render_http_error(400, 'Parameter Tidak Valid', 'Parameter cabang_id tidak valid.');
    }
    $requestedBranchId = (int) $_GET['cabang_id'];
}

$branchScope = ($role === ROLE_CALON_PENYEWA)
    ? $requestedBranchId
    : resolve_branch_scope($user, $requestedBranchId);

$filterStatus = trim_input($_GET['status'] ?? '');
if ($filterStatus !== '' && !in_array($filterStatus, $allowedStatuses, true)) {
    $filterStatus = '';
}
$filterKeyword = trim_input($_GET['q'] ?? '');

$rooms = kamar_list($branchScope, $filterStatus !== '' ? $filterStatus : null, $filterKeyword !== '' ? $filterKeyword : null);
$allBranchesForSelect = cabang_list_all_with_summary(null);

render_header('Manajemen Kamar', $user);
?>
<section class="card">
    <h1><?= $canManage ? 'Manajemen Data Kamar (CRUD)' : 'Katalog Kamar KosKita' ?></h1>
    <p class="muted">
        <?php if ($role === ROLE_OWNER): ?>
            Anda dapat menambah, mengubah, memfilter, dan menghapus kamar di seluruh 3 cabang KosKita.
        <?php elseif ($role === ROLE_MANAGER): ?>
            Isolasi cabang aktif: pengelolaan CRUD kamar Anda terkunci khusus pada cabang
            <strong><?= e($user['nama_cabang'] ?? '-') ?></strong>.
        <?php else: ?>
            Lihat ketersediaan kamar KosKita. Anda dapat langsung mengajukan booking untuk kamar berstatus <strong>tersedia</strong>.
        <?php endif; ?>
    </p>

    <form method="get" action="<?= e(base_url('pages/kamar.php')) ?>" class="filter-bar">
        <?php if ($role === ROLE_OWNER || $role === ROLE_CALON_PENYEWA): ?>
            <div class="filter-item">
                <label for="filter_cabang">Cabang</label>
                <select id="filter_cabang" name="cabang_id" class="form-control">
                    <option value="">Semua Cabang</option>
                    <?php foreach ($allBranchesForSelect as $b): ?>
                        <option value="<?= e((string) $b['id']) ?>"<?= ($branchScope === (int) $b['id']) ? ' selected' : '' ?>>
                            <?= e($b['kode_cabang']) ?> — <?= e($b['nama_cabang']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="filter-item">
            <label for="filter_status">Status</label>
            <select id="filter_status" name="status" class="form-control">
                <option value="">Semua Status</option>
                <?php foreach ($allowedStatuses as $st): ?>
                    <option value="<?= e($st) ?>"<?= ($filterStatus === $st) ? ' selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-item">
            <label for="filter_q">Cari Kamar / Catatan</label>
            <input type="text" id="filter_q" name="q" class="form-control" value="<?= e($filterKeyword) ?>" placeholder="Contoh: A104, balkon...">
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a class="btn btn-outline btn-sm" href="<?= e(base_url('pages/kamar.php')) ?>">Reset</a>
        </div>
    </form>
</section>

<?php if ($canManage): ?>
<section class="card" id="form-kamar">
    <h2><?= $formMode === 'update' ? 'Ubah Data Kamar #' . e($formData['nomor_kamar']) : 'Tambah Kamar Baru' ?></h2>

    <form method="post" action="<?= e(base_url('pages/kamar.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($formMode) ?>">
        <?php if ($formMode === 'update'): ?>
            <input type="hidden" name="id" value="<?= e($formData['id']) ?>">
        <?php endif; ?>

        <div class="form-grid">
            <div class="form-group">
                <label for="cabang_id">Cabang</label>
                <?php if ($role === ROLE_MANAGER): ?>
                    <input type="hidden" name="cabang_id" value="<?= e((string) $user['cabang_id']) ?>">
                    <input type="text" id="cabang_id" class="form-control" value="<?= e($user['nama_cabang'] ?? '') ?>" disabled>
                    <div class="form-hint">Terkunci sesuai cabang Manager.</div>
                <?php else: ?>
                    <select id="cabang_id" name="cabang_id" class="form-control<?= isset($errors['cabang_id']) ? ' is-invalid' : '' ?>" required>
                        <?php foreach ($cabangList as $c): ?>
                            <option value="<?= e((string) $c['id']) ?>"<?= ($formData['cabang_id'] === (string) $c['id']) ? ' selected' : '' ?>>
                                <?= e($c['kode_cabang']) ?> — <?= e($c['nama_cabang']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <?php if (isset($errors['cabang_id'])): ?>
                    <div class="field-error"><?= e($errors['cabang_id']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="tipe_kamar_id">Tipe Kamar</label>
                <select id="tipe_kamar_id" name="tipe_kamar_id" class="form-control<?= isset($errors['tipe_kamar_id']) ? ' is-invalid' : '' ?>" required>
                    <?php foreach ($tipeList as $t): ?>
                        <option value="<?= e((string) $t['id']) ?>"<?= ($formData['tipe_kamar_id'] === (string) $t['id']) ? ' selected' : '' ?>>
                            <?= e($t['nama_tipe']) ?> (<?= e((string) $t['luas_m2']) ?> m&sup2;)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['tipe_kamar_id'])): ?>
                    <div class="field-error"><?= e($errors['tipe_kamar_id']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="nomor_kamar">Nomor Kamar</label>
                <input
                    type="text"
                    id="nomor_kamar"
                    name="nomor_kamar"
                    class="form-control<?= isset($errors['nomor_kamar']) ? ' is-invalid' : '' ?>"
                    value="<?= e($formData['nomor_kamar']) ?>"
                    placeholder="Contoh: A111"
                    maxlength="20"
                    required
                >
                <?php if (isset($errors['nomor_kamar'])): ?>
                    <div class="field-error"><?= e($errors['nomor_kamar']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="lantai">Lantai</label>
                <input
                    type="number"
                    id="lantai"
                    name="lantai"
                    min="1"
                    max="20"
                    class="form-control<?= isset($errors['lantai']) ? ' is-invalid' : '' ?>"
                    value="<?= e($formData['lantai']) ?>"
                    required
                >
                <?php if (isset($errors['lantai'])): ?>
                    <div class="field-error"><?= e($errors['lantai']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="harga_bulanan">Harga Bulanan (Rp)</label>
                <input
                    type="number"
                    id="harga_bulanan"
                    name="harga_bulanan"
                    min="100000"
                    step="50000"
                    class="form-control<?= isset($errors['harga_bulanan']) ? ' is-invalid' : '' ?>"
                    value="<?= e($formData['harga_bulanan']) ?>"
                    required
                >
                <?php if (isset($errors['harga_bulanan'])): ?>
                    <div class="field-error"><?= e($errors['harga_bulanan']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="status">Status Kamar</label>
                <select id="status" name="status" class="form-control<?= isset($errors['status']) ? ' is-invalid' : '' ?>" required>
                    <?php foreach ($allowedStatuses as $st): ?>
                        <option value="<?= e($st) ?>"<?= ($formData['status'] === $st) ? ' selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['status'])): ?>
                    <div class="field-error"><?= e($errors['status']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="catatan">Catatan (Opsional)</label>
            <input
                type="text"
                id="catatan"
                name="catatan"
                class="form-control<?= isset($errors['catatan']) ? ' is-invalid' : '' ?>"
                value="<?= e($formData['catatan']) ?>"
                maxlength="255"
                placeholder="Contoh: Siap huni, dekat balkon"
            >
            <?php if (isset($errors['catatan'])): ?>
                <div class="field-error"><?= e($errors['catatan']) ?></div>
            <?php endif; ?>
        </div>

        <div class="actions-row">
            <button type="submit" class="btn btn-primary">
                <?= $formMode === 'update' ? 'Simpan Perubahan' : 'Tambah Kamar' ?>
            </button>
            <?php if ($formMode === 'update'): ?>
                <a class="btn btn-outline" href="<?= e(base_url('pages/kamar.php')) ?>">Batal Ubah</a>
            <?php endif; ?>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="card">
    <h2>Daftar Kamar (<?= e((string) count($rooms)) ?> data)</h2>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Cabang</th>
                    <th>No. Kamar</th>
                    <th>Tipe</th>
                    <th>Lantai</th>
                    <th>Harga / Bulan</th>
                    <th>Status</th>
                    <th>Catatan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rooms === []): ?>
                    <tr>
                        <td colspan="8" class="muted">Tidak ada kamar yang sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rooms as $room): ?>
                        <?php
                        $badgeClass = match ((string) $room['status']) {
                            'tersedia'  => 'badge-branch',
                            'dipesan'   => 'badge-warning',
                            'terisi'    => 'badge-role',
                            default     => 'badge-danger',
                        };
                        ?>
                        <tr>
                            <td><code><?= e($room['kode_cabang']) ?></code><br><small class="muted"><?= e($room['nama_cabang']) ?></small></td>
                            <td><strong><?= e($room['nomor_kamar']) ?></strong></td>
                            <td><?= e($room['nama_tipe']) ?></td>
                            <td>Lt. <?= e((string) $room['lantai']) ?></td>
                            <td><?= e(format_rupiah($room['harga_bulanan'])) ?></td>
                            <td><span class="badge <?= e($badgeClass) ?>"><?= e(ucfirst((string) $room['status'])) ?></span></td>
                            <td><?= e($room['catatan'] ?? '-') ?></td>
                            <td>
                                <div class="table-actions">
                                    <?php if ($canManage): ?>
                                        <a class="btn btn-sm btn-outline" href="<?= e(base_url('pages/kamar.php?edit_id=' . $room['id'])) ?>#form-kamar">Ubah</a>
                                        <form
                                            method="post"
                                            action="<?= e(base_url('pages/kamar.php')) ?>"
                                            class="inline-form"
                                            data-confirm-message="<?= e('Yakin ingin menghapus kamar ' . $room['nomor_kamar'] . '?') ?>"
                                        >
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= e((string) $room['id']) ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                        </form>
                                    <?php elseif ((string) $room['status'] === 'tersedia'): ?>
                                        <a class="btn btn-sm btn-primary" href="<?= e(base_url('pages/booking.php?kamar_id=' . $room['id'])) ?>">Ajukan Booking</a>
                                    <?php else: ?>
                                        <span class="muted">-</span>
                                    <?php endif; ?>
                                </div>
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
