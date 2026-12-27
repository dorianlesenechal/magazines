<?php
declare(strict_types=1);

/**
 * Password reset workflow: issuing single-use, hashed, 15-minute tokens
 * and consuming them. Tokens are never logged or returned to callers.
 * Global namespace, like the other src/ classes.
 */

require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Db.php';
require_once __DIR__ . '/Mailer.php';

final class PasswordReset
{
    private const TTL_MINUTES = 15;
    public const GENERIC_RESPONSE = 'If an account matches that email address, a password reset link has been sent.';

    /**
     * Issues a reset link if the email matches a user and no request was made
     * for that user in the last 15 minutes. Always returns the same message so
     * the caller cannot reveal whether an account exists.
     */
    public static function request(string $email): string
    {
        $email = strtolower(trim($email));
        if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return self::GENERIC_RESPONSE;
        }

        $pdo = Db::pdo();

        $stmt = $pdo->prepare('SELECT id, email FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user === false) {
            return self::GENERIC_RESPONSE;
        }

        $userId = (int) $user['id'];

        // Rate limit: at most one issued link per user per 15 minutes.
        $stmt = $pdo->prepare(
            'SELECT 1 FROM reset_requests
             WHERE user_id = ? AND requested_at > (NOW() - INTERVAL ' . self::TTL_MINUTES . ' MINUTE)
             LIMIT 1'
        );
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn() !== false) {
            return self::GENERIC_RESPONSE;
        }

        // Housekeeping: remove expired tokens when issuing a new one.
        $pdo->exec('DELETE FROM password_resets WHERE expires_at < NOW()');

        $rawToken = bin2hex(random_bytes(32)); // 64 hex characters, 32 random bytes
        $tokenHash = hash('sha256', $rawToken);

        $stmt = $pdo->prepare(
            'INSERT INTO password_resets (user_id, token_hash, expires_at)
             VALUES (?, ?, NOW() + INTERVAL ' . self::TTL_MINUTES . ' MINUTE)'
        );
        $stmt->execute([$userId, $tokenHash]);
        $resetId = (int) $pdo->lastInsertId();

        // APP_BASE_URL is defined by src/bootstrap.php (trailing slash already removed).
        $link = APP_BASE_URL . '/reset.php?token=' . $rawToken;

        $text = "A password reset was requested for your account.\n\n"
            . 'Reset your password (link valid for ' . self::TTL_MINUTES . " minutes, single use):\n"
            . $link . "\n\n"
            . 'If you did not request this, you can ignore this email.';
        $html = '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . '</p>';

        try {
            (new Mailer())->send($user['email'], 'Reset your password', $html, $text);
        } catch (Throwable $e) {
            // Roll back the unusable token; log without the token or link.
            $pdo->prepare('DELETE FROM password_resets WHERE id = ?')->execute([$resetId]);
            error_log('Password reset mail failed for user ID ' . $userId . ': ' . $e->getMessage());
            return self::GENERIC_RESPONSE;
        }

        $stmt = $pdo->prepare('INSERT INTO reset_requests (user_id, requested_at) VALUES (?, NOW())');
        $stmt->execute([$userId]);

        return self::GENERIC_RESPONSE;
    }

    /**
     * Returns the password_resets row for a usable token (unused, unexpired,
     * hash matches), or null. Does not modify anything.
     */
    public static function findUsable(string $rawToken, ?Closure $clock = null): ?array
    {
        if (!self::isWellFormed($rawToken)) {
            return null;
        }

        $hash = hash('sha256', $rawToken);
        $stmt = Db::pdo()->prepare(
            'SELECT id, user_id, token_hash FROM password_resets
             WHERE token_hash = ? AND used_at IS NULL AND expires_at > COALESCE(?, NOW())
             LIMIT 1'
        );
        $stmt->execute([$hash, self::now($clock)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false || !hash_equals((string) $row['token_hash'], $hash)) {
            return null;
        }

        return $row;
    }

    /**
     * Consumes a token and sets the new password. The token is marked used
     * before the password changes, inside one transaction, so it can be
     * used only once even under concurrent requests.
     */
    public static function reset(string $rawToken, string $newPassword, ?Closure $clock = null): bool
    {
        if (!Auth::isValidPassword($newPassword)) {
            return false;
        }

        if (!self::isWellFormed($rawToken)) {
            return false;
        }

        $hash = hash('sha256', $rawToken);
        $pdo = Db::pdo();
        $now = self::now($clock);

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id, user_id, token_hash FROM password_resets
                 WHERE token_hash = ? AND used_at IS NULL AND expires_at > COALESCE(?, NOW())
                 LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([$hash, $now]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row === false || !hash_equals((string) $row['token_hash'], $hash)) {
                $pdo->rollBack();
                return false;
            }

            $mark = $pdo->prepare('UPDATE password_resets SET used_at = COALESCE(?, NOW()) WHERE id = ? AND used_at IS NULL');
            $mark->execute([$now, (int) $row['id']]);
            if ($mark->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }

            $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $row['user_id']]);

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Shared password policy (see Auth). */
    public static function minPasswordLength(): int
    {
        return Auth::minPasswordLength();
    }

    public static function maxPasswordBytes(): int
    {
        return Auth::maxPasswordBytes();
    }

    private static function isWellFormed(string $rawToken): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $rawToken) === 1;
    }

    private static function now(?Closure $clock): ?string
    {
        if ($clock === null) {
            return null;
        }

        $now = $clock();
        return $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
