// Logged-in reader entry point. The spread model, rendering, thumbnails,
// zoom/fit, navigation and standard control wiring all live in the shared
// reader-core.js engine; this file only supplies the page's DOM, the account
// configuration, and the behaviours that exist solely here: progress saving,
// read-status updates and the share-link copy button.
// Bare specifier: viewer.php's <head> renders an import map resolving
// "reader-core" to the mtime-cache-busted reader-core.js URL, so this shared
// engine is never served stale after a deploy (same guarantee as ?v= assets).
import { createReader } from 'reader-core';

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

const SAVE_DEBOUNCE_MS = 1000;

const { view } = createReader({
    els: {
        stage, pagesContainer, pageInput, pageTotal, errorBox,
        btnPrev, btnNext, btnZoomIn, btnZoomOut, btnFit, btnFitPage,
        loadingOverlay, btnThumbnails, thumbnailPanel, thumbnailList,
    },
    pdfUrl: cfg.pdfUrl,
    startPage: cfg.lastPage,
    status: cfg.status,
    loadErrorMessage: 'The issue could not be loaded.',
    onBeforeLoad: (v) => updateStatusButton(v),
    onNavigate: (v, atEnd) => {
        scheduleProgressSave(v);
        if (atEnd && v.status !== 'read') setStatus(v, 'read');
    },
    onAfterControls: (v) => {
        if (v.status === 'unread') setStatus(v, 'in_progress').catch(() => {});
    },
    onAfterRender: (v) => {
        if (v.page === v.numPages && v.status !== 'read') setStatus(v, 'read');
    },
});

// ---------- Networking (logged-in only) ----------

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

function scheduleProgressSave(v) {
    clearTimeout(v.saveTimer);
    v.saveTimer = setTimeout(() => saveProgressNow(v), SAVE_DEBOUNCE_MS);
}

async function saveProgressNow(v, keepalive = false) {
    clearTimeout(v.saveTimer);
    v.saveTimer = null;
    if (v.page === v.lastSavedPage) return;

    const page = v.page;
    try {
        const res = await post({ action: 'progress', last_page: page }, keepalive);
        if (res.ok) v.lastSavedPage = page;
    } catch {
        // Network failure: the next page change will retry.
    }
}

async function setStatus(v, status) {
    try {
        const res = await post({ action: 'status', status });
        if (!res.ok) throw new Error('Status update failed');
        v.status = status;
        updateStatusButton(v);
    } catch {
        errorBox.textContent = 'Could not update reading status. Please try again.';
        errorBox.hidden = false;
    }
}

function updateStatusButton(v) {
    statusLabel.textContent = v.status === 'read' ? 'Mark unread' : 'Mark read';
    btnStatus.setAttribute('aria-pressed', String(v.status === 'read'));
}

// ---------- Page-specific controls ----------

btnStatus.addEventListener('click', () => {
    setStatus(view, view.status === 'read' ? 'unread' : 'read');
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

// Flush a pending save when the page is hidden or closed.
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden' && view.saveTimer) {
        saveProgressNow(view, true);
    }
});