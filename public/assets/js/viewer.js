// PDF.js 6.5.438 is vendored under public/assets/pdfjs/ and served from this
// origin (no third-party CDN at runtime). Update deliberately: replace both
// files with the same version and verify their checksums before deploying.
import * as pdfjsLib from '../pdfjs/pdf.min.mjs';

pdfjsLib.GlobalWorkerOptions.workerSrc = new URL(
    '../pdfjs/pdf.worker.min.mjs',
    import.meta.url
).href;

const SAVE_DEBOUNCE_MS = 1000;
const ZOOM_STEP = 1.25;
const ZOOM_MIN = 0.25;
const ZOOM_MAX = 4;
// Gap (in CSS px) between the two pages of a spread; must match the
// `.viewer__pages` gap in app.css.
const SPREAD_GAP = 16;
// Per-device reader layout chosen on the Settings page ("magazine" renders
// spreads; "single" shows one page at a time). Magazine is the default.
const READER_MODE_KEY = 'ls-eu-newsstand-reader-mode';

const root = document.getElementById('viewer');
const stage = document.getElementById('stage');
const pagesContainer = document.getElementById('pdf-pages');
const pageInput = document.getElementById('page-input');
const pageTotal = document.getElementById('page-total');
const errorBox = document.getElementById('viewer-error');
const btnPrev = document.getElementById('btn-prev');
const btnNext = document.getElementById('btn-next');
const btnZoomIn = document.getElementById('btn-zoom-in');
const btnZoomOut = document.getElementById('btn-zoom-out');
const btnFit = document.getElementById('btn-fit');
const btnFitPage = document.getElementById('btn-fit-page');
const loadingOverlay = document.getElementById('viewer-loading');
const btnStatus = document.getElementById('btn-status');
const statusLabel = document.getElementById('status-label');
const btnThumbnails = document.getElementById('btn-thumbnails');
const thumbnailPanel = document.getElementById('page-thumbnails');
const thumbnailList = document.getElementById('thumbnail-list');

const cfg = {
    issueId: Number(root.dataset.issueId),
    pdfUrl: root.dataset.pdfUrl,
    endpoint: root.dataset.endpoint,
    csrf: root.dataset.csrf,
    status: root.dataset.status,
    lastPage: Math.max(1, Number(root.dataset.lastPage) || 1),
};

function readReaderMode() {
    try {
        return localStorage.getItem(READER_MODE_KEY) === 'single' ? 'single' : 'magazine';
    } catch {
        return 'magazine';
    }
}

const view = {
    pdf: null,
    numPages: 0,
    readerMode: readReaderMode(),
    spreads: [],
    spreadIndex: 0,
    page: 1,
    fitWidth: true,
    fitPage: false,
    zoom: 1,
    currentScale: 0,
    renderTask: null,
    rendering: false,
    pendingPage: null,
    saveTimer: null,
    lastSavedPage: 0,
    status: cfg.status,
    thumbnailObserver: null,
    canvases: [],
};

/**
 * Build the spread list for magazine view: the first and last pages stand
 * alone and the pages between them are paired side by side; an odd leftover
 * before the last page becomes its own single spread. Single view returns
 * one page per spread.
 * @param {number} numPages
 * @returns {number[][]}
 */
function buildSpreads(numPages) {
    const spreads = [];
    if (numPages <= 0) return spreads;
    if (view.readerMode === 'single' || numPages === 1) {
        for (let page = 1; page <= numPages; page += 1) {
            spreads.push([page]);
        }
        return spreads;
    }

    spreads.push([1]);
    let page = 2;
    while (page < numPages) {
        if (page + 1 < numPages) {
            spreads.push([page, page + 1]);
            page += 2;
        } else {
            spreads.push([page]);
            page += 1;
        }
    }
    spreads.push([numPages]);
    return spreads;
}

/**
 * @param {number} pageNumber
 * @returns {number}
 */
function spreadIndexForPage(pageNumber) {
    const index = view.spreads.findIndex((spread) => spread.includes(pageNumber));
    return index === -1 ? 0 : index;
}// ---------- Networking ----------

/**
 * POST form data to the reading-state endpoint with the CSRF token.
 * @param {Record<string, string|number>} data
 * @param {boolean} keepalive Use keepalive so the request survives page unload.
 * @returns {Promise<Response>}
 */
function post(data, keepalive = false) {
    const body = new URLSearchParams({ csrf_token: cfg.csrf, issue_id: String(cfg.issueId), ...data });
    return fetch(cfg.endpoint, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        keepalive,
        headers: { 'Accept': 'application/json' },
    });
}

function scheduleProgressSave() {
    clearTimeout(view.saveTimer);
    view.saveTimer = setTimeout(saveProgressNow, SAVE_DEBOUNCE_MS);
}

async function saveProgressNow(keepalive = false) {
    clearTimeout(view.saveTimer);
    view.saveTimer = null;
    if (view.page === view.lastSavedPage) return;

    const page = view.page;
    try {
        const res = await post({ action: 'progress', last_page: page }, keepalive);
        if (res.ok) view.lastSavedPage = page;
    } catch {
        // Network failure: the next page change will retry.
    }
}

async function setStatus(status) {
    try {
        const res = await post({ action: 'status', status });
        if (!res.ok) throw new Error('Status update failed');
        view.status = status;
        updateStatusButton();
    } catch {
        showError('Could not update reading status. Please try again.');
    }
}

// ---------- UI helpers ----------

function showError(message) {
    errorBox.textContent = message;
    errorBox.hidden = false;
}

function setLoading(visible) {
    if (loadingOverlay) loadingOverlay.hidden = !visible;
}

function updateStatusButton() {
    statusLabel.textContent = view.status === 'read' ? 'Mark unread' : 'Mark read';
    btnStatus.setAttribute('aria-pressed', String(view.status === 'read'));
}

function updateControls() {
    const total = view.numPages;
    pageInput.value = String(view.page);
    pageInput.max = String(total);
    pageTotal.textContent = String(total);
    const lastSpread = Math.max(0, view.spreads.length - 1);
    btnPrev.disabled = view.spreadIndex <= 0;
    btnNext.disabled = view.spreadIndex >= lastSpread;
    btnFit.setAttribute('aria-pressed', String(view.fitWidth));
    btnFitPage.setAttribute('aria-pressed', String(view.fitPage));
    const spreadPages = new Set(view.spreads[view.spreadIndex] ?? []);
    thumbnailList.querySelectorAll('.viewer-thumbnail').forEach((thumbnail) => {
        const selected = spreadPages.has(Number(thumbnail.dataset.page));
        thumbnail.classList.toggle('is-current', selected);
        if (selected) {
            thumbnail.setAttribute('aria-current', 'page');
        } else {
            thumbnail.removeAttribute('aria-current');
        }
    });
}// ---------- Rendering ----------

function createPageThumbnails() {
    if ('IntersectionObserver' in window) {
        view.thumbnailObserver = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                view.thumbnailObserver.unobserve(entry.target);
                renderThumbnail(entry.target);
            });
        }, { root: thumbnailList, rootMargin: '120px' });
    }

    for (let pageNumber = 1; pageNumber <= view.numPages; pageNumber += 1) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'viewer-thumbnail';
        button.dataset.page = String(pageNumber);
        button.setAttribute('aria-label', `Go to page ${pageNumber}`);
        button.innerHTML = `<canvas aria-hidden="true"></canvas><span>Page ${pageNumber}</span>`;
        button.addEventListener('click', () => {
            if (!view.thumbnailObserver) renderThumbnail(button);
            goTo(pageNumber);
        });
        thumbnailList.append(button);
        view.thumbnailObserver?.observe(button);
    }

    updateControls();
}

async function renderThumbnail(button) {
    const pageNumber = Number(button.dataset.page);
    const thumbCanvas = button.querySelector('canvas');
    if (!thumbCanvas || !view.pdf) return;

    try {
        const page = await view.pdf.getPage(pageNumber);
        const base = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({ scale: 104 / base.width });
        const context = thumbCanvas.getContext('2d');
        thumbCanvas.width = Math.ceil(viewport.width);
        thumbCanvas.height = Math.ceil(viewport.height);
        await page.render({ canvasContext: context, viewport }).promise;
    } catch (err) {
        console.error(err);
        const message = document.createElement('span');
        message.className = 'viewer-thumbnail__error';
        message.textContent = 'Preview unavailable';
        button.append(message);
    }
}

/**
 * Compute the render scale shared by every page of the current spread.
 * @param {Array<{width: number, height: number}>} baseViewports
 * @returns {number}
 */
function computeSpreadScale(baseViewports) {
    const totalWidth = baseViewports.reduce((sum, base) => sum + base.width, 0)
        + SPREAD_GAP * Math.max(0, baseViewports.length - 1);
    if (view.fitWidth) {
        const available = Math.max(1, stage.clientWidth - 32);
        return available / totalWidth;
    }
    if (view.fitPage) {
        // Whole spread visible: limited by whichever dimension is tighter.
        const availableWidth = Math.max(1, stage.clientWidth - 32);
        const availableHeight = Math.max(1, stage.clientHeight - 32);
        const tallest = Math.max(...baseViewports.map((base) => base.height));
        return Math.min(availableWidth / totalWidth, availableHeight / tallest);
    }
    return view.zoom;
}

/** Make sure the pages container holds exactly `count` visible canvases. */
function ensureCanvases(count) {
    while (view.canvases.length < count) {
        const pageCanvas = document.createElement('canvas');
        pageCanvas.setAttribute('aria-hidden', 'true');
        pagesContainer.append(pageCanvas);
        view.canvases.push(pageCanvas);
    }
    view.canvases.forEach((pageCanvas, index) => {
        pageCanvas.hidden = index >= count;
    });
}async function renderSpread() {
    if (!view.pdf) return;

    const spread = view.spreads[view.spreadIndex] ?? [];
    if (spread.length === 0) return;

    // Serialise renders: if one is running, remember the latest request only.
    if (view.rendering) {
        view.pendingPage = view.page;
        if (view.renderTask) view.renderTask.cancel();
        return;
    }

    view.rendering = true;
    try {
        const pages = await Promise.all(
            spread.map((pageNumber) => view.pdf.getPage(pageNumber))
        );
        const baseViewports = pages.map((page) => page.getViewport({ scale: 1 }));
        const scale = computeSpreadScale(baseViewports);
        view.currentScale = scale;
        const dpr = window.devicePixelRatio || 1;

        ensureCanvases(spread.length);
        for (let index = 0; index < pages.length; index += 1) {
            const page = pages[index];
            const pageCanvas = view.canvases[index];
            const context = pageCanvas.getContext('2d');
            const viewport = page.getViewport({ scale });

            pageCanvas.width = Math.floor(viewport.width * dpr);
            pageCanvas.height = Math.floor(viewport.height * dpr);
            pageCanvas.style.width = `${Math.floor(viewport.width)}px`;
            pageCanvas.style.height = `${Math.floor(viewport.height)}px`;

            context.setTransform(dpr, 0, 0, dpr, 0, 0);
            const task = page.render({ canvasContext: context, viewport });
            view.renderTask = task;
            await task.promise;
        }
    } catch (err) {
        if (err?.name !== 'RenderingCancelledException') {
            showError('This page could not be rendered.');
            console.error(err);
        }
    } finally {
        view.rendering = false;
        view.renderTask = null;
        if (view.pendingPage !== null) {
            const next = view.pendingPage;
            view.pendingPage = null;
            view.spreadIndex = spreadIndexForPage(next);
            renderSpread();
        }
    }
}

/**
 * Navigate to a page, clamped to the valid range; the spread containing the
 * page is shown.
 * @param {number} pageNumber
 */
function goTo(pageNumber) {
    if (!view.numPages) return;
    const target = Math.min(Math.max(1, pageNumber), view.numPages);
    view.page = target;
    view.spreadIndex = spreadIndexForPage(target);
    updateControls();
    renderSpread();
    scheduleProgressSave();

    // Auto-mark read when the shown spread reaches the last page.
    const spread = view.spreads[view.spreadIndex] ?? [];
    if (spread.includes(view.numPages) && view.status !== 'read') {
        setStatus('read');
    }
}

/** Navigate one spread backwards or forwards. */
function goToSpread(index) {
    const lastSpread = Math.max(0, view.spreads.length - 1);
    const clamped = Math.min(Math.max(0, index), lastSpread);
    const spread = view.spreads[clamped];
    if (spread) goTo(spread[0]);
}

function setZoom(newZoom) {
    view.fitWidth = false;
    view.fitPage = false;
    view.zoom = Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, newZoom));
    updateControls();
    renderSpread();
}

function currentEffectiveZoom() {
    if (!view.pdf) return 1;
    // Zooming out of a fit mode continues from the scale actually shown.
    return view.currentScale > 0 ? view.currentScale : view.zoom;
}// ---------- Event wiring ----------

btnPrev.addEventListener('click', () => goToSpread(view.spreadIndex - 1));
btnNext.addEventListener('click', () => goToSpread(view.spreadIndex + 1));
pageInput.addEventListener('change', () => {
    const page = Number(pageInput.value);
    if (Number.isInteger(page)) {
        goTo(page);
    } else {
        pageInput.value = String(view.page);
    }
});
pageInput.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        pageInput.blur();
    }
});
btnZoomIn.addEventListener('click', () => setZoom(currentEffectiveZoom() * ZOOM_STEP));
btnZoomOut.addEventListener('click', () => setZoom(currentEffectiveZoom() / ZOOM_STEP));

btnFit.addEventListener('click', () => {
    view.fitWidth = true;
    view.fitPage = false;
    updateControls();
    renderSpread();
});

btnFitPage.addEventListener('click', () => {
    view.fitPage = !view.fitPage;
    if (view.fitPage) view.fitWidth = false;
    updateControls();
    renderSpread();
});

btnStatus.addEventListener('click', () => {
    setStatus(view.status === 'read' ? 'unread' : 'read');
});
btnThumbnails.addEventListener('click', () => {
    const opening = thumbnailPanel.hidden;
    thumbnailPanel.hidden = !opening;
    btnThumbnails.setAttribute('aria-expanded', String(opening));
    if (opening) {
        thumbnailPanel.style.top = `${document.querySelector('.viewer__toolbar').getBoundingClientRect().bottom}px`;
        thumbnailList.querySelector('.is-current')?.scrollIntoView({ block: 'nearest' });
    }
});

const shareCopyButton = document.getElementById('share-copy');
shareCopyButton?.addEventListener('click', async () => {
    const input = document.getElementById('share-url');
    const status = document.getElementById('share-copy-status');
    if (!input || !status) return;

    try {
        await navigator.clipboard.writeText(input.value);
        status.textContent = 'Copied.';
    } catch {
        input.focus();
        input.select();
        status.textContent = 'Select and copy the link.';
    }
});

document.addEventListener('keydown', (event) => {
    if (event.altKey || event.ctrlKey || event.metaKey) return;
    const tag = event.target?.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;

    switch (event.key) {
        case 'ArrowLeft':
        case 'ArrowUp':
            event.preventDefault();
            goToSpread(view.spreadIndex - 1);
            break;
        case 'ArrowRight':
        case 'ArrowDown':
            event.preventDefault();
            goToSpread(view.spreadIndex + 1);
            break;
    }
});

// Re-fit on viewport resize when in a fit mode.
let resizeFrame = null;
window.addEventListener('resize', () => {
    if (!thumbnailPanel.hidden) {
        thumbnailPanel.style.top = `${document.querySelector('.viewer__toolbar').getBoundingClientRect().bottom}px`;
    }
    if ((!view.fitWidth && !view.fitPage) || !view.pdf) return;
    cancelAnimationFrame(resizeFrame);
    resizeFrame = requestAnimationFrame(() => renderSpread());
});

// Flush a pending save when the page is hidden or closed.
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden' && view.saveTimer) {
        saveProgressNow(true);
    }
});

// ---------- Startup ----------

async function init() {
    updateStatusButton();
    setLoading(true);

    try {
        view.pdf = await pdfjsLib.getDocument({
            url: cfg.pdfUrl,
            withCredentials: true,
            isImageDecoderSupported: false,
        }).promise;
    } catch (err) {
        setLoading(false);
        showError('The issue could not be loaded.');
        console.error(err);
        return;
    }

    view.numPages = view.pdf.numPages;
    view.spreads = buildSpreads(view.numPages);
    view.page = Math.min(Math.max(1, cfg.lastPage), view.numPages);
    view.spreadIndex = spreadIndexForPage(view.page);
    view.lastSavedPage = view.page;
    createPageThumbnails();
    updateControls();

    // Mark in progress on first open when still unread.
    if (view.status === 'unread') {
        setStatus('in_progress').catch(() => {});
    }

    await renderSpread();
    setLoading(false);

    // Resume at the last page; reaching it immediately still marks read.
    if (view.page === view.numPages && view.status !== 'read') {
        setStatus('read');
    }
}

init();
