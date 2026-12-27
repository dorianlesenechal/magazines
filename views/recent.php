<?php
declare(strict_types=1);

/**
 * Continue: issues ordered by user_issue_state.updated_at (desc) with a Resume action.
 * Expects: $issues (rows also include last_page, updated_at), $resumeUrl (?string).
 * Body only. The app layout wraps this output.
 */

/** @var list<array<string, mixed>> $issues */
/** @var ?string $resumeUrl */

$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$formatDate = static fn(string $date): string => (new DateTimeImmutable($date))->format('j M Y');
$formatDateTime = static fn(string $date): string => (new DateTimeImmutable($date))->format('j M Y, H:i');
?>
<section class="page-header">
    <h1 class="page-title">Continue reading</h1>
    <?php if ($resumeUrl !== null): ?>
        <a class="btn btn--primary" href="<?= $e($resumeUrl) ?>">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 4l14 8-14 8z"/></svg>
            Resume
        </a>
    <?php endif; ?>
</section>

<?php if ($issues === []): ?>
    <div class="empty-state">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
        <p>No recent activity yet.</p>
    </div>
<?php else: ?>
    <ul class="kiosk-grid" role="list">
        <?php foreach ($issues as $issue): ?>
            <li>
                <a class="card" href="<?= $e($issue['detail_url']) ?>">
                    <div class="card__cover">
                        <?php if (!empty($issue['cover_url'])): ?>
                            <img src="<?= $e($issue['cover_url']) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <svg class="icon icon--fallback" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                        <?php endif; ?>
                    </div>
                    <div class="card__body">
                        <span class="badge badge--<?= $e($issue['status']) ?>"><?= $e($issue['status_label']) ?></span>
                        <p class="card__publication"><?= $e($issue['publication_name']) ?></p>
                        <p class="card__title"><?= $e($issue['title'] ?: $issue['issue_number']) ?></p>
                        <p class="card__meta">
                            <?= $e($formatDate((string) $issue['issue_date'])) ?>
                            · Page <?= $e((int) $issue['last_page']) ?>
                        </p>
                        <p class="card__meta">Updated <?= $e($formatDateTime((string) $issue['updated_at'])) ?></p>
                    </div>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
