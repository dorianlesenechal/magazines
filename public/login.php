<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Settings.php';
require_once __DIR__ . '/../src/Csrf.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/NewsFeed.php';

$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

Auth::startSession();

if (Auth::user() !== null) {
    header('Location: ./');
    exit;
}

$error = null;
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate()) {
        $error = 'Your form has expired. Please try again.';
    } else {
        $identifier = trim((string)($_POST['identifier'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $result = Auth::attempt($identifier, $password);

        if ($result === Auth::RESULT_OK) {
            // "Latest news" feed: refresh at sign-in, but never more than
            // once an hour (NewsFeed::refreshIfDue). Failures are logged
            // inside NewsFeed and must never break the sign-in.
            try {
                NewsFeed::refreshIfDue();
            } catch (Throwable $feedError) {
                error_log('[news] refresh at login failed: ' . $feedError->getMessage());
            }
            header('Location: ./');
            exit;
        }

        $error = $result === Auth::RESULT_LIMITED
            ? 'Too many failed attempts. Please try again in 15 minutes.'
            : 'Invalid email, username or password.';
    }
}

$registered = isset($_GET['registered']);
$registrationOpen = Auth::registrationEnabled();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · LS.eu Newsstand</title>
<?php require APP_ROOT . '/templates/theme-head.php'; ?>
</head>
<body>
<?php require APP_ROOT . '/templates/site-header.php'; ?>
<main class="auth">
<h1>Sign in</h1>

<?php if ($registered): ?>
    <p class="notice">Account created. You can sign in now.</p>
<?php endif; ?>

<?php if ($error !== null): ?>
    <p class="error" role="alert"><?= $h($error) ?></p>
<?php endif; ?>

<form method="post" action="login.php">
    <?= Csrf::field() ?>
    <label>
        Email or username
        <input type="text" name="identifier" value="<?= $h($identifier) ?>" required autocomplete="username">
    </label>
    <label>
        Password
        <input type="password" name="password" required autocomplete="current-password">
    </label>
    <button type="submit">Sign in</button>
</form>

<p><a href="forgot.php">Forgot your password?</a></p>

<?php if ($registrationOpen): ?>
    <p><a href="register.php">Create an account</a></p>
<?php endif; ?>
</main>
</body>
</html>
