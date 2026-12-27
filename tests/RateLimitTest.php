<?php

declare(strict_types=1);

final class RateLimitTest extends DatabaseTestCase
{
    public function testSixthLoginAttemptIsBlocked(): void
    {
        $email = 'ratelimit-' . bin2hex(random_bytes(6)) . '@example.test';
        $this->rememberEmail($email);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            self::assertSame(Auth::RESULT_FAILED, Auth::attempt($email, 'incorrect-password'));
        }

        self::assertSame(Auth::RESULT_LIMITED, Auth::attempt($email, 'incorrect-password'));
    }
}
