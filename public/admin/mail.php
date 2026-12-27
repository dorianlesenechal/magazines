<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

Auth::requireRole('admin');

$h = static fn(?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$errors = [];
$passwordStored = Settings::get('smtp_password_enc', '') !== '';

$values = [
    'smtp_host'          => (string) Settings::get('smtp_host', ''),
    'smtp_port'          => (string) Settings::get('smtp_port', '587'),
    'smtp_encryption'    => (string) Settings::get('smtp_encryption', 'tls'),
    'smtp_user'          => (string) Settings::get('smtp_user', ''),
    'mail_from_address'  => (string) Settings::get('mail_from_address', ''),
    'mail_from_name'     => (string) Settings::get('mail_from_name', ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['_csrf'] ?? null)) {
        http_response_code(419);
        exit('Invalid request. Please reload the page and try again.');
    }

    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'test') {
        // Test uses the saved configuration, not unsaved form values.
        $admin = Auth::user();
        try {
            Mailer::sendTest((string) $admin['email']);
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Test email sent to ' . $admin['email'] . '.'];
        } catch (Throwable $e) {
            error_log('SMTP test failed: ' . $e->getMessage());
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'The test email could not be sent. Check the saved settings and server logs.'];
        }
        header('Location: mail.php');
        exit;
    }

    // Save action.
    $host = trim((string) ($_POST['smtp_host'] ?? ''));
    $portRaw = trim((string) ($_POST['smtp_port'] ?? ''));
    $encryption = (string) ($_POST['smtp_encryption'] ?? '');
    $user = trim((string) ($_POST['smtp_user'] ?? ''));
    $password = (string) ($_POST['smtp_password'] ?? '');
    $fromAddress = trim((string) ($_POST['mail_from_address'] ?? ''));
    $fromName = trim((string) ($_POST['mail_from_name'] ?? ''));

    $values = [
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

    if (strlen($password) > 1024) {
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
        if ($password !== '') {
            Settings::set('smtp_password_enc', Crypto::encrypt($password));
            $passwordStored = true;
        }

        $_SESSION['flash'] = ['type' => 'success', 'text' => 'Mail settings saved.'];
        header('Location: mail.php');
        exit;
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

Layout::head('Mail');
?>
<h1>Mail</h1>

<?php if ($flash !== null): ?>
    <div class="alert alert-<?= $h($flash['type']) ?>" role="status"><?= $h($flash['text']) ?></div>
<?php endif; ?>

<?php foreach ($errors as $error): ?>
    <div class="alert alert-error" role="alert"><?= $h($error) ?></div>
<?php endforeach; ?>

<form method="post" action="mail.php" novalidate>
    <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
    <input type="hidden" name="action" value="save">

    <div class="field">
        <label for="smtp_host">SMTP host</label>
        <input type="text" id="smtp_host" name="smtp_host" value="<?= $h($values['smtp_host']) ?>"
               maxlength="255" required>
    </div>

    <div class="field">
        <label for="smtp_port">Port</label>
        <input type="number" id="smtp_port" name="smtp_port" value="<?= $h($values['smtp_port']) ?>"
               min="1" max="65535" step="1" required>
    </div>

    <div class="field">
        <label for="smtp_encryption">Encryption</label>
        <select id="smtp_encryption" name="smtp_encryption">
            <option value="tls" <?= $values['smtp_encryption'] === 'tls' ? 'selected' : '' ?>>TLS (STARTTLS)</option>
            <option value="ssl" <?= $values['smtp_encryption'] === 'ssl' ? 'selected' : '' ?>>SSL</option>
        </select>
    </div>

    <div class="field">
        <label for="smtp_user">Username</label>
        <input type="text" id="smtp_user" name="smtp_user" value="<?= $h($values['smtp_user']) ?>"
               maxlength="255" autocomplete="off">
    </div>

    <div class="field">
        <label for="smtp_password">Password</label>
        <input type="password" id="smtp_password" name="smtp_password" value=""
               placeholder="<?= $passwordStored ? 'Stored - leave blank to keep' : 'Enter password' ?>"
               maxlength="1024" autocomplete="new-password">
        <p class="hint">The password is never displayed. Leave blank to keep the current one.</p>
    </div>

    <div class="field">
        <label for="mail_from_address">Sender address</label>
        <input type="email" id="mail_from_address" name="mail_from_address"
               value="<?= $h($values['mail_from_address']) ?>" maxlength="254" required>
    </div>

    <div class="field">
        <label for="mail_from_name">Sender name</label>
        <input type="text" id="mail_from_name" name="mail_from_name"
               value="<?= $h($values['mail_from_name']) ?>" maxlength="150">
    </div>

    <button type="submit" class="btn btn-primary">Save mail settings</button>
</form>

<form method="post" action="mail.php" class="test-form">
    <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
    <input type="hidden" name="action" value="test">
    <p class="hint">Sends a test email to your account address using the <strong>saved</strong> settings.</p>
    <button type="submit" class="btn">Test</button>
</form>
<?php
Layout::foot();
