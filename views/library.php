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
/** @var array{publication: ?int, status: string, subscriber: ?int, out_of_print: ?int} $filters */
/** @var 'grid'|'list' $view */

$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

// Yes/No select options map to 1/0 in the query string. Empty means "any".
$yesNo = static fn(?int $value, int $expected): string => $value === $expected ? ' selected' : '';
$hasFilters = $filters['publication'] !== null || $filters['status'] !== ''
    || $filters['subscriber'] !== null || $filters['out_of_print'] !== null;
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

    <div class="field">
        <label class="field__label" for="filter-out-of-print">Out of print</label>
        <select class="select" id="filter-out-of-print" name="out_of_print">
            <option value="">Any</option>
            <option value="1"<?= $yesNo($filters['out_of_print'], 1) ?>>Yes</option>
            <option value="0"<?= $yesNo($filters['out_of_print'], 0) ?>>No</option>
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
        'out_of_print' => $filters['out_of_print'],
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
                    <span class="library-book__meta"><a class="library-book__publication" href="<?= $e($issue['publication_url']) ?>"><?= $e($issue['publication_name']) ?></a> · <?= $e($issue['date_label']) ?></span>
                    <span class="library-book__status-row">
                        <span class="badge badge--<?= $e($issue['status']) ?>"><?= $e($issue['status_label']) ?></span>
                        <?php if ($issue['status'] !== 'unread'): ?>
                            <button type="button" class="btn-mark-unread" data-issue-id="<?= (int) $issue['id'] ?>" aria-label="Mark as unread">Mark unread</button>
                        <?php endif; ?>
                    </span>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<script>
document.querySelectorAll('.btn-mark-unread').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const issueId = btn.dataset.issueId;
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        if (!csrf) return;

        btn.disabled = true;
        try {
            const res = await fetch('api/reading-state.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                body: new URLSearchParams({
                    csrf_token: csrf,
                    issue_id: issueId,
                    action: 'status',
                    status: 'unread',
                }),
            });
            if (res.ok) {
                const row = btn.closest('.library-book__status-row');
                const badge = row?.querySelector('.badge');
                if (badge) {
                    badge.className = 'badge badge--unread';
                    badge.textContent = 'Unread';
                }
                btn.remove();
            }
        } catch {
            btn.disabled = false;
        }
    });
});
</script>
