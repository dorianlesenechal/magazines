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
    } elseif ($editing === null) {
        $errors[] = 'Create issues by uploading their PDF files.';
    } else {
        $data = [
            'publication_id' => $_POST['publication_id'] ?? '',
            'issue_number' => (string) ($_POST['issue_number'] ?? ''),
            'issue_date' => (string) ($_POST['issue_date'] ?? ''),
            'is_special' => isset($_POST['is_special']),
            'title' => (string) ($_POST['title'] ?? ''),
        ];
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

$publications = Db::pdo()->query('SELECT id, name FROM publications ORDER BY name')->fetchAll();
$issues = Issues::all();
$formAction = $editing !== null ? 'issues.php?id=' . (int) $editing['id'] : 'issues.php';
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
            <select name="publication_id" required>
                <option value="">Select a publication</option>
                <?php foreach ($publications as $pub): ?>
                    <option value="<?= (int) $pub['id'] ?>"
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
            <input type="date" name="issue_date" required
                   value="<?= e($values['issue_date']) ?>">
        </label>

        <label>
            Title
            <input type="text" name="title" maxlength="255" required
                   value="<?= e($values['title']) ?>">
        </label>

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

    <h2>Issues</h2>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th scope="col">Date</th>
                <th scope="col">Publication</th>
                <th scope="col">Number</th>
                <th scope="col">Title</th>
                <th scope="col">Special</th>
                <th scope="col"><span class="visually-hidden">Actions</span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($issues as $issue): ?>
                <tr>
                    <td><?= e($issue['issue_date']) ?></td>
                    <td><?= e($issue['publication_name']) ?></td>
                    <td><?= e($issue['issue_number']) ?></td>
                    <td><?= e($issue['title']) ?></td>
                    <td><?= $issue['is_special'] ? 'Yes' : 'No' ?></td>
                    <td><a href="issues.php?id=<?= (int) $issue['id'] ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
