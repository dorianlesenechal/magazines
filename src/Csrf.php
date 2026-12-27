<?php

declare(strict_types=1);

/**
 * Session-based CSRF token handling.
 */
final class Csrf
{
    public const FIELD = '_csrf';
    private const SESSION_KEY = 'csrf_token';

    /**
     * Returns the session token, generating it if missing.
     */
    public static function token(): string
    {
        self::ensureSession();

        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * Returns a hidden input element containing the CSRF token.
     */
    public static function field(): string
    {
        return sprintf(
            '<input type="hidden" name="%s" value="%s">',
            htmlspecialchars(self::FIELD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars(self::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        );
    }

    /**
     * Verifies the submitted token against the session token in constant time.
     * Reads $_POST[_csrf] when no explicit token is given.
     */
    public static function verify(?string $submitted = null): bool
    {
        self::ensureSession();

        $expected = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        $given = $submitted ?? ($_POST[self::FIELD] ?? null);
        if (!is_string($given) || $given === '') {
            return false;
        }

        return hash_equals($expected, $given);
    }

    /** Compatibility alias used by the legacy entry points. */
    public static function validate(?string $submitted = null): bool
    {
        return self::verify($submitted);
    }

    /** Compatibility alias used by the legacy entry points. */
    public static function check(?string $submitted = null): bool
    {
        return self::verify($submitted);
    }

    private static function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
}
