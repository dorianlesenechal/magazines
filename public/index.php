<?php
declare(strict_types=1);

/**
 * Front controller for application routes; public/ contains the web-facing files.
 */

define('APP_ROOT', dirname(__DIR__));

require_once APP_ROOT . '/src/Installer.php';
Installer::enforceHttps();
Installer::redirectIfNeeded();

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
$isHttps = str_starts_with(strtolower((string) env('APP_BASE_URL', '')), 'https://')
    || in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
    || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
session_name('pdfreader_sid');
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
header('Cross-Origin-Resource-Policy: same-origin');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

require APP_ROOT . '/src/View.php';

/** Human-readable labels for user_issue_state.status. */
const ISSUE_STATUS_LABELS = [
    'unread'      => 'Unread',
    'in_progress' => 'In progress',
    'read'        => 'Read',
];

/**
 * Builds an app URL under the base path from APP_BASE_URL (e.g. /reader/library?x=1).
 */
function app_url(string $path): string
{
    $base = rtrim((string) (parse_url((string) env('APP_BASE_URL', ''), PHP_URL_PATH) ?: ''), '/');

    return $base . $path;
}

/**
 * Adds presentation fields to a joined issue row. Views still escape all output.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function decorate_issue(array $row): array
{
    $id = (int) $row['id'];
    $status = (string) ($row['status'] ?? 'unread');

    $row['id'] = $id;
    $row['status'] = $status;
    $row['status_label'] = ISSUE_STATUS_LABELS[$status] ?? ISSUE_STATUS_LABELS['unread'];
    $publicationId = filter_var($row['publication_id'] ?? null, FILTER_VALIDATE_INT);
    $row['publication_url'] = $publicationId !== false && $publicationId > 0
        ? app_url('/publication?id=' . $publicationId)
        : null;
    $row['date_label'] = ($row['periodicity'] ?? null) === 'monthly'
        ? (new DateTimeImmutable((string) $row['issue_date']))->format('m/Y')
        : (new DateTimeImmutable((string) $row['issue_date']))->format('j M Y');
    $row['cover_url'] = !empty($row['has_cover']) ? app_url('/cover.php?issue=' . $id) : null;
    $row['detail_url'] = app_url('/issue?id=' . $id);
    $row['reader_url'] = app_url('/viewer.php?id=' . $id);

    return $row;
}

/**
 * Home: latest issues and the current user's active reading, with status.
 */
function home_page(): string
{
    $user = Auth::requireLogin();

    $stmt = Db::pdo()->prepare(
        'SELECT i.id, i.issue_number, i.issue_date, i.title, i.is_special,
                p.name AS publication_name, p.periodicity, p.is_subscriber,
                (i.cover_mime IS NOT NULL) AS has_cover,
                COALESCE(s.status, \'unread\') AS status
         FROM issues i
         JOIN publications p ON p.id = i.publication_id
         LEFT JOIN user_issue_state s ON s.issue_id = i.id AND s.user_id = :uid
         ORDER BY i.issue_date DESC, i.id DESC
         LIMIT 24'
    );
    $stmt->execute(['uid' => (int) $user['id']]);

    $issues = array_map('decorate_issue', $stmt->fetchAll());

    $stmt = Db::pdo()->prepare(
        'SELECT i.id, i.issue_number, i.issue_date, i.title, i.is_special,
                p.name AS publication_name, p.periodicity, p.is_subscriber,
                (i.cover_mime IS NOT NULL) AS has_cover,
                s.status
         FROM user_issue_state s
         JOIN issues i ON i.id = s.issue_id
         JOIN publications p ON p.id = i.publication_id
         WHERE s.user_id = :uid AND s.status = \'in_progress\'
         ORDER BY s.updated_at DESC, i.id DESC
         LIMIT 8'
    );
    $stmt->execute(['uid' => (int) $user['id']]);
    $continueIssues = array_map('decorate_issue', $stmt->fetchAll());

    // Sample up to ten covers so each "new issue" carousel card can borrow a
    // two-stop gradient from its own cover (Apple News style): the top and
    // bottom halves are averaged separately and blended into a gradient. Ink
    // flips for readable contrast. Entries stay index-aligned with the first
    // ten issues (null = untinted).
    $heroTints = [];
    $coverStmt = Db::pdo()->prepare('SELECT cover FROM issues WHERE id = ? LIMIT 1');
    foreach (array_slice($issues, 0, 10) as $issue) {
        $tint = null;
        if (!empty($issue['cover_url'])) {
            $coverStmt->execute([(int) $issue['id']]);
            $coverBytes = $coverStmt->fetchColumn();
            if (is_string($coverBytes) && $coverBytes !== '') {
                $halves = Images::averageColorPair($coverBytes);
                $overall = Images::averageColor($coverBytes);
                if ($halves !== null) {
                    [$top, $bottom] = $halves;
                    // Use the overall average as a middle stop for a richer,
                    // blur-like gradient that better mirrors the cover tones.
                    $mid = $overall ?? [
                        (int) round(($top[0] + $bottom[0]) / 2),
                        (int) round(($top[1] + $bottom[1]) / 2),
                        (int) round(($top[2] + $bottom[2]) / 2),
                    ];
                    $luminance = (0.2126 * $mid[0]
                        + 0.7152 * $mid[1]
                        + 0.0722 * $mid[2]) / 255;
                    $tint = [
                        'background' => 'linear-gradient(165deg, rgb(' . $top[0] . ', ' . $top[1] . ', ' . $top[2] . ') 0%, rgb('
                            . $mid[0] . ', ' . $mid[1] . ', ' . $mid[2] . ') 50%, rgb('
                            . $bottom[0] . ', ' . $bottom[1] . ', ' . $bottom[2] . ') 100%)',
                        'ink' => $luminance > 0.55 ? 'dark' : 'light',
                    ];
                }
            }
        }
        $heroTints[] = $tint;
    }

    return View::render('home', [
        'title'          => 'Home',
        'issues'         => $issues,
        'continueIssues' => $continueIssues,
        'heroTints'      => $heroTints,
    ]);
}

$router = new Router();

$router->get('/', static fn(): string => home_page());
$libraryPage = static fn(): string => require APP_ROOT . '/public/library.php';
$router->get('/library', $libraryPage);
$router->get('/library.php', $libraryPage);
$publicationPage = static fn(): string => require APP_ROOT . '/public/publication.php';
$router->get('/publication', $publicationPage);
$issuePage = static fn(): string => require APP_ROOT . '/public/issue.php';
$router->get('/issue', $issuePage);

// Compute the request path relative to the base path from APP_BASE_URL.
$basePath = rtrim((string) (parse_url((string) env('APP_BASE_URL', ''), PHP_URL_PATH) ?: ''), '/');
$uriPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if ($basePath !== '' && str_starts_with($uriPath, $basePath)) {
    $uriPath = substr($uriPath, strlen($basePath)) ?: '/';
}
if ($uriPath === '/index.php') {
    header('Location: ' . app_url('/'), true, 308);
    exit;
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
