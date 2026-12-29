<?php
declare(strict_types=1);

/** @var array<string, mixed> $publication */
/** @var array{data:string,mime:string}|null $logo */
/** @var list<array<string,mixed>> $issues */
/** @var bool $isAdmin */
$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<div class="publication-detail">
    <div class="publication-detail__bar">
        <a class="btn btn--ghost" href="<?= $e(url('/library')) ?>">Back to library</a>
        <?php if (!empty($isAdmin)): ?>
            <?php $adminPublicationsUrl = url('/admin/publications.php'); ?>
            <div class="publication-detail__actions" role="group" aria-label="Manage publication">
                <a class="btn btn--secondary"
                   href="<?= $e($adminPublicationsUrl . '?action=edit&id=' . (int) $publication['id']) ?>">Edit</a>
                <form method="post" action="<?= $e($adminPublicationsUrl) ?>"
                      onsubmit="return confirm('Delete this publication? This cannot be undone.');">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="op" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $publication['id'] ?>">
                    <button type="submit" class="btn btn-danger">Delete</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <section class="publication-summary" aria-labelledby="publication-title">
        <div class="publication-summary__copy">
            <p class="eyebrow">Publication</p>
            <h1 id="publication-title"><?= $e($publication['name']) ?></h1>
            <?php if (!empty($publication['description'])): ?>
                <p class="publication-summary__description"><?= $e($publication['description']) ?></p>
            <?php endif; ?>
            <div class="publication-summary__details">
                <span><?= $e(ucfirst((string) $publication['periodicity'])) ?></span>
                <?php if ((int) $publication['is_subscriber'] === 1): ?>
                    <span class="pub-tag pub-tag--subscriber">
                        <svg class="pub-tag__seal" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M19.15 13.92 A2.45 2.45 0 0 1 17.23 17.23 A2.45 2.45 0 0 1 13.92 19.15 A2.45 2.45 0 0 1 10.08 19.15 A2.45 2.45 0 0 1 6.77 17.23 A2.45 2.45 0 0 1 4.85 13.92 A2.45 2.45 0 0 1 4.85 10.08 A2.45 2.45 0 0 1 6.77 6.77 A2.45 2.45 0 0 1 10.08 4.85 A2.45 2.45 0 0 1 13.92 4.85 A2.45 2.45 0 0 1 17.23 6.77 A2.45 2.45 0 0 1 19.15 10.08 A2.45 2.45 0 0 1 19.15 13.92 Z"/><path d="M8.3 12.3l2.7 2.7 4.9-5.6" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Subscriber
                    </span>
                <?php endif; ?>
                <?php if ((int) $publication['is_out_of_print'] === 1): ?>
                    <span class="pub-tag pub-tag--out-of-print">Out of print</span>
                <?php endif; ?>
                <?php if (!empty($publication['website'])): ?>
                    <a href="<?= $e($publication['website']) ?>" target="_blank" rel="noopener noreferrer">Publication website</a>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($logo !== null): ?>
            <img class="publication-summary__logo"
                 src="data:<?= $e($logo['mime']) ?>;base64,<?= base64_encode($logo['data']) ?>"
                 alt="<?= $e($publication['name']) ?> logo">
        <?php endif; ?>
    </section>

    <section class="publication-issues" aria-labelledby="publication-issues-title">
        <div class="publication-issues__heading">
            <h2 id="publication-issues-title">Available issues</h2>
            <span class="publication-issues__count"><?= count($issues) ?> issues</span>
        </div>
        <?php if ($issues === []): ?>
            <div class="empty-state"><p>No issues are available for this publication yet.</p></div>
        <?php else: ?>
            <ul class="kiosk-grid library-grid" role="list">
                <?php foreach ($issues as $issue): ?>
                    <li>
                        <a class="library-book" href="<?= $e($issue['detail_url']) ?>">
                            <span class="library-book__cover">
                                <?php if (!empty($issue['cover_url'])): ?>
                                    <img src="<?= $e($issue['cover_url']) ?>" alt="" loading="lazy">
                                <?php else: ?>
                                    <span class="book-cover-placeholder" aria-hidden="true"><?= $e($publication['name']) ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="library-book__title"><?= $e($issue['title'] ?: $issue['issue_number']) ?></span>
                            <span class="library-book__meta"><?= $e($issue['issue_number']) ?> · <?= $e($issue['date_label']) ?></span>
                            <span class="badge badge--<?= $e($issue['status']) ?>"><?= $e($issue['status_label']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
