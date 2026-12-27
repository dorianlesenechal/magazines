<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

// Keep the token out of Referer headers sent to any external resource.
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

const INVALID_LINK_MESSAGE = 'This reset link is invalid or has expired. Please request a new one.';

$basePath = rtrim((string) (parse_url(APP_BASE_URL, PHP_URL_PATH) ?: ''), '/');
$rawToken = (string) ($_GET['token'] ?? '');
$errors = [];
$done = false;
$invalid = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['_csrf'] ?? null)) {
        http_response_code(403);
        exit('Invalid request. Please reload the page and try again.');
    }

    if (PasswordReset::findUsable($rawToken) === null) {
        $invalid = true;
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if (strlen($password) < PasswordReset::minPasswordLength()) {
            $errors[] = 'Password must be at least ' . PasswordReset::minPasswordLength() . ' characters.';
        }
        if (!hash_equals($password, $confirm)) {
            $errors[] = 'Passwords do not match.';
        }

        if ($errors === []) {
            if (PasswordReset::reset($rawToken, $password)) {
                $done = true;
            } else {
                // Token was used or expired between the check and the update.
                $invalid = true;
            }
        }
    }
} else {
    if (PasswordReset::findUsable($rawToken) === null) {
        $invalid = true;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset password · LS.eu Newsstand</title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
</head>
<body>
<?php require APP_ROOT . '/templates/site-header.php'; ?>
<main class="auth">
    <h1>Reset password</h1>

    <?php if ($done): ?>
        <p class="notice" role="status">Your password has been updated.</p>
        <p><a href="<?= htmlspecialchars($basePath . '/login.php', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Sign in</a></p>

    <?php elseif ($invalid): ?>
        <p class="notice notice-error" role="alert"><?= htmlspecialchars(INVALID_LINK_MESSAGE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <p><a href="<?= htmlspecialchars($basePath . '/forgot.php', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Request a new link</a></p>

    <?php else: ?>
        <?php foreach ($errors as $error): ?>
            <p class="notice notice-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <?php endforeach; ?>

        <form method="post" action="" novalidate>
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <label for="password">New password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="<?= PasswordReset::minPasswordLength() ?>" required>
            <label for="password_confirm">Confirm new password</label>
            <input id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" minlength="<?= PasswordReset::minPasswordLength() ?>" required>
            <button type="submit">Set new password</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
