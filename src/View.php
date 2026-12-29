<?php
declare(strict_types=1);

require_once __DIR__ . '/Csrf.php';

/**
 * Template rendering, output escaping, URL helper, CSRF helpers and session flash messages.
 */

const FLASH_TYPES = ['success', 'error', 'info', 'warning'];

/**
 * Escapes a value for safe HTML output.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Builds an application URL from APP_BASE_URL and a path.
 *
 * Reads APP_BASE_URL from the environment directly (server environment
 * first, then the process environment) so the helper also works outside
 * the front controller — the test bootstrap and CLI entry points do not
 * define the front controller's env() function.
 */
function url(string $path = '/'): string
{
    $configured = $_ENV['APP_BASE_URL'] ?? getenv('APP_BASE_URL');
    $base = rtrim((string) (parse_url((string) ($configured === false ? '' : $configured), PHP_URL_PATH) ?: ''), '/');

    return $base . '/' . ltrim($path, '/');
}

/**
 * Returns the session CSRF token, creating it on first use.
 * Delegates to the Csrf class so the csrf-token meta tag, the hidden form
 * fields and the JSON API endpoints all share the one session token.
 */
function csrf_token(): string
{
    return Csrf::token();
}

/**
 * Verifies a submitted CSRF token against the session token.
 */
function csrf_verify(string $token): bool
{
    return Csrf::verify($token);
}

/**
 * Returns a hidden form field containing the CSRF token.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/**
 * Stores a flash message in the session for the next rendered page.
 */
function flash_add(string $type, string $message): void
{
    if (!in_array($type, FLASH_TYPES, true)) {
        $type = 'info';
    }

    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * Returns and clears all pending flash messages.
 *
 * @return list<array{type: string, message: string}>
 */
function flash_pull(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);

    return is_array($messages) ? array_values($messages) : [];
}

final class View
{
    /**
     * Renders templates/{$template}.php, optionally wrapped in templates/layout.php.
     *
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = [], bool $withLayout = true): string
    {
        if (!preg_match('~^[a-z0-9_/-]+$~i', $template)) {
            throw new InvalidArgumentException('Invalid template name.');
        }

        $viewFile = APP_ROOT . '/views/' . $template . '.php';
        $templateFile = APP_ROOT . '/templates/' . $template . '.php';
        $file = is_file($viewFile) ? $viewFile : $templateFile;
        if (!is_file($file)) {
            throw new RuntimeException('Template not found: ' . $template);
        }

        $content = self::capture($file, $data);
        if (!$withLayout) {
            return $content;
        }

        return self::capture(APP_ROOT . '/templates/layout.php', array_merge($data, ['content' => $content]));
    }

    /**
     * Includes a template with the given variables and returns its output.
     *
     * @param array<string, mixed> $vars
     */
    private static function capture(string $file, array $vars): string
    {
        extract($vars, EXTR_SKIP);

        ob_start();
        try {
            require $file;
        } catch (Throwable $throwable) {
            ob_end_clean();
            throw $throwable;
        }

        return (string) ob_get_clean();
    }
}
