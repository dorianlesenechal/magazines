<?php

declare(strict_types=1);

final class PasswordResetTest extends DatabaseTestCase
{
    public function testResetTokenWorksOnce(): void
    {
        $email = 'reset-' . bin2hex(random_bytes(6)) . '@example.test';
        $userId = $this->createUser($email);
        $token = bin2hex(random_bytes(32));
        $now = new DateTimeImmutable('2026-01-10 12:00:00', new DateTimeZone('UTC'));
        $this->insertToken($userId, $token, $now->modify('+15 minutes'));
        $clock = static fn(): DateTimeImmutable => $now;

        self::assertTrue(PasswordReset::reset($token, 'NewPassword123!', $clock));
        self::assertFalse(PasswordReset::reset($token, 'AnotherPassword123!', $clock));

        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        self::assertTrue(password_verify('NewPassword123!', (string) $stmt->fetchColumn()));
    }

    public function testResetTokenExpiresAtFifteenMinutesUsingInjectedClock(): void
    {
        $email = 'expiry-' . bin2hex(random_bytes(6)) . '@example.test';
        $userId = $this->createUser($email);
        $token = bin2hex(random_bytes(32));
        $issuedAt = new DateTimeImmutable('2026-01-10 12:00:00', new DateTimeZone('UTC'));
        $this->insertToken($userId, $token, $issuedAt->modify('+15 minutes'));

        $beforeExpiry = static fn(): DateTimeImmutable => $issuedAt->modify('+14 minutes 59 seconds');
        $atExpiry = static fn(): DateTimeImmutable => $issuedAt->modify('+15 minutes');

        self::assertNotNull(PasswordReset::findUsable($token, $beforeExpiry));
        self::assertNull(PasswordReset::findUsable($token, $atExpiry));
        self::assertFalse(PasswordReset::reset($token, 'NewPassword123!', $atExpiry));
    }

    public function testUnknownEmailGetsSameGenericResponse(): void
    {
        $email = 'known-' . bin2hex(random_bytes(6)) . '@example.test';
        $this->createUser($email);

        self::assertSame(
            PasswordReset::request('missing-' . bin2hex(random_bytes(6)) . '@example.test'),
            PasswordReset::request($email)
        );
        self::assertSame(PasswordReset::GENERIC_RESPONSE, PasswordReset::request('not an email'));
    }

    private function insertToken(int $userId, string $token, DateTimeImmutable $expiresAt): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            hash('sha256', $token),
            $expiresAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);
    }
}
