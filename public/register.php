<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Settings.php';
require_once __DIR__ . '/../src/Csrf.php';
require_once __DIR__ . '/../src/Auth.php';

$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

Auth::startSession();

if (Auth::user() !== null) {
    header('Location: index.php');
    exit;
}

$registrationOpen = Auth::registrationEnabled();
$error = null;
$username = '';
$email = '';

if (!$registrationOpen) {
    $error = 'Registration is currently closed.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate()) {
        $error = 'Your form has expired. Please try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');

        $validUsername = preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $username) === 1;
        $validEmail = strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;

        if (!$validUsername || !$validEmail) {
            $error = 'Please check your details and try again.';
        } elseif (!Auth::isValidPassword($password)) {
            $error = sprintf(
                'Password must be between %d and %d characters.',
                Auth::minPasswordLength(),
                Auth::maxPasswordBytes()
            );
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $id = Auth::register($username, $email, $password);

            if ($id !== null) {
                header('Location: login.php?registered=1');
                exit;
            }

            // Same message for duplicate email and other failures: no account enumeration.
            $error = 'Registration could not be completed. Please check your details and try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Create account</title>
<style>
body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; max-width: 360px; margin: 4rem auto; padding: 0 1rem; }
label { display: block; margin-top: 1rem; }
input { width: 100%; box-sizing: border-box; padding: .5rem; margin-top: .25rem; }
button { margin-top: 1.25rem; padding: .5rem 1rem; }
.error { color: #b00020; }
</style>
</head>
<body>
<h1>Create account</h1>

<?php if ($error !== null): ?>
    <p class="error" role="alert"><?= $h($error) ?></p>
<?php endif; ?>

<?php if ($registrationOpen): ?>
<form method="post" action="register.php">
    <?= Csrf::field() ?>
    <label>
        Username
        <input type="text" name="username" value="<?= $h($username) ?>" required
               pattern="[A-Za-z0-9_.\-]{3,32}" autocomplete="username">
    </label>
    <label>
        Email
        <input type="email" name="email" value="<?= $h($email) ?>" required autocomplete="email">
    </label>
    <label>
        Password
        <input type="password" name="password" required minlength="<?= Auth::minPasswordLength() ?>"
               autocomplete="new-password">
    </label>
    <label>
        Confirm password
        <input type="password" name="password_confirm" required autocomplete="new-password">
    </label>
    <button type="submit">Create account</button>
</form>
<?php endif; ?>

<p><a href="login.php">Back to sign in</a></p>
</body>
</html>
