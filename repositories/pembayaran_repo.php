<?php
declare(strict_types=1);

/**
 * Repository Tagihan & Pembayaran Bukti Bayar (KosKita).
 * Seluruh query menggunakan PDO prepared statements & transaksi atomik.
 */

require_once dirname(__DIR__) . '/config/db.php';

if (!function_exists('tagihan_list_for_actor')) {
    /**
     * Daftar tagihan sesuai RBAC & isolasi cabang.
     *
     * @param array<string, mixed> $user
     * @return array<int, array<string, mixed>>
     */
    function tagihan_list_for_actor(array $user, ?int $branchScope = null): array
    {
        $pdo = get_db();
        $role = (string) ($user['kode_role'] ?? '');

        $sql = 'SELECT t.id, t.nomor_tagihan, t.kontrak_id, t.cabang_id, t.penyewa_id,
                       t.periode_bulan, t.nominal_sewa, t.biaya_tambahan, t.denda,
                       t.total_tagihan, t.jatuh_tempo, t.status,
                       c.kode_cabang, c.nama_cabang,
                       u.nama_lengkap AS penyewa_nama, u.email AS penyewa_email,
                       k.nomor_kamar
                FROM tagihan t
                INNER JOIN kontrak_sewa ks ON ks.id = t.kontrak_id
                INNER JOIN kamar k ON k.id = ks.kamar_id
                INNER JOIN cabang c ON c.id = t.cabang_id
                INNER JOIN users u ON u.id = t.penyewa_id
                WHERE 1=1';

        $params = [];

        if ($role === 'owner') {
            if ($branchScope !== null) {
                $sql .= ' AND t.cabang_id = :cabang_id';
                $params[':cabang_id'] = $branchScope;
            }
        } elseif ($role === 'manager') {
            $sql .= ' AND t.cabang_id = :cabang_id';
            $params[':cabang_id'] = (int) $user['cabang_id'];
        } else {
            $sql .= ' AND t.penyewa_id = :penyewa_id';
            $params[':penyewa_id'] = (int) $user['id'];
        }

        $sql .= ' ORDER BY t.jatuh_tempo DESC, t.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}

if (!function_exists('tagihan_find_by_id')) {
    /**
     * @return array<string, mixed>|null
     */
    function tagihan_find_by_id(int $id): ?array
    {
        $pdo = get_db();
        $sql = 'SELECT t.*, c.nama_cabang, u.nama_lengkap AS penyewa_nama
                FROM tagihan t
                INNER JOIN cabang c ON c.id = t.cabang_id
                INNER JOIN users u ON u.id = t.penyewa_id
                WHERE t.id = :id
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('pembayaran_list_for_actor')) {
    /**
     * Daftar pembayaran & bukti bayar sesuai RBAC & isolasi cabang.
     *
     * @param array<string, mixed> $user
     * @return array<int, array<string, mixed>>
     */
    function pembayaran_list_for_actor(array $user, ?int $branchScope = null): array
    {
        $pdo = get_db();
        $role = (string) ($user['kode_role'] ?? '');

        $sql = 'SELECT p.id, p.tagihan_id, p.cabang_id, p.penyewa_id,
                       p.metode_bayar, p.nominal_bayar, p.tanggal_bayar,
                       p.bukti_file, p.bukti_mime, p.bukti_size,
                       p.status_verifikasi, p.catatan_verifikasi, p.diverifikasi_pada, p.created_at,
                       t.nomor_tagihan, t.periode_bulan, t.total_tagihan,
                       c.kode_cabang, c.nama_cabang,
                       u.nama_lengkap AS penyewa_nama,
                       v.nama_lengkap AS verifikator_nama
                FROM pembayaran p
                INNER JOIN tagihan t ON t.id = p.tagihan_id
                INNER JOIN cabang c ON c.id = p.cabang_id
                INNER JOIN users u ON u.id = p.penyewa_id
                LEFT JOIN users v ON v.id = p.diverifikasi_oleh
                WHERE 1=1';

        $params = [];

        if ($role === 'owner') {
            if ($branchScope !== null) {
                $sql .= ' AND p.cabang_id = :cabang_id';
                $params[':cabang_id'] = $branchScope;
            }
        } elseif ($role === 'manager') {
            $sql .= ' AND p.cabang_id = :cabang_id';
            $params[':cabang_id'] = (int) $user['cabang_id'];
        } else {
            $sql .= ' AND p.penyewa_id = :penyewa_id';
            $params[':penyewa_id'] = (int) $user['id'];
        }

        $sql .= ' ORDER BY p.created_at DESC, p.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}

if (!function_exists('pembayaran_find_by_id')) {
    /**
     * @return array<string, mixed>|null
     */
    function pembayaran_find_by_id(int $id): ?array
    {
        $pdo = get_db();
        $sql = 'SELECT p.*, t.nomor_tagihan, c.nama_cabang
                FROM pembayaran p
                INNER JOIN tagihan t ON t.id = p.tagihan_id
                INNER JOIN cabang c ON c.id = p.cabang_id
                WHERE p.id = :id
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('pembayaran_create')) {
    /**
     * Menyimpan catatan pembayaran beserta metadata bukti bayar secara atomik,
     * serta memperbarui status tagihan menjadi menunggu_verifikasi.
     *
     * @param array{
     *     tagihan_id: int,
     *     cabang_id: int,
     *     penyewa_id: int,
     *     metode_bayar: string,
     *     nominal_bayar: float,
     *     tanggal_bayar: string,
     *     bukti_file: string,
     *     bukti_mime: string,
     *     bukti_size: int
     * } $data
     */
    function pembayaran_create(array $data): int
    {
        $pdo = get_db();

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO pembayaran
                    (tagihan_id, cabang_id, penyewa_id, metode_bayar, nominal_bayar, tanggal_bayar,
                     bukti_file, bukti_mime, bukti_size, status_verifikasi)
                 VALUES
                    (:tagihan_id, :cabang_id, :penyewa_id, :metode_bayar, :nominal_bayar, :tanggal_bayar,
                     :bukti_file, :bukti_mime, :bukti_size, :status_verifikasi)'
            );
            $stmt->execute([
                ':tagihan_id'        => $data['tagihan_id'],
                ':cabang_id'         => $data['cabang_id'],
                ':penyewa_id'        => $data['penyewa_id'],
                ':metode_bayar'      => $data['metode_bayar'],
                ':nominal_bayar'     => $data['nominal_bayar'],
                ':tanggal_bayar'     => $data['tanggal_bayar'],
                ':bukti_file'        => $data['bukti_file'],
                ':bukti_mime'        => $data['bukti_mime'],
                ':bukti_size'        => $data['bukti_size'],
                ':status_verifikasi' => 'menunggu',
            ]);

            $pembayaranId = (int) $pdo->lastInsertId();

            $updTagihan = $pdo->prepare(
                "UPDATE tagihan SET status = 'menunggu_verifikasi' WHERE id = :id"
            );
            $updTagihan->execute([':id' => $data['tagihan_id']]);

            $pdo->commit();
            return $pembayaranId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

if (!function_exists('pembayaran_verify')) {
    /**
     * Memverifikasi pembayaran (valid/ditolak) dan menyinkronkan status tagihan.
     */
    function pembayaran_verify(
        int $pembayaranId,
        string $statusVerifikasi,
        ?string $catatan,
        int $verifikatorId
    ): bool {
        $pdo = get_db();

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT id, tagihan_id FROM pembayaran WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $pembayaranId]);
            $row = $stmt->fetch();

            if (!is_array($row)) {
                $pdo->rollBack();
                return false;
            }

            $updPay = $pdo->prepare(
                'UPDATE pembayaran
                 SET status_verifikasi = :status,
                     catatan_verifikasi = :catatan,
                     diverifikasi_oleh = :verifikator_id,
                     diverifikasi_pada = NOW()
                 WHERE id = :id'
            );
            $updPay->execute([
                ':status'         => $statusVerifikasi,
                ':catatan'        => ($catatan !== null && trim($catatan) !== '') ? trim($catatan) : null,
                ':verifikator_id' => $verifikatorId,
                ':id'             => $pembayaranId,
            ]);

            $tagihanStatus = ($statusVerifikasi === 'valid') ? 'lunas' : 'belum_bayar';
            $updTagihan = $pdo->prepare('UPDATE tagihan SET status = :status WHERE id = :tagihan_id');
            $updTagihan->execute([
                ':status'     => $tagihanStatus,
                ':tagihan_id' => (int) $row['tagihan_id'],
            ]);

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
