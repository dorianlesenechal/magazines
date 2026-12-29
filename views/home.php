<?php
declare(strict_types=1);

/**
 * Home: Apple News style card carousels — the newest issues, then the
 * issues currently being read — followed by a card grid for recent issues.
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
// Product rule: an issue stays in the "New issues" carousel for 15 days
// after its publication date, and drops out earlier as soon as the reader
// starts it (it moves to "Continue reading") or finishes it — a read issue
// belongs to the library, not to the front page. Up to ten qualifying cards
// fill the carousel; every other browseable issue becomes a card in the
// recent-issues grid below, so nothing is lost when an issue ages out.
$newIssueCutoff = strtotime('-15 days');
$isIssueNew = static fn(array $issue): bool => $issue['status'] === 'unread'
    && strtotime((string) $issue['issue_date']) >= $newIssueCutoff;
$newIssues = array_slice(array_values(array_filter($browseableIssues, $isIssueNew)), 0, 10);
$newIssueIds = array_flip(array_column($newIssues, 'id'));
$recentIssues = array_values(array_filter(
    $browseableIssues,
    static fn(array $issue): bool => !isset($newIssueIds[$issue['id']])
));
$heroTints = $heroTints ?? [];

// The carousel only ever holds qualifying issues, so the label is simply
// "new issue(s)" — plural whenever the row holds more than one.
$newIssueLabel = count($newIssues) > 1 ? 'New issues' : 'New issue';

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
        . '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 18 6-6 6-6"/></svg>'
        . '</button>'
        . '</div>'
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
        <?php if ($newIssues !== []): ?>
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
        <?php endif; ?>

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
