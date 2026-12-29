// Public share reader entry point. Everything — spread model, rendering,
// thumbnails, zoom/fit, navigation and control wiring — comes from the shared
// reader-core.js engine. There are no account concerns here (no reading state,
// no progress, no status, no share form), so this file only supplies the DOM
// and the token-gated PDF URL. The appearance control in the toolbar is a
// [data-theme-select] that theme.js wires and persists automatically.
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