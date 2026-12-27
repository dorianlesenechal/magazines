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

    protected function createUser(string $email, string $password = 'TestPassword123!'): int
    {
        $this->emails[] = $email;
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, 'user')"
        );
        $stmt->execute([
            'test_' . bin2hex(random_bytes(6)),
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
