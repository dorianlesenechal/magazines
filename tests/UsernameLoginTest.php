<?php

declare(strict_types=1);

final class UsernameLoginTest extends DatabaseTestCase
{
    private const PASSWORD = 'TestPassword123!';

    public function testLoginWithUsernameSucceeds(): void
    {
        $email = 'by-username-' . bin2hex(random_bytes(6)) . '@example.test';
        $username = null;
        $this->createUser($email, self::PASSWORD, $username);

        self::assertSame(Auth::RESULT_OK, Auth::attempt((string) $username, self::PASSWORD));
        Auth::logout();
    }

    public function testLoginWithEmailStillSucceeds(): void
    {
        $email = 'by-email-' . bin2hex(random_bytes(6)) . '@example.test';
        $this->createUser($email, self::PASSWORD);

        self::assertSame(Auth::RESULT_OK, Auth::attempt($email, self::PASSWORD));
        Auth::logout();
    }

    public function testFailuresViaUsernameAndEmailShareOneRateLimitBudget(): void
    {
        $email = 'shared-budget-' . bin2hex(random_bytes(6)) . '@example.test';
        $username = null;
        $this->createUser($email, self::PASSWORD, $username);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            self::assertSame(
                Auth::RESULT_FAILED,
                Auth::attempt((string) $username, 'incorrect-password')
            );
        }

        // The five username failures were charged to the account's email
        // address, so the sixth attempt, made with the email, is limited.
        self::assertSame(Auth::RESULT_LIMITED, Auth::attempt($email, 'incorrect-password'));
    }
}