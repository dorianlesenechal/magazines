// Upload tab behaviour: drop-zone file handling, per-file rows with upload
// progress, and the review form's periodicity-driven date controls. PDF.js
// renders each PDF's first page into a cover thumbnail (client-side); the
// other review fields are filled by hand. Files are sent one per request
// (see onSubmit) so each row can report its own progress. Every queued row
// carries a × that drops the file, and a Cancel upload button aborts the
// in-flight request and stops the batch, so a stuck or unwanted file never
// traps the form.

// Keep the cover rendering on the same vendored PDF.js build as the reader
// (public/assets/pdfjs/, served from this origin).
import * as pdfjsLib from '../pdfjs/pdf.min.mjs';

pdfjsLib.GlobalWorkerOptions.workerSrc = new URL(
    '../pdfjs/pdf.worker.min.mjs',
    import.meta.url
).href;

const MAX_FILES = 5;
let selected = [];
// The in-flight request and the cancel flag: "Cancel upload" aborts the
// first and sets the second, which stops the batch loop after the current
// file resolves (see cancelUpload / onSubmit).
let activeXhr = null;
let uploadCancelled = false;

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

/** Replace the alert box with a list of messages (an empty list hides it). */
function showErrors(errors) {
    const box = document.getElementById('upload-alert');
    if (!box) return;
    box.textContent = '';
    errors.forEach((error) => {
        const p = document.createElement('p');
        p.textContent = error;
        box.append(p);
    });
    box.hidden = errors.length === 0;
}

function isPdf(file) {
    return file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
}

function formatSize(bytes) {
    if (bytes >= 1048576) return `${(bytes / 1048576).toFixed(1)} MB`;
    if (bytes >= 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${bytes} B`;
}

// ---------- File list ----------

// Lucide "file-text" glyph, drawn with the same stroke conventions as the
// .icon house style (the CSS classes carry the stroke properties).
const PDF_ICON = '<svg class="upload-file__icon" viewBox="0 0 24 24" aria-hidden="true">'
    + '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/>'
    + '<path d="M14 2v4a2 2 0 0 0 2 2h4"/>'
    + '<path d="M10 9H8"/>'
    + '<path d="M16 13H8"/>'
    + '<path d="M16 17H8"/></svg>';

// Lucide "x" glyph for the per-row remove button.
const X_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">'
    + '<path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

function renderFileList() {
    const list = document.getElementById('file-list');
    if (!list) return;
    list.classList.remove('is-uploading');
    list.textContent = '';
    selected.forEach((file, index) => {
        const row = document.createElement('li');
        row.className = 'upload-file';
        row.dataset.index = String(index);
        row.innerHTML = PDF_ICON
            + '<span class="upload-file__body">'
            + '<span class="upload-file__name"></span>'
            + '<span class="upload-file__meta"></span>'
            + '<span class="upload-file__track"><span class="upload-file__bar"></span></span>'
            + '</span>'
            + '<span class="upload-file__controls">'
            + '<span class="upload-file__pct"></span>'
            + '<button type="button" class="upload-file__remove">' + X_ICON + '</button>'
            + '</span>';
        // The file name goes through textContent, never innerHTML.
        row.querySelector('.upload-file__name').textContent = file.name;
        row.querySelector('.upload-file__meta').textContent = formatSize(file.size);
        const removeButton = row.querySelector('.upload-file__remove');
        removeButton.setAttribute('aria-label', `Remove ${file.name}`);
        removeButton.addEventListener('click', () => removeFile(index));
        list.append(row);
    });
}

/** Mirror `selected` into the hidden file input so a native submit matches. */
function syncInputFiles() {
    const input = document.getElementById('pdfs');
    if (!input) return;
    const dt = new DataTransfer();
    selected.forEach((file) => dt.items.add(file));
    input.files = dt.files;
}

/** Drop one queued file from the list (the row's × button). */
function removeFile(index) {
    selected.splice(index, 1);
    syncInputFiles();
    renderFileList();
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
    syncInputFiles();
    renderFileList();
}

// ---------- Per-file upload ----------

// Renders the PDF's first page to a JPEG data URL — the cover thumbnail the
// server stores with the pending upload. Best-effort: any failure (a broken
// PDF, a canvas that will not render, an encoder that cannot get under the
// size cap) yields an empty string and the file uploads without a cover.
async function readCover(file) {
    let loadingTask = null;
    try {
        loadingTask = pdfjsLib.getDocument({
            data: new Uint8Array(await file.arrayBuffer()),
            isImageDecoderSupported: false,
        });
        const doc = await loadingTask.promise;
        const page = await doc.getPage(1);
        const baseViewport = page.getViewport({ scale: 1 });
        // Same footprint the stored covers use: at most 400 px wide, JPEG
        // quality 0.65, retried at smaller scales until the data URL fits
        // under the 200 KB cap the server comfortably accepts.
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
            const dataUrl = canvas.toDataURL('image/jpeg', 0.65);
            if (dataUrl.length <= 200 * 1024) {
                canvas.width = 0;
                canvas.height = 0;
                return dataUrl;
            }
            scale *= 0.75;
        }
        canvas.width = 0;
        canvas.height = 0;
        return '';
    } catch (err) {
        console.warn(`Cover unavailable for ${file.name}`, err);
        return '';
    } finally {
        if (loadingTask) await loadingTask.destroy();
    }
}

/** Per-file error messages the server renders into an upload response. */
function extractAlertErrors(html) {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    return Array.from(doc.querySelectorAll('#upload-alert p'))
        .map((p) => p.textContent.trim())
        .filter((text) => text !== '');
}

/**
 * POST one file as its own issue_upload request and resolve with the parsed
 * response. XMLHttpRequest rather than fetch so the row can report upload
 * progress; the file travels as pdfs[] so the server sees the same array
 * shape a multi-file form post would produce. The cover thumbnail rendered
 * by readCover travels alongside as `cover` ('' when unavailable).
 */
function uploadFile(url, csrf, file, row, cover = '') {
    return new Promise((resolve) => {
        const xhr = new XMLHttpRequest();
        activeXhr = xhr;
        const body = new FormData();
        body.append('action', 'issue_upload');
        body.append('_csrf', csrf);
        body.append('pdfs[]', file, file.name);
        body.append('cover', cover);

        const bar = row?.querySelector('.upload-file__bar');
        const pct = row?.querySelector('.upload-file__pct');

        xhr.open('POST', url, true);
        xhr.upload.addEventListener('progress', (event) => {
            if (!event.lengthComputable || !bar || !pct) return;
            const percent = Math.min(100, Math.round((event.loaded / event.total) * 100));
            bar.style.width = `${percent}%`;
            pct.textContent = `${percent}%`;
        });
        xhr.addEventListener('load', () => {
            activeXhr = null;
            if (xhr.status < 200 || xhr.status >= 300) {
                if (pct) pct.textContent = '—';
                resolve({ ok: false, html: null, errors: [`Upload failed (HTTP ${xhr.status}).`] });
                return;
            }
            if (bar) bar.style.width = '100%';
            if (pct) pct.textContent = '100%';
            resolve({ ok: true, html: xhr.responseText, errors: extractAlertErrors(xhr.responseText) });
        });
        xhr.addEventListener('error', () => {
            activeXhr = null;
            if (pct) pct.textContent = '—';
            resolve({ ok: false, html: null, errors: ['Upload failed. Check your connection and try again.'] });
        });
        // abort() is only ever called by cancelUpload, so the message says
        // "cancelled" rather than implying an unexplained failure.
        xhr.addEventListener('abort', () => {
            activeXhr = null;
            if (pct) pct.textContent = '—';
            resolve({ ok: false, html: null, errors: [`Upload of ${file.name} was cancelled.`] });
        });
        xhr.send(body);
    });
}

/**
 * "Cancel upload": abort the in-flight request and flag the batch so the
 * loop stops after the current file resolves. Files already uploaded stay
 * uploaded; the rest stay selected (their × buttons return once the upload
 * state clears) so the admin can drop them or upload again.
 */
function cancelUpload() {
    uploadCancelled = true;
    activeXhr?.abort();
    // Disabled until the abort resolves and onSubmit hides the button.
    const button = document.getElementById('upload-cancel');
    if (button) button.disabled = true;
}

async function onSubmit(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');
    const cancelButton = document.getElementById('upload-cancel');
    const list = document.getElementById('file-list');

    if (selected.length === 0) {
        setAlert('Choose at least one PDF.');
        return;
    }

    const csrf = form.querySelector('input[name="_csrf"]')?.value ?? '';
    const url = form.getAttribute('action') || window.location.href;

    button.disabled = true;
    uploadCancelled = false;
    if (cancelButton) {
        cancelButton.disabled = false;
        cancelButton.hidden = false;
    }
    setAlert('');
    list?.classList.add('is-uploading');

    const errors = [];
    let lastHtml = null;

    try {
        // One request per file, in order: each row shows its own progress,
        // and a file the server rejects does not sink the rest of the batch.
        // Every response re-renders the whole Upload tab, so the last one
        // carries all review forms; the earlier responses are only mined for
        // their error messages.
        for (let index = 0; index < selected.length; index += 1) {
            // The cover renders before the request starts, so a cancelled
            // batch never pays for the remaining files' covers.
            const cover = await readCover(selected[index]);
            let result;
            if (uploadCancelled) {
                // Cancel landed mid-render: no request was made, so the
                // abort handler's message does not exist — add it here.
                result = { ok: false, html: null, errors: [`Upload of ${selected[index].name} was cancelled.`] };
            } else {
                const row = list?.querySelector(`.upload-file[data-index="${index}"]`);
                result = await uploadFile(url, csrf, selected[index], row, cover);
            }
            errors.push(...result.errors);
            if (result.html !== null) lastHtml = result.html;
            // Cancel upload: stop before the next file starts. The abort
            // handler has already added the "was cancelled" message — or,
            // when the cancel landed during the cover render, the synthetic
            // result above did.
            if (uploadCancelled) {
                const remaining = selected.length - index - 1;
                if (remaining > 0) {
                    errors.push(`Upload cancelled — ${remaining} file${remaining === 1 ? ' was' : 's were'} not sent.`);
                }
                break;
            }
        }
    } catch (err) {
        console.error(err);
        errors.push('Upload failed. Check your connection and try again.');
    }

    list?.classList.remove('is-uploading');
    if (cancelButton) cancelButton.hidden = true;

    if (lastHtml === null) {
        // No usable page came back: keep what is on screen and report.
        button.disabled = false;
        showErrors(errors);
        return;
    }

    // Swap in the server-rendered review forms, then rebind. The swapped page
    // only carries the last file's errors, so the aggregated list replaces it.
    const doc = new DOMParser().parseFromString(lastHtml, 'text/html');
    document.body.replaceWith(doc.body);
    init();
    showErrors(errors);
}

// ---------- Review forms ----------

function initReviewForms() {
    // Browsers without month pickers (Firefox) degrade the month control to
    // a plain text field showing the raw "YYYY-MM" value; present it as
    // MM/YYYY — the format the hint advertises and the server parses — so
    // the box never reads as a different date format than it saves. The
    // admin issue form applies the same handling.
    const monthPickerProbe = document.createElement('input');
    monthPickerProbe.type = 'month';
    const showAsMonthYear = (input) => {
        if (monthPickerProbe.type === 'month') return;
        if (!/^\d{4}-\d{2}$/.test(input.value)) return;
        input.value = input.value.slice(5) + '/' + input.value.slice(0, 4);
    };
    document.querySelectorAll('.review-publication').forEach((publication) => {
        const fieldset = publication.closest('fieldset');
        const month = fieldset?.querySelector('.review-issue-month');
        const date = fieldset?.querySelector('.review-issue-date');
        if (!month || !date) return;
        showAsMonthYear(month);
        // The format hints live in wrappers around the inputs; a wrapper
        // hides together with its input so the empty one leaves no gap row
        // in the label grid.
        const monthWrap = month.closest('.date-hint-wrap');
        const dateWrap = date.closest('.date-hint-wrap');
        const syncDateInput = () => {
            // Monthly issues edit with a month picker (MM/YYYY); irregular
            // ones with a date input (same pattern as the admin issue form).
            // Both are always posted; the server reads the control that
            // matches the chosen publication's periodicity.
            //
            // `required` follows `hidden` in step: a hidden control must never
            // carry it, because browsers block submission over an invalid
            // control they cannot focus — and show no validation bubble for
            // it — which would make the save button appear dead.
            const monthly = publication.selectedOptions[0]?.dataset.periodicity === 'monthly';
            month.hidden = !monthly;
            month.required = monthly;
            if (monthWrap) monthWrap.hidden = !monthly;
            if (dateWrap) dateWrap.hidden = monthly;
            date.hidden = monthly;
            date.required = !monthly;
        };
        publication.addEventListener('change', syncDateInput);
        syncDateInput();
    });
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
        document.getElementById('upload-cancel')?.addEventListener('click', cancelUpload);
    }

    initReviewForms();
    renderFileList();
}

// Stop the browser from opening a PDF dropped outside the zone.
window.addEventListener('dragover', (e) => e.preventDefault());
window.addEventListener('drop', (e) => e.preventDefault());

init();
