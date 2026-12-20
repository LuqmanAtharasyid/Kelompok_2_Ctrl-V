<?php
declare(strict_types=1);

/**
 * Repository Kamar & Tipe Kamar (KosKita).
 * Seluruh query menggunakan PDO prepared statements.
 */

require_once dirname(__DIR__) . '/config/db.php';

if (!function_exists('tipe_kamar_list_all')) {
    /**
     * @return array<int, array<string, mixed>>
     */
    function tipe_kamar_list_all(): array
    {
        $pdo = get_db();
        $stmt = $pdo->prepare(
            'SELECT id, kode_tipe, nama_tipe, luas_m2, harga_bulanan, deposit_standar, deskripsi
             FROM tipe_kamar
             ORDER BY harga_bulanan ASC'
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }
}

if (!function_exists('tipe_kamar_exists')) {
    function tipe_kamar_exists(int $tipeId): bool
    {
        $pdo = get_db();
        $stmt = $pdo->prepare('SELECT 1 FROM tipe_kamar WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $tipeId]);
        return $stmt->fetchColumn() !== false;
    }
}

if (!function_exists('kamar_list')) {
    /**
     * Daftar kamar dengan filter opsional cabang, status, dan kata kunci pencarian.
     *
     * @return array<int, array<string, mixed>>
     */
    function kamar_list(?int $cabangId = null, ?string $status = null, ?string $keyword = null): array
    {
        $pdo = get_db();
        $sql = 'SELECT k.id, k.cabang_id, k.tipe_kamar_id, k.nomor_kamar, k.lantai,
                       k.harga_bulanan, k.status, k.catatan, k.updated_at,
                       c.kode_cabang, c.nama_cabang, c.kota,
                       t.kode_tipe, t.nama_tipe, t.luas_m2
                FROM kamar k
                INNER JOIN cabang c ON c.id = k.cabang_id
                INNER JOIN tipe_kamar t ON t.id = k.tipe_kamar_id
                WHERE 1=1';

        $params = [];

        if ($cabangId !== null) {
            $sql .= ' AND k.cabang_id = :cabang_id';
            $params[':cabang_id'] = $cabangId;
        }

        if ($status !== null && $status !== '') {
            $sql .= ' AND k.status = :status';
            $params[':status'] = $status;
        }

        if ($keyword !== null && trim($keyword) !== '') {
            $sql .= ' AND (k.nomor_kamar LIKE :kw1 OR k.catatan LIKE :kw2 OR t.nama_tipe LIKE :kw3 OR c.nama_cabang LIKE :kw4)';
            $like = '%' . trim($keyword) . '%';
            $params[':kw1'] = $like;
            $params[':kw2'] = $like;
            $params[':kw3'] = $like;
            $params[':kw4'] = $like;
        }

        $sql .= ' ORDER BY k.cabang_id ASC, k.lantai ASC, k.nomor_kamar ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}

if (!function_exists('kamar_find_by_id')) {
    /**
     * @return array<string, mixed>|null
     */
    function kamar_find_by_id(int $id): ?array
    {
        $pdo = get_db();
        $sql = 'SELECT k.id, k.cabang_id, k.tipe_kamar_id, k.nomor_kamar, k.lantai,
                       k.harga_bulanan, k.status, k.catatan, k.created_at, k.updated_at,
                       c.kode_cabang, c.nama_cabang,
                       t.kode_tipe, t.nama_tipe
                FROM kamar k
                INNER JOIN cabang c ON c.id = k.cabang_id
                INNER JOIN tipe_kamar t ON t.id = k.tipe_kamar_id
                WHERE k.id = :id
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('kamar_exists_number')) {
    /**
     * Mengecek keunikan nomor kamar di dalam satu cabang.
     */
    function kamar_exists_number(int $cabangId, string $nomorKamar, ?int $excludeId = null): bool
    {
        $pdo = get_db();
        $sql = 'SELECT 1 FROM kamar WHERE cabang_id = :cabang_id AND nomor_kamar = :nomor_kamar';
        $params = [
            ':cabang_id'   => $cabangId,
            ':nomor_kamar' => strtoupper(trim($nomorKamar)),
        ];

        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }

        $sql .= ' LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }
}

if (!function_exists('kamar_create')) {
    /**
     * Menambahkan kamar baru dan mengembalikan ID kamar.
     *
     * @param array{cabang_id: int, tipe_kamar_id: int, nomor_kamar: string, lantai: int, harga_bulanan: float, status: string, catatan: ?string} $data
     */
    function kamar_create(array $data): int
    {
        $pdo = get_db();
        $sql = 'INSERT INTO kamar (cabang_id, tipe_kamar_id, nomor_kamar, lantai, harga_bulanan, status, catatan)
                VALUES (:cabang_id, :tipe_kamar_id, :nomor_kamar, :lantai, :harga_bulanan, :status, :catatan)';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':cabang_id'     => $data['cabang_id'],
            ':tipe_kamar_id' => $data['tipe_kamar_id'],
            ':nomor_kamar'   => strtoupper(trim($data['nomor_kamar'])),
            ':lantai'        => $data['lantai'],
            ':harga_bulanan' => $data['harga_bulanan'],
            ':status'        => $data['status'],
            ':catatan'       => $data['catatan'],
        ]);

        return (int) $pdo->lastInsertId();
    }
}

if (!function_exists('kamar_update')) {
    /**
     * Memperbarui data kamar yang ada.
     *
     * @param array{cabang_id: int, tipe_kamar_id: int, nomor_kamar: string, lantai: int, harga_bulanan: float, status: string, catatan: ?string} $data
     */
    function kamar_update(int $id, array $data): bool
    {
        $pdo = get_db();
        $sql = 'UPDATE kamar
                SET cabang_id = :cabang_id,
                    tipe_kamar_id = :tipe_kamar_id,
                    nomor_kamar = :nomor_kamar,
                    lantai = :lantai,
                    harga_bulanan = :harga_bulanan,
                    status = :status,
                    catatan = :catatan
                WHERE id = :id';

        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':cabang_id'     => $data['cabang_id'],
            ':tipe_kamar_id' => $data['tipe_kamar_id'],
            ':nomor_kamar'   => strtoupper(trim($data['nomor_kamar'])),
            ':lantai'        => $data['lantai'],
            ':harga_bulanan' => $data['harga_bulanan'],
            ':status'        => $data['status'],
            ':catatan'       => $data['catatan'],
            ':id'            => $id,
        ]);
    }
}

if (!function_exists('kamar_has_relations')) {
    /**
     * Mengecek apakah kamar masih dirujuk oleh booking, kontrak_sewa, keluhan_perbaikan, atau buku_tamu.
     */
    function kamar_has_relations(int $id): bool
    {
        $pdo = get_db();
        $tables = ['booking', 'kontrak_sewa', 'keluhan_perbaikan', 'buku_tamu'];
        foreach ($tables as $table) {
            $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE kamar_id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('kamar_delete')) {
    function kamar_delete(int $id): bool
    {
        $pdo = get_db();
        $stmt = $pdo->prepare('DELETE FROM kamar WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }
}
