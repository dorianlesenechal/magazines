<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$user = Auth::requireLogin();
$pdo = Db::pdo();

// Validate issue id from query string.
$issueId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($issueId === false || $issueId === null || $issueId < 1) {
    http_response_code(404);
    exit('Issue not found.');
}

// Load issue and its publication.
$stmt = $pdo->prepare(
    'SELECT i.id, i.issue_number, i.issue_date, i.title, i.page_count,
            p.name AS publication_name
       FROM issues i
       JOIN publications p ON p.id = i.publication_id
      WHERE i.id = ?
      LIMIT 1'
);
$stmt->execute([$issueId]);
$issue = $stmt->fetch(PDO::FETCH_ASSOC);

if ($issue === false) {
    http_response_code(404);
    exit('Issue not found.');
}

// Load per-user reading state.
$stmt = $pdo->prepare(
    'SELECT status, last_page FROM user_issue_state WHERE user_id = ? AND issue_id = ? LIMIT 1'
);
$stmt->execute([(int) $user['id'], $issueId]);
$state = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['status' => 'unread', 'last_page' => 1];

$status    = in_array($state['status'], ['unread', 'in_progress', 'read'], true) ? $state['status'] : 'unread';
$pageCount = max(0, (int) $issue['page_count']);
$lastPage  = max(1, (int) $state['last_page']);
if ($pageCount > 0) {
    $lastPage = min($lastPage, $pageCount);
}

$basePath = rtrim((string) (parse_url(APP_BASE_URL, PHP_URL_PATH) ?: ''), '/');
$csrfToken = Csrf::token();
$title     = $issue['publication_name'] . ' — ' . $issue['issue_number'];
$pdfUrl    = $basePath . '/pdf.php?id=' . $issueId;
$endpoint  = $basePath . '/api/reading-state.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= htmlspecialchars($title . ' · LS.eu Newsstand', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
</head>
<body class="viewer-page">
<?php require APP_ROOT . '/templates/site-header.php'; ?>
<main id="viewer"
      class="viewer"
      data-issue-id="<?= htmlspecialchars((string) $issueId, ENT_QUOTES, 'UTF-8') ?>"
      data-pdf-url="<?= htmlspecialchars($pdfUrl, ENT_QUOTES, 'UTF-8') ?>"
      data-endpoint="<?= htmlspecialchars($endpoint, ENT_QUOTES, 'UTF-8') ?>"
      data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
      data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"
      data-last-page="<?= htmlspecialchars((string) $lastPage, ENT_QUOTES, 'UTF-8') ?>"
      data-page-count="<?= htmlspecialchars((string) $pageCount, ENT_QUOTES, 'UTF-8') ?>">

    <header class="viewer__toolbar">
        <a class="btn btn--icon" href="<?= htmlspecialchars($basePath . '/library', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" aria-label="Back to library">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        </a>

        <div class="viewer__title">
            <span class="viewer__pub"><?= htmlspecialchars($issue['publication_name'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="viewer__issue"><?= htmlspecialchars($issue['issue_number'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <div class="viewer__controls">
            <button type="button" class="btn btn--icon" id="btn-prev" aria-label="Previous page">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </button>
            <label class="visually-hidden" for="page-input">Page number</label>
            <input class="viewer__page-input" id="page-input" type="number" min="1" value="1" inputmode="numeric">
            <span class="viewer__page-total">of <span id="page-total" aria-live="polite">–</span></span>
            <button type="button" class="btn btn--icon" id="btn-next" aria-label="Next page">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </button>

            <button type="button" class="btn btn--icon" id="btn-zoom-out" aria-label="Zoom out">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3M8 11h6"/></svg>
            </button>
            <button type="button" class="btn btn--icon" id="btn-zoom-in" aria-label="Zoom in">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3M11 8v6M8 11h6"/></svg>
            </button>
            <button type="button" class="btn btn--icon" id="btn-fit" aria-label="Fit width" aria-pressed="true">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18M7 8l-4 4 4 4M17 8l4 4-4 4"/></svg>
            </button>

            <button type="button" class="btn" id="btn-status">
                <span id="status-label"><?= $status === 'read' ? 'Mark unread' : 'Mark read' ?></span>
            </button>
        </div>
    </header>

    <div class="viewer__stage" id="stage">
        <canvas id="pdf-canvas" aria-label="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>"></canvas>
        <p class="viewer__error" id="viewer-error" role="alert" hidden></p>
    </div>
</main>

<script type="module" src="<?= htmlspecialchars($basePath . '/assets/js/viewer.js', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
</body>
</html>
