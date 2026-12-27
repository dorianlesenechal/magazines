<?php
/**
 * HTML shell. Variables:
 * @var string      $content  Rendered page output (already escaped by its template).
 * @var string|null $title    Optional page title.
 */

$flashes = flash_pull();
$pageTitle = isset($title) && $title !== '' ? $title . ' · LS.eu Newsstand' : 'LS.eu Newsstand';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?></title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
</head>
<body>
    <?php require APP_ROOT . '/templates/site-header.php'; ?>
    <main class="app-main">
        <?php if ($flashes !== []): ?>
            <div class="flash-area" role="status" aria-live="polite">
                <?php foreach ($flashes as $flash): ?>
                    <div class="flash flash--<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?= $content ?>
    </main>
</body>
</html>
