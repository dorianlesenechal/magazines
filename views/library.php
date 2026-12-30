<?php
declare(strict_types=1);

/**
 * Library: filterable issue list with query-string filters.
 * Expects: $issues, $publications (id, name), $statuses (value => label),
 *          $filters (publication, status, subscriber, out_of_print), $view,
 *          $isAdmin (admins get the upload "+" shortcut in the toolbar).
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
$basePath = rtrim((string) (parse_url((string) (defined('APP_BASE_URL') ? APP_BASE_URL : ''), PHP_URL_PATH) ?: ''), '/');
$appUrl = static fn(string $path): string => $basePath . '/' . ltrim($path, '/');
?>
<section class="page-header">
    <div>
        <h1 class="page-title">Library</h1>
    </div>
    <?php if (!empty($isAdmin)): ?>
        <a class="btn btn--icon" href="<?= $e($appUrl('/settings.php?tab=upload')) ?>"
           aria-label="Upload issue" title="Upload issue">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        </a>
    <?php endif; ?>
</section>

<?php
// Filter params survive the Grid/List switches; the toolbar now sits above
// the (collapsible) filter panel so the funnel button can live beside them.
$viewParams = array_filter([
    'publication' => $filters['publication'],
    'status' => $filters['status'],
    'subscriber' => $filters['subscriber'],
], static fn(mixed $value): bool => $value !== null && $value !== '');
?>
<nav class="library-view-toggle" aria-label="Issue display">
    <?php if ($issues !== []): ?>
        <div class="view-slider<?= $view === 'list' ? ' view-slider--list' : '' ?>">
            <span class="view-slider__thumb" aria-hidden="true"></span>
            <a class="view-slider__option"
               href="?<?= $e(http_build_query($viewParams + ['view' => 'grid'])) ?>"
               aria-label="Grid view"
               aria-current="<?= $view === 'grid' ? 'page' : 'false' ?>">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
            </a>
            <a class="view-slider__option"
               href="?<?= $e(http_build_query($viewParams + ['view' => 'list'])) ?>"
               aria-label="List view"
               aria-current="<?= $view === 'list' ? 'page' : 'false' ?>">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            </a>
        </div>
    <?php endif; ?>
    <button class="btn btn--ghost library-filter-toggle" type="button"
            data-filter-toggle aria-expanded="false" aria-controls="library-filters"
            aria-label="Filters">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3z"/></svg>
    </button>
</nav>

<form class="filters admin-panel" id="library-filters" method="get" hidden>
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
    <ul class="kiosk-grid library-grid<?= $view === 'list' ? ' library-grid--list' : '' ?>" role="list">
        <?php foreach ($issues as $issue): ?>
            <li>
                <a class="library-book" href="<?= $e($issue['detail_url']) ?>">
                    <span class="library-book__cover">
                        <?php if (!empty($issue['cover_url'])): ?>
                            <img src="<?= $e($issue['cover_url']) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <span class="book-cover-placeholder" aria-hidden="true"><?= $e($issue['publication_name']) ?></span>
                        <?php endif; ?>
                    </span>
                    <span class="library-book__meta">
                        <span class="library-book__publication"><?= $e($issue['publication_name']) ?></span>
                        <span class="library-book__date"><?= $e($issue['date_label']) ?></span>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<script type="module" src="<?= $e($appUrl('/assets/js/library-filters.js')) ?>"></script>
