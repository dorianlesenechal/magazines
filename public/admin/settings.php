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
    $csrf = $_POST['_csrf'] ?? null;
    if (!Csrf::validate(is_string($csrf) ? $csrf : null)) {
        http_response_code(419);
        exit('Invalid request. Please reload the page and try again.');
    }

    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'save';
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

        if ($action === 'test_mail') {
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
            header('Location: settings.php');
            exit;
        }

        if ($action === 'save_mail') {
            $trimPost = static fn(string $key): string => is_string($_POST[$key] ?? null) ? trim((string) $_POST[$key]) : '';
            $host = $trimPost('smtp_host');
            $portRaw = $trimPost('smtp_port');
            $encryption = is_string($_POST['smtp_encryption'] ?? null) ? (string) $_POST['smtp_encryption'] : '';
            $smtpPassword = is_string($_POST['smtp_password'] ?? null) ? (string) $_POST['smtp_password'] : '';
            $user = $trimPost('smtp_user');
            $fromAddress = $trimPost('mail_from_address');
            $fromName = $trimPost('mail_from_name');

            // Re-render the section with the submitted values when invalid.
            $mailValues = [
                'smtp_host'         => $host,
                'smtp_port'         => $portRaw,
                'smtp_encryption'   => $encryption,
                'smtp_user'         => $user,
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

            if (strlen($user) > 255) {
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
                Settings::set('smtp_user', $user);
                Settings::set('mail_from_address', $fromAddress);
                Settings::set('mail_from_name', $fromName);

                // Password is write-only: an empty field keeps the stored value.
                if ($smtpPassword !== '') {
                    Settings::set('smtp_password_enc', Crypto::encrypt($smtpPassword));
                    $passwordStored = true;
                }

                $_SESSION['flash'] = ['type' => 'success', 'text' => 'Mail settings saved.'];
                header('Location: settings.php');
                exit;
            }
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
                header('Location: settings.php');
                exit;
            }
        }
    } catch (RuntimeException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => $e->getMessage()];
        header('Location: settings.php');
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

<section class="settings-section" aria-labelledby="mail-heading">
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
