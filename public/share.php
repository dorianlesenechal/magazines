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
</head>
<body class="share-page">
<main class="share-reader" id="share-reader" data-pdf-url="<?= htmlspecialchars($pdfUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <header class="share-reader__toolbar">
        <div>
            <p class="eyebrow">Shared issue · Read only</p>
            <h1><?= htmlspecialchars($issue['title'] ?: $issue['issue_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
            <p><?= htmlspecialchars($issue['publication_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> · <?= htmlspecialchars($issue['issue_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        </div>
        <div class="share-reader__controls">
            <button type="button" class="btn btn--secondary" id="share-prev" aria-label="Previous page" disabled>Previous</button>
            <span>Page <span id="share-page">1</span> of <span id="share-total">…</span></span>
            <button type="button" class="btn btn--secondary" id="share-next" aria-label="Next page" disabled>Next</button>
            <button type="button" class="btn btn--secondary" id="share-zoom-out" aria-label="Zoom out">−</button>
            <button type="button" class="btn btn--secondary" id="share-zoom-in" aria-label="Zoom in">+</button>
            <button type="button" class="btn btn--secondary" id="share-fit-page" aria-label="Fit page" aria-pressed="false">Fit page</button>
        </div>
    </header>
    <p class="share-reader__error" id="share-error" role="alert" hidden>This shared issue could not be loaded.</p>
    <div class="share-reader__stage">
        <canvas id="share-canvas" aria-label="Shared issue page"></canvas>
    </div>
    <div class="share-reader__loading" id="share-loading" role="status" aria-label="Loading issue" hidden>
        <span class="ios-spinner" aria-hidden="true"><?php for ($spoke = 0; $spoke < 12; $spoke++): ?><i></i><?php endfor; ?></span>
    </div>
</main>
<script type="module" src="<?= htmlspecialchars($basePath . '/assets/js/share-viewer.js', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
</body>
</html>
