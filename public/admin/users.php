<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

Auth::requireRole('admin');

$h = static fn(?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$pdo = Db::pdo();
$me = Auth::user();
$myId = (int) $me['id'];

/** Stores a flash message and redirects (Post/Redirect/Get). */
$redirect = static function (string $type, string $text): never {
    $_SESSION['flash'] = ['type' => $type, 'text' => $text];
    header('Location: users.php');
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['_csrf'] ?? null)) {
        http_response_code(419);
        exit('Invalid request. Please reload the page and try again.');
    }

    $action = (string) ($_POST['action'] ?? '');
    $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($action === 'create') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? 'user');

        if (!preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $username)) {
            $redirect('error', 'Username must be 3-32 characters: letters, digits, dot, dash or underscore.');
        }
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $redirect('error', 'Enter a valid email address.');
        }
        if (strlen($password) < Auth::minPasswordLength() || strlen($password) > Auth::maxPasswordBytes()) {
            $redirect('error', sprintf(
                'Password must be between %d and %d characters.',
                Auth::minPasswordLength(),
                Auth::maxPasswordBytes()
            ));
        }
        if (!in_array($role, ['admin', 'user'], true)) {
            $redirect('error', 'Invalid role.');
        }

        $check = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $check->execute([$username]);
        if ($check->fetch() !== false) {
            $redirect('error', 'That username is already taken.');
        }

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, NOW())'
            );
            $stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $redirect('error', 'That email address is already registered.');
            }
            throw $e;
        }
        $redirect('success', 'User created.');
    }

    if ($targetId === false || $targetId === null) {
        $redirect('error', 'Invalid user.');
    }
    $targetId = (int) $targetId;

    if ($action === 'role') {
        $role = (string) ($_POST['role'] ?? '');
        if (!in_array($role, ['admin', 'user'], true)) {
            $redirect('error', 'Invalid role.');
        }
        if ($targetId === $myId) {
            $redirect('error', 'You cannot change your own role.');
        }

        $stmt = $pdo->prepare('UPDATE users SET role = ? WHERE id = ?');
        $stmt->execute([$role, $targetId]);
        $redirect('success', 'Role updated.');
    }

    if ($action === 'delete') {
        if ($targetId === $myId) {
            $redirect('error', 'You cannot delete your own account.');
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM user_issue_state WHERE user_id = ?')->execute([$targetId]);
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$targetId]);
            $pdo->prepare('DELETE FROM reset_requests WHERE user_id = ?')->execute([$targetId]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$targetId]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $redirect('success', 'User deleted.');
    }

    if ($action === 'reset_password') {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if (strlen($password) < Auth::minPasswordLength() || strlen($password) > Auth::maxPasswordBytes()) {
            $redirect('error', sprintf(
                'Password must be between %d and %d characters.',
                Auth::minPasswordLength(),
                Auth::maxPasswordBytes()
            ));
        }
        if (!hash_equals($password, $confirm)) {
            $redirect('error', 'The passwords do not match.');
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $targetId]);
            // Invalidate any outstanding reset tokens for this user.
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
                ->execute([$targetId]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $redirect('success', 'Password reset.');
    }

    $redirect('error', 'Unknown action.');
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$users = $pdo->query('SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC, id DESC')
    ->fetchAll(PDO::FETCH_ASSOC);

Layout::head('Users');
?>
<div class="admin-page">
<h1>Users</h1>

<?php if ($flash !== null): ?>
    <div class="alert alert-<?= $h($flash['type']) ?>" role="status"><?= $h($flash['text']) ?></div>
<?php endif; ?>

<section class="admin-panel" aria-labelledby="create-heading">
    <h2 id="create-heading">Create user</h2>
    <form class="admin-form" method="post" action="users.php" novalidate autocomplete="off">
        <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
        <input type="hidden" name="action" value="create">

        <div class="field">
            <label for="new_username">Username</label>
            <input type="text" id="new_username" name="username" value="" maxlength="32" required>
        </div>
        <div class="field">
            <label for="new_email">Email</label>
            <input type="email" id="new_email" name="email" value="" maxlength="254" required>
        </div>
        <div class="field">
            <label for="new_password">Password (min. <?= Auth::minPasswordLength() ?> characters)</label>
            <input type="password" id="new_password" name="password" value=""
                   minlength="<?= Auth::minPasswordLength() ?>" maxlength="<?= Auth::maxPasswordBytes() ?>" autocomplete="new-password" required>
        </div>
        <div class="field">
            <label for="new_role">Role</label>
            <select id="new_role" name="role">
                <option value="user">User</option>
                <option value="admin">Admin</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Create user</button>
    </form>
</section>

<section class="admin-panel" aria-labelledby="list-heading">
    <h2 id="list-heading">All users</h2>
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
                        <form method="post" action="users.php" class="inline">
                            <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
                            <input type="hidden" name="action" value="role">
                            <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                            <label class="sr-only" for="role-<?= (int) $u['id'] ?>">Role for <?= $h($u['username']) ?></label>
                            <select id="role-<?= (int) $u['id'] ?>" name="role" <?= $isMe ? 'disabled' : '' ?>>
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
                            <form method="post" action="users.php" autocomplete="off" novalidate>
                                <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
                                <input type="hidden" name="action" value="reset_password">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <div class="field">
                                    <label for="pw-<?= (int) $u['id'] ?>">New password</label>
                                    <input type="password" id="pw-<?= (int) $u['id'] ?>" name="password"
                                           value="" minlength="<?= Auth::minPasswordLength() ?>" maxlength="<?= Auth::maxPasswordBytes() ?>" autocomplete="new-password" required>
                                </div>
                                <div class="field">
                                    <label for="pwc-<?= (int) $u['id'] ?>">Confirm password</label>
                                    <input type="password" id="pwc-<?= (int) $u['id'] ?>" name="password_confirm"
                                           value="" minlength="<?= Auth::minPasswordLength() ?>" maxlength="<?= Auth::maxPasswordBytes() ?>" autocomplete="new-password" required>
                                </div>
                                <button type="submit" class="btn btn-small">Set new password</button>
                            </form>
                        </details>

                        <?php if (!$isMe): ?>
                            <form method="post" action="users.php" class="inline"
                                  onsubmit="return confirm('Delete this user permanently?');">
                                <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
                                <input type="hidden" name="action" value="delete">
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
</div>
<?php
Layout::foot();
