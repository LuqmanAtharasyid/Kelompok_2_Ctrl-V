/**
 * Validasi Sisi Klien untuk Unggah Bukti Bayar (JPG/PNG/PDF maks 2 MB)
 * dan konfirmasi aksi CRUD KosKita.
 * Seluruh umpan balik DOM menggunakan KosKitaSafe.setText (textContent), BUKAN innerHTML.
 */
(function () {
    'use strict';

    var MAX_BYTES = 2 * 1024 * 1024; // 2 MB
    var ALLOWED_TYPES = ['image/jpeg', 'image/png', 'application/pdf'];
    var ALLOWED_EXTS = ['jpg', 'jpeg', 'png', 'pdf'];

    function formatBytes(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function getExtension(filename) {
        var idx = filename.lastIndexOf('.');
        return idx === -1 ? '' : filename.slice(idx + 1).toLowerCase();
    }

    function initBuktiUploadValidation() {
        var fileInput = document.querySelector('[data-bukti-input]');
        var feedback = document.querySelector('[data-bukti-feedback]');
        var form = fileInput ? fileInput.closest('form') : null;
        if (!fileInput || !feedback || !window.KosKitaSafe) return;

        var validateFile = function () {
            var files = fileInput.files;
            if (!files || files.length === 0) {
                feedback.className = 'form-hint';
                window.KosKitaSafe.setText(feedback, 'Format diizinkan: JPG, PNG, atau PDF (maksimal 2 MB).');
                return true;
            }

            var file = files[0];
            var ext = getExtension(file.name || '');
            var mimeOk = !file.type || ALLOWED_TYPES.indexOf(file.type) !== -1;
            var extOk = ALLOWED_EXTS.indexOf(ext) !== -1;

            if (!extOk || !mimeOk) {
                feedback.className = 'field-error';
                window.KosKitaSafe.setText(
                    feedback,
                    'File ditolak: "' + file.name + '" bukan JPG, PNG, atau PDF.'
                );
                return false;
            }

            if (file.size <= 0 || file.size > MAX_BYTES) {
                feedback.className = 'field-error';
                window.KosKitaSafe.setText(
                    feedback,
                    'File ditolak: ukuran ' + formatBytes(file.size) + ' melebihi batas maksimal 2 MB.'
                );
                return false;
            }

            feedback.className = 'form-hint text-success';
            window.KosKitaSafe.setText(
                feedback,
                'Siap diunggah: ' + file.name + ' (' + formatBytes(file.size) + ')'
            );
            return true;
        };

        fileInput.addEventListener('change', validateFile);

        if (form) {
            form.addEventListener('submit', function (event) {
                if (!validateFile()) {
                    event.preventDefault();
                    fileInput.focus();
                }
            });
        }
    }

    function initDeleteConfirmations() {
        var forms = document.querySelectorAll('form[data-confirm-message]');
        forms.forEach(function (form) {
            form.addEventListener('submit', function (event) {
                var msg = form.getAttribute('data-confirm-message') || 'Yakin ingin menghapus data ini?';
                if (!window.confirm(msg)) {
                    event.preventDefault();
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initBuktiUploadValidation();
        initDeleteConfirmations();
    });
})();
