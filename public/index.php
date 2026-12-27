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

if (!function_exists('e')) {
    /** Escapes a value for HTML output. */
    function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

/** Runs a read-only query with bound parameters and returns all rows. */
function fetch_cards(string $sql, array $params): array
{
    $stmt = Db::pdo()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Echoes the shared header, the page body, and the shared footer. */
function render_shell(string $title, string $active, callable $body): void
{
    require APP_ROOT . '/src/Views/header.php';
    $body();
    require APP_ROOT . '/src/Views/footer.php';
}

/** Echoes a grid of issue cover cards via the shared partial. */
function render_cards(array $cards): void
{
    echo '<div class="grid grid--covers">';
    foreach ($cards as $row) {
        $card = $row;
        require APP_ROOT . '/src/Views/issue_card.php';
    }
    echo '</div>';
}

$router = new Router();

// Home: latest issues by issue_date with this user's status (no state row = unread).
$router->get('/', static function (): void {
    $user = Auth::requireLogin();

    $cards = fetch_cards(<<<SQL
        SELECT i.id, i.issue_number, i.issue_date, i.title, i.cover, i.cover_mime,
               p.name AS pub_name,
               COALESCE(s.status, 'unread') AS status
        FROM issues i
        JOIN publications p ON p.id = i.publication_id
        LEFT JOIN user_issue_state s ON s.issue_id = i.id AND s.user_id = :uid
        ORDER BY i.issue_date DESC, i.id DESC
        LIMIT 24
        SQL, [':uid' => (int) $user['id']]);

    render_shell('Home', 'home', static function () use ($cards): void {
        ?>
        <section class="page-header">
            <h1 class="page-header__title">Latest issues</h1>
        </section>
        <?php if ($cards === []): ?>
            <div class="empty-state">
                <p>No issues yet.</p>
                <a class="btn btn--primary" href="upload">Upload a PDF</a>
            </div>
        <?php else: ?>
            <?php render_cards($cards); ?>
        <?php endif;
    });
});

// Library: filters are whitelisted before use; values are bound, never concatenated.
$router->get('/library', static function (): void {
    $user = Auth::requireLogin();
    $uid = (int) $user['id'];
    $statuses = ['unread', 'in_progress', 'read'];

    $publications = Publications::all();
    $pubIds = array_map(static fn(array $p): int => (int) $p['id'], $publications);

    $pubId = filter_var($_GET['publication'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
    if (!in_array($pubId, $pubIds, true)) {
        $pubId = 0;
    }

    $status = (string) ($_GET['status'] ?? '');
    if (!in_array($status, $statuses, true)) {
        $status = '';
    }

    $subscriber = (string) ($_GET['subscriber'] ?? '');
    if ($subscriber !== '1' && $subscriber !== '0') {
        $subscriber = '';
    }

    $outOfPrint = (string) ($_GET['out_of_print'] ?? '');
    if ($outOfPrint !== '1' && $outOfPrint !== '0') {
        $outOfPrint = '';
    }

    $where = [];
    $params = [':uid' => $uid];

    if ($pubId > 0) {
        $where[] = 'i.publication_id = :pub';
        $params[':pub'] = $pubId;
    }
    if ($status !== '') {
        $where[] = "COALESCE(s.status, 'unread') = :status";
        $params[':status'] = $status;
    }
    if ($subscriber !== '') {
        $where[] = 'p.is_subscriber = :sub';
        $params[':sub'] = (int) $subscriber;
    }
    if ($outOfPrint !== '') {
        $where[] = 'p.is_out_of_print = :oop';
        $params[':oop'] = (int) $outOfPrint;
    }

    $sql = <<<SQL
        SELECT i.id, i.issue_number, i.issue_date, i.title, i.cover, i.cover_mime,
               p.name AS pub_name,
               COALESCE(s.status, 'unread') AS status
        FROM issues i
        JOIN publications p ON p.id = i.publication_id
        LEFT JOIN user_issue_state s ON s.issue_id = i.id AND s.user_id = :uid
        SQL;
    if ($where !== []) {
        $sql .= "\nWHERE " . implode(' AND ', $where);
    }
    $sql .= "\nORDER BY i.issue_date DESC, i.id DESC\nLIMIT 200";

    $cards = fetch_cards($sql, $params);

    $labels = ['unread' => 'Unread', 'in_progress' => 'In progress', 'read' => 'Read'];

    render_shell('Library', 'library', static function () use (
        $publications, $pubId, $status, $subscriber, $outOfPrint, $cards, $labels
    ): void {
        ?>
        <section class="page-header">
            <h1 class="page-header__title">Library</h1>
        </section>

        <form class="filters" method="get" action="library">
            <div class="field">
                <label class="field__label" for="publication">Publication</label>
                <select class="field__input" id="publication" name="publication">
                    <option value="0">All publications</option>
                    <?php foreach ($publications as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"<?= (int) $p['id'] === $pubId ? ' selected' : '' ?>>
                            <?= e((string) $p['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="status">Status</label>
                <select class="field__input" id="status" name="status">
                    <option value="">Any status</option>
                    <?php foreach ($labels as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= $status === $value ? ' selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="subscriber">Subscriber</label>
                <select class="field__input" id="subscriber" name="subscriber">
                    <option value="">Any</option>
                    <option value="1"<?= $subscriber === '1' ? ' selected' : '' ?>>Yes</option>
                    <option value="0"<?= $subscriber === '0' ? ' selected' : '' ?>>No</option>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="out_of_print">Out of print</label>
                <select class="field__input" id="out_of_print" name="out_of_print">
                    <option value="">Any</option>
                    <option value="1"<?= $outOfPrint === '1' ? ' selected' : '' ?>>Yes</option>
                    <option value="0"<?= $outOfPrint === '0' ? ' selected' : '' ?>>No</option>
                </select>
            </div>

            <div class="filters__actions">
                <button class="btn btn--primary" type="submit">Apply</button>
                <a class="btn btn--plain" href="library">Clear</a>
            </div>
        </form>

        <?php if ($cards === []): ?>
            <div class="empty-state">
                <p>No issues match these filters.</p>
            </div>
        <?php else: ?>
            <p class="result-count"><?= count($cards) ?> issue<?= count($cards) === 1 ? '' : 's' ?></p>
            <?php render_cards($cards); ?>
        <?php endif;
    });
});

// Recent: issues ordered by user_issue_state.updated_at, plus a Resume target.
$router->get('/recent', static function (): void {
    $user = Auth::requireLogin();
    $uid = (int) $user['id'];

    // Most recently updated in_progress issue, resumed at its last_page.
    $resume = fetch_cards(<<<SQL
        SELECT i.id, i.title, i.issue_number, s.last_page
        FROM user_issue_state s
        JOIN issues i ON i.id = s.issue_id
        WHERE s.user_id = :uid AND s.status = 'in_progress'
        ORDER BY s.updated_at DESC
        LIMIT 1
        SQL, [':uid' => $uid])[0] ?? null;

    $cards = fetch_cards(<<<SQL
        SELECT i.id, i.issue_number, i.issue_date, i.title, i.cover, i.cover_mime,
               p.name AS pub_name,
               s.status AS status
        FROM user_issue_state s
        JOIN issues i ON i.id = s.issue_id
        JOIN publications p ON p.id = i.publication_id
        WHERE s.user_id = :uid
        ORDER BY s.updated_at DESC
        LIMIT 100
        SQL, [':uid' => $uid]);

    render_shell('Recent', 'recent', static function () use ($resume, $cards): void {
        ?>
        <section class="page-header">
            <h1 class="page-header__title">Recent</h1>
        </section>

        <?php if ($resume !== null): ?>
            <div class="resume-banner">
                <div class="resume-banner__text">
                    <p class="resume-banner__label">Continue reading</p>
                    <p class="resume-banner__title"><?= e((string) ($resume['title'] ?: $resume['issue_number'])) ?></p>
                </div>
                <a class="btn btn--primary"
                   href="reader.php?issue=<?= (int) $resume['id'] ?>&amp;page=<?= max(1, (int) $resume['last_page']) ?>">
                    Resume
                </a>
            </div>
        <?php endif; ?>

        <?php if ($cards === []): ?>
            <div class="empty-state">
                <p>Issues you open will appear here.</p>
                <a class="btn btn--primary" href="./">Browse latest issues</a>
            </div>
        <?php else: ?>
            <?php render_cards($cards); ?>
        <?php endif;
    });
});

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
