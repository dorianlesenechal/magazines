// Keep upload metadata and the reader on the same vendored PDF.js build
// (public/assets/pdfjs/, served from this origin).
import * as pdfjsLib from '../pdfjs/pdf.min.mjs';

pdfjsLib.GlobalWorkerOptions.workerSrc = new URL(
    '../pdfjs/pdf.worker.min.mjs',
    import.meta.url
).href;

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
    const empty = { title: '', author: '', issue_date: '', page_count: 0, cover: '' };
    let loadingTask = null;
    let doc = null;
    try {
        loadingTask = pdfjsLib.getDocument({
            data: new Uint8Array(await file.arrayBuffer()),
            isImageDecoderSupported: false,
        });
        doc = await loadingTask.promise;
        const metadata = { ...empty, page_count: doc.numPages };
        try {
            const { info } = await doc.getMetadata();
            metadata.title = clean(info && info.Title);
            metadata.author = clean(info && info.Author);
            metadata.issue_date = parsePdfDate(info && info.CreationDate);
        } catch (err) {
            console.warn(`Metadata unavailable for ${file.name}`, err);
        }
        try {
            const page = await doc.getPage(1);
            const baseViewport = page.getViewport({ scale: 1 });
            let scale = Math.min(400 / baseViewport.width, 1200 / baseViewport.height);
            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d');
            if (!context) throw new Error('Canvas rendering is unavailable.');

            for (let attempt = 0; attempt < 4; attempt++) {
                const viewport = page.getViewport({ scale });
                canvas.width = Math.max(1, Math.floor(viewport.width));
                canvas.height = Math.max(1, Math.floor(viewport.height));
                context.fillStyle = '#fff';
                context.fillRect(0, 0, canvas.width, canvas.height);
                await page.render({ canvasContext: context, viewport }).promise;
                metadata.cover = canvas.toDataURL('image/jpeg', 0.65);
                if (metadata.cover.length <= 200 * 1024) break;
                metadata.cover = '';
                scale *= 0.75;
            }
            page.cleanup();
            canvas.width = 0;
            canvas.height = 0;
        } catch (err) {
            console.warn(`Cover unavailable for ${file.name}`, err);
        }
        return metadata;
    } catch (err) {
        console.warn(`Metadata unavailable for ${file.name}`, err);
        return empty;
    } finally {
        if (loadingTask) await loadingTask.destroy();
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

    document.querySelectorAll('.review-publication').forEach((publication) => {
        const date = publication.closest('fieldset')?.querySelector('.review-issue-date');
        if (!date) return;
        const syncDateInput = () => {
            const monthly = publication.selectedOptions[0]?.dataset.periodicity === 'monthly';
            const oldValue = date.value;
            date.type = monthly ? 'month' : 'date';
            if (monthly && /^\d{4}-\d{2}-\d{2}$/.test(oldValue)) date.value = oldValue.slice(0, 7);
            if (!monthly && /^\d{4}-\d{2}$/.test(oldValue)) date.value = `${oldValue}-01`;
        };
        publication.addEventListener('change', syncDateInput);
        syncDateInput();
    });

    updateCount();
}

// Stop the browser from opening a PDF dropped outside the zone.
window.addEventListener('dragover', (e) => e.preventDefault());
window.addEventListener('drop', (e) => e.preventDefault());

init();
