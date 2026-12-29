<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

$token = $_GET['token'] ?? null;
if (!is_string($token)) {
    http_response_code(404);
    exit('Share link not found or expired.');
}

$issue = IssueShares::findActiveByToken($token);
if ($issue === null) {
    http_response_code(404);
    exit('Share link not found or expired.');
}

$basePath = rtrim((string) (parse_url(APP_BASE_URL, PHP_URL_PATH) ?: ''), '/');
$pdfUrl = $basePath . '/share-pdf.php?token=' . rawurlencode($token);
$title = (string) $issue['publication_name'] . ' — ' . (string) $issue['issue_number'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= htmlspecialchars($title . ' · Shared issue', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
    <?php // The reader entry imports the shared engine by bare specifier; this
          // import map resolves "reader-core" to the mtime-cache-busted URL so
          // a deployed reader-core.js is never served stale — the same
          // guarantee the ?v= query gives directly-referenced assets. ?>
    <script type="importmap"><?= json_encode(['imports' => ['reader-core' => $assetUrl('js/reader-core.js')]], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
</head>
<body class="share-page">
<main id="viewer"
      class="viewer"
      data-pdf-url="<?= htmlspecialchars($pdfUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

    <header class="viewer__toolbar">
        <div class="viewer__title">
            <span class="viewer__pub">Shared issue · Read only</span>
            <span class="viewer__issue"><?= htmlspecialchars($issue['title'] ?: $issue['issue_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>

        <div class="viewer__controls">
            <label class="visually-hidden" for="theme-select">Appearance</label>
            <select class="select viewer__theme-select" id="theme-select" data-theme-select>
                <option value="system">Auto</option>
                <option value="day">Light</option>
                <option value="night">Dark</option>
            </select>
            <button type="button" class="btn btn--icon" id="btn-thumbnails" aria-label="Show page thumbnails" aria-expanded="false" aria-controls="page-thumbnails">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="8" rx="1"/><rect x="14" y="3" width="7" height="8" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            </button>
            <details class="viewer-display" id="viewer-display" hidden>
                <summary class="viewer-display__trigger" aria-label="Display">
                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                </summary>
                <div class="viewer-display__menu" id="viewer-display-menu"></div>
            </details>
            <button type="button" class="btn btn--icon" id="btn-zoom-out" aria-label="Zoom out">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3M8 11h6"/></svg>
            </button>
            <button type="button" class="btn btn--icon" id="btn-zoom-in" aria-label="Zoom in">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3M11 8v6M8 11h6"/></svg>
            </button>
            <button type="button" class="btn btn--icon" id="btn-fit" aria-label="Fit width" aria-pressed="true">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18M7 8l-4 4 4 4M17 8l4 4-4 4"/></svg>
            </button>
            <button type="button" class="btn btn--icon" id="btn-fit-page" aria-label="Fit page" aria-pressed="false">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/></svg>
            </button>
        </div>
    </header>

    <aside class="viewer__thumbnails" id="page-thumbnails" aria-label="Issue pages" hidden>
        <h2 class="viewer__thumbnails-title">Pages</h2>
        <div class="viewer__thumbnail-list" id="thumbnail-list"></div>
    </aside>

    <div class="viewer__stage" id="stage">
        <div class="viewer__pages" id="pdf-pages"></div>
        <p class="viewer__error" id="viewer-error" role="alert" hidden></p>
    </div>

    <nav class="viewer__navbar" aria-label="Page navigation">
        <button type="button" class="btn btn--icon" id="btn-prev" aria-label="Previous page">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        </button>
        <label class="visually-hidden" for="page-input">Page number</label>
        <input class="viewer__page-input" id="page-input" type="number" min="1" value="1" inputmode="numeric">
        <span class="viewer__page-total">of <span id="page-total" aria-live="polite">–</span></span>
        <button type="button" class="btn btn--icon" id="btn-next" aria-label="Next page">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
        </button>
    </nav>

    <div class="viewer__loading" id="viewer-loading" role="status" aria-label="Loading issue" hidden>
        <span class="ios-spinner" aria-hidden="true"><?php for ($spoke = 0; $spoke < 12; $spoke++): ?><i></i><?php endfor; ?></span>
    </div>

</main>
<script type="module" src="<?= htmlspecialchars($assetUrl('js/share-viewer.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
</body>
</html>
