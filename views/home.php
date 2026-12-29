<?php
declare(strict_types=1);

/**
 * Home: an Apple News style "new issue" card carousel followed by card grids
 * for the current reading and recent issues. Expects: $issues (list of
 * decorated issue rows, newest first). Optional: $continueIssues and
 * $heroTints (list index-aligned with the first issues; each entry is null
 * or ["background" => a ready-to-use CSS background value such as a
 * linear-gradient or rgb() colour sampled from that card's cover,
 * "ink" => "light"|"dark"] for the tinted card).
 * Body only. The app layout wraps this output.
 */

/** @var list<array<string, mixed>> $issues */

$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$continueReading = $continueIssues ?? array_values(array_filter(
    $issues,
    static fn(array $issue): bool => $issue['status'] === 'in_progress'
));
// Issues currently in progress are shown only in the "Continue reading"
// section; exclude them from the new-issues carousel and recent-issues grid
// so they never appear twice on the home page.
$browseableIssues = array_values(array_filter(
    $issues,
    static fn(array $issue): bool => $issue['status'] !== 'in_progress'
));
// Up to ten cards fill the "new issue" carousel; the rest become card grids.
$newIssues = array_slice($browseableIssues, 0, 10);
$recentIssues = array_slice($browseableIssues, 10);
$heroTints = $heroTints ?? [];

// The row reads as "new issue(s)" while the newest cover is fresh; otherwise
// "latest issue(s)". The label is plural whenever the row holds more than
// one issue.
$newIssueLabel = count($newIssues) > 1 ? 'Latest issues' : 'Latest issue';
if ($newIssues !== []) {
    $newestTimestamp = strtotime((string) $newIssues[0]['issue_date']);
    if ($newestTimestamp !== false && $newestTimestamp >= strtotime('-45 days')) {
        $newIssueLabel = count($newIssues) > 1 ? 'New issues' : 'New issue';
    }
}

// Tint each card with a two-stop gradient sampled from its own cover (top
// and bottom halves); the ink flips for contrast. The background value is
// used as-is so callers can pass any CSS background (gradient or colour).
$cardTint = static function (mixed $tint): string {
    if (!is_array($tint)) {
        return '';
    }
    $background = $tint['background'] ?? null;
    if (!is_string($background) || $background === '') {
        return '';
    }
    $ink = ($tint['ink'] ?? '') === 'dark' ? '#1d1d1f' : '#ffffff';
    return '--hero-bg: ' . $background . ';'
        . ' --hero-ink: ' . $ink . ';';
};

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
// Card for the "Continue reading" and "Recent issues" grids: the same
// library-book card the Library page uses, so every list stays consistent.
$issueCard = static function (array $issue) use ($e, $cover): string {
    $title = (string) ($issue['title'] ?: $issue['issue_number']);

    return '<div class="library-book">'
        . '<a class="library-book__cover-link" href="' . $e($issue['detail_url']) . '" aria-label="Read ' . $e($title) . '">'
        . '<span class="library-book__cover">' . $cover($issue) . '</span>'
        . '</a>'
        . '<a class="library-book__title library-book__title-link" href="' . $e($issue['detail_url']) . '">' . $e($title) . '</a>'
        . '<span class="library-book__meta">'
        . '<a class="library-book__publication" href="' . $e((string) $issue['publication_url']) . '">' . $e($issue['publication_name']) . '</a>'
        . ((int) ($issue['is_subscriber'] ?? 0) === 1 ? ' <span class="pub-tag pub-tag--subscriber"><svg class="pub-tag__seal" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M19.15 13.92 A2.45 2.45 0 0 1 17.23 17.23 A2.45 2.45 0 0 1 13.92 19.15 A2.45 2.45 0 0 1 10.08 19.15 A2.45 2.45 0 0 1 6.77 17.23 A2.45 2.45 0 0 1 4.85 13.92 A2.45 2.45 0 0 1 4.85 10.08 A2.45 2.45 0 0 1 6.77 6.77 A2.45 2.45 0 0 1 10.08 4.85 A2.45 2.45 0 0 1 13.92 4.85 A2.45 2.45 0 0 1 17.23 6.77 A2.45 2.45 0 0 1 19.15 10.08 A2.45 2.45 0 0 1 19.15 13.92 Z"/><path d="M8.3 12.3l2.7 2.7 4.9-5.6" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>Subscriber</span>' : '')
        . ' · ' . $e($issue['date_label'])
        . '</span>'
        . '<span class="badge badge--' . $e($issue['status']) . '">' . $e($issue['status_label']) . '</span>'
        . '</div>';
};
?>
<div class="home-library">
    <?php if ($issues === []): ?>
        <div class="empty-state">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
            <p>No issues yet.</p>
        </div>
    <?php else: ?>
        <section class="new-issue" aria-labelledby="new-issue-heading">
            <div class="new-issue__head">
                <h2 class="new-issue__label" id="new-issue-heading"><?= $e($newIssueLabel) ?></h2>
                <div class="new-issue__nav">
                    <button type="button" class="new-issue__nav-btn" data-carousel-prev aria-label="Previous issues">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                    <button type="button" class="new-issue__nav-btn" data-carousel-next aria-label="Next issues">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 18 6-6-6-6"/></svg>
                    </button>
                </div>
            </div>
            <ul class="new-issue__grid" role="list" data-new-issue-carousel>
                <?php foreach ($newIssues as $index => $issue): ?>
                    <?php $tintStyle = $cardTint($heroTints[$index] ?? null); ?>
                    <li>
                        <a class="new-issue__card" href="<?= $e($issue['detail_url']) ?>"<?php if ($tintStyle !== ''): ?> style="<?= $e($tintStyle) ?>"<?php endif; ?>>
                            <span class="new-issue__cover"><?= $cover($issue) ?></span>
                            <span class="new-issue__meta">
                                <span class="new-issue__publication"><?= $e($issue['publication_name']) ?></span>
                                <span class="new-issue__date"><?= $e($issue['date_label']) ?></span>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <?php if ($continueReading !== []): ?>
            <section class="home-section" aria-labelledby="continue-heading">
                <h2 class="rows-heading" id="continue-heading">Continue reading</h2>
                <ul class="kiosk-grid library-grid" role="list">
                    <?php foreach (array_slice($continueReading, 0, 8) as $issue): ?>
                        <li><?= $issueCard($issue) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($recentIssues !== []): ?>
            <section class="home-section" aria-labelledby="recent-heading">
                <h2 class="rows-heading" id="recent-heading">Recent issues</h2>
                <ul class="kiosk-grid library-grid" role="list">
                    <?php foreach ($recentIssues as $issue): ?>
                        <li><?= $issueCard($issue) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
<script type="module" src="<?= $e($appUrl('/assets/js/home-carousel.js')) ?>"></script>
