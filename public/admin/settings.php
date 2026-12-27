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
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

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

<?php if ($flash !== null): ?>
    <div class="alert alert-<?= $h($flash['type']) ?>" role="status"><?= $h($flash['text']) ?></div>
<?php endif; ?>

<?php foreach ($errors as $error): ?>
    <div class="alert alert-error" role="alert"><?= $h($error) ?></div>
<?php endforeach; ?>

<form method="post" action="settings.php" novalidate>
    <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">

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
