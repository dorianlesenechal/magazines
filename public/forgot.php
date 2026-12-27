<?php
declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use App\Csrf;
use App\PasswordReset;

header('Referrer-Policy: no-referrer');

const FORGOT_MESSAGE = 'If an account matches that email address, a password reset link has been sent.';

$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['_csrf'] ?? null)) {
        http_response_code(403);
        exit('Invalid request. Please reload the page and try again.');
    }

    try {
        PasswordReset::request((string) ($_POST['email'] ?? ''));
    } catch (Throwable $e) {
        // Log only the error class; never the address or any token.
        error_log('Forgot-password failure: ' . $e::class);
    }

    // Always the same response, whatever the outcome.
    $message = FORGOT_MESSAGE;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot password</title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<main class="auth">
    <h1>Forgot password</h1>

    <?php if ($message !== null): ?>
        <p class="notice" role="status"><?= htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <?php else: ?>
        <form method="post" action="/forgot" novalidate>
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required>
            <button type="submit">Send reset link</button>
        </form>
    <?php endif; ?>

    <p><a href="/login">Back to sign in</a></p>
</main>
</body>
</html>
