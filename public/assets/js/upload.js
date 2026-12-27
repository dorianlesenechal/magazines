// PDF.js pinned to pdfjs-dist 5.4.149, served from jsDelivr.
import * as pdfjsLib from 'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.149/build/pdf.min.mjs';

pdfjsLib.GlobalWorkerOptions.workerSrc =
    'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.149/build/pdf.worker.min.mjs';

const MAX_FILES = 5;
let selected = [];

function maxBytes() {
    const mb = Number(document.body.dataset.maxMb) || 100;
    return mb * 1024 * 1024;
}

function setAlert(message) {
    const box = document.getElementById('upload-alert');
    if (!box) return;
    box.textContent = message;
    box.hidden = message === '';
}

function isPdf(file) {
    return file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
}

function updateCount() {
    const el = document.getElementById('file-count');
    if (el) {
        el.textContent = selected.length ? `${selected.length} of ${MAX_FILES} selected` : '';
    }
}

function acceptFiles(list) {
    const input = document.getElementById('pdfs');
    const files = Array.from(list);
    if (!input || files.length === 0) return;

    if (files.length > MAX_FILES) {
        setAlert(`Drop at most ${MAX_FILES} files per batch.`);
        return;
    }
    if (files.some((f) => !isPdf(f))) {
        setAlert('Only PDF files are accepted.');
        return;
    }
    if (files.some((f) => f.size > maxBytes())) {
        setAlert(`Each file must be at most ${maxBytes() / 1048576} MB.`);
        return;
    }

    setAlert('');
    selected = files;
    const dt = new DataTransfer();
    files.forEach((f) => dt.items.add(f));
    input.files = dt.files;
    updateCount();
}

function clean(value) {
    return typeof value === 'string' ? value.trim().slice(0, 200) : '';
}

function parsePdfDate(raw) {
    // PDF date format: D:YYYYMMDDHHmmSS...
    const m = /^D:(\d{4})(\d{2})(\d{2})/.exec(raw || '');
    if (!m) return '';
    const y = Number(m[1]);
    const mo = Number(m[2]);
    const d = Number(m[3]);
    const date = new Date(Date.UTC(y, mo - 1, d));
    const valid = date.getUTCFullYear() === y && date.getUTCMonth() === mo - 1 && date.getUTCDate() === d;
    return valid ? `${m[1]}-${m[2]}-${m[3]}` : '';
}

async function readMetadata(file) {
    const empty = { title: '', author: '', issue_date: '', page_count: 0 };
    let doc = null;
    try {
        doc = await pdfjsLib.getDocument({ data: new Uint8Array(await file.arrayBuffer()) }).promise;
        const { info } = await doc.getMetadata();
        return {
            title: clean(info && info.Title),
            author: clean(info && info.Author),
            issue_date: parsePdfDate(info && info.CreationDate),
            page_count: doc.numPages,
        };
    } catch (err) {
        console.warn(`Metadata unavailable for ${file.name}`, err);
        return empty;
    } finally {
        if (doc) await doc.destroy();
    }
}

async function onSubmit(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');

    if (selected.length === 0) {
        setAlert('Choose at least one PDF.');
        return;
    }

    button.disabled = true;
    setAlert('Reading PDF metadata…');

    try {
        const metas = [];
        for (const file of selected) {
            metas.push(await readMetadata(file));
        }

        const body = new FormData(form);
        body.set('meta', JSON.stringify(metas));

        const response = await fetch(form.getAttribute('action') || window.location.href, {
            method: 'POST',
            body,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'fetch' },
        });

        if (!response.ok) {
            setAlert(`Upload failed (HTTP ${response.status}).`);
            return;
        }

        // Swap in the server-rendered review forms, then rebind.
        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        document.body.replaceWith(doc.body);
        init();
    } catch (err) {
        console.error(err);
        setAlert('Upload failed. Check your connection and try again.');
    } finally {
        const current = document.querySelector('#upload-form button[type="submit"]');
        if (current) current.disabled = false;
    }
}

function init() {
    selected = [];
    const zone = document.getElementById('drop-zone');
    const input = document.getElementById('pdfs');
    const form = document.getElementById('upload-form');

    if (zone && input && form) {
        zone.addEventListener('dragover', (e) => {
            e.preventDefault();
            zone.classList.add('is-dragover');
        });
        zone.addEventListener('dragleave', () => zone.classList.remove('is-dragover'));
        zone.addEventListener('drop', (e) => {
            e.preventDefault();
            zone.classList.remove('is-dragover');
            acceptFiles(e.dataTransfer.files);
        });
        input.addEventListener('change', () => acceptFiles(input.files));
        form.addEventListener('submit', onSubmit);
    }

    updateCount();
}

// Stop the browser from opening a PDF dropped outside the zone.
window.addEventListener('dragover', (e) => e.preventDefault());
window.addEventListener('drop', (e) => e.preventDefault());

init();
