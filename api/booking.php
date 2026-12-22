<?php
declare(strict_types=1);

/**
 * REST API JSON Booking Kamar KosKita (/api/booking.php)
 *
 * Autentikasi: Bearer token (api_tokens SHA-256) atau sesi web aktif.
 * Otorisasi & Isolasi Cabang:
 * - GET   /api/booking.php         : Owner (semua/filter cabang), Manager (cabangnya), Penyewa/Calon (miliknya sendiri)
 * - GET   /api/booking.php?id={id} : Detail booking (403 bila lintas cabang / milik pengguna lain)
 * - POST  /api/booking.php         : Ajukan booking kamar tersedia secara atomik (201 Created)
 * - PATCH /api/booking.php?id={id} : Perbarui status booking (Owner/Manager sesuai cabang; pemesan hanya batal saat menunggu)
 */

require_once dirname(__DIR__) . '/includes/api_helpers.php';
require_once dirname(__DIR__) . '/repositories/kamar_repo.php';
require_once dirname(__DIR__) . '/repositories/booking_repo.php';

api_register_error_handlers();

/**
 * Menormalkan tipe data baris booking untuk output JSON konsisten.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function booking_format_api_row(array $row): array
{
    $formatted = [
        'id'                    => (int) $row['id'],
        'kode_booking'          => (string) $row['kode_booking'],
        'user_id'               => (int) $row['user_id'],
        'cabang_id'             => (int) $row['cabang_id'],
        'kamar_id'              => (int) $row['kamar_id'],
        'nama_cabang'           => (string) ($row['nama_cabang'] ?? ''),
        'nomor_kamar'           => (string) ($row['nomor_kamar'] ?? ''),
        'tanggal_rencana_masuk' => (string) $row['tanggal_rencana_masuk'],
        'durasi_bulan'          => (int) $row['durasi_bulan'],
        'catatan'               => $row['catatan'] !== null ? (string) $row['catatan'] : null,
        'status'                => (string) $row['status'],
        'diproses_oleh'         => $row['diproses_oleh'] !== null ? (int) $row['diproses_oleh'] : null,
        'diproses_pada'         => $row['diproses_pada'] !== null ? (string) $row['diproses_pada'] : null,
        'created_at'            => (string) ($row['created_at'] ?? ''),
    ];

    if (array_key_exists('kode_cabang', $row)) {
        $formatted['kode_cabang'] = (string) $row['kode_cabang'];
    }
    if (array_key_exists('pemesan_nama', $row)) {
        $formatted['pemesan_nama'] = (string) $row['pemesan_nama'];
    }
    if (array_key_exists('pemesan_email', $row)) {
        $formatted['pemesan_email'] = (string) $row['pemesan_email'];
    }
    if (array_key_exists('harga_bulanan', $row)) {
        $formatted['harga_bulanan'] = (float) $row['harga_bulanan'];
    }
    if (array_key_exists('pemroses_nama', $row)) {
        $formatted['pemroses_nama'] = $row['pemroses_nama'] !== null ? (string) $row['pemroses_nama'] : null;
    }

    return $formatted;
}

try {
    $method = api_require_method(['GET', 'POST', 'PATCH', 'PUT']);
    $user = api_require_auth();
    $role = (string) $user['kode_role'];
    $canProcess = has_role($user, [ROLE_OWNER, ROLE_MANAGER]);

    if ($method === 'GET') {
        if (isset($_GET['id']) && $_GET['id'] !== '') {
            $id = api_parse_positive_int($_GET['id'], 'id');
            $booking = booking_find_by_id($id);
            if ($booking === null) {
                api_error('Data booking tidak ditemukan.', 404);
            }

            if ($role === ROLE_MANAGER) {
                api_assert_branch_access($user, (int) $booking['cabang_id']);
            } elseif (!$canProcess && (int) $booking['user_id'] !== (int) $user['id']) {
                api_error('Akses ditolak. Anda hanya dapat melihat booking milik Anda sendiri.', 403);
            }

            api_success(booking_format_api_row($booking), 'Detail booking berhasil dimuat.');
        }

        $requestedBranchId = api_parse_optional_positive_int($_GET['cabang_id'] ?? null, 'cabang_id');
        $branchScope = ($role === ROLE_OWNER || $role === ROLE_MANAGER)
            ? api_resolve_branch_scope($user, $requestedBranchId, false)
            : null;

        $rows = booking_list_for_actor($user, $branchScope);
        $formatted = array_map('booking_format_api_row', $rows);

        api_success($formatted, 'Daftar booking berhasil dimuat.', 200, [
            'total'        => count($formatted),
            'role'         => $role,
            'branch_scope' => $branchScope,
        ]);
    }

    if ($method === 'POST') {
        $body = api_get_json_body();
        $kamarIdRaw = $body['kamar_id'] ?? null;
        $tanggalMasuk = trim_input($body['tanggal_rencana_masuk'] ?? '');
        $durasiRaw = $body['durasi_bulan'] ?? null;
        $catatan = trim_input($body['catatan'] ?? '');

        $rinci = [];
        $room = null;
        if (!is_positive_int($kamarIdRaw)) {
            $rinci['kamar_id'] = 'kamar_id wajib berupa bilangan bulat positif.';
        } else {
            $room = kamar_find_by_id((int) $kamarIdRaw);
            if ($room === null) {
                $rinci['kamar_id'] = 'Kamar yang dipilih tidak ditemukan.';
            } elseif ($role === ROLE_MANAGER) {
                api_assert_branch_access($user, (int) $room['cabang_id']);
            }
        }

        if ($tanggalMasuk === '' || !is_valid_date($tanggalMasuk)) {
            $rinci['tanggal_rencana_masuk'] = 'Tanggal rencana masuk wajib berformat YYYY-MM-DD yang valid.';
        } elseif ($tanggalMasuk < date('Y-m-d')) {
            $rinci['tanggal_rencana_masuk'] = 'Tanggal rencana masuk tidak boleh di masa lalu.';
        }

        if (!is_positive_int($durasiRaw) || (int) $durasiRaw > 24) {
            $rinci['durasi_bulan'] = 'Durasi sewa harus berupa bilangan bulat antara 1 sampai 24 bulan.';
        }

        if (mb_strlen($catatan) > 500) {
            $rinci['catatan'] = 'Catatan maksimal 500 karakter.';
        }

        if ($rinci !== []) {
            api_validation_error($rinci);
        }

        $result = booking_create(
            (int) $user['id'],
            (int) $kamarIdRaw,
            $tanggalMasuk,
            (int) $durasiRaw,
            $catatan !== '' ? $catatan : null
        );

        if (!$result['ok']) {
            api_error($result['message'], 400);
        }

        $created = booking_find_by_id((int) $result['id']);
        audit_log_record(
            (int) $user['id'],
            isset($result['cabang_id']) ? (int) $result['cabang_id'] : null,
            'api_ajukan_booking',
            'booking',
            (string) $result['id'],
            'Pengajuan booking ' . ($result['kode_booking'] ?? '') . ' melalui REST API',
            client_ip_address()
        );

        api_success(
            $created !== null ? booking_format_api_row($created) : ['id' => (int) $result['id']],
            $result['message'],
            201
        );
    }

    // PATCH / PUT /api/booking.php?id={id} -> pembaruan status booking
    $body = api_get_json_body();
    $rawId = $_GET['id'] ?? ($body['id'] ?? null);
    $id = api_parse_positive_int($rawId, 'id');
    $newStatus = strtolower(trim_input($body['status'] ?? ''));

    $booking = booking_find_by_id($id);
    if ($booking === null) {
        api_error('Data booking tidak ditemukan.', 404);
    }

    if ($canProcess) {
        api_assert_branch_access($user, (int) $booking['cabang_id']);
        $allowedTransitions = ['disetujui', 'ditolak', 'dibatalkan', 'selesai'];
        if (!in_array($newStatus, $allowedTransitions, true)) {
            api_validation_error([
                'status' => 'Status tujuan harus salah satu dari: disetujui, ditolak, dibatalkan, selesai.',
            ]);
        }
    } else {
        if ((int) $booking['user_id'] !== (int) $user['id']) {
            api_error('Akses ditolak. Anda hanya dapat mengubah booking milik Anda sendiri.', 403);
        }
        if ($newStatus !== 'dibatalkan' || (string) $booking['status'] !== 'menunggu') {
            api_error('Booking hanya dapat dibatalkan oleh pemesan saat berstatus menunggu.', 403);
        }
    }

    booking_update_status($id, $newStatus, (int) $user['id']);
    $updated = booking_find_by_id($id);

    audit_log_record(
        (int) $user['id'],
        (int) $booking['cabang_id'],
        'api_ubah_status_booking',
        'booking',
        (string) $id,
        'Status booking ' . $booking['kode_booking'] . ' diubah menjadi ' . $newStatus . ' melalui REST API',
        client_ip_address()
    );

    api_success(
        $updated !== null ? booking_format_api_row($updated) : ['id' => $id, 'status' => $newStatus],
        'Status booking berhasil diperbarui menjadi ' . $newStatus . '.'
    );
} catch (Throwable $e) {
    api_handle_exception($e);
}
