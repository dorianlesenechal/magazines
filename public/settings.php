<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$user = Auth::requireLogin();
$flash = $_SESSION['user_settings_flash'] ?? null;
unset($_SESSION['user_settings_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_csrf'] ?? null)) {
        http_response_code(419);
        exit('Invalid request. Please reload the page and try again.');
    }

    $action = (string) ($_POST['action'] ?? '');
    $shareId = filter_var($_POST['share_id'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    try {
        if ($shareId === false) {
            throw new InvalidArgumentException('Choose a valid share link.');
        }

        if ($action === 'delete_share') {
            if (!IssueShares::deleteForUser((int) $shareId, (int) $user['id'])) {
                throw new IssueShareException('Share link not found.');
            }
            $_SESSION['user_settings_flash'] = ['type' => 'success', 'text' => 'Share link revoked.'];
        } elseif ($action === 'extend_share') {
            $duration = $_POST['duration'] ?? null;
            if (!is_string($duration) || !IssueShares::extendForUser((int) $shareId, (int) $user['id'], $duration)) {
                throw new IssueShareException('This share link cannot be extended.');
            }
            $_SESSION['user_settings_flash'] = ['type' => 'success', 'text' => 'Share link validity extended.'];
        } else {
            throw new InvalidArgumentException('Unknown settings action.');
        }

        header('Location: settings.php', true, 303);
        exit;
    } catch (PDOException $e) {
        app_log_throwable($e);
        $_SESSION['user_settings_flash'] = ['type' => 'error', 'text' => 'The share link could not be updated. Please try again.'];
        header('Location: settings.php', true, 303);
        exit;
    } catch (InvalidArgumentException | IssueShareException $e) {
        $_SESSION['user_settings_flash'] = ['type' => 'error', 'text' => $e->getMessage()];
        header('Location: settings.php', true, 303);
        exit;
    }
}

$shares = IssueShares::allForUser((int) $user['id']);
$h = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

Layout::head('My settings');
?>
<section class="page-header">
    <div>
        <p class="eyebrow">Account</p>
        <h1 class="page-title">My settings</h1>
    </div>
</section>

<?php if (is_array($flash)): ?>
    <div class="alert alert-<?= $h($flash['type'] ?? 'info') ?>" role="status"><?= $h($flash['text'] ?? '') ?></div>
<?php endif; ?>

<section class="settings-section" aria-labelledby="share-links-heading">
    <h2 id="share-links-heading">Issue share links</h2>
    <p class="settings-help">Manage active and expired links you created. Anyone with an active link can read that issue without signing in.</p>

    <?php if ($shares === []): ?>
        <p>You have not created any issue share links.</p>
    <?php else: ?>
        <div class="share-list">
            <?php foreach ($shares as $share): ?>
                <article class="share-list__item">
                    <div class="share-list__details">
                        <h3><?= $h($share['title'] ?: $share['issue_number']) ?></h3>
                        <p><?= $h($share['publication_name']) ?> · Issue <?= $h($share['issue_number']) ?></p>
                        <p>
                            <span class="badge <?= $share['is_valid'] ? 'badge--active' : 'badge--expired' ?>">
                                <?= $share['is_valid'] ? 'Active' : 'Expired' ?>
                            </span>
                            ·
                            <?= $share['expires_at'] === null
                                ? 'Never expires'
                                : ($share['is_valid'] ? 'Expires ' : 'Expired ') . $h((new DateTimeImmutable((string) $share['expires_at'], new DateTimeZone('UTC')))->format('j M Y, H:i')) ?>
                        </p>
                    </div>

                    <?php if (is_string($share['share_url'])): ?>
                        <div class="share-list__copy">
                            <label class="visually-hidden" for="share-url-<?= (int) $share['id'] ?>">Share link</label>
                            <input id="share-url-<?= (int) $share['id'] ?>" type="url" readonly value="<?= $h($share['share_url']) ?>">
                            <button type="button" class="btn btn--secondary share-copy" data-copy-target="share-url-<?= (int) $share['id'] ?>">Copy link</button>
                        </div>
                    <?php else: ?>
                        <p class="hint">This link can no longer be copied with the current encryption key. Revoke it and create a new link if needed.</p>
                    <?php endif; ?>

                    <div class="share-list__actions">
                        <?php if ($share['expires_at'] !== null): ?>
                            <form method="post" action="settings.php" class="share-list__extend">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="extend_share">
                                <input type="hidden" name="share_id" value="<?= (int) $share['id'] ?>">
                                <label class="visually-hidden" for="extend-<?= (int) $share['id'] ?>">Extend by</label>
                                <select class="select" id="extend-<?= (int) $share['id'] ?>" name="duration">
                                    <option value="15_days">15 days</option>
                                    <option value="1_month" selected>1 month</option>
                                    <option value="forever">Forever</option>
                                </select>
                                <button type="submit" class="btn btn--secondary">Extend validity</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="settings.php" onsubmit="return confirm('Revoke this share link? Anyone using it will lose access.');">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="delete_share">
                            <input type="hidden" name="share_id" value="<?= (int) $share['id'] ?>">
                            <button type="submit" class="btn btn-danger">Revoke</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<script>
document.querySelectorAll('.share-copy').forEach((button) => {
    button.addEventListener('click', async () => {
        const input = document.getElementById(button.dataset.copyTarget);
        if (!input) return;
        try {
            await navigator.clipboard.writeText(input.value);
            button.textContent = 'Copied';
        } catch {
            input.focus();
            input.select();
            button.textContent = 'Select and copy';
        }
    });
});
</script>
<?php
Layout::foot();
