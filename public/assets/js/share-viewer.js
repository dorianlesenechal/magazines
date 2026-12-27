// Keep share metadata and the reader on the same vendored PDF.js build
// (public/assets/pdfjs/, served from this origin).
import * as pdfjsLib from '../pdfjs/pdf.min.mjs';

pdfjsLib.GlobalWorkerOptions.workerSrc = new URL(
    '../pdfjs/pdf.worker.min.mjs',
    import.meta.url
).href;

const root = document.getElementById('share-reader');
const stage = document.querySelector('.share-reader__stage');
const canvas = document.getElementById('share-canvas');
const context = canvas.getContext('2d');
const pageLabel = document.getElementById('share-page');
const totalLabel = document.getElementById('share-total');
const error = document.getElementById('share-error');
const previous = document.getElementById('share-prev');
const next = document.getElementById('share-next');
const zoomIn = document.getElementById('share-zoom-in');
const zoomOut = document.getElementById('share-zoom-out');

let pdf;
let currentPage = 1;
let zoom = 1;
let renderTask;
let renderVersion = 0;

function updateControls() {
    pageLabel.textContent = String(currentPage);
    previous.disabled = currentPage <= 1;
    next.disabled = !pdf || currentPage >= pdf.numPages;
}

async function render() {
    if (!pdf) return;
    const version = ++renderVersion;
    if (renderTask) {
        renderTask.cancel();
    }

    try {
        const page = await pdf.getPage(currentPage);
        if (version !== renderVersion) return;
        const baseViewport = page.getViewport({ scale: 1 });
        const scale = Math.min((stage.clientWidth - 32) / baseViewport.width, 2) * zoom;
        const viewport = page.getViewport({ scale: Math.max(scale, 0.1) });
        const pixelRatio = window.devicePixelRatio || 1;

        canvas.width = Math.floor(viewport.width * pixelRatio);
        canvas.height = Math.floor(viewport.height * pixelRatio);
        canvas.style.width = `${Math.floor(viewport.width)}px`;
        canvas.style.height = `${Math.floor(viewport.height)}px`;
        context.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0);

        renderTask = page.render({
            canvasContext: context,
            viewport,
        });
        await renderTask.promise;
    } catch (reason) {
        if (version === renderVersion && reason?.name !== 'RenderingCancelledException') {
            error.hidden = false;
            console.error(reason);
        }
    } finally {
        if (version === renderVersion) {
            renderTask = null;
        }
    }
}

previous.addEventListener('click', () => {
    currentPage = Math.max(1, currentPage - 1);
    updateControls();
    render();
});
next.addEventListener('click', () => {
    currentPage = Math.min(pdf.numPages, currentPage + 1);
    updateControls();
    render();
});
zoomIn.addEventListener('click', () => {
    zoom = Math.min(zoom * 1.25, 4);
    render();
});
zoomOut.addEventListener('click', () => {
    zoom = Math.max(zoom / 1.25, 0.25);
    render();
});
window.addEventListener('resize', render);

try {
    pdf = await pdfjsLib.getDocument({
        url: root.dataset.pdfUrl,
        withCredentials: true,
        isImageDecoderSupported: false,
    }).promise;
    totalLabel.textContent = String(pdf.numPages);
    updateControls();
    await render();
} catch (reason) {
    error.hidden = false;
    console.error(reason);
}
