<?php
declare(strict_types=1);

/**
 * Home: Apple News style card carousels — the newest issues, the latest news
 * row, then the issues currently being read — followed by a card grid for
 * recent issues.
 * Expects: $issues (list of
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

// The row reads as "new issue(s)" while its newest issue is still within
// 15 days of its publication date and unread; otherwise "latest issue(s)".
// The label is plural whenever the row holds more than one issue.
$newIssueLabel = count($newIssues) > 1 ? 'Latest issues' : 'Latest issue';
if ($newIssues !== []) {
    $newest = $newIssues[0];
    $newestTimestamp = strtotime((string) $newest['issue_date']);
    // Date-accurate cutoff (midnight, 15 days back) so an issue published
    // exactly 15 days ago still counts as new for that whole day.
    $cutoff = strtotime('-15 days', strtotime('today'));
    if ($newest['status'] === 'unread'
        && $newestTimestamp !== false
        && $newestTimestamp >= $cutoff) {
        $newIssueLabel = count($newIssues) > 1 ? 'New issues' : 'New issue';
    }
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
// Card for the "Recent issues" grid: the same library-book card the
// Library page uses, so every list stays consistent. Like the carousel
// card, it shows exactly three facts — cover, publication name and date —
// and the whole card links to the issue detail.
$issueCard = static function (array $issue) use ($e, $cover): string {
    return '<a class="library-book" href="' . $e($issue['detail_url']) . '">'
        . '<span class="library-book__cover">' . $cover($issue) . '</span>'
        . '<span class="library-book__meta">'
        . '<span class="library-book__publication">' . $e($issue['publication_name']) . '</span>'
        . '<span class="library-book__date">' . $e($issue['date_label']) . '</span>'
        . '</span>'
        . '</a>';
};

// Card for the "Continue reading" carousel: the markup the "New issues"
// carousel renders inline — cover, publication name and date below. The
// blurred cover tint behind "New issues" cards is intentionally absent
// here (see .new-issue--continue in app.css).
$carouselCard = static function (array $issue) use ($e, $cover): string {
    return '<a class="new-issue__card" href="' . $e($issue['detail_url']) . '">'
        . '<span class="new-issue__cover">' . $cover($issue) . '</span>'
        . '<span class="new-issue__meta">'
        . '<span class="new-issue__publication">' . $e($issue['publication_name']) . '</span>'
        . '<span class="new-issue__date">' . $e($issue['date_label']) . '</span>'
        . '</span>'
        . '</a>';
};

// Head for the "Continue reading" carousel: the same large section title
// with prev/next arrows that the "New issues" row renders inline.
$carouselHead = static function (string $headingId, string $label) use ($e): string {
    return '<div class="new-issue__head">'
        . '<h2 class="page-title" id="' . $e($headingId) . '">' . $e($label) . '</h2>'
        . '<div class="new-issue__nav">'
        . '<button type="button" class="new-issue__nav-btn" data-carousel-prev aria-label="Previous issues">'
        . '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>'
        . '</button>'
        . '<button type="button" class="new-issue__nav-btn" data-carousel-next aria-label="Next issues">'
        . '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 18 6-6-6-6"/></svg>'
        . '</button>'
        . '</div>'
        . '</div>';
};
// ---------------------------------------------------------------------------
// "Latest news" row: the admin-configured RSS/Atom feed (src/NewsFeed.php).
// Built as a string here so it can be placed both after the empty state (no
// issues at all) and between the "New issues" row and "Continue reading". The row
// reuses the carousel chrome (data-issue-carousel / data-carousel-track), so
// home-carousel.js drives its arrows without any change.
// ---------------------------------------------------------------------------

/** @var list<array<string, string>> $newsEntries */
$newsEntries = $newsEntries ?? [];
$newsFeedUrl = (string) ($newsFeedUrl ?? '');
// The FreshRSS web interface the out-link button opens.
$newsOutlinkUrl = 'https://wenchang.lesenechal.eu/FreshRSS/p/i/';

$newsCard = static function (array $article) use ($e): string {
    $cover = $article['image'] !== ''
        ? '<img src="' . $e($article['image']) . '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">'
        : '';

    return '<a class="news-card" href="' . $e($article['link']) . '" target="_blank" rel="noopener noreferrer">'
        . '<span class="news-card__cover">' . $cover . '</span>'
        . '<span class="news-card__body">'
        . '<span class="news-card__title">' . $e($article['title']) . '</span>'
        . ($article['abstract'] !== '' ? '<span class="news-card__abstract">' . $e($article['abstract']) . '</span>' : '')
        . '<span class="news-card__site">' . $e($article['site']) . '</span>'
        . '</span>'
        . '</a>';
};

$newsSection = '';
if ($newsFeedUrl !== '') {
    $newsCards = '';
    foreach ($newsEntries as $newsArticle) {
        $newsCards .= '<li>' . $newsCard($newsArticle) . '</li>';
    }
    if ($newsEntries === []) {
        $newsCards = '<li class="news-empty"><p>The feed has not delivered any articles yet. '
            . 'It refreshes at sign-in, at most once an hour.</p></li>';
    }

    $newsSection = '<section class="new-issue" data-issue-carousel aria-labelledby="news-heading">'
        . '<div class="new-issue__head">'
        . '<h2 class="page-title" id="news-heading">Latest news</h2>'
        . '<div class="new-issue__nav">'
        . '<button type="button" class="new-issue__nav-btn" data-carousel-prev aria-label="Previous articles">'
        . '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>'
        . '</button>'
        . '<button type="button" class="new-issue__nav-btn" data-carousel-next aria-label="Next articles">'
        . '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 18 6-6-6-6"/></svg>'
        . '</button>'
        . '</div>'
        . '</div>'
        . '<ul class="new-issue__grid news-grid" role="list" data-carousel-track>'
        . $newsCards
        . '<li class="news-outlink">'
        . '<a class="news-outlink__btn" href="' . $e($newsOutlinkUrl) . '" target="_blank" rel="noopener noreferrer"'
        . ' aria-label="Open FreshRSS in a new tab" title="Open FreshRSS">'
        . '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        . '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>'
        . '</svg>'
        . '</a>'
        . '</li>'
        . '</ul>'
        . '</section>';
}
?>
<div class="home-library">
    <?php if ($issues === []): ?>
        <div class="empty-state">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
            <p>No issues yet.</p>
        </div>
        <?= $newsSection ?>
    <?php else: ?>
        <section class="new-issue" data-issue-carousel aria-labelledby="new-issue-heading">
            <div class="new-issue__head">
                <h2 class="page-title" id="new-issue-heading"><?= $e($newIssueLabel) ?></h2>
                <div class="new-issue__nav">
                    <button type="button" class="new-issue__nav-btn" data-carousel-prev aria-label="Previous issues">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                    <button type="button" class="new-issue__nav-btn" data-carousel-next aria-label="Next issues">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 18 6-6-6-6"/></svg>
                    </button>
                </div>
            </div>
            <ul class="new-issue__grid" role="list" data-carousel-track>
                <?php foreach ($newIssues as $index => $issue): ?>
                    <?php $coverStyle = !empty($issue['cover_url']) ? '--cover-url: url(' . $e($issue['cover_url']) . ');' : ''; ?>
                    <li>
                        <a class="new-issue__card" href="<?= $e($issue['detail_url']) ?>"<?php if ($coverStyle !== ''): ?> style="<?= $e($coverStyle) ?>"<?php endif; ?>>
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

        <?= $newsSection ?>

        <?php if ($continueReading !== []): ?>
            <section class="new-issue new-issue--continue" data-issue-carousel aria-labelledby="continue-heading">
                <?= $carouselHead('continue-heading', 'Continue reading') ?>
                <ul class="new-issue__grid" role="list" data-carousel-track>
                    <?php foreach (array_slice($continueReading, 0, 8) as $issue): ?>
                        <li><?= $carouselCard($issue) ?></li>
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
