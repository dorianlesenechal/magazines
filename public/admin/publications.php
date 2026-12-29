<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

Auth::requireRole('admin');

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

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/** @return array{type:string,message:string}|null */
function takeFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

$self = 'publications.php';
$errors = [];
$form = null;      // Values to render in the form (on edit or after failed save)
$formId = 0;       // 0 = create mode

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::check()) {
        http_response_code(419);
        exit('Your form session has expired. Reload the page and try again.');
    }

    $op = (string) ($_POST['op'] ?? '');

    if ($op === 'delete') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        try {
            if ($id !== false && $id !== null && Publications::delete((int) $id)) {
                setFlash('success', 'Publication deleted.');
            } else {
                setFlash('error', 'Publication not found.');
            }
        } catch (RuntimeException $e) {
            setFlash('error', $e->getMessage());
        }
        redirectTo($self);
    }

    if ($op === 'save') {
        $formId = (int) ($_POST['id'] ?? 0);
        [$clean, $errors] = Publications::validate($_POST);

        $logo = null;
        try {
            $logo = Images::fromUpload($_FILES['logo'] ?? null);
        } catch (RuntimeException $e) {
            $errors['logo'] = $e->getMessage();
        }

        if ($formId > 0 && Publications::get($formId) === null) {
            http_response_code(404);
            exit('Publication not found.');
        }

        if ($errors === []) {
            try {
                if ($formId > 0) {
                    Publications::update($formId, $clean, $logo);
                    setFlash('success', 'Publication updated.');
                } else {
                    Publications::create($clean, $logo);
                    setFlash('success', 'Publication created.');
                }
                redirectTo($self);
            } catch (RuntimeException | PDOException $e) {
                $errors['form'] = 'The publication could not be saved. Please try again.';
            }
        }

        // Re-render the form with the submitted values
        $form = $_POST;
    }
}

$action = (string) ($_GET['action'] ?? 'list');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'edit') {
    $formId = (int) ($_GET['id'] ?? 0);
    $existing = $formId > 0 ? Publications::get($formId) : null;
    if ($existing === null) {
        http_response_code(404);
        exit('Publication not found.');
    }
    $form = $existing;
    $action = 'form';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'new') {
    $form = ['periodicity' => 'monthly'];
    $action = 'form';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $form !== null) {
    $action = 'form';
}

$flash = takeFlash();

// Display mode for the publication list (?view=grid|table). Invalid values fall back to the grid.
$view = $_GET['view'] ?? 'grid';
if (!is_string($view) || !in_array($view, ['grid', 'table'], true)) {
    $view = 'grid';
}

$publications = $action === 'list' ? Publications::list(true) : [];
$currentLogo = ($action === 'form' && $formId > 0) ? Publications::logo($formId) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Publications · LS.eu Newsstand</title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
</head>
<body>
<?php require APP_ROOT . '/templates/site-header.php'; ?>
<main class="container app-main admin-page">
    <div class="admin-title-row">
        <h1>Publications</h1>
        <a class="btn btn--icon" href="?action=new" aria-label="Add publication" title="Add publication">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        </a>
    </div>

    <?php if ($flash !== null): ?>
        <p class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></p>
    <?php endif; ?>

    <?php if ($action === 'list' && $publications !== []): ?>
        <div class="admin-list-header">
            <nav class="admin-view-toggle" aria-label="Publication display">
                <a class="btn<?= $view === 'grid' ? ' btn-primary' : ' btn--ghost' ?>"
                   href="?view=grid"
                   aria-current="<?= $view === 'grid' ? 'page' : 'false' ?>">Grid</a>
                <a class="btn<?= $view === 'table' ? ' btn-primary' : ' btn--ghost' ?>"
                   href="?view=table"
                   aria-current="<?= $view === 'table' ? 'page' : 'false' ?>">Table</a>
            </nav>
        </div>

        <?php if ($publications === []): ?>
            <p>No publications yet.</p>
        <?php elseif ($view === 'table'): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th scope="col"><span class="visually-hidden">Logo</span></th>
                        <th scope="col">Name</th>
                        <th scope="col">Periodicity</th>
                        <th scope="col">Flags</th>
                        <th scope="col">Website</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($publications as $pub): ?>
                        <tr>
                            <td>
                                <span class="admin-thumb admin-thumb--logo">
                                    <?php if (!empty($pub['logo']) && !empty($pub['logo_mime'])): ?>
                                        <img src="data:<?= e($pub['logo_mime']) ?>;base64,<?= base64_encode((string) $pub['logo']) ?>"
                                             alt="" loading="lazy">
                                    <?php else: ?>
                                        <span aria-hidden="true">–</span>
                                    <?php endif; ?>
                                </span>
                            </td>
                            <td><a href="<?= e('../publication?id=' . (int) $pub['id']) ?>"><?= e($pub['name']) ?></a></td>
                            <td><?= e(ucfirst((string) $pub['periodicity'])) ?></td>
                            <td>
                                <?php if ((int) $pub['is_subscriber'] === 1 || (int) $pub['is_out_of_print'] === 1): ?>
                                    <div class="pub-tag-row">
                                        <?php if ((int) $pub['is_subscriber'] === 1): ?>
                                            <span class="pub-tag pub-tag--subscriber">
                                                <svg class="pub-tag__seal" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M19.15 13.92 A2.45 2.45 0 0 1 17.23 17.23 A2.45 2.45 0 0 1 13.92 19.15 A2.45 2.45 0 0 1 10.08 19.15 A2.45 2.45 0 0 1 6.77 17.23 A2.45 2.45 0 0 1 4.85 13.92 A2.45 2.45 0 0 1 4.85 10.08 A2.45 2.45 0 0 1 6.77 6.77 A2.45 2.45 0 0 1 10.08 4.85 A2.45 2.45 0 0 1 13.92 4.85 A2.45 2.45 0 0 1 17.23 6.77 A2.45 2.45 0 0 1 19.15 10.08 A2.45 2.45 0 0 1 19.15 13.92 Z"/><path d="M8.3 12.3l2.7 2.7 4.9-5.6" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                Subscriber
                                            </span>
                                        <?php endif; ?>
                                        <?php if ((int) $pub['is_out_of_print'] === 1): ?>
                                            <span class="pub-tag pub-tag--out-of-print">Out of print</span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    –
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($pub['website'])): ?>
                                    <a href="<?= e($pub['website']) ?>" rel="noopener noreferrer" target="_blank"><?= e($pub['website']) ?></a>
                                <?php else: ?>
                                    –
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <ul class="publication-grid" role="list">
                <?php foreach ($publications as $pub): ?>
                    <li class="publication-card">
                        <div class="publication-card__logo">
                            <?php if (!empty($pub['logo']) && !empty($pub['logo_mime'])): ?>
                                <img src="data:<?= e($pub['logo_mime']) ?>;base64,<?= base64_encode((string) $pub['logo']) ?>"
                                     alt="" loading="lazy">
                            <?php endif; ?>
                        </div>
                        <h2 class="publication-card__name">
                            <a class="publication-card__link" href="<?= e('../publication?id=' . (int) $pub['id']) ?>">
                                <?= e($pub['name']) ?>
                            </a>
                        </h2>
                        <p class="publication-card__periodicity"><?= e(ucfirst((string) $pub['periodicity'])) ?></p>
                        <?php if ((int) $pub['is_subscriber'] === 1 || (int) $pub['is_out_of_print'] === 1): ?>
                            <p class="publication-card__flags">
                                <?php if ((int) $pub['is_subscriber'] === 1): ?>
                                    <span class="pub-tag pub-tag--subscriber">
                                        <svg class="pub-tag__seal" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M19.15 13.92 A2.45 2.45 0 0 1 17.23 17.23 A2.45 2.45 0 0 1 13.92 19.15 A2.45 2.45 0 0 1 10.08 19.15 A2.45 2.45 0 0 1 6.77 17.23 A2.45 2.45 0 0 1 4.85 13.92 A2.45 2.45 0 0 1 4.85 10.08 A2.45 2.45 0 0 1 6.77 6.77 A2.45 2.45 0 0 1 10.08 4.85 A2.45 2.45 0 0 1 13.92 4.85 A2.45 2.45 0 0 1 17.23 6.77 A2.45 2.45 0 0 1 19.15 10.08 A2.45 2.45 0 0 1 19.15 13.92 Z"/><path d="M8.3 12.3l2.7 2.7 4.9-5.6" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        Subscriber
                                    </span>
                                <?php endif; ?>
                                <?php if ((int) $pub['is_out_of_print'] === 1): ?>
                                    <span class="pub-tag pub-tag--out-of-print">Out of print</span>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                        <?php if (!empty($pub['website'])): ?>
                            <a class="publication-card__website" href="<?= e($pub['website']) ?>" rel="noopener noreferrer" target="_blank">
                                <?= e($pub['website']) ?>
                            </a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

    <?php elseif ($action === 'form'): ?>
        <?php $isEdit = $formId > 0; ?>
        <h2><?= $isEdit ? 'Edit publication' : 'New publication' ?></h2>

        <?php if (isset($errors['form'])): ?>
            <p class="flash flash-error" role="alert"><?= e($errors['form']) ?></p>
        <?php endif; ?>

        <form class="admin-panel admin-form" method="post" action="<?= e($self) ?>" enctype="multipart/form-data" novalidate>
            <?= Csrf::field() ?>
            <input type="hidden" name="op" value="save">
            <input type="hidden" name="id" value="<?= (int) $formId ?>">

            <div class="field">
                <label for="name">Name <span aria-hidden="true">*</span></label>
                <input type="text" id="name" name="name" maxlength="150" required
                       value="<?= e($form['name'] ?? '') ?>"
                       <?= isset($errors['name']) ? 'aria-invalid="true" aria-describedby="err-name"' : '' ?>>
                <?php if (isset($errors['name'])): ?>
                    <p id="err-name" class="field-error"><?= e($errors['name']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="4" maxlength="5000"><?= e($form['description'] ?? '') ?></textarea>
                <?php if (isset($errors['description'])): ?>
                    <p class="field-error"><?= e($errors['description']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="periodicity">Periodicity</label>
                <select id="periodicity" name="periodicity">
                    <?php foreach (Publications::PERIODICITIES as $p): ?>
                        <option value="<?= e($p) ?>" <?= (($form['periodicity'] ?? '') === $p) ? 'selected' : '' ?>>
                            <?= e(ucfirst($p)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['periodicity'])): ?>
                    <p class="field-error"><?= e($errors['periodicity']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="website">Website</label>
                <input type="url" id="website" name="website" maxlength="255" placeholder="https://example.com"
                       value="<?= e($form['website'] ?? '') ?>">
                <?php if (isset($errors['website'])): ?>
                    <p class="field-error"><?= e($errors['website']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label><input type="checkbox" name="is_subscriber" value="1"
                        <?= !empty($form['is_subscriber']) && $form['is_subscriber'] !== '0' ? 'checked' : '' ?>>
                    I am a subscriber (label only)</label>
            </div>

            <div class="field">
                <label><input type="checkbox" name="is_out_of_print" value="1"
                        <?= !empty($form['is_out_of_print']) && $form['is_out_of_print'] !== '0' ? 'checked' : '' ?>>
                    Out of print (label only)</label>
            </div>

            <div class="field">
                <label for="logo">Logo</label>
                <?php if ($currentLogo !== null): ?>
                    <p>
                        <img src="data:<?= e($currentLogo['mime']) ?>;base64,<?= base64_encode($currentLogo['data']) ?>"
                             alt="Current logo" class="publication-logo-preview">
                    </p>
                <?php endif; ?>
                <input type="file" id="logo" name="logo" accept="image/jpeg,image/png,image/webp"
                       <?= isset($errors['logo']) ? 'aria-invalid="true"' : '' ?>>
                <small>JPEG, PNG or WebP, up to 5 MB. Resized to 400 px wide, stored at 150 KB maximum.<?= $isEdit ? ' Leave empty to keep the current logo.' : '' ?></small>
                <?php if (isset($errors['logo'])): ?>
                    <p class="field-error"><?= e($errors['logo']) ?></p>
                <?php endif; ?>
            </div>

            <p class="form-actions">
                <button type="submit" class="btn">Save publication</button>
                <a class="btn btn--secondary" href="<?= e($self) ?>">Cancel</a>
            </p>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
