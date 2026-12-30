// Logged-in reader entry point. The spread model, rendering, thumbnails,
// zoom/fit, navigation and standard control wiring all live in the shared
// reader-core.js engine; this file only supplies the page's DOM, the account
// configuration, and the behaviours that exist solely here: the back button,
// progress saving, read-status updates and the share-link copy button.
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

// Back returns to the screen the reader was opened from (library, a
// publication page, …). history.length only counts this tab's entries, so a
// reader opened directly (e.g. in a new tab) falls back to the library.
const btnBack = document.getElementById('btn-back');
btnBack?.addEventListener('click', () => {
    if (window.history.length > 1) {
        window.history.back();
    } else {
        window.location.assign(btnBack.dataset.fallback);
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

// Flush a pending save when the page is hidden or closed.
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden' && view.saveTimer) {
        saveProgressNow(view, true);
    }
});

// ---------- Mobile overflow menu ----------
// On narrow screens the "Mark read" and "Share issue" actions can outgrow a
// single toolbar row. When they do, both are relocated — the real elements,
// not clones, so the listeners above keep working and no ids are duplicated —
// into a three-dot menu; when there is room again they return to their
// original spots. Fit is measured against the controls row, which carries
// the mark-read button on mobile.
const controlsRow = document.querySelector('.viewer__controls');
const overflow = document.getElementById('viewer-overflow');
const overflowMenu = document.getElementById('viewer-overflow-menu');
const shareDetails = document.querySelector('.viewer-share');
const mobileQuery = window.matchMedia('(max-width: 720px)');

let statusButtonWidth = 0; // cached while the button sits in the controls row

const isCollapsed = () => !overflow.hidden;

function columnGap() {
    return parseFloat(getComputedStyle(controlsRow).columnGap) || 0;
}

function cacheStatusWidth() {
    if (btnStatus.parentElement === controlsRow) statusButtonWidth = btnStatus.offsetWidth;
}

/** Combined width of the controls row's current children. */
function childrenWidth() {
    let width = 0;
    for (const child of controlsRow.children) width += child.offsetWidth;
    return width;
}

/** True when the controls row, mark-read included, exceeds one line. */
function expandedOverflows() {
    const width = childrenWidth() + columnGap() * (controlsRow.children.length - 1);
    return width > controlsRow.clientWidth;
}

/** True when restoring mark-read to the controls row would still overflow. */
function collapsedWouldOverflow() {
    const width = childrenWidth() + statusButtonWidth
        + columnGap() * controlsRow.children.length; // one extra gap for it
    return width > controlsRow.clientWidth;
}

function setCollapsed(collapsed) {
    if (collapsed === isCollapsed()) return;
    if (collapsed) {
        cacheStatusWidth();
        overflowMenu.append(btnStatus, shareDetails);
        overflow.hidden = false;
    } else {
        overflow.open = false;
        controlsRow.append(btnStatus);
        controlsRow.insertAdjacentElement('afterend', shareDetails);
        overflow.hidden = true;
        cacheStatusWidth();
    }
}

function syncOverflow() {
    if (!mobileQuery.matches) {
        setCollapsed(false);
        return;
    }
    if (isCollapsed()) {
        if (!collapsedWouldOverflow()) setCollapsed(false);
    } else if (expandedOverflows()) {
        setCollapsed(true);
    }
    cacheStatusWidth();
}

mobileQuery.addEventListener('change', syncOverflow);
new ResizeObserver(syncOverflow).observe(controlsRow);
syncOverflow();

// Keep the menu out of the way: close it after an action, on outside clicks
// and on Escape (same pattern as the admin issue menu).
btnStatus.addEventListener('click', () => { overflow.open = false; });
document.addEventListener('click', (event) => {
    if (overflow.open && !overflow.contains(event.target)) overflow.open = false;
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && overflow.open) {
        overflow.open = false;
        overflow.querySelector('summary')?.focus();
    }
});

// ---------- Display menu (mobile) ----------
// On narrow screens the zoom and fit controls collapse into the gear-triggered
// display menu. Same relocation pattern as the overflow above: the real
// elements move (so reader-core's listeners keep working and no ids are
// duplicated), and they return to the controls row — after the thumbnails
// button, in their original order — when the viewport widens again.
const display = document.getElementById('viewer-display');
const displayMenu = document.getElementById('viewer-display-menu');
const displayButtons = [btnZoomOut, btnZoomIn, btnFit, btnFitPage];

function setDisplayGrouped(grouped) {
    if (grouped === !display.hidden) return;
    if (grouped) {
        displayMenu.append(...displayButtons);
        display.hidden = false;
    } else {
        display.open = false;
        let anchor = btnThumbnails;
        for (const button of displayButtons) {
            anchor.after(button);
            anchor = button;
        }
        display.hidden = true;
    }
}

const syncDisplay = () => setDisplayGrouped(mobileQuery.matches);
mobileQuery.addEventListener('change', syncDisplay);
syncDisplay();

// Keep the menu out of the way: close it after an action, on outside clicks
// and on Escape (same pattern as the overflow menu above).
for (const button of displayButtons) {
    button.addEventListener('click', () => { display.open = false; });
}
document.addEventListener('click', (event) => {
    if (display.open && !display.contains(event.target)) display.open = false;
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && display.open) {
        display.open = false;
        display.querySelector('summary')?.focus();
    }
});