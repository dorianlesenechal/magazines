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

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Csrf::verify($_POST['_csrf'] ?? null)) {
        http_response_code(419);
        exit('Invalid request. Please reload the page and try again.');
    }

    $postedIssueId = filter_var($_POST['issue_id'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $duration = $_POST['duration'] ?? null;
    if ($postedIssueId !== $issueId || !is_string($duration)) {
        http_response_code(400);
        exit('Invalid share request.');
    }

    try {
        $shareUrl = IssueShares::create((int) $user['id'], $issueId, $duration);
        $_SESSION['created_issue_share'] = ['issue_id' => $issueId, 'url' => $shareUrl];
    } catch (PDOException $e) {
        app_log_throwable($e);
        $_SESSION['issue_share_error'] = ['issue_id' => $issueId, 'text' => 'The share link could not be created. Please try again.'];
    } catch (InvalidArgumentException | IssueShareException $e) {
        $_SESSION['issue_share_error'] = ['issue_id' => $issueId, 'text' => $e->getMessage()];
    }

    header('Location: viewer.php?id=' . $issueId, true, 303);
    exit;
}

// Load issue and its publication.
$stmt = $pdo->prepare(
    'SELECT i.id, i.publication_id, i.issue_number, i.issue_date, i.title, i.page_count,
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
$createdShare = $_SESSION['created_issue_share'] ?? null;
$shareError = $_SESSION['issue_share_error'] ?? null;
unset($_SESSION['created_issue_share'], $_SESSION['issue_share_error']);
$createdShareUrl = is_array($createdShare) && (int) ($createdShare['issue_id'] ?? 0) === $issueId
    ? (string) ($createdShare['url'] ?? '')
    : '';
$shareErrorText = is_array($shareError) && (int) ($shareError['issue_id'] ?? 0) === $issueId
    ? (string) ($shareError['text'] ?? '')
    : '';
$title     = $issue['publication_name'] . ' — ' . $issue['issue_number'];
$pdfUrl    = $basePath . '/pdf.php?id=' . $issueId;
$publicationUrl = $basePath . '/publication?id=' . (int) $issue['publication_id'];
$endpoint  = $basePath . '/api/reading-state.php';

// The logged-in reader is always dark: theme-head.php turns this into the
// dark-only color-scheme hint, and <html> below carries the matching
// data-force-theme attribute that theme.js honours.
$forceNightTheme = true;
?>
<!doctype html>
<html lang="en" data-force-theme="night">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= htmlspecialchars($title . ' · LS.eu Newsstand', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
    <?php // The reader entry imports the shared engine by bare specifier; this
          // import map resolves "reader-core" to the mtime-cache-busted URL so
          // a deployed reader-core.js is never served stale — the same
          // guarantee the ?v= query gives directly-referenced assets. ?>
    <script type="importmap"><?= json_encode(['imports' => ['reader-core' => $assetUrl('js/reader-core.js')]], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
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
        <?php // Back returns to the screen the reader was opened from (library,
              // a publication page, …); viewer.js prefers history.back() and
              // falls back to the library for a reader opened directly. ?>
        <button type="button" class="btn btn--icon" id="btn-back" aria-label="Go back"
                data-fallback="<?= htmlspecialchars($basePath . '/library', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        </button>

        <div class="viewer__title">
            <a class="viewer__pub" href="<?= htmlspecialchars($publicationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($issue['publication_name'], ENT_QUOTES, 'UTF-8') ?></a>
            <span class="viewer__issue"><?= htmlspecialchars($issue['issue_number'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <div class="viewer__controls">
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

            <button type="button" class="btn" id="btn-status">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                <span id="status-label"><?= $status === 'read' ? 'Mark unread' : 'Mark read' ?></span>
            </button>
        </div>
        <details class="viewer-share">
            <summary class="btn btn--secondary">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                Share issue
            </summary>
            <form method="post" action="viewer.php?id=<?= (int) $issueId ?>" class="viewer-share__form">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="issue_id" value="<?= (int) $issueId ?>">
                <label for="share-duration">Link validity</label>
                <select id="share-duration" name="duration" class="select">
                    <option value="15_days">15 days</option>
                    <option value="1_month">1 month</option>
                    <option value="forever">Forever</option>
                </select>
                <button type="submit" class="btn btn-primary">Create share link</button>
                <p class="hint">Anyone with the link can read this issue without signing in.</p>
            </form>
        </details>

        <!-- Mobile overflow: when the read/share actions no longer fit on one
             toolbar row, viewer.js relocates them behind this three-dot
             trigger (the real elements, so their listeners survive). -->
        <details class="viewer-overflow" id="viewer-overflow" hidden>
            <summary class="btn btn--icon" aria-label="More actions">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true" focusable="false"><circle cx="12" cy="5" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="12" cy="19" r="1.7"/></svg>
            </summary>
            <div class="viewer-overflow__menu" id="viewer-overflow-menu"></div>
        </details>
    </header>

    <aside class="viewer__thumbnails" id="page-thumbnails" aria-label="Issue pages" hidden>
        <h2 class="viewer__thumbnails-title">Pages</h2>
        <div class="viewer__thumbnail-list" id="thumbnail-list"></div>
    </aside>

    <?php if ($createdShareUrl !== '' || $shareErrorText !== ''): ?>
        <section class="viewer-share-result" aria-live="polite">
            <?php if ($createdShareUrl !== ''): ?>
                <p>Share link created. Anyone with this link can read the issue until it expires.</p>
                <label class="visually-hidden" for="share-url">Share link</label>
                <input id="share-url" type="url" readonly value="<?= htmlspecialchars($createdShareUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <button type="button" class="btn btn-primary" id="share-copy">Copy link</button>
                <span id="share-copy-status" role="status"></span>
            <?php else: ?>
                <p role="alert"><?= htmlspecialchars($shareErrorText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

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

<script type="module" src="<?= htmlspecialchars($assetUrl('js/viewer.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
</body>
</html>
