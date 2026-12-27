<?php
declare(strict_types=1);

final class ReadState
{
    public const UNREAD = 'unread';
    public const IN_PROGRESS = 'in_progress';
    public const READ = 'read';

    private const STATUSES = [self::UNREAD, self::IN_PROGRESS, self::READ];

    /** @return array{user_id:int, issue_id:int, status:string, last_page:int, updated_at:string}|null */
    public static function get(int $userId, int $issueId): ?array
    {
        $stmt = Db::pdo()->prepare(
            'SELECT user_id, issue_id, status, last_page, updated_at
             FROM user_issue_state
             WHERE user_id = :user_id AND issue_id = :issue_id'
        );
        $stmt->execute(['user_id' => $userId, 'issue_id' => $issueId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Manual status change (allowed in any direction).
     */
    public static function setStatus(int $userId, int $issueId, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Invalid reading status.');
        }

        $stmt = Db::pdo()->prepare(
            'INSERT INTO user_issue_state (user_id, issue_id, status, last_page, updated_at)
             VALUES (:user_id, :issue_id, :status, 1, NOW())
             ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = NOW()'
        );
        $stmt->execute([
            'user_id' => $userId,
            'issue_id' => $issueId,
            'status' => $status,
        ]);
    }

    /**
     * Stores the current page and applies automatic status rules:
     * - no row yet (first open)      -> in_progress
     * - unread                        -> in_progress
     * - reaching the last page        -> read
     * - otherwise                     -> status is kept (a 'read' issue is not downgraded)
     *
     * Returns the resulting status.
     */
    public static function saveLastPage(int $userId, int $issueId, int $page): string
    {
        $stmt = Db::pdo()->prepare('SELECT page_count FROM issues WHERE id = :id');
        $stmt->execute(['id' => $issueId]);
        $pageCount = $stmt->fetchColumn();
        if ($pageCount === false) {
            throw new InvalidArgumentException('Issue not found.');
        }
        $pageCount = (int) $pageCount;

        $page = max(1, $page);
        if ($pageCount > 0) {
            $page = min($page, $pageCount);
        }

        $current = self::get($userId, $issueId);
        $status = $current['status'] ?? null;

        if ($status === null || $status === self::UNREAD) {
            $status = self::IN_PROGRESS;
        }
        if ($pageCount > 0 && $page >= $pageCount) {
            $status = self::READ;
        }

        $save = Db::pdo()->prepare(
            'INSERT INTO user_issue_state (user_id, issue_id, status, last_page, updated_at)
             VALUES (:user_id, :issue_id, :status, :last_page, NOW())
             ON DUPLICATE KEY UPDATE status = VALUES(status), last_page = VALUES(last_page), updated_at = NOW()'
        );
        $save->execute([
            'user_id' => $userId,
            'issue_id' => $issueId,
            'status' => $status,
            'last_page' => $page,
        ]);

        return $status;
    }
}
