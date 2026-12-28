<?php
declare(strict_types=1);

/**
 * Authentication: sessions, login, logout, per-account rate limiting,
 * registration and role checks.
 *
 * Rate limiting is stored in the database (not the session, because a
 * session can be discarded by clearing the cookie). Required table:
 *
 *   CREATE TABLE login_failures (
 *     id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 *     email VARCHAR(255) NOT NULL,
 *     failed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 *     INDEX idx_login_failures_email_time (email, failed_at)
 *   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
 */

require_once __DIR__ . '/Db.php';
require_once __DIR__ . '/Settings.php';

final class Auth
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_USER = 'user';

    public const RESULT_OK = 'ok';
    public const RESULT_FAILED = 'failed';
    public const RESULT_LIMITED = 'limited';

    private const MAX_FAILURES = 5;
    private const WINDOW_MINUTES = 15;
    private const MIN_PASSWORD_LENGTH = 12;
    private const MAX_PASSWORD_BYTES = 72; // bcrypt ignores bytes beyond 72
    private const SESSION_USER_KEY = 'auth_user_id';
    private const ADMIN_BOOTSTRAP_LOCK = 'register_admin_bootstrap';

    private static ?string $dummyHash = null;

    /**
     * Starts the shared application session with secure cookie attributes.
     * Safe to call repeatedly.
     */
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $baseUrl = defined('APP_BASE_URL')
            ? (string) APP_BASE_URL
            : (string) (getenv('APP_BASE_URL') ?: '');
        $secure = str_starts_with(strtolower($baseUrl), 'https://')
            || in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_name('pdfreader_sid');
        session_start();
    }

    /** Returns true when a valid authenticated session exists. */
    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** Requires a logged-in user and redirects guests to the login page. */
    public static function requireLogin(): array
    {
        $user = self::user();
        if ($user === null) {
            header('Location: login.php');
            exit;
        }
        return $user;
    }

    /** Requires an administrator. */
    public static function requireAdmin(): void
    {
        self::requireRole(self::ROLE_ADMIN);
    }

    /** Returns the logged-in user (id, username, email, role) or null. Role is read from the DB on every call. */
    public static function user(): ?array
    {
        self::startSession();

        $id = $_SESSION[self::SESSION_USER_KEY] ?? null;
        if (!is_int($id)) {
            return null;
        }

        $stmt = Db::pdo()->prepare('SELECT id, username, email, role FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        if ($user === false) {
            // Account was deleted while the session was active.
            self::logout();
            return null;
        }

        $user['id'] = (int)$user['id'];
        return $user;
    }

    /**
     * Requires a logged-in user with the given role.
     * 'admin' requires role admin; 'user' accepts both admin and user.
     * Redirects guests to login.php and answers 403 for insufficient role.
     */
    public static function requireRole(string $role): void
    {
        if ($role !== self::ROLE_ADMIN && $role !== self::ROLE_USER) {
            throw new InvalidArgumentException('Unknown role: ' . $role);
        }

        $user = self::user();
        if ($user === null) {
            header('Location: login.php');
            exit;
        }

        $allowed = $user['role'] === self::ROLE_ADMIN || $user['role'] === $role;
        if (!$allowed) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Forbidden';
            exit;
        }
    }

    /**
     * Attempts a login with an email address or a username. Returns
     * RESULT_OK, RESULT_LIMITED or RESULT_FAILED.
     * Unknown identifiers go through the same rate limit and a dummy
     * password_verify, so neither the response nor the timing reveals
     * whether an account exists. Rate limiting is keyed on the resolved
     * account's email address, so attempts made with either identifier
     * share a single budget; unknown identifiers are keyed on the
     * submitted value.
     */
    public static function attempt(string $identifier, string $password): string
    {
        $identifier = trim($identifier);
        // Longer than the email column can never match an account or be recorded.
        if ($identifier === '' || strlen($identifier) > 254 || $password === '') {
            return self::RESULT_FAILED;
        }

        // Usernames cannot contain '@' and stored emails always do, so a single
        // lookup cannot match an identifier against the wrong column. The
        // collation is case-insensitive, as usernames and emails are matched at
        // registration time.
        $email = self::normaliseEmail($identifier);
        $stmt = Db::pdo()->prepare(
            'SELECT id, email, password_hash FROM users WHERE email = ? OR username = ? LIMIT 1'
        );
        $stmt->execute([$email, $identifier]);
        $row = $stmt->fetch();

        $rateKey = $row !== false ? (string) $row['email'] : $email;

        if (self::isRateLimited($rateKey)) {
            return self::RESULT_LIMITED;
        }

        $hash = $row !== false ? (string)$row['password_hash'] : self::dummyHash();
        $valid = password_verify($password, $hash);

        if ($row === false || !$valid) {
            self::recordFailure($rateKey);
            return self::RESULT_FAILED;
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $upd = Db::pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $upd->execute([password_hash($password, PASSWORD_DEFAULT), (int)$row['id']]);
        }

        self::clearFailures($rateKey);
        self::signIn((int)$row['id']);

        return self::RESULT_OK;
    }

    /** Destroys the session and its cookie. */
    public static function logout(): void
    {
        self::startSession();

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'domain' => $p['domain'],
                'secure' => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] !== '' ? $p['samesite'] : 'Lax',
            ]);
        }

        session_destroy();
    }

    /** True only when settings.registration_enabled is exactly '1'. */
    public static function registrationEnabled(): bool
    {
        return Settings::get('registration_enabled', '0') === '1';
    }

    /**
     * Creates a user. The first user ever becomes admin if no admin exists.
     * A named DB lock serialises this so two simultaneous sign-ups cannot both become admin.
     * Returns the new user id, or null on any failure (closed registration, duplicate email, lock timeout).
     */
    public static function register(string $username, string $email, string $password): ?int
    {
        if (!self::registrationEnabled()) {
            return null;
        }

        $username = trim($username);
        $email = self::normaliseEmail($email);

        if ($username === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        if (!self::isValidPassword($password)) {
            return null;
        }

        $pdo = Db::pdo();
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([self::ADMIN_BOOTSTRAP_LOCK]);
        if ((int)$lock->fetchColumn() !== 1) {
            return null;
        }

        try {
            $role = self::hasAdmin() ? self::ROLE_USER : self::ROLE_ADMIN;

            $ins = $pdo->prepare(
                'INSERT INTO users (username, email, password_hash, role, created_at)
                 VALUES (?, ?, ?, ?, NOW())'
            );
            $ins->execute([$username, $email, $hash, $role]);

            return (int)$pdo->lastInsertId();
        } catch (PDOException $e) {
            // 23000 = integrity constraint violation (duplicate email).
            if ($e->getCode() === '23000') {
                return null;
            }
            throw $e;
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([self::ADMIN_BOOTSTRAP_LOCK]);
        }
    }

    /** Password policy: 12 to 72 bytes. */
    public static function isValidPassword(string $password): bool
    {
        $length = strlen($password);
        return $length >= self::MIN_PASSWORD_LENGTH && $length <= self::MAX_PASSWORD_BYTES;
    }

    public static function minPasswordLength(): int
    {
        return self::MIN_PASSWORD_LENGTH;
    }

    public static function maxPasswordBytes(): int
    {
        return self::MAX_PASSWORD_BYTES;
    }

    /** True when the email has MAX_FAILURES or more failures in the last WINDOW_MINUTES. */
    private static function isRateLimited(string $email): bool
    {
        $stmt = Db::pdo()->prepare(
            'SELECT COUNT(*) FROM login_failures
             WHERE email = ? AND failed_at >= NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE'
        );
        $stmt->execute([$email]);

        return (int)$stmt->fetchColumn() >= self::MAX_FAILURES;
    }

    private static function recordFailure(string $email): void
    {
        $pdo = Db::pdo();

        $pdo->prepare('INSERT INTO login_failures (email) VALUES (?)')->execute([$email]);

        // No cron exists, so prune expired rows on write. The prune is global
        // (not just for this email) so the table cannot grow without bound
        // when failures arrive for many distinct email addresses.
        $pdo->prepare(
            'DELETE FROM login_failures
             WHERE failed_at < NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE'
        )->execute();
    }

    private static function clearFailures(string $email): void
    {
        Db::pdo()->prepare('DELETE FROM login_failures WHERE email = ?')->execute([$email]);
    }

    /** Regenerates the session ID to prevent fixation, then stores the user id. */
    private static function signIn(int $userId): void
    {
        self::startSession();
        session_regenerate_id(true);
        $_SESSION[self::SESSION_USER_KEY] = $userId;
    }

    private static function hasAdmin(): bool
    {
        $stmt = Db::pdo()->query("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1");
        return $stmt->fetchColumn() !== false;
    }

    private static function normaliseEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /** Hash of a random value, used to equalise timing for unknown emails. */
    private static function dummyHash(): string
    {
        if (self::$dummyHash === null) {
            self::$dummyHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        }
        return self::$dummyHash;
    }
}
