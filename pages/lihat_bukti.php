<?php
declare(strict_types=1);

/**
 * Penampil file bukti pembayaran terproteksi RBAC & Isolasi Cabang.
 * Mencegah akses lintas cabang/pengguna lain serta path traversal.
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/repositories/pembayaran_repo.php';

$user = require_role([ROLE_OWNER, ROLE_MANAGER, ROLE_PENYEWA]);

$rawId = $_GET['id'] ?? '';
if (!is_positive_int($rawId)) {
    render_http_error(400, 'ID Tidak Valid', 'Parameter id pembayaran tidak valid.');
}

$pay = pembayaran_find_by_id((int) $rawId);
if ($pay === null || empty($pay['bukti_file'])) {
    render_http_error(404, 'Bukti Tidak Ditemukan', 'File bukti pembayaran tidak ditemukan.');
}

// Tegakkan RBAC & isolasi cabang
assert_owner_manager_or_self($user, (int) $pay['penyewa_id'], (int) $pay['cabang_id']);

$storedName = (string) $pay['bukti_file'];
$safeName = basename($storedName);
if ($safeName !== $storedName) {
    render_http_error(400, 'Nama Berkas Tidak Valid', 'Nama file bukti pembayaran tidak valid.');
}

$fullPath = UPLOAD_BUKTI_DIR . DIRECTORY_SEPARATOR . $safeName;
if (!is_file($fullPath) || !is_readable($fullPath)) {
    render_http_error(404, 'Berkas Tidak Tersedia', 'Berkas bukti pembayaran tidak ditemukan di penyimpanan server.');
}

$mime = (string) ($pay['bukti_mime'] ?? '');
if (!array_key_exists($mime, UPLOAD_ALLOWED_MIMES)) {
    render_http_error(403, 'Tipe Berkas Tidak Diizinkan', 'Tipe MIME berkas tidak valid.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($fullPath));
header('Content-Disposition: inline; filename="' . $safeName . '"');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, max-age=300');

readfile($fullPath);
exit;
