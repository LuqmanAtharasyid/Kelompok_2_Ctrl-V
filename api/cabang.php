<?php
declare(strict_types=1);

/**
 * REST API JSON Cabang KosKita (/api/cabang.php)
 *
 * Autentikasi: Bearer token (api_tokens SHA-256) atau sesi web aktif.
 * Otorisasi & Isolasi Cabang:
 * - GET    /api/cabang.php          : Owner (semua cabang), Manager/Penyewa (hanya cabangnya), Calon Penyewa (katalog aktif)
 * - GET    /api/cabang.php?id={id}  : Detail cabang (Manager/Penyewa ditolak 403 bila mengakses cabang lain)
 * - POST   /api/cabang.php          : Tambah cabang baru (KHUSUS Owner; peran lain -> 403)
 * - PUT    /api/cabang.php?id={id}  : Perbarui seluruh data cabang (KHUSUS Owner)
 * - PATCH  /api/cabang.php?id={id}  : Perbarui sebagian data cabang (KHUSUS Owner)
 * - DELETE /api/cabang.php?id={id}  : Hapus cabang tanpa relasi (KHUSUS Owner)
 */

require_once dirname(__DIR__) . '/includes/api_helpers.php';
require_once dirname(__DIR__) . '/repositories/cabang_repo.php';

api_register_error_handlers();

/**
 * Menormalkan tipe data baris cabang untuk output JSON konsisten.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function cabang_format_api_row(array $row): array
{
    return [
        'id'              => (int) $row['id'],
        'kode_cabang'     => (string) $row['kode_cabang'],
        'nama_cabang'     => (string) $row['nama_cabang'],
        'alamat'          => (string) $row['alamat'],
        'kota'            => (string) $row['kota'],
        'telepon'         => $row['telepon'] !== null ? (string) $row['telepon'] : null,
        'kapasitas_kamar' => (int) $row['kapasitas_kamar'],
        'status'          => (string) $row['status'],
        'statistik_kamar' => [
            'total'     => (int) ($row['total_kamar'] ?? 0),
            'tersedia'  => (int) ($row['kamar_tersedia'] ?? 0),
            'terisi'    => (int) ($row['kamar_terisi'] ?? 0),
            'dipesan'   => (int) ($row['kamar_dipesan'] ?? 0),
            'perbaikan' => (int) ($row['kamar_perbaikan'] ?? 0),
        ],
        'created_at'      => (string) ($row['created_at'] ?? ''),
        'updated_at'      => (string) ($row['updated_at'] ?? ''),
    ];
}

/**
 * Validasi payload pembuatan/pembaruan cabang.
 *
 * @param array<string, mixed>      $input
 * @param array<string, mixed>|null $existing
 * @return array{data: array<string, mixed>, errors: array<string, string>}
 */
function cabang_validate_api_payload(array $input, ?array $existing = null, bool $isPatch = false): array
{
    $allowedStatuses = ['aktif', 'nonaktif'];
    $errors = [];

    $kodeCabang = array_key_exists('kode_cabang', $input)
        ? strtoupper(trim_input($input['kode_cabang']))
        : ($isPatch && $existing !== null ? (string) $existing['kode_cabang'] : '');

    $namaCabang = array_key_exists('nama_cabang', $input)
        ? trim_input($input['nama_cabang'])
        : ($isPatch && $existing !== null ? (string) $existing['nama_cabang'] : '');

    $alamat = array_key_exists('alamat', $input)
        ? trim_input($input['alamat'])
        : ($isPatch && $existing !== null ? (string) $existing['alamat'] : '');

    $kota = array_key_exists('kota', $input)
        ? trim_input($input['kota'])
        : ($isPatch && $existing !== null ? (string) $existing['kota'] : '');

    $telepon = array_key_exists('telepon', $input)
        ? trim_input($input['telepon'])
        : ($isPatch && $existing !== null ? (string) ($existing['telepon'] ?? '') : '');

    $kapasitasRaw = array_key_exists('kapasitas_kamar', $input)
        ? $input['kapasitas_kamar']
        : ($isPatch && $existing !== null ? (int) $existing['kapasitas_kamar'] : 25);

    $status = array_key_exists('status', $input)
        ? strtolower(trim_input($input['status']))
        : ($isPatch && $existing !== null ? (string) $existing['status'] : 'aktif');

    $excludeId = $existing !== null ? (int) $existing['id'] : null;

    if ($kodeCabang === '') {
        $errors['kode_cabang'] = 'Kode cabang wajib diisi (contoh: CBG-BDG).';
    } elseif (preg_match('/^[A-Z0-9\-]{3,20}$/', $kodeCabang) !== 1) {
        $errors['kode_cabang'] = 'Kode cabang harus 3-20 karakter (huruf kapital, angka, atau tanda hubung).';
    } elseif (cabang_exists_kode($kodeCabang, $excludeId)) {
        $errors['kode_cabang'] = 'Kode cabang sudah digunakan oleh cabang lain.';
    }

    if ($namaCabang === '') {
        $errors['nama_cabang'] = 'Nama cabang wajib diisi.';
    } elseif (mb_strlen($namaCabang) < 3 || mb_strlen($namaCabang) > 100) {
        $errors['nama_cabang'] = 'Nama cabang harus antara 3 hingga 100 karakter.';
    }

    if ($alamat === '') {
        $errors['alamat'] = 'Alamat cabang wajib diisi.';
    } elseif (mb_strlen($alamat) < 5 || mb_strlen($alamat) > 500) {
        $errors['alamat'] = 'Alamat cabang harus antara 5 hingga 500 karakter.';
    }

    if ($kota === '') {
        $errors['kota'] = 'Kota wajib diisi.';
    } elseif (mb_strlen($kota) < 2 || mb_strlen($kota) > 64) {
        $errors['kota'] = 'Kota harus antara 2 hingga 64 karakter.';
    }

    if ($telepon !== '' && preg_match('/^[0-9+\-\s()]{6,30}$/', $telepon) !== 1) {
        $errors['telepon'] = 'Nomor telepon tidak valid (6-30 karakter).';
    }

    if (!is_positive_int($kapasitasRaw) || (int) $kapasitasRaw > 500) {
        $errors['kapasitas_kamar'] = 'Kapasitas kamar harus berupa bilangan bulat antara 1 sampai 500.';
    }

    if (!in_array($status, $allowedStatuses, true)) {
        $errors['status'] = 'Status cabang hanya boleh bernilai "aktif" atau "nonaktif".';
    }

    return [
        'data' => [
            'kode_cabang'     => $kodeCabang,
            'nama_cabang'     => $namaCabang,
            'alamat'          => $alamat,
            'kota'            => $kota,
            'telepon'         => $telepon !== '' ? $telepon : null,
            'kapasitas_kamar' => is_positive_int($kapasitasRaw) ? (int) $kapasitasRaw : 25,
            'status'          => $status,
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

            // Tegakkan isolasi cabang sebelum membaca detail agar tidak terjadi enumerasi lintas cabang
            if (in_array($role, [ROLE_MANAGER, ROLE_PENYEWA], true)) {
                api_assert_branch_access($user, $id);
            }

            $cabang = cabang_find_by_id($id);
            if ($cabang === null) {
                api_error('Data cabang tidak ditemukan.', 404);
            }

            if ($role === ROLE_CALON_PENYEWA && (string) $cabang['status'] !== 'aktif') {
                api_error('Data cabang tidak ditemukan.', 404);
            }

            api_success(cabang_format_api_row($cabang), 'Detail cabang berhasil dimuat.');
        }

        $requestedBranchId = api_parse_optional_positive_int($_GET['cabang_id'] ?? null, 'cabang_id');
        $branchScope = api_resolve_branch_scope($user, $requestedBranchId, true);

        $status = trim_input($_GET['status'] ?? '');
        if ($status !== '' && !in_array($status, ['aktif', 'nonaktif'], true)) {
            api_error('Parameter status hanya menerima "aktif" atau "nonaktif".', 400);
        }
        if ($role === ROLE_CALON_PENYEWA) {
            $status = 'aktif';
        }

        $keyword = trim_input($_GET['q'] ?? '');
        $rows = cabang_list_detailed(
            $branchScope,
            $status !== '' ? $status : null,
            $keyword !== '' ? $keyword : null
        );
        $formatted = array_map('cabang_format_api_row', $rows);

        api_success($formatted, 'Daftar cabang berhasil dimuat.', 200, [
            'total'        => count($formatted),
            'role'         => $role,
            'branch_scope' => $branchScope,
        ]);
    }

    if ($method === 'POST') {
        api_require_role($user, [ROLE_OWNER]);
        $body = api_get_json_body();
        $validated = cabang_validate_api_payload($body, null, false);

        if ($validated['errors'] !== []) {
            api_validation_error($validated['errors']);
        }

        $newId = cabang_create($validated['data']);
        $created = cabang_find_by_id($newId);

        audit_log_record(
            (int) $user['id'],
            $newId,
            'api_tambah_cabang',
            'cabang',
            (string) $newId,
            'Menambahkan cabang ' . $validated['data']['kode_cabang'] . ' melalui REST API',
            client_ip_address()
        );

        api_success(
            $created !== null ? cabang_format_api_row($created) : ['id' => $newId],
            'Cabang baru berhasil ditambahkan.',
            201
        );
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        api_require_role($user, [ROLE_OWNER]);
        $body = api_get_json_body();
        $rawId = $_GET['id'] ?? ($body['id'] ?? null);
        $id = api_parse_positive_int($rawId, 'id');

        $existing = cabang_find_by_id($id);
        if ($existing === null) {
            api_error('Data cabang tidak ditemukan.', 404);
        }

        $validated = cabang_validate_api_payload($body, $existing, $method === 'PATCH');
        if ($validated['errors'] !== []) {
            api_validation_error($validated['errors']);
        }

        cabang_update($id, $validated['data']);
        $updated = cabang_find_by_id($id);

        audit_log_record(
            (int) $user['id'],
            $id,
            'api_ubah_cabang',
            'cabang',
            (string) $id,
            'Memperbarui cabang ' . $validated['data']['kode_cabang'] . ' melalui REST API',
            client_ip_address()
        );

        api_success(
            $updated !== null ? cabang_format_api_row($updated) : ['id' => $id],
            'Data cabang berhasil diperbarui.'
        );
    }

    // DELETE /api/cabang.php?id={id}
    api_require_role($user, [ROLE_OWNER]);
    $id = api_parse_positive_int($_GET['id'] ?? null, 'id');

    $existing = cabang_find_by_id($id);
    if ($existing === null) {
        api_error('Data cabang tidak ditemukan.', 404);
    }

    if (cabang_has_relations($id)) {
        api_error(
            'Cabang tidak dapat dihapus karena masih memiliki data kamar, pengguna, atau transaksi terkait.',
            400
        );
    }

    cabang_delete($id);
    audit_log_record(
        (int) $user['id'],
        null,
        'api_hapus_cabang',
        'cabang',
        (string) $id,
        'Menghapus cabang ' . $existing['kode_cabang'] . ' melalui REST API',
        client_ip_address()
    );

    api_success(['deleted_id' => $id], 'Cabang berhasil dihapus.');
} catch (Throwable $e) {
    api_handle_exception($e);
}
