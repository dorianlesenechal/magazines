<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

Auth::requireAdmin();

/** Escape for HTML output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$errors = [];
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$editing = null;

$values = [
    'publication_id' => '',
    'issue_number' => '',
    'issue_date' => '',
    'is_special' => false,
    'title' => '',
];

if ($id > 0) {
    $editing = Issues::find($id);
    if ($editing === null) {
        http_response_code(404);
        exit('Issue not found.');
    }
    $values = [
        'publication_id' => $editing['publication_id'],
        'issue_number' => $editing['issue_number'],
        'issue_date' => $editing['issue_date'],
        'is_special' => (bool) $editing['is_special'],
        'title' => $editing['title'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_csrf'] ?? null)) {
        $errors[] = 'Your session has expired. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $deleteId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($deleteId === false) {
            $errors[] = 'Choose a valid issue to delete.';
        } elseif (!Issues::delete((int) $deleteId)) {
            $errors[] = 'Issue not found.';
        } else {
            $_SESSION['flash'] = 'Issue deleted.';
            header('Location: issues.php');
            exit;
        }
    } elseif ($editing === null) {
        $errors[] = 'Create issues by uploading their PDF files.';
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
        ];

        if ($postedPeriodicity === 'monthly') {
            $month = filter_var($_POST['issue_month'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 12],
            ]);
            $year = filter_var($_POST['issue_year'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 2000, 'max_range' => 2100],
            ]);
            $data['issue_date'] = ($month !== false && $year !== false)
                ? sprintf('%04d-%02d-01', $year, $month)
                : '';
        }

        $values = $data;

        try {
            $cover = null;
            if (isset($_FILES['cover']) && $_FILES['cover']['error'] !== UPLOAD_ERR_NO_FILE) {
                $cover = Images::fromUpload($_FILES['cover']);
            }

            Issues::update($editing['id'], $data, $cover);
            $_SESSION['flash'] = 'Issue updated.';

            header('Location: issues.php');
            exit;
        } catch (IssueException | RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$publications = Db::pdo()->query('SELECT id, name, periodicity FROM publications ORDER BY name')->fetchAll();
$issues = Issues::all();

// Display mode for the issue list (?view=grid|table). Invalid values fall back to the grid.
$view = $_GET['view'] ?? 'grid';
if (!is_string($view) || !in_array($view, ['grid', 'table'], true)) {
    $view = 'grid';
}
$issueDateLabel = static function (array $issue): string {
    return $issue['periodicity'] === 'monthly'
        ? (new DateTimeImmutable((string) $issue['issue_date']))->format('m/Y')
        : (string) $issue['issue_date'];
};

$selectedPublication = null;
$selectedPeriodicity = 'irregular';
foreach ($publications as $publication) {
    if ((string) $publication['id'] === (string) $values['publication_id']) {
        $selectedPublication = $publication;
        $selectedPeriodicity = (string) $publication['periodicity'];
        break;
    }
}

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
$formAction = $editing !== null ? 'issues.php?id=' . (int) $editing['id'] : 'issues.php';

// Month/year selects give monthly issues an unambiguous MM/YYYY editing
// format (the native month input renders in the browser's own locale).
$editMonth = substr((string) $values['issue_date'], 5, 2);
$editYear = substr((string) $values['issue_date'], 0, 4);
$yearOptions = range((int) date('Y') - 8, (int) date('Y') + 1);
if (preg_match('/^\d{4}$/', $editYear) && !in_array((int) $editYear, $yearOptions, true)) {
    $yearOptions[] = (int) $editYear;
    sort($yearOptions);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($editing !== null ? 'Edit issue' : 'Issues') . ' · LS.eu Newsstand') ?></title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
</head>
<body>
<?php require APP_ROOT . '/templates/site-header.php'; ?>
<main class="container app-main admin-page">
    <h1><?= e($editing !== null ? 'Edit issue' : 'Issues') ?></h1>

    <?php if ($flash !== null): ?>
        <p class="flash" role="status"><?= e($flash) ?></p>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <ul class="errors" role="alert">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($editing === null): ?>
        <p>Issues require a stored PDF. Use the upload workflow to add a PDF and its issue details.</p>
        <p><a class="button-primary" href="upload.php">Upload PDF issues</a></p>
    <?php else: ?>
    <form method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data" class="form admin-panel admin-form">
        <input type="hidden" name="_csrf" value="<?= e(Csrf::token()) ?>">

        <label>
            Publication
            <select name="publication_id" id="issue-publication" required>
                <option value="">Select a publication</option>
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
            <span class="issue-date-monthly" id="issue-date-monthly"<?= $selectedPeriodicity === 'monthly' ? '' : ' hidden' ?>>
                <select id="issue-month" name="issue_month" required aria-label="Month">
                    <?php for ($monthNumber = 1; $monthNumber <= 12; $monthNumber++): ?>
                        <?php $monthValue = sprintf('%02d', $monthNumber); ?>
                        <option value="<?= $monthValue ?>"<?= $editMonth === $monthValue ? ' selected' : '' ?>><?= $monthValue ?></option>
                    <?php endfor; ?>
                </select>
                <span aria-hidden="true">/</span>
                <select id="issue-year" name="issue_year" required aria-label="Year">
                    <?php foreach ($yearOptions as $yearOption): ?>
                        <option value="<?= $yearOption ?>"<?= $editYear === (string) $yearOption ? ' selected' : '' ?>><?= $yearOption ?></option>
                    <?php endforeach; ?>
                </select>
            </span>
            <input type="date" id="issue-date" name="issue_date" required<?= $selectedPeriodicity === 'monthly' ? ' hidden' : '' ?>
                   value="<?= e($values['issue_date']) ?>">
        </label>

        <label>
            Title
            <input type="text" name="title" maxlength="255"
                   value="<?= e($values['title']) ?>"
                   placeholder="<?= e($titlePlaceholder) ?>">
        </label>
        <p class="hint">Special issues can have their own title. Leave blank to use the default.</p>

        <label class="checkbox">
            <input type="checkbox" name="is_special" value="1" <?= $values['is_special'] ? 'checked' : '' ?>>
            Special issue
        </label>

        <label>
            Cover image (WebP or JPEG, resized to 400 px wide, max 150 KB)
            <input type="file" name="cover" accept="image/webp,image/jpeg">
        </label>
        <?php if ($editing !== null && !empty($editing['cover_mime'])): ?>
            <p class="hint">A cover is stored. Upload a new file to replace it.</p>
        <?php endif; ?>

        <button type="submit" class="button-primary">
            <?= e($editing !== null ? 'Save changes' : 'Create issue') ?>
        </button>
        <?php if ($editing !== null): ?>
            <a class="btn btn--secondary" href="issues.php">Cancel</a>
        <?php endif; ?>
    </form>
    <?php endif; ?>

    <?php if ($issues === []): ?>
        <h2>Issues</h2>
        <p>No issues yet.</p>
    <?php else: ?>
        <div class="admin-toolbar">
            <h2>Issues</h2>
            <nav class="admin-view-toggle" aria-label="Issue display">
                <a class="btn<?= $view === 'grid' ? ' btn-primary' : ' btn--ghost' ?>"
                   href="?view=grid"
                   aria-current="<?= $view === 'grid' ? 'page' : 'false' ?>">Grid</a>
                <a class="btn<?= $view === 'table' ? ' btn-primary' : ' btn--ghost' ?>"
                   href="?view=table"
                   aria-current="<?= $view === 'table' ? 'page' : 'false' ?>">Table</a>
            </nav>
        </div>

        <?php if ($view === 'grid'): ?>
            <ul class="admin-issue-grid" role="list">
                <?php foreach ($issues as $issue): ?>
                    <?php $issueId = (int) $issue['id']; ?>
                    <li class="admin-issue-card">
                        <span class="admin-issue-card__cover">
                            <?php if (!empty($issue['cover_mime'])): ?>
                                <img src="../cover.php?issue=<?= $issueId ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <span class="book-cover-placeholder" aria-hidden="true"><?= e($issue['publication_name']) ?></span>
                            <?php endif; ?>
                        </span>
                        <p class="admin-issue-card__meta">
                            <?= e($issue['publication_name']) ?> · <?= e($issue['issue_number']) ?> · <?= e($issueDateLabel($issue)) ?>
                        </p>
                        <?php if ($issue['is_special']): ?>
                            <p class="admin-issue-card__special">Special issue</p>
                        <?php endif; ?>
                        <div class="admin-row-actions admin-issue-card__actions">
                            <a class="btn btn-primary btn-small" href="../viewer.php?id=<?= $issueId ?>">Read</a>
                            <details class="issue-menu">
                                <summary class="issue-menu__button" aria-label="Actions for issue <?= $issueId ?>">
                                    <svg class="issue-menu__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>
                                </summary>
                                <div class="issue-menu__items">
                                    <a class="issue-menu__item" href="issues.php?id=<?= $issueId ?>">Edit</a>
                                    <form method="post" action="issues.php"
                                          onsubmit="return confirm('Delete this issue and its PDF? This cannot be undone.');">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $issueId ?>">
                                        <button type="submit" class="issue-menu__item issue-menu__item--danger">
                                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                                            Delete issue
                                        </button>
                                    </form>
                                </div>
                            </details>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th scope="col"><span class="visually-hidden">Cover</span></th>
                        <th scope="col">Date</th>
                        <th scope="col">Publication</th>
                        <th scope="col">Number</th>
                        <th scope="col">Special</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($issues as $issue): ?>
                        <?php $issueId = (int) $issue['id']; ?>
                        <tr>
                            <td>
                                <span class="admin-thumb">
                                    <?php if (!empty($issue['cover_mime'])): ?>
                                        <img src="../cover.php?issue=<?= $issueId ?>" alt="" loading="lazy">
                                    <?php else: ?>
                                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                                    <?php endif; ?>
                                </span>
                            </td>
                            <td><?= e($issueDateLabel($issue)) ?></td>
                            <td class="admin-table-pub-name"><?= e($issue['publication_name']) ?></td>
                            <td><?= e($issue['issue_number']) ?></td>
                            <td><?= $issue['is_special'] ? 'Yes' : 'No' ?></td>
                            <td>
                                <div class="admin-row-actions">
                                    <a class="btn btn-primary btn-small" href="../viewer.php?id=<?= $issueId ?>">Read</a>
                                    <details class="issue-menu">
                                        <summary class="issue-menu__button" aria-label="Actions for issue <?= $issueId ?>">
                                            <svg class="issue-menu__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>
                                        </summary>
                                        <div class="issue-menu__items">
                                            <a class="issue-menu__item" href="issues.php?id=<?= $issueId ?>">Edit</a>
                                            <form method="post" action="issues.php"
                                                  onsubmit="return confirm('Delete this issue and its PDF? This cannot be undone.');">
                                                <?= Csrf::field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= $issueId ?>">
                                                <button type="submit" class="issue-menu__item issue-menu__item--danger">
                                                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                                                    Delete issue
                                                </button>
                                            </form>
                                        </div>
                                    </details>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main>
<script>
(() => {
    // Three-dot issue menus: close on outside click or Escape, and flip the
    // popup above the button when it would overflow the viewport (table rows
    // near the bottom, where .table-wrap would otherwise clip it).
    document.querySelectorAll('.issue-menu').forEach((menu) => {
        document.addEventListener('click', (event) => {
            if (menu.open && !menu.contains(event.target)) menu.removeAttribute('open');
        });
        menu.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menu.open) {
                menu.removeAttribute('open');
                menu.querySelector('summary')?.focus();
            }
        });
        menu.addEventListener('toggle', () => {
            if (!menu.open) return;
            const popup = menu.querySelector('.issue-menu__items');
            popup.classList.remove('issue-menu__items--above');
            if (popup.getBoundingClientRect().bottom > window.innerHeight - 8) {
                popup.classList.add('issue-menu__items--above');
            }
        });
    });

    const publication = document.getElementById('issue-publication');
    const date = document.getElementById('issue-date');
    const monthlyFields = document.getElementById('issue-date-monthly');
    if (!publication || !date || !monthlyFields) return;
    const updateDateInput = () => {
        // Monthly issues edit with MM/YYYY selects; irregular ones with a date input.
        const monthly = publication.selectedOptions[0]?.dataset.periodicity === 'monthly';
        monthlyFields.hidden = !monthly;
        date.hidden = monthly;
    };
    publication.addEventListener('change', updateDateInput);
})();
</script>
</body>
</html>
