<?php
declare(strict_types=1);

/** @var array<string, mixed> $publication */
/** @var array{data:string,mime:string}|null $logo */
/** @var list<array<string,mixed>> $issues */
$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<div class="publication-detail">
    <a class="btn btn--ghost" href="<?= $e(url('/library')) ?>">Back to library</a>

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
                    <span>Subscriber</span>
                <?php endif; ?>
                <?php if ((int) $publication['is_out_of_print'] === 1): ?>
                    <span>Out of print</span>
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
