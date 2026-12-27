<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

Auth::requireRole('admin');

$h = static fn(?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$errors = [];
$values = [
    'site_admin_email'     => (string) Settings::get('site_admin_email', ''),
    'registration_enabled' => Settings::get('registration_enabled', '0') === '1',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['_csrf'] ?? null)) {
        http_response_code(419);
        exit('Invalid request. Please reload the page and try again.');
    }

    $action = (string) ($_POST['action'] ?? 'save');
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
            header('Location: settings.php');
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
            header('Location: settings.php');
            exit;
        }

        if ($action !== 'save') {
            throw new RuntimeException('Unknown settings action.');
        }

        $adminEmail = trim((string) ($_POST['site_admin_email'] ?? ''));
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
            header('Location: settings.php');
            exit;
        }
    } catch (RuntimeException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => $e->getMessage()];
        header('Location: settings.php');
        exit;
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$latestRelease = $_SESSION['github_latest_release'] ?? null;
$installedVersion = Settings::get('github_installed_version', '');

Layout::head('Settings');
?>
<h1>Settings</h1>

<section class="settings-section" aria-labelledby="display-heading">
    <h2 id="display-heading">Display</h2>
    <p class="settings-help">Choose the appearance used on this device.</p>
    <div class="field">
        <label class="field__label" for="theme-preference">Appearance</label>
        <select class="select" id="theme-preference" data-theme-select>
            <option value="day">Day</option>
            <option value="night">Night</option>
            <option value="system">System</option>
        </select>
    </div>
</section>

<section class="settings-section" aria-labelledby="updates-heading">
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

<section class="settings-section" aria-labelledby="users-heading">
    <h2 id="users-heading">Users</h2>
    <p class="settings-help">Create accounts, change roles, reset passwords, or remove access.</p>
    <a class="btn btn--secondary" href="users.php">Open user management</a>
</section>

<?php if ($flash !== null): ?>
    <div class="alert alert-<?= $h($flash['type']) ?>" role="status"><?= $h($flash['text']) ?></div>
<?php endif; ?>

<?php foreach ($errors as $error): ?>
    <div class="alert alert-error" role="alert"><?= $h($error) ?></div>
<?php endforeach; ?>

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
<?php
Layout::foot();
