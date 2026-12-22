<?php
declare(strict_types=1);

/**
 * Repository Cabang (tabel cabang) untuk KosKita.
 * Seluruh query WAJIB menggunakan PDO prepared statements.
 */

require_once dirname(__DIR__) . '/config/db.php';

if (!function_exists('cabang_list_detailed')) {
    /**
     * Mengambil daftar cabang lengkap beserta ringkasan jumlah kamar.
     *
     * @return array<int, array<string, mixed>>
     */
    function cabang_list_detailed(?int $cabangId = null, ?string $status = null, ?string $keyword = null): array
    {
        $pdo = get_db();
        $sql = "SELECT c.id, c.kode_cabang, c.nama_cabang, c.alamat, c.kota, c.telepon,
                       c.kapasitas_kamar, c.status, c.created_at, c.updated_at,
                       COUNT(k.id) AS total_kamar,
                       COALESCE(SUM(CASE WHEN k.status = 'tersedia' THEN 1 ELSE 0 END), 0) AS kamar_tersedia,
                       COALESCE(SUM(CASE WHEN k.status = 'terisi' THEN 1 ELSE 0 END), 0) AS kamar_terisi,
                       COALESCE(SUM(CASE WHEN k.status = 'dipesan' THEN 1 ELSE 0 END), 0) AS kamar_dipesan,
                       COALESCE(SUM(CASE WHEN k.status = 'perbaikan' THEN 1 ELSE 0 END), 0) AS kamar_perbaikan
                FROM cabang c
                LEFT JOIN kamar k ON k.cabang_id = c.id
                WHERE 1=1";

        $params = [];

        if ($cabangId !== null) {
            $sql .= ' AND c.id = :cabang_id';
            $params[':cabang_id'] = $cabangId;
        }

        if ($status !== null && $status !== '') {
            $sql .= ' AND c.status = :status';
            $params[':status'] = $status;
        }

        if ($keyword !== null && trim($keyword) !== '') {
            $sql .= ' AND (c.kode_cabang LIKE :kw1 OR c.nama_cabang LIKE :kw2 OR c.kota LIKE :kw3 OR c.alamat LIKE :kw4)';
            $like = '%' . trim($keyword) . '%';
            $params[':kw1'] = $like;
            $params[':kw2'] = $like;
            $params[':kw3'] = $like;
            $params[':kw4'] = $like;
        }

        $sql .= ' GROUP BY c.id, c.kode_cabang, c.nama_cabang, c.alamat, c.kota, c.telepon,
                           c.kapasitas_kamar, c.status, c.created_at, c.updated_at
                  ORDER BY c.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }
}

if (!function_exists('cabang_find_by_id')) {
    /**
     * Mengambil detail 1 cabang beserta ringkasan jumlah kamar berdasarkan ID.
     *
     * @return array<string, mixed>|null
     */
    function cabang_find_by_id(int $id): ?array
    {
        $rows = cabang_list_detailed($id, null, null);
        return $rows[0] ?? null;
    }
}

if (!function_exists('cabang_exists_kode')) {
    /**
     * Mengecek keunikan kode_cabang.
     */
    function cabang_exists_kode(string $kodeCabang, ?int $excludeId = null): bool
    {
        $pdo = get_db();
        $sql = 'SELECT 1 FROM cabang WHERE kode_cabang = :kode_cabang';
        $params = [
            ':kode_cabang' => strtoupper(trim($kodeCabang)),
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

if (!function_exists('cabang_create')) {
    /**
     * Menambahkan cabang baru dan mengembalikan ID cabang.
     *
     * @param array{
     *     kode_cabang: string,
     *     nama_cabang: string,
     *     alamat: string,
     *     kota: string,
     *     telepon: ?string,
     *     kapasitas_kamar: int,
     *     status: string
     * } $data
     */
    function cabang_create(array $data): int
    {
        $pdo = get_db();
        $sql = 'INSERT INTO cabang (kode_cabang, nama_cabang, alamat, kota, telepon, kapasitas_kamar, status)
                VALUES (:kode_cabang, :nama_cabang, :alamat, :kota, :telepon, :kapasitas_kamar, :status)';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':kode_cabang'     => strtoupper(trim($data['kode_cabang'])),
            ':nama_cabang'     => trim($data['nama_cabang']),
            ':alamat'          => trim($data['alamat']),
            ':kota'            => trim($data['kota']),
            ':telepon'         => $data['telepon'] !== null && trim($data['telepon']) !== '' ? trim($data['telepon']) : null,
            ':kapasitas_kamar' => $data['kapasitas_kamar'],
            ':status'          => $data['status'],
        ]);

        return (int) $pdo->lastInsertId();
    }
}

if (!function_exists('cabang_update')) {
    /**
     * Memperbarui data cabang berdasarkan ID.
     *
     * @param array{
     *     kode_cabang: string,
     *     nama_cabang: string,
     *     alamat: string,
     *     kota: string,
     *     telepon: ?string,
     *     kapasitas_kamar: int,
     *     status: string
     * } $data
     */
    function cabang_update(int $id, array $data): bool
    {
        $pdo = get_db();
        $sql = 'UPDATE cabang
                SET kode_cabang = :kode_cabang,
                    nama_cabang = :nama_cabang,
                    alamat = :alamat,
                    kota = :kota,
                    telepon = :telepon,
                    kapasitas_kamar = :kapasitas_kamar,
                    status = :status
                WHERE id = :id';

        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':kode_cabang'     => strtoupper(trim($data['kode_cabang'])),
            ':nama_cabang'     => trim($data['nama_cabang']),
            ':alamat'          => trim($data['alamat']),
            ':kota'            => trim($data['kota']),
            ':telepon'         => $data['telepon'] !== null && trim($data['telepon']) !== '' ? trim($data['telepon']) : null,
            ':kapasitas_kamar' => $data['kapasitas_kamar'],
            ':status'          => $data['status'],
            ':id'              => $id,
        ]);
    }
}

if (!function_exists('cabang_has_relations')) {
    /**
     * Mengecek apakah cabang masih memiliki data terkait di tabel lain sebelum dihapus.
     */
    function cabang_has_relations(int $id): bool
    {
        $pdo = get_db();
        $tables = [
            'kamar',
            'users',
            'booking',
            'kontrak_sewa',
            'tagihan',
            'pembayaran',
            'keluhan_perbaikan',
            'buku_tamu',
            'pengeluaran_operasional',
        ];

        foreach ($tables as $table) {
            $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE cabang_id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('cabang_delete')) {
    function cabang_delete(int $id): bool
    {
        $pdo = get_db();
        $stmt = $pdo->prepare('DELETE FROM cabang WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }
}
