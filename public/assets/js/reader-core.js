// reader-core.js — the shared reader engine used by BOTH the logged-in viewer
// (viewer.js) and the public share reader (share-viewer.js). It owns the
// spread model, PDF.js rendering, lazy thumbnails, zoom/fit, navigation and
// the standard event wiring. Everything account-specific (reading state,
// progress saving, status, the share-link form) is injected through hooks, so
// this module stays free of any account logic and the two entry points stay
// thin. Change the layout or rendering here and both readers change together —
// that is the point of the shared module.
//
// PDF.js 6.5.438 is vendored under public/assets/pdfjs/ and served from this
// origin (no third-party CDN at runtime). Update deliberately: replace both
// files with the same version and verify their checksums before deploying.
import * as pdfjsLib from '../pdfjs/pdf.min.mjs';

pdfjsLib.GlobalWorkerOptions.workerSrc = new URL(
    '../pdfjs/pdf.worker.min.mjs',
    import.meta.url
).href;

export const ZOOM_STEP = 1.25;
export const ZOOM_MIN = 0.25;
export const ZOOM_MAX = 4;
// Gap (in CSS px) between the two pages of a spread; must match the
// `.viewer__pages` gap in app.css.
export const SPREAD_GAP = 16;
// Reader layout chosen on the Settings page ("magazine" renders spreads;
// "single" shows one page at a time). Magazine is the default. Signed-in
// users get their choice from their account (theme-head.php renders it as
// window.__LS_READER_MODE__); this key is the device-level fallback used
// when no account preference exists.
export const READER_MODE_KEY = 'ls-eu-newsstand-reader-mode';

export function readReaderMode() {
    const accountMode = window.__LS_READER_MODE__;
    if (accountMode === 'single' || accountMode === 'magazine') {
        return accountMode;
    }
    try {
        const stored = localStorage.getItem(READER_MODE_KEY);
        if (stored === 'single' || stored === 'magazine') {
            return stored;
        }
    } catch {
        // localStorage unavailable, fall through to default
    }
    // Default to single page on mobile/tablet, magazine on desktop
    const isSmallScreen = window.matchMedia('(max-width: 899px)').matches;
    return isSmallScreen ? 'single' : 'magazine';
}

/**
 * Build and start the reader engine. Call once per reader page; it wires the
 * standard controls, loads the PDF and renders the first spread immediately.
 * @param {Object} config
 * @param {Object} config.els Every DOM element the engine drives (all required).
 * @param {string} config.pdfUrl Same-origin URL of the PDF stream.
 * @param {number} [config.startPage=1] Page to resume at, clamped to range.
 * @param {string} [config.status='unread'] Initial reading status (logged-in).
 * @param {string} [config.loadErrorMessage] Shown when the PDF cannot load.
 * @param {(view:Object)=>void} [config.onBeforeLoad] Before the PDF fetch.
 * @param {(view:Object,atEnd:boolean)=>void} [config.onNavigate] After a move.
 * @param {(view:Object)=>void} [config.onAfterControls] After controls build.
 * @param {(view:Object)=>void} [config.onAfterRender] After the first render.
 * @returns {{view:Object,goTo:Function,goToSpread:Function,setZoom:Function,updateControls:Function}}
 */
export function createReader(config) {
    const {
        els,
        pdfUrl,
        startPage = 1,
        status = 'unread',
        loadErrorMessage = 'The issue could not be loaded.',
        onBeforeLoad = null,
        onNavigate = null,
        onAfterControls = null,
        onAfterRender = null,
    } = config;

    // Destructured so the engine functions below read exactly as they always
    // have (stage, pageInput, ...); this keeps the shared port faithful.
    const {
        stage, pagesContainer, pageInput, pageTotal, errorBox,
        btnPrev, btnNext, btnZoomIn, btnZoomOut, btnFit, btnFitPage,
        loadingOverlay, btnThumbnails, thumbnailPanel, thumbnailList,
    } = els;

    const view = {
        pdf: null,
        numPages: 0,
        readerMode: readReaderMode(),
        spreads: [],
        spreadIndex: 0,
        page: 1,
        fitWidth: false,
        fitPage: true,
        zoom: 1,
        currentScale: 0,
        renderTask: null,
        rendering: false,
        pendingPage: null,
        thumbnailObserver: null,
        canvases: [],
        // Optional state used only by the logged-in reader; inert elsewhere.
        saveTimer: null,
        lastSavedPage: 0,
        status,
    };

    /**
     * The magazine spread model: the first and last pages stand alone and the
     * pages between them are paired side by side; an odd leftover before the
     * last page becomes its own single spread. Used by the reader in magazine
     * view and — always — by the thumbnail navbar, which maps the issue the
     * way it is bound whatever the reading mode.
     * @param {number} numPages
     * @returns {number[][]}
     */
    function magazineSpreads(numPages) {
        const spreads = [];
        if (numPages <= 0) return spreads;
        if (numPages === 1) {
            spreads.push([1]);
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
     * Build the spread list for the reader: magazine view pairs pages
     * (magazineSpreads); single view returns one page per spread.
     * @param {number} numPages
     * @returns {number[][]}
     */
    function buildSpreads(numPages) {
        if (view.readerMode === 'single' && numPages > 1) {
            const spreads = [];
            for (let page = 1; page <= numPages; page += 1) {
                spreads.push([page]);
            }
            return spreads;
        }
        return magazineSpreads(numPages);
    }

    /**
     * @param {number} pageNumber
     * @returns {number}
     */
    function spreadIndexForPage(pageNumber) {
        const index = view.spreads.findIndex((spread) => spread.includes(pageNumber));
        return index === -1 ? 0 : index;
    }

    // ---------- UI helpers ----------

    function showError(message) {
        errorBox.textContent = message;
        errorBox.hidden = false;
    }

    function setLoading(visible) {
        if (loadingOverlay) loadingOverlay.hidden = !visible;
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
    }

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

        // One row per magazine spread — the navbar always maps the issue the
        // way it is bound (first and last page alone, the rest paired),
        // whatever the reading mode, so the strip reads like a table of
        // contents instead of a long single-file strip. The pages of a row
        // touch (see .viewer-thumbnail-spread), marking each spread as one
        // unit against the list gap that separates spreads.
        magazineSpreads(view.numPages).forEach((spread) => {
            const row = document.createElement('div');
            row.className = 'viewer-thumbnail-spread';
            spread.forEach((pageNumber) => {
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
                row.append(button);
                view.thumbnailObserver?.observe(button);
            });
            thumbnailList.append(row);
        });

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
     * The stage's content box. clientWidth/clientHeight include padding, so
     * subtract the real computed padding instead of a hardcoded constant: a
     * stale constant overshoots when the stage padding differs from what was
     * assumed, and fit-to-page then leaves dead space between the page and
     * the navbar.
     * @returns {{width: number, height: number}}
     */
    function stageContentBox() {
        const styles = window.getComputedStyle(stage);
        return {
            width: Math.max(1, stage.clientWidth
                - parseFloat(styles.paddingLeft)
                - parseFloat(styles.paddingRight)),
            height: Math.max(1, stage.clientHeight
                - parseFloat(styles.paddingTop)
                - parseFloat(styles.paddingBottom)),
        };
    }

    /**
     * Compute the render scale shared by every page of the current spread.
     * @param {Array<{width: number, height: number}>} baseViewports
     * @returns {number}
     */
    function computeSpreadScale(baseViewports) {
        const totalWidth = baseViewports.reduce((sum, base) => sum + base.width, 0)
            + SPREAD_GAP * Math.max(0, baseViewports.length - 1);
        const content = stageContentBox();
        if (view.fitWidth) {
            return content.width / totalWidth;
        }
        if (view.fitPage) {
            // Whole spread visible: limited by whichever dimension is tighter.
            const tallest = Math.max(...baseViewports.map((base) => base.height));
            return Math.min(content.width / totalWidth, content.height / tallest);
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
    }

    async function renderSpread() {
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
     * page is shown. The optional onNavigate hook lets the logged-in reader
     * save progress and auto-mark read without the engine knowing about it.
     * @param {number} pageNumber
     */
    function goTo(pageNumber) {
        if (!view.numPages) return;
        const target = Math.min(Math.max(1, pageNumber), view.numPages);
        view.page = target;
        view.spreadIndex = spreadIndexForPage(target);
        // A zoomed-in stage can be scrolled sideways; land every page turn on
        // the new spread's top-left corner instead of inheriting the old scroll.
        stage.scrollLeft = 0;
        stage.scrollTop = 0;
        updateControls();
        renderSpread();
        onNavigate?.(view, (view.spreads[view.spreadIndex] ?? []).includes(view.numPages));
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
    }

    // ---------- Event wiring ----------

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

    btnThumbnails.addEventListener('click', () => {
        const opening = thumbnailPanel.hidden;
        thumbnailPanel.hidden = !opening;
        btnThumbnails.setAttribute('aria-expanded', String(opening));
        if (opening) {
            thumbnailList.querySelector('.is-current')?.scrollIntoView({ block: 'nearest', inline: 'center' });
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

    // ---------- Touch swipe navigation ----------
    // Swipe left/right on the stage to turn pages. The gesture is only
    // counted when the browser did not take the pointer over for native
    // scrolling (which fires pointercancel): in the default fit modes the
    // spread fits the stage, so a horizontal drag is never consumed and
    // always reaches this handler; when zoomed in the stage scrolls and
    // panning wins — the toolbar turns pages there. Mouse input is ignored
    // on purpose: click-drag should never flip pages. A second pointer
    // mid-gesture means a multi-touch gesture (e.g. pinch), not a swipe.
    const SWIPE_MIN_DISTANCE = 40;
    let swipe = null;

    stage.addEventListener('pointerdown', (event) => {
        if (event.pointerType !== 'touch' && event.pointerType !== 'pen') return;
        if (swipe !== null) {
            swipe = null;
            return;
        }
        swipe = { id: event.pointerId, x: event.clientX, y: event.clientY };
    });

    stage.addEventListener('pointercancel', () => {
        swipe = null;
    });

    stage.addEventListener('pointerup', (event) => {
        if (swipe === null || event.pointerId !== swipe.id) return;
        const dx = event.clientX - swipe.x;
        const dy = event.clientY - swipe.y;
        swipe = null;
        if (Math.abs(dx) < SWIPE_MIN_DISTANCE) return;
        if (Math.abs(dx) <= Math.abs(dy)) return; // vertical-ish drag, not a turn
        goToSpread(view.spreadIndex + (dx < 0 ? 1 : -1));
    });

    // Re-fit on viewport resize when in a fit mode.
    let resizeFrame = null;
    window.addEventListener('resize', () => {
        if ((!view.fitWidth && !view.fitPage) || !view.pdf) return;
        cancelAnimationFrame(resizeFrame);
        resizeFrame = requestAnimationFrame(() => renderSpread());
    });

    // ---------- Startup ----------

    async function init() {
        onBeforeLoad?.(view);
        setLoading(true);

        try {
            view.pdf = await pdfjsLib.getDocument({
                url: pdfUrl,
                withCredentials: true,
                isImageDecoderSupported: false,
            }).promise;
        } catch (err) {
            setLoading(false);
            showError(loadErrorMessage);
            console.error('PDF load failed for', pdfUrl, err);
            return;
        }

        view.numPages = view.pdf.numPages;
        view.spreads = buildSpreads(view.numPages);
        view.page = Math.min(Math.max(1, startPage), view.numPages);
        view.spreadIndex = spreadIndexForPage(view.page);
        view.lastSavedPage = view.page;
        createPageThumbnails();
        updateControls();

        onAfterControls?.(view);

        await renderSpread();
        setLoading(false);

        onAfterRender?.(view);
    }

    init();

    return { view, goTo, goToSpread, setZoom, updateControls };
}