<?php
declare(strict_types=1);

/**
 * Minimal route table: exact path => handler, for GET and POST.
 * POST requests are CSRF-checked before the handler runs.
 */
final class Router
{
    private const METHODS = ['GET', 'POST'];

    /** @var array<string, array<string, callable>> */
    private array $routes = ['GET' => [], 'POST' => []];

    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function dispatch(string $method, string $path): void
    {
        $method = strtoupper($method);
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        if (!in_array($method, self::METHODS, true)) {
            $this->abort(405, 'Method not allowed.');
            return;
        }

        $path = $this->normalize($path);
        $handler = $this->routes[$method][$path] ?? null;

        if ($handler === null) {
            $other = $method === 'GET' ? 'POST' : 'GET';
            if (isset($this->routes[$other][$path])) {
                $this->abort(405, 'Method not allowed.');
            } else {
                $this->abort(404, 'Page not found.');
            }
            return;
        }

        if ($method === 'POST' && !$this->csrfValid()) {
            $this->abort(403, 'Your session has expired. Please try again.');
            return;
        }

        $response = $handler();
        if (!is_string($response)) {
            throw new UnexpectedValueException('Route handlers must return a response string.');
        }

        echo $response;
    }

    private function add(string $method, string $path, callable $handler): void
    {
        $this->routes[$method][$this->normalize($path)] = $handler;
    }

    /**
     * Ensures a leading slash and removes a trailing slash (except for the root).
     */
    private function normalize(string $path): string
    {
        return '/' . trim($path, '/');
    }

    /**
     * Checks the CSRF token submitted in the _csrf form field.
     */
    private function csrfValid(): bool
    {
        $token = $_POST['_csrf'] ?? null;

        return is_string($token) && csrf_verify($token);
    }

    private function abort(int $code, string $message): void
    {
        if (!headers_sent()) {
            http_response_code($code);
        }

        echo View::render('error', [
            'code'    => $code,
            'message' => $message,
            'title'   => (string) $code,
        ]);
    }
}
