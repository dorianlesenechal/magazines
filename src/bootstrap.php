<?php

declare(strict_types=1);

/**
 * Application bootstrap.
 *
 * Loads .env (server environment variables take precedence), registers
 * Composer autoloading, configures error handling and logging, prepares
 * storage directories, and validates critical configuration.
 *
 * Shared by direct public PHP endpoints and CLI entry points.
 */

// ---------------------------------------------------------------------------
// Paths and constants
// ---------------------------------------------------------------------------

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

require_once APP_ROOT . '/src/Installer.php';
require_once APP_ROOT . '/src/Env.php';
Installer::enforceHttps();
Installer::redirectIfNeeded();

if (!defined('APP_STORAGE')) {
    define('APP_STORAGE', APP_ROOT . '/storage');
}

if (!defined('APP_LOG_FILE')) {
    define('APP_LOG_FILE', APP_STORAGE . '/logs/app-error.log');
}

const APP_UPLOAD_LIMIT_MAX_MB = 100;
const APP_UPLOAD_LIMIT_DEFAULT_MB = 100;
const APP_KEY_BYTES = 32;

// ---------------------------------------------------------------------------
// Environment helpers
// ---------------------------------------------------------------------------

/**
 * Parses a .env file into an associative array.
 *
 * Supports blank lines, "# comments", optional "export " prefix,
 * and single or double quoted values. No variable interpolation.
 *
 * @return array<string, string>
 */
function app_parse_env_file(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }

    $values = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    if ($lines === false) {
        return [];
    }

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }

        $separator = strpos($line, '=');

        if ($separator === false) {
            continue;
        }

        $key = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));

        if ($key === '' || !preg_match('/^[A-Z_][A-Z0-9_]*$/i', $key)) {
            continue;
        }

        $length = strlen($value);

        if ($length >= 2) {
            $first = $value[0];
            $last = $value[$length - 1];

            if (($first === '"' || $first === "'") && $first === $last) {
                $value = substr($value, 1, -1);
            }
        }

        $values[$key] = $value;
    }

    return $values;
}

/**
 * Reads a configuration value. Server environment wins over .env.
 */
function app_env(string $key, ?string $default = null): ?string
{
    $value = $_ENV[$key] ?? getenv($key);

    if ($value === false || $value === null || $value === '') {
        return $default;
    }

    return (string) $value;
}

/**
 * Returns the raw 32-byte APP_KEY used for AES-256-GCM encryption.
 */
function app_key(): string
{
    $encoded = app_env('APP_KEY');

    if ($encoded === null) {
        throw new RuntimeException('APP_KEY is not configured.');
    }

    $raw = base64_decode($encoded, true);

    if ($raw === false || strlen($raw) !== APP_KEY_BYTES) {
        throw new RuntimeException('APP_KEY must be base64 for exactly 32 bytes.');
    }

    return $raw;
}

// ---------------------------------------------------------------------------
// Failure and logging helpers
// ---------------------------------------------------------------------------

/**
 * Creates the log directory (0700) and the log file (0600) if they are missing.
 * Without this, error_log() creates the file with the default umask, which is
 * often world-readable on shared hosting.
 */
function app_prepare_log_file(): void
{
    $dir = dirname(APP_LOG_FILE);

    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }

    if (!is_file(APP_LOG_FILE)) {
        @touch(APP_LOG_FILE);
        @chmod(APP_LOG_FILE, 0600);
    }
}

/**
 * Writes a message to the application log, creating the directory if needed.
 */
function app_log(string $message): void
{
    app_prepare_log_file();

    $line = sprintf("[%s] %s\n", gmdate('Y-m-d H:i:s') . ' UTC', $message);
    error_log($line, 3, APP_LOG_FILE);
}

/**
 * Logs a throwable with its location and trace.
 */
function app_log_throwable(Throwable $e): void
{
    app_log(sprintf(
        '%s: %s in %s:%d',
        $e::class,
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));
    app_log($e->getTraceAsString());
}

/**
 * Sends a generic failure response and stops execution.
 * No internal details are exposed to the client.
 */
function app_fail(): void
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Application error. See " . APP_LOG_FILE . "\n");
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
    }

    echo "Internal Server Error";
    exit(1);
}

// ---------------------------------------------------------------------------
// 1. Load .env (without overriding real server environment variables)
// ---------------------------------------------------------------------------

foreach (app_parse_env_file(APP_ROOT . '/.env') as $key => $value) {
    if (!array_key_exists($key, $_ENV) && getenv($key) === false) {
        $_ENV[$key] = $value;
        putenv($key . '=' . $value);
    }
}

// ---------------------------------------------------------------------------
// 2. Error handling (display off, log on, exceptions converted)
// ---------------------------------------------------------------------------

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

// Create the log with 0600 before PHP's own error logging can write to it.
app_prepare_log_file();
ini_set('error_log', APP_LOG_FILE);

// Keep argument values (for example PDO credentials) out of stack traces in the log.
// Some hosts lock this setting; if so, set it in php.ini instead.
ini_set('zend.exception_ignore_args', '1');

set_error_handler(
    static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        throw new ErrorException($message, 0, $severity, $file, $line);
    }
);

set_exception_handler(
    static function (Throwable $e): void {
        app_log_throwable($e);
        app_fail();
    }
);

register_shutdown_function(
    static function (): void {
        $error = error_get_last();
        $fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;

        if ($error !== null && ($error['type'] & $fatal)) {
            app_log(sprintf(
                'Fatal: %s in %s:%d',
                $error['message'],
                $error['file'],
                $error['line']
            ));
            app_fail();
        }
    }
);

// ---------------------------------------------------------------------------
// 3. Timezone and session hardening (Auth starts the session when needed)
// ---------------------------------------------------------------------------

date_default_timezone_set('UTC');

$baseUrl = app_env('APP_BASE_URL', '') ?? '';
$isHttps = str_starts_with(strtolower($baseUrl), 'https://');

ini_set('session.name', 'pdfreader_sid');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.cookie_secure', $isHttps ? '1' : '0');
ini_set('session.gc_maxlifetime', '7200');

// ---------------------------------------------------------------------------
// 3b. Security response headers
//
// Every direct endpoint (login, viewer, pdf, api, admin/*) loads this
// bootstrap, so headers set here cover all responses. Pages served through
// the front controller set the same headers in public/index.php.
// ---------------------------------------------------------------------------

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');

    if ($isHttps) {
        // Browsers ignore HSTS delivered over plain HTTP, so sending it
        // whenever the site is configured for HTTPS is safe.
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// ---------------------------------------------------------------------------
// 4. Composer autoload (PSR-4: App\ => src/)
// ---------------------------------------------------------------------------

$autoloadFile = APP_ROOT . '/vendor/autoload.php';

if (!is_file($autoloadFile)) {
    app_log('Composer autoload missing. Run composer install.');
    app_fail();
}

require_once $autoloadFile;

spl_autoload_register(static function (string $class): void {
    if (str_contains($class, '\\') || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $class) !== 1) {
        return;
    }

    $file = APP_ROOT . '/src/' . $class . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// ---------------------------------------------------------------------------
// 5. Storage directories (outside public/, not web-served)
// ---------------------------------------------------------------------------

$storageDirs = [
    APP_STORAGE,
    APP_STORAGE . '/pdfs',
    APP_STORAGE . '/tmp',
    APP_STORAGE . '/logs',
];

foreach ($storageDirs as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException("Cannot create storage directory: {$dir}");
    }

    if (!is_writable($dir)) {
        throw new RuntimeException("Storage directory is not writable: {$dir}");
    }
}

// ---------------------------------------------------------------------------
// 6. Validate critical configuration (fail closed)
// ---------------------------------------------------------------------------

$requiredKeys = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'APP_KEY', 'APP_BASE_URL'];

foreach ($requiredKeys as $key) {
    if (app_env($key) === null && $key !== 'DB_PASSWORD') {
        throw new RuntimeException("Missing required configuration: {$key}");
    }
}

app_key(); // Throws if APP_KEY is malformed.

// ---------------------------------------------------------------------------
// 7. Derived runtime constants
// ---------------------------------------------------------------------------

$uploadMb = (int) (app_env('UPLOAD_MAX_MB') ?? APP_UPLOAD_LIMIT_DEFAULT_MB);
$uploadMb = max(1, min($uploadMb, APP_UPLOAD_LIMIT_MAX_MB));

if (!defined('APP_UPLOAD_MAX_BYTES')) {
    define('APP_UPLOAD_MAX_BYTES', $uploadMb * 1024 * 1024);
}

if (!defined('APP_BASE_URL')) {
    define('APP_BASE_URL', rtrim($baseUrl, '/'));
}

require_once APP_ROOT . '/src/Layout.php';

