<?php
declare(strict_types=1);

final class IssueShareException extends RuntimeException
{
}

final class IssueShares
{
    private const DURATIONS = ['15_days', '1_month', 'forever'];

    /**
     * Creates a bearer link and returns its absolute URL. The raw token is only
     * stored encrypted; a SHA-256 digest is used for access checks.
     */
    public static function create(int $userId, int $issueId, string $duration): string
    {
        if ($userId < 1 || $issueId < 1) {
            throw new InvalidArgumentException('Choose a valid issue to share.');
        }
        if (!in_array($duration, self::DURATIONS, true)) {
            throw new InvalidArgumentException('Choose a valid share duration.');
        }

        $exists = Db::pdo()->prepare('SELECT 1 FROM issues WHERE id = :id LIMIT 1');
        $exists->execute(['id' => $issueId]);
        if ($exists->fetchColumn() === false) {
            throw new IssueShareException('Issue not found.');
        }

        $token = bin2hex(random_bytes(32));
        $expiresAt = self::expiry($duration, new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $stmt = Db::pdo()->prepare(
            'INSERT INTO issue_shares (user_id, issue_id, token_hash, token_encrypted, expires_at, created_at)
             VALUES (:user_id, :issue_id, :token_hash, :token_encrypted, :expires_at, UTC_TIMESTAMP())'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':issue_id', $issueId, PDO::PARAM_INT);
        $stmt->bindValue(':token_hash', hash('sha256', $token), PDO::PARAM_STR);
        $stmt->bindValue(':token_encrypted', Crypto::encrypt($token), PDO::PARAM_STR);
        $stmt->bindValue(':expires_at', $expiresAt, $expiresAt === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->execute();

        return rtrim((string) APP_BASE_URL, '/') . '/share.php?token=' . rawurlencode($token);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function allForUser(int $userId): array
    {
        $stmt = Db::pdo()->prepare(
            'SELECT s.id, s.issue_id, s.token_encrypted, s.expires_at, s.created_at,
                    i.issue_number, i.title, p.name AS publication_name,
                    (s.expires_at IS NULL OR s.expires_at > UTC_TIMESTAMP()) AS is_valid
             FROM issue_shares s
             JOIN issues i ON i.id = s.issue_id
             JOIN publications p ON p.id = i.publication_id
             WHERE s.user_id = :user_id
             ORDER BY is_valid DESC, s.created_at DESC, s.id DESC'
        );
        $stmt->execute(['user_id' => $userId]);

        $shares = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['share_url'] = null;
            try {
                $token = Crypto::decrypt((string) $row['token_encrypted']);
                if (preg_match('/^[a-f0-9]{64}$/D', $token) === 1) {
                    $row['share_url'] = rtrim((string) APP_BASE_URL, '/') . '/share.php?token=' . rawurlencode($token);
                }
            } catch (RuntimeException $e) {
                error_log('Could not decrypt share token ' . (int) $row['id'] . ': ' . $e->getMessage());
            }
            unset($row['token_encrypted']);
            $row['id'] = (int) $row['id'];
            $row['issue_id'] = (int) $row['issue_id'];
            $row['is_valid'] = (bool) $row['is_valid'];
            $shares[] = $row;
        }

        return $shares;
    }

    public static function deleteForUser(int $shareId, int $userId): bool
    {
        $stmt = Db::pdo()->prepare('DELETE FROM issue_shares WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $shareId, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public static function extendForUser(int $shareId, int $userId, string $duration): bool
    {
        if (!in_array($duration, self::DURATIONS, true)) {
            throw new InvalidArgumentException('Choose a valid extension.');
        }

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT expires_at FROM issue_shares WHERE id = :id AND user_id = :user_id FOR UPDATE'
            );
            $stmt->execute(['id' => $shareId, 'user_id' => $userId]);
            $expiresAt = $stmt->fetchColumn();
            if ($expiresAt === false || $expiresAt === null) {
                $pdo->commit();
                return false;
            }

            $utc = new DateTimeZone('UTC');
            $base = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) $expiresAt, $utc);
            if ($base === false) {
                throw new IssueShareException('The share expiry date is invalid.');
            }
            $now = new DateTimeImmutable('now', $utc);
            if ($base < $now) {
                $base = $now;
            }
            $newExpiry = self::expiry($duration, $base);

            $update = $pdo->prepare('UPDATE issue_shares SET expires_at = :expires_at WHERE id = :id AND user_id = :user_id');
            $update->bindValue(':expires_at', $newExpiry, $newExpiry === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $update->bindValue(':id', $shareId, PDO::PARAM_INT);
            $update->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $update->execute();
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @return array<string,mixed>|null */
    public static function findActiveByToken(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            return null;
        }

        $stmt = Db::pdo()->prepare(
            'SELECT i.id, i.issue_number, i.issue_date, i.title, i.pdf_path, i.page_count,
                    p.name AS publication_name
             FROM issue_shares s
             JOIN issues i ON i.id = s.issue_id
             JOIN publications p ON p.id = i.publication_id
             WHERE s.token_hash = :token_hash
               AND (s.expires_at IS NULL OR s.expires_at > UTC_TIMESTAMP())
             LIMIT 1'
        );
        $stmt->execute(['token_hash' => hash('sha256', $token)]);
        $issue = $stmt->fetch(PDO::FETCH_ASSOC);
        return $issue === false ? null : $issue;
    }

    private static function expiry(string $duration, DateTimeImmutable $from): ?string
    {
        if ($duration === 'forever') {
            return null;
        }
        if ($duration === '15_days') {
            return $from->modify('+15 days')->format('Y-m-d H:i:s');
        }

        $nextMonth = $from->modify('first day of next month');
        $day = min((int) $from->format('j'), (int) $nextMonth->format('t'));
        return $nextMonth
            ->setDate((int) $nextMonth->format('Y'), (int) $nextMonth->format('n'), $day)
            ->setTime((int) $from->format('H'), (int) $from->format('i'), (int) $from->format('s'))
            ->format('Y-m-d H:i:s');
    }
}
