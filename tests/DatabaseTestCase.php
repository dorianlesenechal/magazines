<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

abstract class DatabaseTestCase extends TestCase
{
    protected PDO $pdo;

    /** @var list<int> */
    private array $userIds = [];

    /** @var list<string> */
    private array $emails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = Db::pdo();
    }

    protected function tearDown(): void
    {
        foreach ($this->emails as $email) {
            $this->pdo->prepare('DELETE FROM login_failures WHERE email = ?')->execute([$email]);
        }
        foreach ($this->userIds as $userId) {
            $this->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
        }

        parent::tearDown();
    }

    /**
     * Creates a user. The generated username is returned through $username
     * when a variable is passed, so tests can sign in with it.
     */
    protected function createUser(string $email, string $password = 'TestPassword123!', ?string &$username = null): int
    {
        $this->emails[] = $email;
        $username = 'test_' . bin2hex(random_bytes(6));
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, 'user')"
        );
        $stmt->execute([
            $username,
            $email,
            password_hash($password, PASSWORD_DEFAULT),
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $this->userIds[] = $id;
        return $id;
    }

    protected function rememberEmail(string $email): void
    {
        $this->emails[] = $email;
    }
}
