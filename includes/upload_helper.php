<?php
declare(strict_types=1);

/**
 * Helper Unggah Bukti Pembayaran KosKita (Keamanan Ketat).
 * - Ekstensi diizinkan : jpg, jpeg, png, pdf
 * - MIME asli (finfo + magic bytes): image/jpeg, image/png, application/pdf
 * - Ukuran maksimum    : 2 MB (UPLOAD_MAX_BYTES = 2097152 byte)
 * - Nama file disimpan : acak kriptografis (mencegah overwrite & path traversal)
 */

require_once dirname(__DIR__) . '/config/config.php';

if (!function_exists('detect_safe_file_mime')) {
    /**
     * Mendeteksi MIME asli berkas dari isi biner (finfo + fallback magic bytes).
     */
    function detect_safe_file_mime(string $tmpPath): ?string
    {
        $mime = null;

        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->file($tmpPath);
            if (is_string($detected) && $detected !== '') {
                $mime = strtolower(trim($detected));
            }
        }

        // Validasi tambahan dengan magic bytes agar konsisten di semua OS/PHP build
        $handle = @fopen($tmpPath, 'rb');
        if ($handle === false) {
            return null;
        }
        $header = fread($handle, 8);
        fclose($handle);

        if (!is_string($header) || strlen($header) < 4) {
            return null;
        }

        $isJpeg = str_starts_with($header, "\xFF\xD8\xFF");
        $isPng  = str_starts_with($header, "\x89PNG\r\n\x1A\n");
        $isPdf  = str_starts_with($header, '%PDF-');

        if ($isJpeg && ($mime === null || $mime === 'image/jpeg')) {
            return 'image/jpeg';
        }
        if ($isPng && ($mime === null || $mime === 'image/png')) {
            return 'image/png';
        }
        if ($isPdf && ($mime === null || $mime === 'application/pdf')) {
            return 'application/pdf';
        }

        return null;
    }
}

if (!function_exists('handle_bukti_bayar_upload')) {
    /**
     * Memvalidasi dan menyimpan berkas unggahan bukti bayar ke uploads/bukti_bayar/.
     *
     * @param array<string, mixed>|null $file Entry $_FILES['bukti_bayar']
     * @return array{ok: bool, error?: string, filename?: string, mime?: string, size?: int}
     */
    function handle_bukti_bayar_upload(?array $file): array
    {
        if ($file === null || !isset($file['error'])) {
            return ['ok' => false, 'error' => 'File bukti pembayaran wajib diunggah.'];
        }

        $errorCode = (int) $file['error'];
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'File bukti pembayaran wajib diunggah (JPG, PNG, atau PDF maks 2 MB).'];
        }
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'error' => 'Ukuran file melebihi batas maksimum 2 MB.'];
        }
        if ($errorCode !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Gagal mengunggah file (kode galat upload: ' . $errorCode . ').'];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'error' => 'Sumber file unggahan tidak valid.'];
        }

        $fileSize = (int) ($file['size'] ?? 0);
        if ($fileSize <= 0) {
            return ['ok' => false, 'error' => 'File yang diunggah kosong.'];
        }
        if ($fileSize > UPLOAD_MAX_BYTES) {
            return ['ok' => false, 'error' => 'Ukuran file melebihi batas maksimal 2 MB.'];
        }

        $originalName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExtMap = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'pdf'  => 'application/pdf',
        ];

        if (!array_key_exists($ext, $allowedExtMap)) {
            return ['ok' => false, 'error' => 'Ekstensi file tidak diizinkan. Gunakan hanya JPG, PNG, atau PDF.'];
        }

        $detectedMime = detect_safe_file_mime($tmpPath);
        if ($detectedMime === null || !array_key_exists($detectedMime, UPLOAD_ALLOWED_MIMES)) {
            return ['ok' => false, 'error' => 'Tipe konten file (MIME) tidak valid. Hanya JPG, PNG, dan PDF asli yang diizinkan.'];
        }

        if ($allowedExtMap[$ext] !== $detectedMime) {
            return ['ok' => false, 'error' => 'Ekstensi file tidak sesuai dengan isi file sebenarnya.'];
        }

        if (!is_dir(UPLOAD_BUKTI_DIR) && !mkdir(UPLOAD_BUKTI_DIR, 0755, true) && !is_dir(UPLOAD_BUKTI_DIR)) {
            return ['ok' => false, 'error' => 'Direktori penyimpanan bukti bayar tidak tersedia.'];
        }

        $safeExt = UPLOAD_ALLOWED_MIMES[$detectedMime];
        $safeFilename = sprintf(
            'bukti_%s_%s.%s',
            date('Ymd_His'),
            bin2hex(random_bytes(8)),
            $safeExt
        );

        $destPath = UPLOAD_BUKTI_DIR . DIRECTORY_SEPARATOR . $safeFilename;
        if (!move_uploaded_file($tmpPath, $destPath)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan file bukti bayar ke server.'];
        }

        @chmod($destPath, 0640);

        return [
            'ok'       => true,
            'filename' => $safeFilename,
            'mime'     => $detectedMime,
            'size'     => $fileSize,
        ];
    }
}

if (!function_exists('delete_bukti_bayar_file')) {
    /**
     * Menghapus file bukti bayar dengan proteksi basename (anti path-traversal).
     */
    function delete_bukti_bayar_file(?string $filename): void
    {
        if ($filename === null || trim($filename) === '') {
            return;
        }
        $safeName = basename($filename);
        if ($safeName !== $filename) {
            return;
        }
        $fullPath = UPLOAD_BUKTI_DIR . DIRECTORY_SEPARATOR . $safeName;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
