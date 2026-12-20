/**
 * Fondasi Anti-XSS Sisi Klien KosKita (PABW).
 * Aturan wajib: gunakan textContent (BUKAN innerHTML) saat merender input
 * pengguna atau data dari API agar string seperti <b>Tebal</b> tampil sebagai teks biasa.
 */
(function (global) {
    'use strict';

    /**
     * Mengisi teks elemen DOM secara aman menggunakan textContent.
     * @param {HTMLElement|null} el
     * @param {*} value
     */
    function setText(el, value) {
        if (!el) return;
        el.textContent = value === null || value === undefined ? '' : String(value);
    }

    /**
     * Membuat elemen DOM dengan konten teks aman (textContent).
     * @param {string} tagName
     * @param {*} text
     * @param {string} [className]
     * @returns {HTMLElement}
     */
    function createTextElement(tagName, text, className) {
        var el = document.createElement(tagName);
        if (className) {
            el.className = className;
        }
        el.textContent = text === null || text === undefined ? '' : String(text);
        return el;
    }

    /**
     * Mengosongkan elemen lalu menambahkan daftar item secara aman via textContent.
     * @param {HTMLElement|null} container
     * @param {Array<*>} items
     * @param {string} [itemTag='li']
     */
    function renderSafeList(container, items, itemTag) {
        if (!container) return;
        while (container.firstChild) {
            container.removeChild(container.firstChild);
        }
        var tag = itemTag || 'li';
        (items || []).forEach(function (item) {
            container.appendChild(createTextElement(tag, item));
        });
    }

    /**
     * Membuat baris tabel (<tr>) dari array nilai sel secara aman via textContent.
     * @param {Array<*>} cellValues
     * @returns {HTMLTableRowElement}
     */
    function createSafeTableRow(cellValues) {
        var tr = document.createElement('tr');
        (cellValues || []).forEach(function (val) {
            var td = document.createElement('td');
            td.textContent = val === null || val === undefined ? '' : String(val);
            tr.appendChild(td);
        });
        return tr;
    }

    /**
     * Mengikat input dengan kotak pratinjau aman berbasis textContent.
     * Berguna untuk memverifikasi bahwa <b>Tebal</b> tetap dirender sebagai teks polos.
     */
    function bindSafePreview(inputSelector, outputSelector) {
        var input = document.querySelector(inputSelector);
        var output = document.querySelector(outputSelector);
        if (!input || !output) return;

        var sync = function () {
            setText(output, input.value);
        };

        input.addEventListener('input', sync);
        sync();
    }

    global.KosKitaSafe = {
        setText: setText,
        createTextElement: createTextElement,
        renderSafeList: renderSafeList,
        createSafeTableRow: createSafeTableRow,
        bindSafePreview: bindSafePreview
    };

    document.addEventListener('DOMContentLoaded', function () {
        bindSafePreview('[data-xss-input]', '[data-xss-output]');
    });
})(window);
