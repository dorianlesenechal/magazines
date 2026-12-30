<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$envFile = $root . '/.env.test';

if (!is_file($envFile) || !is_readable($envFile)) {
    throw new RuntimeException('A readable .env.test file is required to run the test suite.');
}

foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
        continue;
    }

    [$key, $value] = explode('=', $line, 2);
    $key = trim($key);
    $value = trim($value);

    if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[0] === $value[strlen($value) - 1]) {
        $value = substr($value, 1, -1);
    }

    $_ENV[$key] = $value;
    putenv($key . '=' . $value);
}

if (!preg_match('/_test$/i', (string) getenv('DB_NAME'))) {
    throw new RuntimeException('Tests are only allowed to use a database whose name ends in _test.');
}

date_default_timezone_set('UTC');
define('APP_ROOT', $root);
define('APP_BASE_URL', rtrim((string) getenv('APP_BASE_URL'), '/'));

require_once $root . '/vendor/autoload.php';
require_once $root . '/src/Env.php';
require_once $root . '/src/Db.php';
require_once $root . '/src/Settings.php';
require_once $root . '/src/Crypto.php';
require_once $root . '/src/Auth.php';
require_once $root . '/src/PasswordReset.php';
require_once $root . '/src/Uploads.php';
require_once $root . '/src/Mailer.php';
require_once $root . '/src/Installer.php';
require_once $root . '/src/Issues.php';
require_once $root . '/src/IssueShares.php';
require_once $root . '/src/Router.php';
require_once $root . '/src/View.php';
require_once $root . '/src/Images.php';
require_once $root . '/src/NewsFeed.php';
