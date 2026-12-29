<?php
declare(strict_types=1);

/**
 * Library: filterable issue list with query-string filters.
 * Expects: $issues, $publications (id, name), $statuses (value => label),
 *          $filters (publication, status, subscriber, out_of_print), $view.
 * Body only. The app layout wraps this output.
 */

/** @var list<array<string, mixed>> $issues */
/** @var list<array{id: int, name: string}> $publications */
/** @var array<string, string> $statuses */
/** @var array{publication: ?int, status: string, subscriber: ?int} $filters */
/** @var 'grid'|'list' $view */

$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

// Yes/No select options map to 1/0 in the query string. Empty means "any".
$yesNo = static fn(?int $value, int $expected): string => $value === $expected ? ' selected' : '';
$hasFilters = $filters['publication'] !== null || $filters['status'] !== ''
    || $filters['subscriber'] !== null;
?>
<section class="page-header">
    <div>
        <p class="eyebrow">Your collection</p>
        <h1 class="page-title">Library</h1>
    </div>
    <span class="library-count"><?= count($issues) ?> issues</span>
</section>

<form class="filters admin-panel" method="get">
    <input type="hidden" name="view" value="<?= $e($view) ?>">
    <div class="field">
        <label class="field__label" for="filter-publication">Publication</label>
        <select class="select" id="filter-publication" name="publication">
            <option value="">All publications</option>
            <?php foreach ($publications as $publication): ?>
                <option value="<?= $e($publication['id']) ?>"<?= $filters['publication'] === (int) $publication['id'] ? ' selected' : '' ?>>
                    <?= $e($publication['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="field">
        <label class="field__label" for="filter-status">Status</label>
        <select class="select" id="filter-status" name="status">
            <option value="">All statuses</option>
            <?php foreach ($statuses as $value => $label): ?>
                <option value="<?= $e($value) ?>"<?= $filters['status'] === $value ? ' selected' : '' ?>>
                    <?= $e($label) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="field">
        <label class="field__label" for="filter-subscriber">Subscriber</label>
        <select class="select" id="filter-subscriber" name="subscriber">
            <option value="">Any</option>
            <option value="1"<?= $yesNo($filters['subscriber'], 1) ?>>Yes</option>
            <option value="0"<?= $yesNo($filters['subscriber'], 0) ?>>No</option>
        </select>
    </div>

    <div class="filters__actions">
        <button class="btn btn-primary" type="submit">Apply</button>
        <?php if ($hasFilters): ?>
            <a class="btn btn--ghost" href="?">Clear</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($issues === []): ?>
    <div class="empty-state">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
        <p>No issues match these filters.</p>
    </div>
<?php else: ?>
    <?php
    $viewParams = array_filter([
        'publication' => $filters['publication'],
        'status' => $filters['status'],
        'subscriber' => $filters['subscriber'],
    ], static fn(mixed $value): bool => $value !== null && $value !== '');
    ?>
    <nav class="library-view-toggle" aria-label="Issue display">
        <a class="btn<?= $view === 'grid' ? ' btn-primary' : ' btn--ghost' ?>"
           href="?<?= $e(http_build_query($viewParams + ['view' => 'grid'])) ?>"
           aria-current="<?= $view === 'grid' ? 'page' : 'false' ?>">Grid</a>
        <a class="btn<?= $view === 'list' ? ' btn-primary' : ' btn--ghost' ?>"
           href="?<?= $e(http_build_query($viewParams + ['view' => 'list'])) ?>"
           aria-current="<?= $view === 'list' ? 'page' : 'false' ?>">List</a>
    </nav>
    <ul class="kiosk-grid library-grid<?= $view === 'list' ? ' library-grid--list' : '' ?>" role="list">
        <?php foreach ($issues as $issue): ?>
            <li>
                <div class="library-book">
                    <a class="library-book__cover-link" href="<?= $e($issue['detail_url']) ?>" aria-label="Read <?= $e($issue['title'] ?: $issue['issue_number']) ?>">
                    <span class="library-book__cover">
                        <?php if (!empty($issue['cover_url'])): ?>
                            <img src="<?= $e($issue['cover_url']) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <span class="book-cover-placeholder" aria-hidden="true"><?= $e($issue['publication_name']) ?></span>
                        <?php endif; ?>
                    </span>
                    </a>
                    <a class="library-book__title library-book__title-link" href="<?= $e($issue['detail_url']) ?>"><?= $e($issue['title'] ?: $issue['issue_number']) ?></a>
                    <span class="library-book__meta">
                        <a class="library-book__publication" href="<?= $e($issue['publication_url']) ?>"><?= $e($issue['publication_name']) ?></a>
                        <?php if ((int) ($issue['is_subscriber'] ?? 0) === 1): ?>
                            <span class="pub-tag pub-tag--subscriber">
                                <svg class="pub-tag__seal" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M19.15 13.92 A2.45 2.45 0 0 1 17.23 17.23 A2.45 2.45 0 0 1 13.92 19.15 A2.45 2.45 0 0 1 10.08 19.15 A2.45 2.45 0 0 1 6.77 17.23 A2.45 2.45 0 0 1 4.85 13.92 A2.45 2.45 0 0 1 4.85 10.08 A2.45 2.45 0 0 1 6.77 6.77 A2.45 2.45 0 0 1 10.08 4.85 A2.45 2.45 0 0 1 13.92 4.85 A2.45 2.45 0 0 1 17.23 6.77 A2.45 2.45 0 0 1 19.15 10.08 A2.45 2.45 0 0 1 19.15 13.92 Z"/><path d="M8.3 12.3l2.7 2.7 4.9-5.6" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                Subscriber
                            </span>
                        <?php endif; ?>
                        · <?= $e($issue['date_label']) ?>
                    </span>
                    <span class="library-book__status-row">
                        <span class="badge badge--<?= $e($issue['status']) ?>"><?= $e($issue['status_label']) ?></span>
                    </span>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
