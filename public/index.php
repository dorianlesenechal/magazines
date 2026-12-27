<?php
declare(strict_types=1);

/**
 * Front controller: the only web-visible entry point (public/ is the document root).
 */

define('APP_ROOT', dirname(__DIR__));

ini_set('display_errors', '0');
error_reporting(E_ALL);

// Composer autoload (phpmailer only). Optional until `composer install` has run.
$composerAutoload = APP_ROOT . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require $composerAutoload;
}

// Autoloader for application classes in src/.
spl_autoload_register(static function (string $class): void {
    $file = APP_ROOT . '/src/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

/**
 * Loads KEY=VALUE pairs from a .env file into $_ENV and the process environment.
 * Existing variables are not overwritten.
 */
function load_env(string $file): void
{
    if (!is_file($file) || !is_readable($file)) {
        return;
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if ($key === '') {
            continue;
        }

        // Strip matching surrounding quotes.
        $length = strlen($value);
        if ($length >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$length - 1] === $value[0]) {
            $value = substr($value, 1, -1);
        }

        if (!array_key_exists($key, $_ENV) && getenv($key) === false) {
            $_ENV[$key] = $value;
            putenv($key . '=' . $value);
        }
    }
}

/**
 * Reads a configuration value from $_ENV or the process environment.
 */
function env(string $key, ?string $default = null): ?string
{
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false || $value === null) {
        return $default;
    }

    return (string) $value;
}

load_env(APP_ROOT . '/.env');

// Session hardening: custom name, strict mode, HttpOnly + SameSite cookies.
$isHttps = str_starts_with((string) env('APP_BASE_URL', ''), 'https://');
session_name('reader_sid');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// Basic response security headers.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

require APP_ROOT . '/src/View.php';

$router = new Router();
// Routes are registered in later steps.

// Compute the request path relative to the base path from APP_BASE_URL.
$basePath = rtrim((string) (parse_url((string) env('APP_BASE_URL', ''), PHP_URL_PATH) ?: ''), '/');
$uriPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if ($basePath !== '' && str_starts_with($uriPath, $basePath)) {
    $uriPath = substr($uriPath, strlen($basePath)) ?: '/';
}

try {
    $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $uriPath);
} catch (Throwable $e) {
    error_log('[reader] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo View::render('error', ['code' => 500, 'message' => 'Something went wrong.', 'title' => '500']);
}
