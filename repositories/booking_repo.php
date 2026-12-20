<?php
declare(strict_types=1);

/**
 * Repository Booking Kamar (KosKita).
 * Mendukung alur End-to-End pengajuan booking oleh Calon Penyewa/Penyewa
 * dan verifikasi status oleh Owner/Manager (dengan isolasi cabang).
 */

require_once dirname(__DIR__) . '/config/db.php';

if (!function_exists('booking_list_for_actor')) {
    /**
     * Mengambil daftar booking sesuai RBAC:
     * - Owner: semua cabang atau cabang terfilter.
     * - Manager: hanya cabang miliknya.
     * - Penyewa / Calon Penyewa: hanya booking milik user tersebut.
     *
     * @param array<string, mixed> $user
     * @return array<int, array<string, mixed>>
     */
    function booking_list_for_actor(array $user, ?int $branchScope = null): array
    {
        $pdo = get_db();
        $role = (string) ($user['kode_role'] ?? '');

        $sql = 'SELECT b.id, b.kode_booking, b.user_id, b.cabang_id, b.kamar_id,
                       b.tanggal_rencana_masuk, b.durasi_bulan, b.catatan, b.status,
                       b.diproses_oleh, b.diproses_pada, b.created_at,
                       u.nama_lengkap AS pemesan_nama, u.email AS pemesan_email,
                       c.kode_cabang, c.nama_cabang,
                       k.nomor_kamar, k.harga_bulanan,
                       p.nama_lengkap AS pemroses_nama
                FROM booking b
                INNER JOIN users u ON u.id = b.user_id
                INNER JOIN cabang c ON c.id = b.cabang_id
                INNER JOIN kamar k ON k.id = b.kamar_id
                LEFT JOIN users p ON p.id = b.diproses_oleh
                WHERE 1=1';

        $params = [];

        if ($role === 'owner') {
            if ($branchScope !== null) {
                $sql .= ' AND b.cabang_id = :cabang_id';
                $params[':cabang_id'] = $branchScope;
            }
        } elseif ($role === 'manager') {
            $sql .= ' AND b.cabang_id = :cabang_id';
            $params[':cabang_id'] = (int) $user['cabang_id'];
        } else {
            $sql .= ' AND b.user_id = :user_id';
            $params[':user_id'] = (int) $user['id'];
        }

        $sql .= ' ORDER BY b.created_at DESC, b.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}

if (!function_exists('booking_find_by_id')) {
    /**
     * @return array<string, mixed>|null
     */
    function booking_find_by_id(int $id): ?array
    {
        $pdo = get_db();
        $sql = 'SELECT b.*, c.nama_cabang, k.nomor_kamar, k.status AS kamar_status
                FROM booking b
                INNER JOIN cabang c ON c.id = b.cabang_id
                INNER JOIN kamar k ON k.id = b.kamar_id
                WHERE b.id = :id
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('booking_create')) {
    /**
     * Membuat pengajuan booking secara atomik (memastikan kamar masih tersedia).
     *
     * @return array{ok: bool, id?: int, kode_booking?: string, message: string}
     */
    function booking_create(
        int $userId,
        int $kamarId,
        string $tanggalRencanaMasuk,
        int $durasiBulan,
        ?string $catatan
    ): array {
        $pdo = get_db();

        try {
            $pdo->beginTransaction();

            $lockStmt = $pdo->prepare(
                'SELECT id, cabang_id, nomor_kamar, status FROM kamar WHERE id = :id FOR UPDATE'
            );
            $lockStmt->execute([':id' => $kamarId]);
            $kamar = $lockStmt->fetch();

            if (!is_array($kamar)) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Kamar yang dipilih tidak ditemukan.'];
            }

            if ((string) $kamar['status'] !== 'tersedia') {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Kamar ' . $kamar['nomor_kamar'] . ' sedang tidak tersedia untuk booking.'];
            }

            $kodeBooking = 'BKG-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $insertStmt = $pdo->prepare(
                'INSERT INTO booking (kode_booking, user_id, cabang_id, kamar_id, tanggal_rencana_masuk, durasi_bulan, catatan, status)
                 VALUES (:kode, :user_id, :cabang_id, :kamar_id, :tgl_masuk, :durasi, :catatan, :status)'
            );
            $insertStmt->execute([
                ':kode'      => $kodeBooking,
                ':user_id'   => $userId,
                ':cabang_id' => (int) $kamar['cabang_id'],
                ':kamar_id'  => $kamarId,
                ':tgl_masuk' => $tanggalRencanaMasuk,
                ':durasi'    => $durasiBulan,
                ':catatan'   => ($catatan !== null && trim($catatan) !== '') ? trim($catatan) : null,
                ':status'    => 'menunggu',
            ]);

            $bookingId = (int) $pdo->lastInsertId();

            $updateKamar = $pdo->prepare("UPDATE kamar SET status = 'dipesan' WHERE id = :id");
            $updateKamar->execute([':id' => $kamarId]);

            $pdo->commit();

            return [
                'ok'           => true,
                'id'           => $bookingId,
                'kode_booking' => $kodeBooking,
                'cabang_id'    => (int) $kamar['cabang_id'],
                'message'      => 'Booking ' . $kodeBooking . ' berhasil diajukan.',
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

if (!function_exists('booking_update_status')) {
    /**
     * Memperbarui status booking beserta sinkronisasi status kamar terkait secara atomik.
     */
    function booking_update_status(int $bookingId, string $newStatus, int $processorId): bool
    {
        $pdo = get_db();

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT id, kamar_id, status FROM booking WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $bookingId]);
            $booking = $stmt->fetch();

            if (!is_array($booking)) {
                $pdo->rollBack();
                return false;
            }

            $updBooking = $pdo->prepare(
                'UPDATE booking
                 SET status = :status, diproses_oleh = :processor_id, diproses_pada = NOW()
                 WHERE id = :id'
            );
            $updBooking->execute([
                ':status'       => $newStatus,
                ':processor_id' => $processorId,
                ':id'           => $bookingId,
            ]);

            $kamarStatus = match ($newStatus) {
                'ditolak', 'dibatalkan' => 'tersedia',
                'selesai'               => 'terisi',
                default                 => 'dipesan',
            };

            $updKamar = $pdo->prepare('UPDATE kamar SET status = :status WHERE id = :kamar_id');
            $updKamar->execute([
                ':status'   => $kamarStatus,
                ':kamar_id' => (int) $booking['kamar_id'],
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
