<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

Auth::requireAdmin();

/** Escapes output for HTML. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirectTo(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

// Single-issue admin screen: edit an issue's details or delete it. Reached
// from the "Edit issue" button on the issue detail page; there is no issue
// list here — the library page serves that role.
$errors = [];

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$issue = $id === false ? null : Issues::find((int) $id);
if ($issue === null) {
    http_response_code(404);
    exit('Issue not found.');
}

$values = [
    'publication_id' => $issue['publication_id'],
    'issue_number' => $issue['issue_number'],
    'issue_date' => $issue['issue_date'],
    'is_special' => (bool) $issue['is_special'],
    'title' => $issue['title'],
    'page_count' => $issue['page_count'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_csrf'] ?? null)) {
        $errors[] = 'Your session has expired. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        if (!Issues::delete((int) $issue['id'])) {
            $errors[] = 'Issue not found.';
        } else {
            redirectTo('../library');
        }
    } else {
        // Monthly issues are edited with month/year selects; irregular ones
        // with a date input. Both are posted, so resolve the periodicity
        // server-side and only read the active pair.
        $postedPublicationId = filter_var($_POST['publication_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $postedPeriodicity = 'irregular';
        if ($postedPublicationId !== false) {
            $periodicityStmt = Db::pdo()->prepare('SELECT periodicity FROM publications WHERE id = ?');
            $periodicityStmt->execute([$postedPublicationId]);
            $postedPeriodicity = (string) $periodicityStmt->fetchColumn();
        }

        $data = [
            'publication_id' => $_POST['publication_id'] ?? '',
            'issue_number' => (string) ($_POST['issue_number'] ?? ''),
            'issue_date' => is_string($_POST['issue_date'] ?? null) ? $_POST['issue_date'] : '',
            'is_special' => isset($_POST['is_special']),
            'title' => (string) ($_POST['title'] ?? ''),
            'page_count' => (string) ($_POST['page_count'] ?? ''),
        ];

        if ($postedPeriodicity === 'monthly') {
            // The month picker posts "YYYY-MM"; Issues::normalise() accepts
            // it and pads the day to the first of the month.
            $data['issue_date'] = is_string($_POST['issue_month'] ?? null)
                ? trim($_POST['issue_month'])
                : '';
        }

        $values = $data;

        try {
            $cover = null;
            if (isset($_FILES['cover']) && $_FILES['cover']['error'] !== UPLOAD_ERR_NO_FILE) {
                $cover = Images::fromUpload($_FILES['cover']);
            }

            Issues::update((int) $issue['id'], $data, $cover);
            redirectTo('../issue?id=' . (int) $issue['id']);
        } catch (IssueException | RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }
}

$publications = Db::pdo()->query('SELECT id, name, periodicity FROM publications ORDER BY name')->fetchAll();

$selectedPublication = null;
foreach ($publications as $publication) {
    if ((string) $publication['id'] === (string) $values['publication_id']) {
        $selectedPublication = $publication;
        break;
    }
}
$selectedPeriodicity = $selectedPublication !== null ? (string) $selectedPublication['periodicity'] : 'irregular';

// Placeholder previewing the default title used when the field is left blank.
$titlePlaceholder = 'Leave blank for the default (publication name and issue date)';
if ($selectedPublication !== null && (string) $values['issue_date'] !== '') {
    try {
        $titlePlaceholder = Issues::defaultTitle(
            (string) $selectedPublication['name'],
            (string) $values['issue_date'],
            $selectedPeriodicity
        );
    } catch (Exception) {
        // Unparseable date: keep the generic placeholder.
    }
}

$formAction = 'issue.php?id=' . (int) $issue['id'];

// The month picker shows "YYYY-MM", derived from the stored ISO date.
$editMonthValue = substr((string) $values['issue_date'], 0, 7);

// The card's legend names the issue, the way the upload review card's
// legend names the uploaded file. A blank posted title (failed save) falls
// back to the stored one so the legend is never empty.
$legendTitle = trim((string) $values['title']);
if ($legendTitle === '') {
    $legendTitle = (string) $issue['title'];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit issue · LS.eu Newsstand</title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
</head>
<body>
<?php require APP_ROOT . '/templates/site-header.php'; ?>
<main class="container app-main admin-page">
    <h1>Edit issue</h1>

    <?php if ($errors !== []): ?>
        <ul class="errors" role="alert">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data" class="form admin-panel admin-form">
        <?= Csrf::field() ?>

        <?php // The edit form mirrors the upload review card (settings.php,
              // Upload tab): same dashed card, same field order, same date
              // controls with their grey format hints. The legend names the
              // issue the way the card's legend names the uploaded file. ?>
        <fieldset class="review-card">
            <legend><?= e($legendTitle) ?></legend>

            <label>
                Publication
                <select name="publication_id" id="issue-publication" required>
                    <option value="">Choose…</option>
                    <?php foreach ($publications as $pub): ?>
                        <option value="<?= (int) $pub['id'] ?>" data-periodicity="<?= e($pub['periodicity']) ?>"
                            <?= (string) $values['publication_id'] === (string) $pub['id'] ? 'selected' : '' ?>>
                            <?= e($pub['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>
                Issue number
                <input type="text" name="issue_number" maxlength="64" required
                       value="<?= e($values['issue_number']) ?>">
            </label>

            <label>
                Issue date
                <?php // `required` must only sit on visible controls: browsers block
                      // submission over an invalid control they cannot focus — and show
                      // no bubble for it — so a hidden required field would make the
                      // save button appear dead. The script below keeps `required` in
                      // step with `hidden` when the publication changes.
                      //
                      // Native date/month inputs ignore the placeholder attribute, so
                      // the expected format is a grey overlay hint inside each box
                      // (shown only while the field is empty and unfocused); the
                      // wrapper hides together with its input, so an empty one never
                      // leaves a gap row in the label grid. ?>
                <span class="date-hint-wrap"<?= $selectedPeriodicity === 'monthly' ? '' : ' hidden' ?>>
                    <input type="month" id="issue-month" name="issue_month" value="<?= e($editMonthValue) ?>"
                           <?= $selectedPeriodicity === 'monthly' ? ' required' : ' hidden' ?>>
                    <span class="date-hint" aria-hidden="true">MM/YYYY</span>
                </span>
                <span class="date-hint-wrap"<?= $selectedPeriodicity === 'monthly' ? ' hidden' : '' ?>>
                    <input type="date" id="issue-date" name="issue_date" value="<?= e($values['issue_date']) ?>"
                           <?= $selectedPeriodicity === 'monthly' ? ' hidden' : ' required' ?>>
                    <span class="date-hint" aria-hidden="true">DD/MM/YYYY</span>
                </span>
            </label>

            <label>
                Title
                <input type="text" name="title" maxlength="255"
                       value="<?= e($values['title']) ?>"
                       placeholder="<?= e($titlePlaceholder) ?>">
            </label>

            <label>
                Page count
                <input type="number" min="0" name="page_count" value="<?= e($values['page_count']) ?>">
            </label>

            <label class="checkbox">
                <input type="checkbox" name="is_special" value="1" <?= $values['is_special'] ? 'checked' : '' ?>>
                Special issue
            </label>

            <label>
                Cover image (WebP or JPEG, resized to 400 px wide, max 150 KB)
                <input type="file" name="cover" accept="image/webp,image/jpeg">
            </label>
            <?php if (!empty($issue['cover_mime'])): ?>
                <p class="hint">A cover is stored. Upload a new file to replace it.</p>
            <?php endif; ?>
        </fieldset>

        <p class="form-actions">
            <button type="submit" class="button-primary">Save changes</button>
            <a class="btn btn--secondary" href="../issue?id=<?= (int) $issue['id'] ?>">Cancel</a>
            <?php // The delete action travels as the submit button's own name/value
                  // pair; formnovalidate keeps deletion possible even when a field
                  // is temporarily empty. ?>
            <button type="submit" name="action" value="delete" class="btn btn-danger" formnovalidate
                    onclick="return confirm('Delete this issue and its PDF? This cannot be undone.');">
                Delete issue
            </button>
        </p>
    </form>
</main>
<script>
(() => {
    const publication = document.getElementById('issue-publication');
    const date = document.getElementById('issue-date');
    const month = document.getElementById('issue-month');
    if (!publication || !date || !month) return;
    // The format hints live in wrappers around the inputs; a wrapper
    // hides together with its input so the empty one leaves no gap row
    // in the label grid.
    const monthWrap = month.closest('.date-hint-wrap');
    const dateWrap = date.closest('.date-hint-wrap');
    // Browsers without month pickers (Firefox) degrade the month control to
    // a plain text field showing the raw "YYYY-MM" value; present it as
    // MM/YYYY — the format the hint advertises and the server parses — so
    // the box never reads as a different date format than it saves.
    const monthPickerProbe = document.createElement('input');
    monthPickerProbe.type = 'month';
    if (monthPickerProbe.type !== 'month' && /^\d{4}-\d{2}$/.test(month.value)) {
        month.value = month.value.slice(5) + '/' + month.value.slice(0, 4);
    }
    const updateDateInput = () => {
        // Monthly issues edit with a month picker (MM/YYYY); irregular ones
        // with a date input.
        //
        // `required` follows `hidden` in step: a hidden control must never carry it,
        // because browsers block submission over an invalid control they cannot focus
        // — and show no validation bubble for it — which would make the save button
        // appear dead.
        const monthly = publication.selectedOptions[0]?.dataset.periodicity === 'monthly';
        month.hidden = !monthly;
        month.required = monthly;
        date.hidden = monthly;
        date.required = !monthly;
        if (monthWrap) monthWrap.hidden = !monthly;
        if (dateWrap) dateWrap.hidden = monthly;
    };
    publication.addEventListener('change', updateDateInput);
})();
</script>
</body>
</html>