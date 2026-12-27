<?php
declare(strict_types=1);

/**
 * Home: an Apple News style "new issue" hero followed by story-row lists.
 * Expects: $issues (list of decorated issue rows, newest first). Optional:
 * $continueIssues, $heroBackground ("r, g, b" average colour sampled from
 * the hero cover) and $heroInk ("light"|"dark") for the tinted hero card.
 * Body only. The app layout wraps this output.
 */

/** @var list<array<string, mixed>> $issues */

$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$continueReading = $continueIssues ?? array_values(array_filter(
    $issues,
    static fn(array $issue): bool => $issue['status'] === 'in_progress'
));
$hero = $issues[0] ?? null;
$heroRest = array_slice($issues, 1, 8);
$heroBackground = $heroBackground ?? null;
$heroInk = $heroInk ?? null;

// The hero reads as a "new issue" while the cover is fresh; otherwise "latest issue".
$heroLabel = 'Latest issue';
if ($hero !== null) {
    $heroTimestamp = strtotime((string) $hero['issue_date']);
    if ($heroTimestamp !== false && $heroTimestamp >= strtotime('-45 days')) {
        $heroLabel = 'New issue';
    }
}

// Tint the hero card with the cover's average colour; the ink flips for contrast.
$heroStyle = '';
if (is_string($heroBackground) && $heroBackground !== '') {
    $heroStyle = '--hero-bg: rgb(' . $heroBackground . ');'
        . ' --hero-ink: ' . ($heroInk === 'dark' ? '#1d1d1f' : '#ffffff') . ';';
}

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
$issueRow = static function (array $issue) use ($e, $cover): string {
    return '<a class="issue-row" href="' . $e($issue['detail_url']) . '">'
        . '<span class="issue-row__copy">'
        . '<span class="issue-row__title">' . $e($issue['title'] ?: $issue['issue_number']) . '</span>'
        . '<span class="issue-row__meta">' . $e($issue['publication_name']) . ' · ' . $e($issue['date_label']) . '</span>'
        . '</span>'
        . '<span class="issue-row__thumb">' . $cover($issue) . '</span>'
        . '</a>';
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
        <section class="new-issue" aria-labelledby="new-issue-heading">
            <h2 class="new-issue__label" id="new-issue-heading"><?= $e($heroLabel) ?></h2>
            <a class="new-issue__card" href="<?= $e($hero['detail_url']) ?>"<?php if ($heroStyle !== ''): ?> style="<?= $e($heroStyle) ?>"<?php endif; ?>>
                <span class="new-issue__cover"><?= $cover($hero) ?></span>
                <span class="new-issue__meta">
                    <span class="new-issue__publication"><?= $e($hero['publication_name']) ?></span>
                    <span class="new-issue__date"><?= $e($hero['date_label']) ?></span>
                    <span class="new-issue__title"><?= $e($hero['title'] ?: $hero['issue_number']) ?></span>
                </span>
            </a>
        </section>

        <?php if ($continueReading !== []): ?>
            <section class="home-section" aria-labelledby="continue-heading">
                <h2 class="rows-heading" id="continue-heading">Continue reading</h2>
                <ul class="issue-rows" role="list">
                    <?php foreach (array_slice($continueReading, 0, 8) as $issue): ?>
                        <li><?= $issueRow($issue) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($heroRest !== []): ?>
            <section class="home-section" aria-labelledby="recent-heading">
                <h2 class="rows-heading" id="recent-heading">Recent issues</h2>
                <ul class="issue-rows" role="list">
                    <?php foreach ($heroRest as $issue): ?>
                        <li><?= $issueRow($issue) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
