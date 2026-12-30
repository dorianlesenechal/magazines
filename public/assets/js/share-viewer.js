// Public share reader entry point. Everything — spread model, rendering,
// thumbnails, zoom/fit, navigation and control wiring — comes from the shared
// reader-core.js engine. There are no account concerns here (no reading state,
// no progress, no status, no share form), so this file only supplies the DOM
// and the token-gated PDF URL. The reader is always dark — share.php forces
// the night theme (data-force-theme on <html>, honoured by theme.js), so the
// toolbar carries no appearance control.
// Bare specifier: share.php's <head> renders an import map resolving
// "reader-core" to the mtime-cache-busted reader-core.js URL, so this shared
// engine is never served stale after a deploy (same guarantee as ?v= assets).
import { createReader } from 'reader-core';

const root = document.getElementById('viewer');

createReader({
    els: {
        stage: document.getElementById('stage'),
        pagesContainer: document.getElementById('pdf-pages'),
        pageInput: document.getElementById('page-input'),
        pageTotal: document.getElementById('page-total'),
        errorBox: document.getElementById('viewer-error'),
        btnPrev: document.getElementById('btn-prev'),
        btnNext: document.getElementById('btn-next'),
        btnZoomIn: document.getElementById('btn-zoom-in'),
        btnZoomOut: document.getElementById('btn-zoom-out'),
        btnFit: document.getElementById('btn-fit'),
        btnFitPage: document.getElementById('btn-fit-page'),
        loadingOverlay: document.getElementById('viewer-loading'),
        btnThumbnails: document.getElementById('btn-thumbnails'),
        thumbnailPanel: document.getElementById('page-thumbnails'),
        thumbnailList: document.getElementById('thumbnail-list'),
    },
    pdfUrl: root.dataset.pdfUrl,
    startPage: 1,
    loadErrorMessage: 'This shared issue could not be loaded.',
});

// ---------- Display menu (mobile) ----------
// On narrow screens the zoom and fit controls collapse into the gear-triggered
// display menu: the real buttons move into it (so reader-core's listeners keep
// working and no ids are duplicated) and return to the controls row — after
// the thumbnails button, in their original order — when the viewport widens
// again. The shared reader has no overflow menu, so this is its only
// toolbar-relocation behaviour.
const display = document.getElementById('viewer-display');
const displayMenu = document.getElementById('viewer-display-menu');
const displayButtons = [
    document.getElementById('btn-zoom-out'),
    document.getElementById('btn-zoom-in'),
    document.getElementById('btn-fit'),
    document.getElementById('btn-fit-page'),
];

function setDisplayGrouped(grouped) {
    if (grouped === !display.hidden) return;
    if (grouped) {
        displayMenu.append(...displayButtons);
        display.hidden = false;
    } else {
        display.open = false;
        let anchor = document.getElementById('btn-thumbnails');
        for (const button of displayButtons) {
            anchor.after(button);
            anchor = button;
        }
        display.hidden = true;
    }
}

const mobileQuery = window.matchMedia('(max-width: 720px)');
const syncDisplay = () => setDisplayGrouped(mobileQuery.matches);
mobileQuery.addEventListener('change', syncDisplay);
syncDisplay();

// Keep the menu out of the way: close it after an action, on outside clicks
// and on Escape (same pattern as the logged-in reader's overflow menu).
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