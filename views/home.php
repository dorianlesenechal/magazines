<?php
declare(strict_types=1);

/**
 * Home: reading shelves for active, recent and unread issues.
 * Expects: $issues (list of decorated issue rows).
 * Body only. The app layout wraps this output.
 */

/** @var list<array<string, mixed>> $issues */

$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$formatDate = static fn(string $date): string => (new DateTimeImmutable($date))->format('j M Y');
$continueReading = $continueIssues ?? array_values(array_filter(
    $issues,
    static fn(array $issue): bool => $issue['status'] === 'in_progress'
));
$wantToRead = array_values(array_filter(
    $issues,
    static fn(array $issue): bool => $issue['status'] === 'unread'
));
$topPicks = array_slice($issues, 0, 8);
$baseUrl = defined('APP_BASE_URL')
    ? (string) APP_BASE_URL
    : (function_exists('env') ? (string) env('APP_BASE_URL', '') : '');
$basePath = rtrim((string) (parse_url($baseUrl, PHP_URL_PATH) ?: ''), '/');
$appUrl = static fn(string $path): string => $basePath . '/' . ltrim($path, '/');
$cover = static function (array $issue) use ($e): string {
    if (!empty($issue['cover_url'])) {
        return '<img src="' . $e($issue['cover_url']) . '" alt="" loading="lazy">';
    }

    return '<span class="book-cover-placeholder" aria-hidden="true">'
        . '<span>' . $e($issue['publication_name']) . '</span></span>';
};
?>
<div class="home-library">
    <section class="page-header home-heading">
        <div>
            <p class="eyebrow">LS.eu Newsstand</p>
            <h1 class="page-title">Home</h1>
        </div>
        <a class="btn btn--secondary" href="<?= $e($appUrl('/library')) ?>">Browse library</a>
    </section>

    <?php if ($issues === []): ?>
        <div class="empty-state">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
            <p>No issues yet.</p>
        </div>
    <?php else: ?>
        <?php if ($continueReading !== []): ?>
            <section class="shelf" aria-labelledby="continue-heading">
                <div class="shelf__heading">
                    <div>
                        <h2 id="continue-heading">Continue reading</h2>
                        <p>Pick up where you left off.</p>
                    </div>
                    <a href="<?= $e($appUrl('/recent')) ?>">See all</a>
                </div>
                <ul class="continue-shelf" role="list">
                    <?php foreach (array_slice($continueReading, 0, 8) as $issue): ?>
                        <li>
                            <a class="continue-card" href="<?= $e($issue['detail_url']) ?>">
                                <span class="continue-card__cover"><?= $cover($issue) ?></span>
                                <span class="continue-card__copy">
                                    <span class="card__publication"><?= $e($issue['publication_name']) ?></span>
                                    <span class="card__title"><?= $e($issue['title'] ?: $issue['issue_number']) ?></span>
                                    <span class="card__meta"><?= $e($formatDate((string) $issue['issue_date'])) ?></span>
                                </span>
                                <span class="continue-card__arrow" aria-hidden="true">›</span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <section class="shelf" aria-labelledby="picks-heading">
            <div class="shelf__heading">
                <div>
                    <h2 id="picks-heading">Top picks</h2>
                    <p>Latest issues from your publications.</p>
                </div>
            </div>
            <ul class="book-shelf" role="list">
                <?php foreach ($topPicks as $issue): ?>
                    <li>
                        <a class="book-card" href="<?= $e($issue['detail_url']) ?>">
                            <span class="book-card__cover"><?= $cover($issue) ?></span>
                            <span class="book-card__title"><?= $e($issue['title'] ?: $issue['issue_number']) ?></span>
                            <span class="book-card__meta"><?= $e($issue['publication_name']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <?php if ($wantToRead !== []): ?>
            <section class="shelf" aria-labelledby="want-to-read-heading">
                <div class="shelf__heading">
                    <div>
                        <h2 id="want-to-read-heading">Want to read</h2>
                        <p>Unread issues in your library.</p>
                    </div>
                    <a href="<?= $e($appUrl('/library?status=unread')) ?>">See all</a>
                </div>
                <ul class="book-shelf book-shelf--compact" role="list">
                    <?php foreach (array_slice($wantToRead, 0, 8) as $issue): ?>
                        <li>
                            <a class="book-card" href="<?= $e($issue['detail_url']) ?>">
                                <span class="book-card__cover"><?= $cover($issue) ?></span>
                                <span class="book-card__title"><?= $e($issue['title'] ?: $issue['issue_number']) ?></span>
                                <span class="book-card__meta"><?= $e($issue['publication_name']) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
