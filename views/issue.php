<?php
declare(strict_types=1);

/** @var array<string, mixed> $issue */
/** @var array{data:string,mime:string}|null $logo */
/** @var string $dateFull */
/** @var bool $isAdmin */
$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$baseUrl = defined('APP_BASE_URL')
    ? (string) APP_BASE_URL
    : (function_exists('env') ? (string) env('APP_BASE_URL', '') : '');
$basePath = rtrim((string) (parse_url($baseUrl, PHP_URL_PATH) ?: ''), '/');
$appUrl = static fn(string $path): string => $basePath . '/' . ltrim($path, '/');

$title = $issue['title'] ?: $issue['issue_number'];
$readerUrl = $appUrl('/viewer.php?id=' . (int) $issue['id']);
$publicationUrl = $appUrl('/publication?id=' . (int) $issue['publication_id']);
$editIssueUrl = $appUrl('/admin/issue.php?id=' . (int) $issue['id']);
$coverUrl = !empty($issue['cover_url']) ? $issue['cover_url'] : null;
?>
<div class="issue-page">
    <div class="issue-page__cover-col">
        <div class="issue-page__cover-card">
            <?php if ($coverUrl !== null): ?>
                <img class="issue-page__cover-img" src="<?= $e($coverUrl) ?>" alt="Cover of <?= $e($title) ?>">
            <?php else: ?>
                <div class="issue-page__cover-placeholder">
                    <span><?= $e($issue['publication_name']) ?></span>
                    <small><?= $e($issue['issue_number']) ?></small>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="issue-page__info-col">
        <div class="issue-page__header">
            <a class="issue-page__logo-link" href="<?= $e($publicationUrl) ?>">
                <?php if ($logo !== null): ?>
                    <img class="issue-page__logo"
                         src="data:<?= $e($logo['mime']) ?>;base64,<?= base64_encode($logo['data']) ?>"
                         alt="<?= $e($issue['publication_name']) ?> logo">
                <?php else: ?>
                    <h1 class="issue-page__pub-name"><?= $e($issue['publication_name']) ?></h1>
                <?php endif; ?>
            </a>
            <?php if ((int) $issue['is_subscriber'] === 1 || (int) $issue['is_out_of_print'] === 1): ?>
            <p class="issue-page__meta-line">
                <?php if ((int) $issue['is_subscriber'] === 1): ?>
                    <span class="pub-tag pub-tag--subscriber">
                        <svg class="pub-tag__seal" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M19.15 13.92 A2.45 2.45 0 0 1 17.23 17.23 A2.45 2.45 0 0 1 13.92 19.15 A2.45 2.45 0 0 1 10.08 19.15 A2.45 2.45 0 0 1 6.77 17.23 A2.45 2.45 0 0 1 4.85 13.92 A2.45 2.45 0 0 1 4.85 10.08 A2.45 2.45 0 0 1 6.77 6.77 A2.45 2.45 0 0 1 10.08 4.85 A2.45 2.45 0 0 1 13.92 4.85 A2.45 2.45 0 0 1 17.23 6.77 A2.45 2.45 0 0 1 19.15 10.08 A2.45 2.45 0 0 1 19.15 13.92 Z"/><path d="M8.3 12.3l2.7 2.7 4.9-5.6" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Subscriber
                    </span>
                <?php endif; ?>
                <?php if ((int) $issue['is_out_of_print'] === 1): ?>
                    <span class="pub-tag pub-tag--out-of-print">Out of print</span>
                <?php endif; ?>
            </p>
            <?php endif; ?>
        </div>

        <hr class="issue-page__separator">

        <ul class="issue-page__actions" role="list">
            <li class="issue-page__action">
                <span class="issue-page__action-icon" aria-hidden="true">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                </span>
                <span class="issue-page__action-text"><?= $e($dateFull) ?></span>
            </li>
            <li class="issue-page__action">
                <a class="issue-page__btn issue-page__btn--primary" href="<?= $e($readerUrl) ?>">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                    <?php // An issue the reader has started but not finished offers to
                          // resume; the manual status toggle below never produces
                          // in_progress, so its handler resets this label. ?>
                    <span id="btn-read-now-text"><?= $issue['status'] === 'in_progress' ? 'Resume reading' : 'Read now' ?></span>
                </a>
            </li>
            <li class="issue-page__action">
                <button type="button" class="issue-page__btn" id="btn-toggle-status" data-issue-id="<?= (int) $issue['id'] ?>" data-current="<?= $e($issue['status']) ?>" aria-pressed="<?= $issue['status'] === 'read' ? 'true' : 'false' ?>">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                    <span id="btn-toggle-status-text"><?= $issue['status'] === 'read' ? 'Mark unread' : 'Mark as read' ?></span>
                </button>
            </li>
            <li class="issue-page__action">
                <button type="button" class="issue-page__btn" id="btn-share">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                    Share this issue
                </button>
            </li>
        <div class="issue-page__share-panel" id="share-panel" hidden>
            <label class="field__label" for="share-duration">Share link duration</label>
            <div class="issue-page__share-row">
                <select class="select" id="share-duration">
                    <option value="15_days">15 days</option>
                    <option value="1_month" selected>1 month</option>
                    <option value="forever">Forever</option>
                </select>
                <button type="button" class="btn btn--secondary" id="btn-create-share">Create link</button>
            </div>
            <div class="issue-page__share-result" id="share-result" hidden>
                <input type="url" readonly id="share-url-input">
                <button type="button" class="btn btn--secondary" id="btn-copy-share">Copy</button>
            </div>
            <p class="hint" id="share-feedback" aria-live="polite"></p>
        </div>
            <?php if (!empty($isAdmin)): ?>
            <li class="issue-page__action">
                <a class="issue-page__btn" href="<?= $e($editIssueUrl) ?>">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                    Edit issue
                </a>
            </li>
            <?php endif; ?>
        </ul>
        <p class="hint" id="status-feedback" aria-live="polite" hidden></p>

        <div class="issue-page__status-bar">
            <span class="badge badge--<?= $e($issue['status']) ?>"><?= $e($issue['status_label']) ?></span>
            <?php if ((int) $issue['page_count'] > 0): ?>
                <span class="issue-page__page-count"><?= (int) $issue['page_count'] ?> pages</span>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const issueId = '<?= (int) $issue['id'] ?>';
    const endpoint = '<?= $e($appUrl('/api/reading-state.php')) ?>';

    const toggleBtn = document.getElementById('btn-toggle-status');
    if (toggleBtn && csrf) {
        toggleBtn.addEventListener('click', async () => {
            const current = toggleBtn.dataset.current;
            const next = current === 'read' ? 'unread' : 'read';
            const feedback = document.getElementById('status-feedback');
            const showStatusError = (message) => {
                if (!feedback) return;
                feedback.textContent = message;
                feedback.hidden = false;
            };
            toggleBtn.disabled = true;
            try {
                const res = await fetch(endpoint, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                    body: new URLSearchParams({ csrf_token: csrf, issue_id: issueId, action: 'status', status: next }),
                });
                if (res.ok) {
                    const statusText = document.getElementById('btn-toggle-status-text');
                    if (statusText) {
                        statusText.textContent = next === 'read' ? 'Mark unread' : 'Mark as read';
                    }
                    toggleBtn.dataset.current = next;
                    toggleBtn.setAttribute('aria-pressed', String(next === 'read'));
                    const badge = document.querySelector('.issue-page__status-bar .badge');
                    if (badge) { badge.className = 'badge badge--' + next; badge.textContent = next === 'read' ? 'Read' : 'Unread'; }
                    // The toggle only produces read/unread, so the resume label
                    // (shown for in_progress) no longer applies.
                    const readNowText = document.getElementById('btn-read-now-text');
                    if (readNowText) readNowText.textContent = 'Read now';
                    if (feedback) { feedback.hidden = true; feedback.textContent = ''; }
                } else {
                    let message = 'Could not update the reading status. Please try again.';
                    try {
                        const data = await res.json();
                        if (data && typeof data.error === 'string') message = data.error;
                    } catch { /* non-JSON error body */ }
                    showStatusError(message);
                }
            } catch {
                showStatusError('Network error. Please try again.');
            }
            toggleBtn.disabled = false;
        });
    }

    const shareBtn = document.getElementById('btn-share');
    const sharePanel = document.getElementById('share-panel');
    if (shareBtn && sharePanel) {
        shareBtn.addEventListener('click', () => { sharePanel.hidden = !sharePanel.hidden; });
    }

    const createShareBtn = document.getElementById('btn-create-share');
    if (createShareBtn && csrf) {
        createShareBtn.addEventListener('click', async () => {
            const duration = document.getElementById('share-duration').value;
            const feedback = document.getElementById('share-feedback');
            const resultDiv = document.getElementById('share-result');
            const urlInput = document.getElementById('share-url-input');
            createShareBtn.disabled = true; feedback.textContent = '';
            try {
                const res = await fetch('api/create-share.php', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                    body: new URLSearchParams({ csrf_token: csrf, issue_id: issueId, duration }),
                });
                const data = await res.json();
                if (res.ok && data.url) { urlInput.value = data.url; resultDiv.hidden = false; feedback.textContent = 'Share link created.'; }
                else { feedback.textContent = data.error || 'Could not create the share link.'; }
            } catch { feedback.textContent = 'Network error. Please try again.'; }
            createShareBtn.disabled = false;
        });
    }

    const copyShareBtn = document.getElementById('btn-copy-share');
    if (copyShareBtn) {
        copyShareBtn.addEventListener('click', async () => {
            const input = document.getElementById('share-url-input');
            const feedback = document.getElementById('share-feedback');
            try { await navigator.clipboard.writeText(input.value); feedback.textContent = 'Copied to clipboard.'; }
            catch { input.focus(); input.select(); feedback.textContent = 'Press Ctrl+C to copy.'; }
        });
    }
});
</script>