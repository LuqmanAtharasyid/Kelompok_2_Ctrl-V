<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/repositories/kamar_repo.php';
require_once dirname(__DIR__) . '/repositories/booking_repo.php';

$user = require_login();
$role = (string) $user['kode_role'];
$canProcess = has_role($user, [ROLE_OWNER, ROLE_MANAGER]);

$requestedBranchId = null;
if (isset($_GET['cabang_id']) && $_GET['cabang_id'] !== '') {
    if (!is_positive_int($_GET['cabang_id'])) {
        render_http_error(400, 'Parameter Tidak Valid', 'cabang_id harus berupa angka positif.');
    }
    $requestedBranchId = (int) $_GET['cabang_id'];
}
$branchScope = ($role === ROLE_CALON_PENYEWA)
    ? null
    : resolve_branch_scope($user, $requestedBranchId);

$errors = [];
$form = [
    'kamar_id'              => isset($_GET['kamar_id']) && is_positive_int($_GET['kamar_id']) ? (string) $_GET['kamar_id'] : '',
    'tanggal_rencana_masuk' => date('Y-m-d', strtotime('+7 days')),
    'durasi_bulan'          => '6',
    'catatan'               => '',
];

if (is_post()) {
    require_csrf_or_abort();
    $action = trim_input($_POST['action'] ?? '');

    if ($action === 'create_booking') {
        $form['kamar_id']              = trim_input($_POST['kamar_id'] ?? '');
        $form['tanggal_rencana_masuk'] = trim_input($_POST['tanggal_rencana_masuk'] ?? '');
        $form['durasi_bulan']          = trim_input($_POST['durasi_bulan'] ?? '');
        $form['catatan']               = trim_input($_POST['catatan'] ?? '');

        if (!is_positive_int($form['kamar_id'])) {
            $errors['kamar_id'] = 'Silakan pilih kamar yang tersedia.';
        } else {
            $room = kamar_find_by_id((int) $form['kamar_id']);
            if ($room === null) {
                $errors['kamar_id'] = 'Kamar yang dipilih tidak ditemukan.';
            } else {
                if ($role === ROLE_MANAGER) {
                    assert_branch_access((int) $room['cabang_id'], $user);
                }
                if ((string) $room['status'] !== 'tersedia') {
                    $errors['kamar_id'] = 'Kamar ' . $room['nomor_kamar'] . ' sedang tidak tersedia.';
                }
            }
        }

        if ($form['tanggal_rencana_masuk'] === '' || !is_valid_date($form['tanggal_rencana_masuk'])) {
            $errors['tanggal_rencana_masuk'] = 'Tanggal rencana masuk wajib valid (format YYYY-MM-DD).';
        } elseif ($form['tanggal_rencana_masuk'] < date('Y-m-d')) {
            $errors['tanggal_rencana_masuk'] = 'Tanggal rencana masuk tidak boleh di masa lalu.';
        }

        if (!is_positive_int($form['durasi_bulan']) || (int) $form['durasi_bulan'] > 24) {
            $errors['durasi_bulan'] = 'Durasi sewa harus antara 1 sampai 24 bulan.';
        }

        if (mb_strlen($form['catatan']) > 500) {
            $errors['catatan'] = 'Catatan maksimal 500 karakter.';
        }

        if ($errors === []) {
            $res = booking_create(
                (int) $user['id'],
                (int) $form['kamar_id'],
                $form['tanggal_rencana_masuk'],
                (int) $form['durasi_bulan'],
                $form['catatan']
            );

            if ($res['ok']) {
                audit_log_record(
                    (int) $user['id'],
                    (int) ($res['cabang_id'] ?? 0) ?: null,
                    'ajukan_booking',
                    'booking',
                    (string) ($res['id'] ?? ''),
                    'Pengajuan ' . ($res['kode_booking'] ?? ''),
                    client_ip_address()
                );
                set_flash('success', $res['message']);
                redirect('pages/booking.php');
            }

            $errors['general'] = $res['message'];
        }
    } elseif ($action === 'update_status') {
        $bookingIdRaw = $_POST['booking_id'] ?? '';
        $newStatus = trim_input($_POST['status'] ?? '');

        if (!is_positive_int($bookingIdRaw)) {
            render_http_error(400, 'ID Booking Tidak Valid', 'ID booking tidak valid.');
        }

        $booking = booking_find_by_id((int) $bookingIdRaw);
        if ($booking === null) {
            render_http_error(404, 'Booking Tidak Ditemukan', 'Data booking tidak ditemukan.');
        }

        if ($canProcess) {
            assert_branch_access((int) $booking['cabang_id'], $user);
            $allowedTransitions = ['disetujui', 'ditolak', 'dibatalkan', 'selesai'];
            if (!in_array($newStatus, $allowedTransitions, true)) {
                render_http_error(400, 'Status Tidak Valid', 'Status tujuan booking tidak valid.');
            }
        } else {
            // Penyewa / Calon Penyewa hanya boleh membatalkan booking miliknya yang masih menunggu
            if ((int) $booking['user_id'] !== (int) $user['id']) {
                render_http_error(403, 'Akses Ditolak', 'Anda hanya dapat membatalkan booking milik Anda sendiri.');
            }
            if ($newStatus !== 'dibatalkan' || (string) $booking['status'] !== 'menunggu') {
                render_http_error(403, 'Aksi Tidak Diizinkan', 'Booking hanya dapat dibatalkan saat berstatus menunggu.');
            }
        }

        booking_update_status((int) $booking['id'], $newStatus, (int) $user['id']);
        audit_log_record(
            (int) $user['id'],
            (int) $booking['cabang_id'],
            'ubah_status_booking',
            'booking',
            (string) $booking['id'],
            'Status booking ' . $booking['kode_booking'] . ' diubah menjadi ' . $newStatus,
            client_ip_address()
        );
        set_flash('success', 'Status booking ' . $booking['kode_booking'] . ' diperbarui menjadi ' . $newStatus . '.');
        redirect('pages/booking.php');
    } else {
        render_http_error(400, 'Aksi Tidak Dikenali', 'Aksi formulir booking tidak valid.');
    }
}

$availableRooms = kamar_list($role === ROLE_MANAGER ? (int) $user['cabang_id'] : null, 'tersedia', null);
$bookings = booking_list_for_actor($user, $branchScope);

render_header('Booking Kamar', $user);
?>
<section class="card">
    <h1>Pengajuan &amp; Daftar Booking Kamar</h1>
    <p class="muted">
        Alur End-to-End: pengajuan booking disimpan atomik ke MySQL (<code>booking</code> + status kamar menjadi
        <code>dipesan</code>) dan langsung tampil kembali di tabel bawah sesuai hak akses peran.
    </p>

    <?php if (!empty($errors['general'])): ?>
        <div class="alert alert-danger" role="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(base_url('pages/booking.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_booking">

        <div class="form-grid">
            <div class="form-group">
                <label for="kamar_id">Pilih Kamar Tersedia</label>
                <select id="kamar_id" name="kamar_id" class="form-control<?= isset($errors['kamar_id']) ? ' is-invalid' : '' ?>" required>
                    <option value="">-- Pilih Kamar Tersedia --</option>
                    <?php foreach ($availableRooms as $r): ?>
                        <option value="<?= e((string) $r['id']) ?>"<?= ($form['kamar_id'] === (string) $r['id']) ? ' selected' : '' ?>>
                            <?= e($r['kode_cabang']) ?> | <?= e($r['nomor_kamar']) ?> (<?= e($r['nama_tipe']) ?>) — <?= e(format_rupiah($r['harga_bulanan'])) ?>/bln
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['kamar_id'])): ?>
                    <div class="field-error"><?= e($errors['kamar_id']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="tanggal_rencana_masuk">Tanggal Rencana Masuk</label>
                <input
                    type="date"
                    id="tanggal_rencana_masuk"
                    name="tanggal_rencana_masuk"
                    class="form-control<?= isset($errors['tanggal_rencana_masuk']) ? ' is-invalid' : '' ?>"
                    value="<?= e($form['tanggal_rencana_masuk']) ?>"
                    min="<?= e(date('Y-m-d')) ?>"
                    required
                >
                <?php if (isset($errors['tanggal_rencana_masuk'])): ?>
                    <div class="field-error"><?= e($errors['tanggal_rencana_masuk']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="durasi_bulan">Durasi Sewa (Bulan)</label>
                <input
                    type="number"
                    id="durasi_bulan"
                    name="durasi_bulan"
                    min="1"
                    max="24"
                    class="form-control<?= isset($errors['durasi_bulan']) ? ' is-invalid' : '' ?>"
                    value="<?= e($form['durasi_bulan']) ?>"
                    required
                >
                <?php if (isset($errors['durasi_bulan'])): ?>
                    <div class="field-error"><?= e($errors['durasi_bulan']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="catatan">Catatan Pengajuan (Opsional)</label>
            <input
                type="text"
                id="catatan"
                name="catatan"
                class="form-control<?= isset($errors['catatan']) ? ' is-invalid' : '' ?>"
                value="<?= e($form['catatan']) ?>"
                maxlength="500"
                placeholder="Contoh: Mohon konfirmasi akses parkir motor"
            >
            <?php if (isset($errors['catatan'])): ?>
                <div class="field-error"><?= e($errors['catatan']) ?></div>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary">Ajukan Booking</button>
    </form>
</section>

<section class="card">
    <h2>Riwayat Booking (<?= e((string) count($bookings)) ?> data)</h2>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Kode Booking</th>
                    <th>Pemesan</th>
                    <th>Cabang &amp; Kamar</th>
                    <th>Rencana Masuk</th>
                    <th>Durasi</th>
                    <th>Catatan</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($bookings === []): ?>
                    <tr>
                        <td colspan="8" class="muted">Belum ada data booking pada lingkup akun Anda.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($bookings as $b): ?>
                        <?php
                        $statusClass = match ((string) $b['status']) {
                            'disetujui', 'selesai' => 'badge-branch',
                            'menunggu'             => 'badge-warning',
                            default                => 'badge-danger',
                        };
                        ?>
                        <tr>
                            <td><code><?= e($b['kode_booking']) ?></code></td>
                            <td><?= e($b['pemesan_nama']) ?><br><small class="muted"><?= e($b['pemesan_email']) ?></small></td>
                            <td><code><?= e($b['kode_cabang']) ?></code> — <strong><?= e($b['nomor_kamar']) ?></strong></td>
                            <td><?= e(format_tanggal((string) $b['tanggal_rencana_masuk'])) ?></td>
                            <td><?= e((string) $b['durasi_bulan']) ?> bln</td>
                            <td><?= e($b['catatan'] ?? '-') ?></td>
                            <td><span class="badge <?= e($statusClass) ?>"><?= e(ucfirst((string) $b['status'])) ?></span></td>
                            <td>
                                <?php if ($canProcess && in_array((string) $b['status'], ['menunggu', 'disetujui'], true)): ?>
                                    <div class="table-actions">
                                        <?php if ((string) $b['status'] === 'menunggu'): ?>
                                            <form method="post" action="<?= e(base_url('pages/booking.php')) ?>" class="inline-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="booking_id" value="<?= e((string) $b['id']) ?>">
                                                <input type="hidden" name="status" value="disetujui">
                                                <button type="submit" class="btn btn-sm btn-primary">Setujui</button>
                                            </form>
                                            <form method="post" action="<?= e(base_url('pages/booking.php')) ?>" class="inline-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="booking_id" value="<?= e((string) $b['id']) ?>">
                                                <input type="hidden" name="status" value="ditolak">
                                                <button type="submit" class="btn btn-sm btn-danger">Tolak</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="post" action="<?= e(base_url('pages/booking.php')) ?>" class="inline-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="booking_id" value="<?= e((string) $b['id']) ?>">
                                                <input type="hidden" name="status" value="selesai">
                                                <button type="submit" class="btn btn-sm btn-primary">Selesaikan (Check-In)</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ((int) $b['user_id'] === (int) $user['id'] && (string) $b['status'] === 'menunggu'): ?>
                                    <form method="post" action="<?= e(base_url('pages/booking.php')) ?>" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="booking_id" value="<?= e((string) $b['id']) ?>">
                                        <input type="hidden" name="status" value="dibatalkan">
                                        <button type="submit" class="btn btn-sm btn-outline">Batalkan</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted"><?= e($b['pemroses_nama'] ? 'Oleh ' . $b['pemroses_nama'] : '-') ?></span>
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
render_footer();
