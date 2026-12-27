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

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate()) {
        $error = 'Your form has expired. Please try again.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $result = Auth::attempt($email, $password);

        if ($result === Auth::RESULT_OK) {
            header('Location: index.php');
            exit;
        }

        $error = $result === Auth::RESULT_LIMITED
            ? 'Too many failed attempts. Please try again in 15 minutes.'
            : 'Invalid email or password.';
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
<title>Sign in</title>
<style>
body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; max-width: 360px; margin: 4rem auto; padding: 0 1rem; }
label { display: block; margin-top: 1rem; }
input { width: 100%; box-sizing: border-box; padding: .5rem; margin-top: .25rem; }
button { margin-top: 1.25rem; padding: .5rem 1rem; }
.error { color: #b00020; }
.notice { color: #0a6b2d; }
</style>
</head>
<body>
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
        Email
        <input type="email" name="email" value="<?= $h($email) ?>" required autocomplete="email">
    </label>
    <label>
        Password
        <input type="password" name="password" required autocomplete="current-password">
    </label>
    <button type="submit">Sign in</button>
</form>

<?php if ($registrationOpen): ?>
    <p><a href="register.php">Create an account</a></p>
<?php endif; ?>
</body>
</html>
