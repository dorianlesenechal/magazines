<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

header('Referrer-Policy: no-referrer');

const FORGOT_MESSAGE = 'If an account matches that email address, a password reset link has been sent.';

$message = null;
$basePath = rtrim((string) (parse_url(APP_BASE_URL, PHP_URL_PATH) ?: ''), '/');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['_csrf'] ?? null)) {
        http_response_code(403);
        exit('Invalid request. Please reload the page and try again.');
    }

    try {
        $message = PasswordReset::request((string) ($_POST['email'] ?? ''));
    } catch (Throwable $e) {
        // Log only the error class; never the address or any token.
        error_log('Forgot-password failure: ' . $e::class);
        $message = FORGOT_MESSAGE;
    }

    // Always the same response, whatever the outcome.
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot password · LS.eu Newsstand</title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
</head>
<body>
<?php require APP_ROOT . '/templates/site-header.php'; ?>
<main class="auth">
    <h1>Forgot password</h1>

    <?php if ($message !== null): ?>
        <p class="notice" role="status"><?= htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <?php else: ?>
        <form method="post" action="<?= htmlspecialchars($basePath . '/forgot.php', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" novalidate>
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required>
            <button type="submit">Send reset link</button>
        </form>
    <?php endif; ?>

    <p><a href="<?= htmlspecialchars($basePath . '/login.php', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Back to sign in</a></p>
</main>
</body>
</html>
