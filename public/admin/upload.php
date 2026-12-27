<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

Auth::requireAdmin();

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Safe string cast for $_POST-derived values: anything that is not a string
 * (for example an injected array) becomes '', instead of triggering a
 * conversion warning that the error handler would turn into a 500.
 */
function postString(mixed $value): string
{
    return is_string($value) ? trim($value) : '';
}

/**
 * Validates and inserts the reviewed rows.
 * Nothing reaches the issues table before this runs.
 *
 * @param array<mixed> $rows Keyed by temp id
 * @return array{saved:int, errors:list<string>, rows:array<string,array<string,mixed>>}
 */
function saveReviewed(array $rows): array
{
    $pdo = Db::pdo();
    $saved = 0;
    $errors = [];
    $rowValues = [];

    $pubStmt = $pdo->prepare('SELECT id, name, periodicity FROM publications WHERE id = ? LIMIT 1');
    $insStmt = $pdo->prepare(
        'INSERT INTO issues
            (publication_id, issue_number, issue_date, is_special, title, pdf_path, page_count, cover, cover_mime)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($rows as $tempId => $row) {
        $tempId = (string) $tempId;
        $pending = Uploads::peek($tempId);
        if ($pending === null || !is_array($row)) {
            $errors[] = 'An upload is no longer available. Upload the file again.';
            continue;
        }

        $rowValues[$tempId] = $row;
        $label = $pending['name'];
        $rowError = null;

        $publicationId = filter_var($row['publication_id'] ?? null, FILTER_VALIDATE_INT);
        $issueNumber = postString($row['issue_number'] ?? null);
        $issueDate = postString($row['issue_date'] ?? null);
        $title = postString($row['title'] ?? null);
        $isSpecial = empty($row['is_special']) ? 0 : 1;
        $pageRaw = postString($row['page_count'] ?? null);
        $pageCount = $pageRaw === '' ? 0 : filter_var($pageRaw, FILTER_VALIDATE_INT);

        $publication = null;

        if (!is_int($publicationId) || $publicationId < 1) {
            $rowError = 'Choose a publication.';
        } elseif ($issueNumber === '' || mb_strlen($issueNumber) > 50) {
            $rowError = 'Issue number is required (max 50 characters).';
        } elseif ($title !== '' && mb_strlen($title) > 200) {
            $rowError = 'Title is too long (max 200 characters).';
        } elseif (!is_int($pageCount) || $pageCount < 0) {
            $rowError = 'Page count must be a whole number.';
        } else {
            $pubStmt->execute([$publicationId]);
            $publication = $pubStmt->fetch(PDO::FETCH_ASSOC);
            if ($publication === false) {
                $rowError = 'Publication not found.';
            } else {
                try {
                    $issueDate = Issues::normaliseDate($issueDate, (string) $publication['periodicity']);
                } catch (IssueException $ex) {
                    $rowError = $ex->getMessage();
                }
                // Blank titles fall back to the "Publication - MM/YYYY" default.
                if ($rowError === null && $title === '') {
                    $title = Issues::defaultTitle((string) $publication['name'], $issueDate, (string) $publication['periodicity']);
                }
            }
        }

        if ($rowError === null) {
            $warning = null;
            try {
                $cover = null;
                $coverMime = null;
                $coverDataUrl = $pending['meta']['cover'] ?? '';
                if (is_string($coverDataUrl) && $coverDataUrl !== '') {
                    $encoded = substr($coverDataUrl, strlen('data:image/jpeg;base64,'));
                    $coverBytes = base64_decode($encoded, true);
                    if ($coverBytes !== false) {
                        try {
                            $processed = Images::process($coverBytes);
                            $cover = $processed['data'];
                            $coverMime = $processed['mime'];
                        } catch (RuntimeException $ex) {
                            error_log('Cover extraction failed for ' . $label . ': ' . $ex->getMessage());
                            $warning = "{$label}: the issue was saved, but its cover could not be processed.";
                        }
                    }
                }

                $insStmt->execute([
                    $publicationId,
                    $issueNumber,
                    $issueDate,
                    $isSpecial,
                    $title,
                    $pending['file'], // random file name, resolved inside storage/pdfs
                    $pageCount,
                    $cover,
                    $coverMime,
                ]);
                Uploads::forget($tempId);
                unset($rowValues[$tempId]);
                $saved++;
                if ($warning !== null) {
                    $errors[] = $warning;
                }
                continue;
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $rowError = "Issue {$issueNumber} already exists for this publication.";
                } else {
                    error_log($ex->getMessage());
                    $rowError = 'Database error. Try again.';
                }
            }
        }

        $errors[] = "{$label}: {$rowError}";
    }

    return ['saved' => $saved, 'errors' => $errors, 'rows' => $rowValues];
}

/**
 * Field values for one review form: submitted values if present, otherwise PDF.js/session prefill.
 *
 * @param array<string,mixed> $pending
 * @param array<string,array<string,mixed>> $rowValues
 * @return array<string,mixed>
 */
function fieldValues(array $pending, string $tempId, array $rowValues): array
{
    if (isset($rowValues[$tempId])) {
        $row = $rowValues[$tempId];
        // Re-render only dates the browser's date input can parse: a value it
        // would silently drop (for example D/M/YYYY from a degraded input)
        // becomes its ISO form, or blank when it cannot be understood.
        $row['issue_date'] = Issues::toIsoDate(postString($row['issue_date'] ?? null)) ?? '';
        return $row;
    }

    $m = $pending['meta'] ?? [];

    // The title starts blank so the "Publication - MM/YYYY" default applies;
    // special issues get a typed title instead.
    return [
        'publication_id' => '',
        'issue_number' => '',
        'issue_date' => $m['issue_date'] ?? '',
        'title' => '',
        'is_special' => '',
        'page_count' => ($m['page_count'] ?? 0) ?: '',
        'author' => $m['author'] ?? '',
    ];
}

$errors = [];
$rowValues = [];
$savedCount = isset($_GET['saved']) ? max(0, (int) $_GET['saved']) : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!Csrf::validate(is_string($csrfToken) ? $csrfToken : null)) {
        http_response_code(400);
        exit('Invalid request token. Reload the page and try again.');
    }

    $action = postString($_POST['action'] ?? null);

    if ($action === 'upload') {
        $meta = Uploads::parseMeta(is_string($_POST['meta'] ?? null) ? $_POST['meta'] : '[]');
        $result = Uploads::store($_FILES['pdfs'] ?? [], $meta);
        $errors = $result['errors'];
    } elseif ($action === 'save') {
        $rows = $_POST['issues'] ?? [];
        $result = saveReviewed(is_array($rows) ? $rows : []);
        $rowValues = $result['rows'];
        $errors = $result['errors'];
        $savedCount = $result['saved'];

        if ($errors === [] && $savedCount > 0) {
            header('Location: upload.php?saved=' . $savedCount, true, 303);
            exit;
        }
    }
}

$pending = Uploads::pending();
$publications = [];
$stmt = Db::pdo()->prepare('SELECT id, name, periodicity FROM publications ORDER BY name');
$stmt->execute();
$publications = $stmt->fetchAll(PDO::FETCH_ASSOC);

$maxMb = (int) (getenv('UPLOAD_MAX_MB') ?: 100);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Upload issues · LS.eu Newsstand</title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
</head>
<body data-max-mb="<?= e($maxMb) ?>">
<?php require APP_ROOT . '/templates/site-header.php'; ?>
<main class="page app-main admin-page">
    <h1>Upload issues</h1>

    <div id="upload-alert" class="alert" role="alert" <?= $errors === [] ? 'hidden' : '' ?>>
        <?php foreach ($errors as $error): ?>
            <p><?= e($error) ?></p>
        <?php endforeach; ?>
    </div>

    <?php if ($savedCount > 0 && $errors === []): ?>
        <p class="notice" role="status"><?= e((string) $savedCount) ?> issue(s) saved.</p>
    <?php endif; ?>

    <form id="upload-form" class="dropzone-form" method="post" action="upload.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
        <input type="hidden" name="action" value="upload">

        <label id="drop-zone" class="drop-zone" tabindex="0">
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                <polyline points="17 8 12 3 7 8"/>
                <line x1="12" y1="3" x2="12" y2="15"/>
            </svg>
            <span>Drop up to <?= e((string) Uploads::MAX_FILES) ?> PDFs here, or choose files</span>
            <input id="pdfs" class="visually-hidden" type="file" name="pdfs[]" accept="application/pdf,.pdf" multiple>
        </label>

        <p id="file-count" class="hint" aria-live="polite"></p>
        <button type="submit" class="button button-primary">Read and review</button>
    </form>

    <?php if ($pending !== []): ?>
        <form id="review-form" method="post" action="upload.php">
            <input type="hidden" name="csrf_token" value="<?= e(Csrf::token()) ?>">
            <input type="hidden" name="action" value="save">

            <?php foreach ($pending as $tempId => $p): ?>
                <?php $v = fieldValues($p, (string) $tempId, $rowValues); ?>
                <fieldset class="review-card">
                    <legend><?= e($p['name']) ?></legend>

                    <label>Publication
                        <select name="issues[<?= e($tempId) ?>][publication_id]" class="review-publication" required>
                            <option value="">Choose…</option>
                            <?php foreach ($publications as $pub): ?>
                                <option value="<?= e($pub['id']) ?>" data-periodicity="<?= e($pub['periodicity']) ?>"
                                    <?= ((string) $v['publication_id'] === (string) $pub['id']) ? 'selected' : '' ?>>
                                    <?= e($pub['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>Issue number
                        <input type="text" name="issues[<?= e($tempId) ?>][issue_number]" maxlength="50" value="<?= e($v['issue_number']) ?>" required>
                    </label>

                    <label>Issue date
                        <input type="date" class="review-issue-date" name="issues[<?= e($tempId) ?>][issue_date]" value="<?= e($v['issue_date']) ?>" required>
                    </label>

                    <label>Title
                        <input type="text" name="issues[<?= e($tempId) ?>][title]" maxlength="200" value="<?= e($v['title']) ?>"
                               placeholder="Leave blank for the default (publication name and issue date)">
                    </label>

                    <label>Author (prefilled, not stored)
                        <input type="text" value="<?= e($v['author']) ?>" readonly>
                    </label>

                    <label>Page count
                        <input type="number" min="0" name="issues[<?= e($tempId) ?>][page_count]" value="<?= e($v['page_count']) ?>">
                    </label>

                    <label class="checkbox">
                        <input type="checkbox" name="issues[<?= e($tempId) ?>][is_special]" value="1" <?= empty($v['is_special']) ? '' : 'checked' ?>>
                        Special issue
                    </label>
                </fieldset>
            <?php endforeach; ?>

            <button type="submit" class="button button-primary">Save issues</button>
        </form>
    <?php endif; ?>
</main>
<script type="module" src="<?= e($siteBasePath) ?>/assets/js/upload.js"></script>
</body>
</html>
