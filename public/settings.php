<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$user = Auth::requireLogin();
$isAdmin = ($user['role'] ?? '') === 'admin';

// Both flash keys are honoured: legacy admin pages used 'flash', this page
// historically used 'user_settings_flash'.
$flash = $_SESSION['user_settings_flash'] ?? $_SESSION['flash'] ?? null;
unset($_SESSION['user_settings_flash'], $_SESSION['flash']);

$adminActions = ['save', 'save_mail', 'test_mail', 'check_updates', 'install_update'];
$userActions = ['user_create', 'user_role', 'user_delete', 'user_reset_password'];

// Tab state: admin actions and the ?tab=admin query land on Administration,
// user-management actions and ?tab=users on Users (both admin-only).
$tab = 'general';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'save';
    if (in_array($action, $userActions, true)) {
        $tab = 'users';
    } elseif (in_array($action, $adminActions, true)) {
        $tab = 'admin';
    }
} elseif ($isAdmin && in_array($_GET['tab'] ?? '', ['admin', 'users'], true)) {
    $tab = (string) ($_GET['tab'] ?? '');
}

$errors = [];
$values = [
    'site_admin_email'     => (string) Settings::get('site_admin_email', ''),
    'registration_enabled' => Settings::get('registration_enabled', '0') === '1',
];

// SMTP parameters live in their own section; the password is write-only.
$passwordStored = Settings::get('smtp_password_enc', '') !== '';
$mailValues = [
    'smtp_host'         => (string) Settings::get('smtp_host', ''),
    'smtp_port'         => (string) Settings::get('smtp_port', '587'),
    'smtp_encryption'   => (string) Settings::get('smtp_encryption', 'tls'),
    'smtp_user'         => (string) Settings::get('smtp_user', ''),
    'mail_from_address' => (string) Settings::get('mail_from_address', ''),
    'mail_from_name'    => (string) Settings::get('mail_from_name', ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_csrf'] ?? null)) {
        http_response_code(419);
        exit('Invalid request. Please reload the page and try again.');
    }

    if ((in_array($action, $adminActions, true) || in_array($action, $userActions, true)) && !$isAdmin) {
        http_response_code(403);
        exit('Forbidden.');
    }

    // User management (Users tab) — moved from admin/users.php. Every handler
    // flashes and redirects (Post/Redirect/Get), so the generic catch blocks
    // below never see these actions.
    if (in_array($action, $userActions, true)) {
        $userRedirect = static function (string $type, string $text): never {
            $_SESSION['flash'] = ['type' => $type, 'text' => $text];
            header('Location: settings.php?tab=users');
            exit;
        };
        $userPdo = Db::pdo();
        $myId = (int) $user['id'];
        $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($action === 'user_create') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $role = (string) ($_POST['role'] ?? 'user');

            if (!preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $username)) {
                $userRedirect('error', 'Username must be 3-32 characters: letters, digits, dot, dash or underscore.');
            }
            if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $userRedirect('error', 'Enter a valid email address.');
            }
            if (strlen($password) < Auth::minPasswordLength() || strlen($password) > Auth::maxPasswordBytes()) {
                $userRedirect('error', sprintf(
                    'Password must be between %d and %d characters.',
                    Auth::minPasswordLength(),
                    Auth::maxPasswordBytes()
                ));
            }
            if (!in_array($role, ['admin', 'user'], true)) {
                $userRedirect('error', 'Invalid role.');
            }

            $check = $userPdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $check->execute([$username]);
            if ($check->fetch() !== false) {
                $userRedirect('error', 'That username is already taken.');
            }

            try {
                $stmt = $userPdo->prepare(
                    'INSERT INTO users (username, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, NOW())'
                );
                $stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $userRedirect('error', 'That email address is already registered.');
                }
                app_log_throwable($e);
                $userRedirect('error', 'The user could not be created. Please try again.');
            }
            $userRedirect('success', 'User created.');
        }

        if ($targetId === false || $targetId === null) {
            $userRedirect('error', 'Invalid user.');
        }
        $targetId = (int) $targetId;

        if ($action === 'user_role') {
            $role = (string) ($_POST['role'] ?? '');
            if (!in_array($role, ['admin', 'user'], true)) {
                $userRedirect('error', 'Invalid role.');
            }
            if ($targetId === $myId) {
                $userRedirect('error', 'You cannot change your own role.');
            }

            $stmt = $userPdo->prepare('UPDATE users SET role = ? WHERE id = ?');
            $stmt->execute([$role, $targetId]);
            $userRedirect('success', 'Role updated.');
        }

        if ($action === 'user_delete') {
            if ($targetId === $myId) {
                $userRedirect('error', 'You cannot delete your own account.');
            }

            try {
                $userPdo->beginTransaction();
                $userPdo->prepare('DELETE FROM user_issue_state WHERE user_id = ?')->execute([$targetId]);
                $userPdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$targetId]);
                $userPdo->prepare('DELETE FROM reset_requests WHERE user_id = ?')->execute([$targetId]);
                $userPdo->prepare('DELETE FROM users WHERE id = ?')->execute([$targetId]);
                $userPdo->commit();
            } catch (Throwable $e) {
                if ($userPdo->inTransaction()) {
                    $userPdo->rollBack();
                }
                app_log_throwable($e);
                $userRedirect('error', 'The user could not be deleted. Please try again.');
            }
            $userRedirect('success', 'User deleted.');
        }

        if ($action === 'user_reset_password') {
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');

            if (strlen($password) < Auth::minPasswordLength() || strlen($password) > Auth::maxPasswordBytes()) {
                $userRedirect('error', sprintf(
                    'Password must be between %d and %d characters.',
                    Auth::minPasswordLength(),
                    Auth::maxPasswordBytes()
                ));
            }
            if (!hash_equals($password, $confirm)) {
                $userRedirect('error', 'The passwords do not match.');
            }

            try {
                $userPdo->beginTransaction();
                $userPdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $targetId]);
                // Invalidate any outstanding reset tokens for this user.
                $userPdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
                    ->execute([$targetId]);
                $userPdo->commit();
            } catch (Throwable $e) {
                if ($userPdo->inTransaction()) {
                    $userPdo->rollBack();
                }
                app_log_throwable($e);
                $userRedirect('error', 'The password could not be reset. Please try again.');
            }
            $userRedirect('success', 'Password reset.');
        }

        $userRedirect('error', 'Unknown action.');
    }

    try {
        if ($action === 'check_updates') {
            unset($_SESSION['github_latest_release']);
            $release = GitHubUpdater::latestRelease();
            $_SESSION['github_latest_release'] = [
                'tag' => $release['tag'],
                'name' => $release['name'],
                'url' => $release['url'],
                'published_at' => $release['published_at'],
            ];
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Latest release found: ' . $release['tag'] . '.'];
            header('Location: settings.php?tab=admin');
            exit;
        }

        if ($action === 'install_update') {
            $release = $_SESSION['github_latest_release'] ?? null;
            $tag = $_POST['release_tag'] ?? null;
            if (!is_array($release) || !is_string($release['tag'] ?? null)
                || !is_string($tag) || !hash_equals($release['tag'], $tag)) {
                throw new RuntimeException('Check for updates again before installing a release.');
            }

            $backup = GitHubUpdater::installLatest($tag);
            unset($_SESSION['github_latest_release']);
            $_SESSION['flash'] = [
                'type' => 'success',
                'text' => 'Installed ' . $tag . '. Previous application files are backed up in ' . $backup . '.',
            ];
            header('Location: settings.php?tab=admin');
            exit;
        }        if ($action === 'test_mail') {
            // The test uses the saved configuration, not unsaved form values.
            $admin = Auth::user();
            $adminEmail = is_array($admin) && is_string($admin['email'] ?? null) ? $admin['email'] : '';
            try {
                Mailer::sendTest($adminEmail !== '' ? $adminEmail : null);
                $_SESSION['flash'] = ['type' => 'success', 'text' => 'Test email sent to ' . $adminEmail . '.'];
            } catch (Throwable $mailError) {
                error_log('SMTP test failed: ' . $mailError->getMessage());
                $_SESSION['flash'] = ['type' => 'error', 'text' => 'The test email could not be sent. Check the saved settings and server logs.'];
            }
            header('Location: settings.php?tab=admin');
            exit;
        }

        if ($action === 'save_mail') {
            $trimPost = static fn(string $key): string => is_string($_POST[$key] ?? null) ? trim((string) $_POST[$key]) : '';
            $host = $trimPost('smtp_host');
            $portRaw = $trimPost('smtp_port');
            $encryption = is_string($_POST['smtp_encryption'] ?? null) ? (string) $_POST['smtp_encryption'] : '';
            $smtpPassword = is_string($_POST['smtp_password'] ?? null) ? (string) $_POST['smtp_password'] : '';
            $smtpUser = $trimPost('smtp_user');
            $fromAddress = $trimPost('mail_from_address');
            $fromName = $trimPost('mail_from_name');

            // Re-render the section with the submitted values when invalid.
            $mailValues = [
                'smtp_host'         => $host,
                'smtp_port'         => $portRaw,
                'smtp_encryption'   => $encryption,
                'smtp_user'         => $smtpUser,
                'mail_from_address' => $fromAddress,
                'mail_from_name'    => $fromName,
            ];

            if ($host === '' || strlen($host) > 255 || !preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
                $errors[] = 'Enter a valid SMTP host name.';
            }

            $port = filter_var($portRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
            if ($port === false) {
                $errors[] = 'Port must be a whole number between 1 and 65535.';
            }

            if (!in_array($encryption, ['tls', 'ssl'], true)) {
                $errors[] = 'Encryption must be TLS or SSL.';
            }

            if (strlen($smtpUser) > 255) {
                $errors[] = 'Username must be at most 255 characters.';
            }

            if (strlen($smtpPassword) > 1024) {
                $errors[] = 'Password is too long.';
            }

            if ($fromAddress === '' || strlen($fromAddress) > 254 || filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'Enter a valid sender email address.';
            }

            // Strip control characters from the display name and limit its length.
            $fromName = preg_replace('/[\x00-\x1F\x7F]/u', '', $fromName) ?? '';
            if (mb_strlen($fromName) > 150) {
                $errors[] = 'Sender name must be at most 150 characters.';
            }

            if ($errors === []) {
                Settings::set('smtp_host', $host);
                Settings::set('smtp_port', (string) $port);
                Settings::set('smtp_encryption', $encryption);
                Settings::set('smtp_user', $smtpUser);
                Settings::set('mail_from_address', $fromAddress);
                Settings::set('mail_from_name', $fromName);

                // Password is write-only: an empty field keeps the stored value.
                if ($smtpPassword !== '') {
                    Settings::set('smtp_password_enc', Crypto::encrypt($smtpPassword));
                    $passwordStored = true;
                }

                $_SESSION['flash'] = ['type' => 'success', 'text' => 'Mail settings saved.'];
                header('Location: settings.php?tab=admin');
                exit;
            }
        } elseif ($action === 'delete_share') {            $shareId = filter_var($_POST['share_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if ($shareId === false) {
                throw new InvalidArgumentException('Choose a valid share link.');
            }
            if (!IssueShares::deleteForUser((int) $shareId, (int) $user['id'])) {
                throw new IssueShareException('Share link not found.');
            }
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Share link revoked.'];
            header('Location: settings.php');
            exit;
        } elseif ($action === 'extend_share') {
            $shareId = filter_var($_POST['share_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if ($shareId === false) {
                throw new InvalidArgumentException('Choose a valid share link.');
            }
            $duration = $_POST['duration'] ?? null;
            if (!is_string($duration) || !IssueShares::extendForUser((int) $shareId, (int) $user['id'], $duration)) {
                throw new IssueShareException('This share link cannot be extended.');
            }
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Share link validity extended.'];
            header('Location: settings.php');
            exit;
        } elseif ($action === 'save_display') {
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Display settings saved.'];
            header('Location: settings.php');
            exit;
        } elseif ($action !== 'save') {
            throw new RuntimeException('Unknown settings action.');
        } else {
            $adminEmail = trim(is_string($_POST['site_admin_email'] ?? null) ? $_POST['site_admin_email'] : '');
            $registrationEnabled = isset($_POST['registration_enabled']);
            $values['site_admin_email'] = $adminEmail;
            $values['registration_enabled'] = $registrationEnabled;

            if ($adminEmail === '' || strlen($adminEmail) > 254 || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'Enter a valid administrator email address.';
            }

            if ($errors === []) {
                Settings::set('site_admin_email', $adminEmail);
                Settings::set('registration_enabled', $registrationEnabled ? '1' : '0');

                $_SESSION['flash'] = ['type' => 'success', 'text' => 'Settings saved.'];
                header('Location: settings.php?tab=admin');
                exit;
            }
        }
    } catch (InvalidArgumentException | IssueShareException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => $e->getMessage()];
        header('Location: settings.php');
        exit;
    } catch (PDOException $e) {
        app_log_throwable($e);
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'The share link could not be updated. Please try again.'];
        header('Location: settings.php');
        exit;
    } catch (RuntimeException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => $e->getMessage()];
        header('Location: settings.php?tab=admin');
        exit;
    } catch (Throwable $e) {
        // Anything else (an engine Error, a TypeError, …) must not surface as
        // a bare 500: log the details and show an actionable flash instead.
        error_log(sprintf(
            'Unhandled %s while handling settings action "%s": %s in %s:%d',
            get_class($e),
            $action,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Something went wrong while handling that request. The details were written to the server error log; please try again.'];
        header('Location: settings.php?tab=admin');
        exit;
    }
}

$shares = IssueShares::allForUser((int) $user['id']);
$myId = (int) $user['id'];
$users = [];
if ($tab === 'users') {
    $users = Db::pdo()->query('SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC, id DESC')
        ->fetchAll(PDO::FETCH_ASSOC);
}
$h = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$latestRelease = $_SESSION['github_latest_release'] ?? null;
$installedVersion = Settings::get('github_installed_version', '');

Layout::head('Settings');
?><section class="page-header">
    <div>
        <p class="eyebrow">Account</p>
        <h1 class="page-title">Settings</h1>
    </div>
</section>

<nav class="settings-tabs" aria-label="Settings sections">
    <a class="settings-tab<?= $tab === 'general' ? ' is-active' : '' ?>"
       href="settings.php"<?= $tab === 'general' ? ' aria-current="page"' : '' ?>>General</a>
    <?php if ($isAdmin): ?>
        <a class="settings-tab<?= $tab === 'admin' ? ' is-active' : '' ?>"
           href="settings.php?tab=admin"<?= $tab === 'admin' ? ' aria-current="page"' : '' ?>>Administration</a>
        <a class="settings-tab<?= $tab === 'users' ? ' is-active' : '' ?>"
           href="settings.php?tab=users"<?= $tab === 'users' ? ' aria-current="page"' : '' ?>>Users</a>
    <?php endif; ?>
</nav>

<?php if (is_array($flash)): ?>
    <div class="alert alert-<?= $h($flash['type'] ?? 'info') ?>" role="status"><?= $h($flash['text'] ?? '') ?></div>
<?php endif; ?>

<?php foreach ($errors as $error): ?>
    <div class="alert alert-error" role="alert"><?= $h($error) ?></div>
<?php endforeach; ?>

<?php if ($tab === 'general'): ?>
<section class="settings-section" aria-labelledby="display-heading">
    <h2 id="display-heading">Display</h2>
    <p class="settings-help">Choose the appearance and reader layout used on this device.</p>
    <div class="field">
        <label class="field__label" for="theme-preference">Appearance</label>
        <select class="select" id="theme-preference" data-theme-select>
            <option value="day">Day</option>
            <option value="night">Night</option>
            <option value="system">System</option>
        </select>
    </div>
    <div class="field">
        <label class="field__label" for="reader-mode">Reader layout</label>
        <select class="select" id="reader-mode" data-reader-select>
            <option value="magazine">Magazine spread</option>
            <option value="single">Single page</option>
        </select>
        <p class="hint">Magazine view shows two pages side by side; the first and last pages are always shown alone.</p>
    </div>
    <form method="post" action="settings.php">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="save_display">
        <button type="submit" class="btn btn-primary">Save settings</button>
    </form>
</section>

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

<section class="settings-section settings-mobile-logout" aria-labelledby="logout-heading">
    <h2 id="logout-heading">Account</h2>
    <p class="settings-help">Sign out of your account on this device.</p>
    <form method="post" action="logout.php">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-danger">Log out</button>
    </form>
</section>
<?php elseif ($tab === 'users'): ?>
<section class="settings-section" aria-labelledby="create-user-heading">
    <h2 id="create-user-heading">Create user</h2>
    <p class="settings-help">Create accounts, change roles, reset passwords, or remove access.</p>
    <form method="post" action="settings.php" novalidate autocomplete="off">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="user_create">

        <div class="field">
            <label class="field__label" for="new_username">Username</label>
            <input type="text" id="new_username" name="username" value="" maxlength="32" required>
        </div>
        <div class="field">
            <label class="field__label" for="new_email">Email</label>
            <input type="email" id="new_email" name="email" value="" maxlength="254" required>
        </div>
        <div class="field">
            <label class="field__label" for="new_password">Password (min. <?= Auth::minPasswordLength() ?> characters)</label>
            <input type="password" id="new_password" name="password" value=""
                   minlength="<?= Auth::minPasswordLength() ?>" maxlength="<?= Auth::maxPasswordBytes() ?>"
                   autocomplete="new-password" required>
        </div>
        <div class="field">
            <label class="field__label" for="new_role">Role</label>
            <select class="select" id="new_role" name="role">
                <option value="user">User</option>
                <option value="admin">Admin</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Create user</button>
    </form>
</section>

<section class="settings-section" aria-labelledby="all-users-heading">
    <h2 id="all-users-heading">All users</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Username</th>
                    <th scope="col">Email</th>
                    <th scope="col">Role</th>
                    <th scope="col">Created</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php $isMe = (int) $u['id'] === $myId; ?>
                <tr>
                    <td><?= $h($u['username']) ?><?= $isMe ? ' <span class="badge">You</span>' : '' ?></td>
                    <td><?= $h($u['email']) ?></td>
                    <td>
                        <form method="post" action="settings.php">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="user_role">
                            <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                            <label class="visually-hidden" for="role-<?= (int) $u['id'] ?>">Role for <?= $h($u['username']) ?></label>
                            <select class="select" id="role-<?= (int) $u['id'] ?>" name="role" <?= $isMe ? 'disabled' : '' ?>>
                                <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>User</option>
                                <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                            </select>
                            <?php if (!$isMe): ?>
                                <button type="submit" class="btn btn-small">Save</button>
                            <?php endif; ?>
                        </form>
                    </td>
                    <td><?= $h($u['created_at']) ?></td>
                    <td>
                        <details>
                            <summary>Reset password</summary>
                            <form method="post" action="settings.php" autocomplete="off" novalidate>
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="user_reset_password">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <div class="field">
                                    <label class="field__label" for="pw-<?= (int) $u['id'] ?>">New password</label>
                                    <input type="password" id="pw-<?= (int) $u['id'] ?>" name="password"
                                           value="" minlength="<?= Auth::minPasswordLength() ?>"
                                           maxlength="<?= Auth::maxPasswordBytes() ?>" autocomplete="new-password" required>
                                </div>
                                <div class="field">
                                    <label class="field__label" for="pwc-<?= (int) $u['id'] ?>">Confirm password</label>
                                    <input type="password" id="pwc-<?= (int) $u['id'] ?>" name="password_confirm"
                                           value="" minlength="<?= Auth::minPasswordLength() ?>"
                                           maxlength="<?= Auth::maxPasswordBytes() ?>" autocomplete="new-password" required>
                                </div>
                                <button type="submit" class="btn btn-small">Set new password</button>
                            </form>
                        </details>

                        <?php if (!$isMe): ?>
                            <form method="post" action="settings.php"
                                  onsubmit="return confirm('Delete this user permanently?');">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="user_delete">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <button type="submit" class="btn btn-small btn-danger">Delete</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php else: ?><section class="settings-section" aria-labelledby="mail-heading">
    <h2 id="mail-heading">Email (SMTP)</h2>
    <p class="settings-help">
        Outgoing mail settings used for password resets and test messages.
        The password is stored encrypted and is never displayed.
    </p>
    <form method="post" action="settings.php" novalidate>
        <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
        <input type="hidden" name="action" value="save_mail">

        <div class="field">
            <label class="field__label" for="smtp_host">SMTP host</label>
            <input type="text" id="smtp_host" name="smtp_host" value="<?= $h($mailValues['smtp_host']) ?>"
                   maxlength="255" required>
        </div>

        <div class="field">
            <label class="field__label" for="smtp_port">Port</label>
            <input type="number" id="smtp_port" name="smtp_port" value="<?= $h($mailValues['smtp_port']) ?>"
                   min="1" max="65535" step="1" required>
        </div>

        <div class="field">
            <label class="field__label" for="smtp_encryption">Encryption</label>
            <select class="select" id="smtp_encryption" name="smtp_encryption">
                <option value="tls" <?= $mailValues['smtp_encryption'] === 'tls' ? 'selected' : '' ?>>TLS (STARTTLS)</option>
                <option value="ssl" <?= $mailValues['smtp_encryption'] === 'ssl' ? 'selected' : '' ?>>SSL</option>
            </select>
        </div>

        <div class="field">
            <label class="field__label" for="smtp_user">Username</label>
            <input type="text" id="smtp_user" name="smtp_user" value="<?= $h($mailValues['smtp_user']) ?>"
                   maxlength="255" autocomplete="off">
        </div>

        <div class="field">
            <label class="field__label" for="smtp_password">Password</label>
            <input type="password" id="smtp_password" name="smtp_password" value=""
                   placeholder="<?= $passwordStored ? 'Stored - leave blank to keep' : 'Enter password' ?>"
                   maxlength="1024" autocomplete="new-password">
            <p class="hint">The password is never displayed. Leave blank to keep the current one.</p>
        </div>

        <div class="field">
            <label class="field__label" for="mail_from_address">Sender address</label>
            <input type="email" id="mail_from_address" name="mail_from_address"
                   value="<?= $h($mailValues['mail_from_address']) ?>" maxlength="254" required>
        </div>

        <div class="field">
            <label class="field__label" for="mail_from_name">Sender name</label>
            <input type="text" id="mail_from_name" name="mail_from_name"
                   value="<?= $h($mailValues['mail_from_name']) ?>" maxlength="150">
        </div>

        <button type="submit" class="btn btn-primary">Save mail settings</button>
    </form>

    <form method="post" action="settings.php" class="settings-mail-test">
        <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
        <input type="hidden" name="action" value="test_mail">
        <p class="hint">Sends a test email to your account address using the <strong>saved</strong> settings.</p>
        <button type="submit" class="btn btn--secondary">Send test email</button>
    </form>
</section><section class="settings-section" aria-labelledby="updates-heading">
    <h2 id="updates-heading">Application updates</h2>
    <p class="settings-help">
        Installed release: <?= $h($installedVersion !== '' ? $installedVersion : 'not recorded') ?>.
        Updates are downloaded from the latest published GitHub release.
    </p>
    <p class="settings-help">
        The updater preserves a private backup in <code>storage/updates/</code>.
        It does not update Composer dependencies or database schemas; releases that change either are rejected.
    </p>

    <?php if (is_array($latestRelease) && is_string($latestRelease['tag'] ?? null)): ?>
        <p>
            Latest checked release:
            <a href="<?= $h(is_string($latestRelease['url'] ?? null) ? $latestRelease['url'] : '') ?>"
               target="_blank" rel="noopener noreferrer">
                <?= $h(is_string($latestRelease['name'] ?? null) ? $latestRelease['name'] : $latestRelease['tag']) ?>
                (<?= $h($latestRelease['tag']) ?>)
            </a>
        </p>
        <form method="post" action="settings.php"
              onsubmit="return confirm('Install this release and replace the application files? A backup will be kept in storage/updates/.');">
            <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
            <input type="hidden" name="action" value="install_update">
            <input type="hidden" name="release_tag" value="<?= $h($latestRelease['tag']) ?>">
            <button type="submit" class="btn btn-primary">Install latest release</button>
        </form>
    <?php endif; ?>

    <form method="post" action="settings.php">
        <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
        <input type="hidden" name="action" value="check_updates">
        <button type="submit" class="btn btn--secondary">Check for updates</button>
    </form>
</section>

<section class="settings-section" aria-labelledby="general-settings-heading">
    <h2 id="general-settings-heading">General</h2>
    <form method="post" action="settings.php" novalidate>
        <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
        <input type="hidden" name="action" value="save">

        <div class="field">
            <label for="site_admin_email">Administrator email</label>
            <input type="email" id="site_admin_email" name="site_admin_email"
                   value="<?= $h($values['site_admin_email']) ?>" maxlength="254" required>
        </div>

        <div class="field field-check">
            <input type="checkbox" id="registration_enabled" name="registration_enabled"
                   value="1" <?= $values['registration_enabled'] ? 'checked' : '' ?>>
            <label for="registration_enabled">Allow new user registration</label>
        </div>

        <button type="submit" class="btn btn-primary">Save settings</button>
    </form>
</section>

<footer class="settings-admin-footer">
    <?php if ($installedVersion !== ''): ?>
        <span>LS.eu Newsstand <?= $h($installedVersion) ?></span>
    <?php else: ?>
        <span>LS.eu Newsstand</span>
    <?php endif; ?>
</footer>
<?php endif; ?>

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

// Reader layout is a per-device preference, like the theme: stored in
// localStorage and read by viewer.js when the reader starts.
document.querySelectorAll('[data-reader-select]').forEach((select) => {
    const key = 'ls-eu-newsstand-reader-mode';
    try {
        const saved = localStorage.getItem(key);
        if (saved === 'single' || saved === 'magazine') {
            select.value = saved;
        }
    } catch {
        // Storage unavailable: keep the default selection.
    }
    select.addEventListener('change', () => {
        try {
            localStorage.setItem(key, select.value);
        } catch {
            // Storage unavailable: the choice applies to this page view only.
        }
    });
});
</script>
<?php
Layout::foot();