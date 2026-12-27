<?php

declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}
require_once APP_ROOT . '/src/Installer.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
ini_set('display_errors', '0');
error_reporting(E_ALL);
Installer::enforceHttps();

if (Installer::needsSetup() === false) {
    $config = Installer::readConfig();
    header('Location: ' . Installer::loginUrl($config['APP_BASE_URL'] ?? null), true, 302);
    exit;
}

if (!Installer::hasSetupToken()) {
    http_response_code(503);
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Setup is locked · LS.eu Newsstand</title>
        <?php require APP_ROOT . '/templates/theme-head.php'; ?>
    </head>
    <body>
    <?php require APP_ROOT . '/templates/site-header.php'; ?>
    <main>
        <h1>Setup is locked</h1>
        <p>An operator must create a one-time <code>.install-token</code> file in the project root, outside the web root, before installation can continue.</p>
        <p>Use a random 64-character hexadecimal token, restrict the file to the PHP/application owner, and remove it from deployment artifacts after setup.</p>
    </main>
    </body>
    </html>
    <?php
    exit;
}

$https = in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
    || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
session_name('pdfreader_sid');
session_start();

if (!isset($_SESSION['setup_csrf']) || !is_string($_SESSION['setup_csrf'])) {
    $_SESSION['setup_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['setup_csrf'];
$values = [
    'db_host' => '',
    'db_port' => '3306',
    'db_name' => '',
    'db_user' => '',
    'app_base_url' => Installer::suggestedBaseUrl(),
    'username' => '',
    'email' => '',
];

$existing = Installer::readConfig();
foreach ([
    'db_host' => 'DB_HOST',
    'db_port' => 'DB_PORT',
    'db_name' => 'DB_NAME',
    'db_user' => 'DB_USER',
    'app_base_url' => 'APP_BASE_URL',
] as $field => $key) {
    if (isset($existing[$key]) && $existing[$key] !== '') {
        $values[$field] = $existing[$key];
    }
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['_csrf'] ?? null;
    if (!is_string($submittedCsrf) || !hash_equals($csrf, $submittedCsrf)) {
        http_response_code(403);
        $error = 'Your setup form expired. Reload the page and try again.';
    } else {
        foreach ($values as $field => $_) {
            if (is_string($_POST[$field] ?? null)) {
                $values[$field] = $_POST[$field];
            }
        }

        try {
            Installer::install($_POST);
            unset($_SESSION['setup_csrf']);
            session_regenerate_id(true);
            header('Location: ' . Installer::loginUrl($values['app_base_url']), true, 303);
            exit;
        } catch (RuntimeException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        }
    }
}

$h = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set up LS.eu Newsstand</title>
    <?php require APP_ROOT . '/templates/theme-head.php'; ?>
    <style>
        .setup-content { max-width: 42rem; margin: 2rem auto; padding: 0 1rem; }
        h1 { line-height: 1.15; }
        fieldset { border: 1px solid #8886; border-radius: .8rem; margin: 1.25rem 0; padding: 1rem; }
        label { display: block; margin: .85rem 0; font-weight: 600; }
        input { box-sizing: border-box; display: block; width: 100%; margin-top: .25rem; padding: .65rem; border: 1px solid #8888; border-radius: .45rem; font: inherit; }
        button { padding: .7rem 1rem; border: 0; border-radius: .55rem; background: var(--color-button-bg, #000000); color: var(--color-button-text, #ffffff); font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { background: var(--color-button-bg-hover, #333333); }
        .error { padding: .75rem; border-radius: .5rem; background: #b0002020; color: #b00020; }
        .hint { color: #777; font-size: .9rem; }
    </style>
</head>
<body>
<?php require APP_ROOT . '/templates/site-header.php'; ?>
<main class="setup-content">
    <h1>Set up LS.eu Newsstand</h1>
    <p>Connect the MariaDB database, choose the HTTPS site URL, and create its first administrator account.</p>
    <p class="hint">On shared hosting, create the database in your hosting control panel first if your database user cannot create databases. The installer will create the application tables.</p>

    <?php if ($error !== null): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php endif; ?>

    <form method="post" action="<?= $h(Installer::setupUrl()) ?>" autocomplete="on">
        <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>">

        <fieldset>
            <legend>Database</legend>
            <label>
                One-time installation token
                <input name="install_token" type="password" minlength="64" maxlength="64" required autocomplete="off">
            </label>
            <label>
                Database host
                <input name="db_host" value="<?= $h($values['db_host']) ?>" required autocomplete="off">
            </label>
            <label>
                Port
                <input name="db_port" type="number" min="1" max="65535" value="<?= $h($values['db_port']) ?>" required>
            </label>
            <label>
                Database name
                <input name="db_name" value="<?= $h($values['db_name']) ?>" required autocomplete="off">
            </label>
            <label>
                Database username
                <input name="db_user" value="<?= $h($values['db_user']) ?>" required autocomplete="username">
            </label>
            <label>
                Database password
                <input name="db_password" type="password" autocomplete="new-password">
            </label>
        </fieldset>

        <fieldset>
            <legend>Site and first administrator</legend>
            <label>
                Site URL
                <input name="app_base_url" type="url" value="<?= $h($values['app_base_url']) ?>" required>
            </label>
            <label>
                Administrator username
                <input name="username" value="<?= $h($values['username']) ?>" minlength="3" maxlength="32" required autocomplete="username">
            </label>
            <label>
                Administrator email
                <input name="email" type="email" value="<?= $h($values['email']) ?>" maxlength="254" required autocomplete="email">
            </label>
            <label>
                Administrator password
                <input name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password">
            </label>
            <label>
                Confirm administrator password
                <input name="password_confirm" type="password" minlength="12" maxlength="72" required autocomplete="new-password">
            </label>
        </fieldset>

        <button type="submit">Install LS.eu Newsstand</button>
    </form>
</main>
</body>
</html>
