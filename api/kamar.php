<?php
declare(strict_types=1);

/**
 * REST API JSON Kamar KosKita (/api/kamar.php)
 *
 * Autentikasi: Bearer token (api_tokens SHA-256) atau sesi web aktif.
 * Otorisasi & Isolasi Cabang:
 * - GET    /api/kamar.php              : Daftar kamar (Owner semua cabang, Manager/Penyewa terkunci cabangnya, Calon Penyewa katalog)
 * - GET    /api/kamar.php?id={id}      : Detail 1 kamar (Manager/Penyewa ditolak 403 bila lintas cabang)
 * - POST   /api/kamar.php              : Tambah kamar (Owner & Manager; Manager terkunci pada cabangnya sendiri)
 * - PUT    /api/kamar.php?id={id}      : Ubah seluruh data kamar (Owner & Manager sesuai cabang)
 * - PATCH  /api/kamar.php?id={id}      : Ubah sebagian data kamar (Owner & Manager sesuai cabang)
 * - DELETE /api/kamar.php?id={id}      : Hapus kamar tanpa relasi (Owner & Manager sesuai cabang)
 */

require_once dirname(__DIR__) . '/includes/api_helpers.php';
require_once dirname(__DIR__) . '/repositories/kamar_repo.php';

api_register_error_handlers();

/**
 * Menormalkan tipe data baris kamar untuk respons JSON konsisten.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function kamar_format_api_row(array $row): array
{
    $item = [
        'id'            => (int) $row['id'],
        'cabang_id'     => (int) $row['cabang_id'],
        'kode_cabang'   => (string) $row['kode_cabang'],
        'nama_cabang'   => (string) $row['nama_cabang'],
        'tipe_kamar_id' => (int) $row['tipe_kamar_id'],
        'kode_tipe'     => (string) $row['kode_tipe'],
        'nama_tipe'     => (string) $row['nama_tipe'],
        'nomor_kamar'   => (string) $row['nomor_kamar'],
        'lantai'        => (int) $row['lantai'],
        'harga_bulanan' => (float) $row['harga_bulanan'],
        'status'        => (string) $row['status'],
        'catatan'       => $row['catatan'] !== null ? (string) $row['catatan'] : null,
        'updated_at'    => (string) ($row['updated_at'] ?? ''),
    ];

    if (array_key_exists('kota', $row)) {
        $item['kota'] = (string) $row['kota'];
    }
    if (array_key_exists('luas_m2', $row)) {
        $item['luas_m2'] = (float) $row['luas_m2'];
    }
    if (array_key_exists('created_at', $row)) {
        $item['created_at'] = (string) $row['created_at'];
    }

    return $item;
}

/**
 * Validasi payload pembuatan/pembaruan kamar beserta penegakan isolasi cabang Manager.
 *
 * @param array<string, mixed>      $input
 * @param array<string, mixed>      $actor
 * @param array<string, mixed>|null $existing
 * @return array{data: array<string, mixed>, errors: array<string, string>}
 */
function kamar_validate_api_payload(array $input, array $actor, ?array $existing = null, bool $isPatch = false): array
{
    $allowedStatuses = ['tersedia', 'dipesan', 'terisi', 'perbaikan'];
    $errors = [];
    $role = (string) $actor['kode_role'];
    $excludeId = $existing !== null ? (int) $existing['id'] : null;

    if (array_key_exists('cabang_id', $input) && $input['cabang_id'] !== '' && $input['cabang_id'] !== null) {
        $cabangRaw = $input['cabang_id'];
    } elseif ($isPatch && $existing !== null) {
        $cabangRaw = (int) $existing['cabang_id'];
    } elseif ($role === ROLE_MANAGER) {
        $cabangRaw = (int) $actor['cabang_id'];
    } else {
        $cabangRaw = null;
    }

    $tipeRaw = array_key_exists('tipe_kamar_id', $input)
        ? $input['tipe_kamar_id']
        : ($isPatch && $existing !== null ? (int) $existing['tipe_kamar_id'] : null);

    $nomorKamar = array_key_exists('nomor_kamar', $input)
        ? strtoupper(trim_input($input['nomor_kamar']))
        : ($isPatch && $existing !== null ? (string) $existing['nomor_kamar'] : '');

    $lantaiRaw = array_key_exists('lantai', $input)
        ? $input['lantai']
        : ($isPatch && $existing !== null ? (int) $existing['lantai'] : 1);

    $hargaRaw = array_key_exists('harga_bulanan', $input)
        ? $input['harga_bulanan']
        : ($isPatch && $existing !== null ? (float) $existing['harga_bulanan'] : null);

    $status = array_key_exists('status', $input)
        ? strtolower(trim_input($input['status']))
        : ($isPatch && $existing !== null ? (string) $existing['status'] : 'tersedia');

    $catatan = array_key_exists('catatan', $input)
        ? trim_input($input['catatan'])
        : ($isPatch && $existing !== null ? (string) ($existing['catatan'] ?? '') : '');

    if (!is_positive_int($cabangRaw)) {
        $errors['cabang_id'] = 'cabang_id wajib diisi dengan bilangan bulat positif.';
    } else {
        $targetCabangId = (int) $cabangRaw;
        // Penegakan isolasi cabang ketat: Manager mengirim cabang lain -> 403 Forbidden
        api_assert_branch_access($actor, $targetCabangId);
        if (!cabang_exists($targetCabangId)) {
            $errors['cabang_id'] = 'Cabang yang dipilih tidak ditemukan.';
        }
    }

    if (!is_positive_int($tipeRaw) || !tipe_kamar_exists((int) $tipeRaw)) {
        $errors['tipe_kamar_id'] = 'tipe_kamar_id wajib diisi dan mengacu pada tipe kamar yang valid.';
    }

    if ($nomorKamar === '') {
        $errors['nomor_kamar'] = 'Nomor kamar wajib diisi (contoh: A111).';
    } elseif (preg_match('/^[A-Z0-9\-]{2,20}$/', $nomorKamar) !== 1) {
        $errors['nomor_kamar'] = 'Nomor kamar harus 2-20 karakter (huruf kapital, angka, atau tanda hubung).';
    } elseif (!isset($errors['cabang_id']) && kamar_exists_number((int) $cabangRaw, $nomorKamar, $excludeId)) {
        $errors['nomor_kamar'] = 'Nomor kamar sudah digunakan pada cabang ini.';
    }

    if (!is_positive_int($lantaiRaw) || (int) $lantaiRaw > 20) {
        $errors['lantai'] = 'Lantai harus berupa bilangan bulat antara 1 sampai 20.';
    }

    if ($hargaRaw === null || $hargaRaw === '' || !is_numeric($hargaRaw) || (float) $hargaRaw < 100000) {
        $errors['harga_bulanan'] = 'Harga bulanan harus berupa angka minimal 100000.';
    }

    if (!in_array($status, $allowedStatuses, true)) {
        $errors['status'] = 'Status kamar harus salah satu dari: tersedia, dipesan, terisi, perbaikan.';
    }

    if (mb_strlen($catatan) > 255) {
        $errors['catatan'] = 'Catatan maksimal 255 karakter.';
    }

    return [
        'data' => [
            'cabang_id'     => is_positive_int($cabangRaw) ? (int) $cabangRaw : 0,
            'tipe_kamar_id' => is_positive_int($tipeRaw) ? (int) $tipeRaw : 0,
            'nomor_kamar'   => $nomorKamar,
            'lantai'        => is_positive_int($lantaiRaw) ? (int) $lantaiRaw : 1,
            'harga_bulanan' => is_numeric($hargaRaw) ? (float) $hargaRaw : 0.0,
            'status'        => $status,
            'catatan'       => $catatan !== '' ? $catatan : null,
        ],
        'errors' => $errors,
    ];
}

try {
    $method = api_require_method(['GET', 'POST', 'PUT', 'PATCH', 'DELETE']);
    $user = api_require_auth();
    $role = (string) $user['kode_role'];

    if ($method === 'GET') {
        if (isset($_GET['id']) && $_GET['id'] !== '') {
            $id = api_parse_positive_int($_GET['id'], 'id');
            $room = kamar_find_by_id($id);
            if ($room === null) {
                api_error('Data kamar tidak ditemukan.', 404);
            }

            if (in_array($role, [ROLE_MANAGER, ROLE_PENYEWA], true)) {
                api_assert_branch_access($user, (int) $room['cabang_id']);
            }

            api_success(kamar_format_api_row($room), 'Detail kamar berhasil dimuat.');
        }

        $requestedBranchId = api_parse_optional_positive_int($_GET['cabang_id'] ?? null, 'cabang_id');
        $branchScope = api_resolve_branch_scope($user, $requestedBranchId, true);

        $status = strtolower(trim_input($_GET['status'] ?? ''));
        $allowedStatuses = ['tersedia', 'dipesan', 'terisi', 'perbaikan'];
        if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
            api_error('Parameter status hanya menerima: tersedia, dipesan, terisi, perbaikan.', 400);
        }

        $keyword = trim_input($_GET['q'] ?? '');
        $rooms = kamar_list(
            $branchScope,
            $status !== '' ? $status : null,
            $keyword !== '' ? $keyword : null
        );
        $formatted = array_map('kamar_format_api_row', $rooms);

        api_success($formatted, 'Daftar kamar berhasil dimuat.', 200, [
            'total'        => count($formatted),
            'role'         => $role,
            'branch_scope' => $branchScope,
        ]);
    }

    if ($method === 'POST') {
        api_require_role($user, [ROLE_OWNER, ROLE_MANAGER]);
        $body = api_get_json_body();
        $validated = kamar_validate_api_payload($body, $user, null, false);

        if ($validated['errors'] !== []) {
            api_validation_error($validated['errors']);
        }

        $newId = kamar_create($validated['data']);
        $created = kamar_find_by_id($newId);

        audit_log_record(
            (int) $user['id'],
            (int) $validated['data']['cabang_id'],
            'api_tambah_kamar',
            'kamar',
            (string) $newId,
            'Menambahkan kamar ' . $validated['data']['nomor_kamar'] . ' melalui REST API',
            client_ip_address()
        );

        api_success(
            $created !== null ? kamar_format_api_row($created) : ['id' => $newId],
            'Kamar baru berhasil ditambahkan.',
            201
        );
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        api_require_role($user, [ROLE_OWNER, ROLE_MANAGER]);
        $body = api_get_json_body();
        $rawId = $_GET['id'] ?? ($body['id'] ?? null);
        $id = api_parse_positive_int($rawId, 'id');

        $existing = kamar_find_by_id($id);
        if ($existing === null) {
            api_error('Data kamar tidak ditemukan.', 404);
        }

        // Pastikan Manager hanya dapat mengubah kamar pada cabangnya sendiri
        api_assert_branch_access($user, (int) $existing['cabang_id']);

        $validated = kamar_validate_api_payload($body, $user, $existing, $method === 'PATCH');
        if ($validated['errors'] !== []) {
            api_validation_error($validated['errors']);
        }

        kamar_update($id, $validated['data']);
        $updated = kamar_find_by_id($id);

        audit_log_record(
            (int) $user['id'],
            (int) $validated['data']['cabang_id'],
            'api_ubah_kamar',
            'kamar',
            (string) $id,
            'Memperbarui kamar ' . $validated['data']['nomor_kamar'] . ' melalui REST API',
            client_ip_address()
        );

        api_success(
            $updated !== null ? kamar_format_api_row($updated) : ['id' => $id],
            'Data kamar berhasil diperbarui.'
        );
    }

    // DELETE /api/kamar.php?id={id}
    api_require_role($user, [ROLE_OWNER, ROLE_MANAGER]);
    $id = api_parse_positive_int($_GET['id'] ?? null, 'id');

    $existing = kamar_find_by_id($id);
    if ($existing === null) {
        api_error('Data kamar tidak ditemukan.', 404);
    }

    api_assert_branch_access($user, (int) $existing['cabang_id']);

    if (kamar_has_relations($id)) {
        api_error(
            'Kamar tidak dapat dihapus karena masih memiliki riwayat booking, kontrak, keluhan, atau buku tamu.',
            400
        );
    }

    kamar_delete($id);
    audit_log_record(
        (int) $user['id'],
        (int) $existing['cabang_id'],
        'api_hapus_kamar',
        'kamar',
        (string) $id,
        'Menghapus kamar ' . $existing['nomor_kamar'] . ' melalui REST API',
        client_ip_address()
    );

    api_success(['deleted_id' => $id], 'Kamar berhasil dihapus.');
} catch (Throwable $e) {
    api_handle_exception($e);
}
