<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

// ---------------------------------------------------------------------------
// Issue upload helpers (Upload tab) — moved verbatim from admin/upload.php.
// Nothing else in this file used these names before the move.
// ---------------------------------------------------------------------------

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Safe string cast for $_POST-derived values: anything that is not a string
 * (for example an injected array) becomes '', instead of triggering a
 * conversion warning that the error handler would turn into a 500.
 */
function postString(mixed $value): string
{
    return is_string($value) ? trim($value) : '';
}

/**
 * Validates and inserts the reviewed rows.
 * Nothing reaches the issues table before this runs.
 *
 * @param array<mixed> $rows Keyed by temp id
 * @return array{saved:int, errors:list<string>, rows:array<string,array<string,mixed>>}
 */
function saveReviewed(array $rows): array
{
    $pdo = Db::pdo();
    $saved = 0;
    $errors = [];
    $rowValues = [];

    $pubStmt = $pdo->prepare('SELECT id, name, periodicity FROM publications WHERE id = ? LIMIT 1');
    $insStmt = $pdo->prepare(
        'INSERT INTO issues
            (publication_id, issue_number, issue_date, is_special, title, pdf_path, page_count, cover, cover_mime)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($rows as $tempId => $row) {
        $tempId = (string) $tempId;
        $pending = Uploads::peek($tempId);
        if ($pending === null || !is_array($row)) {
            $errors[] = 'An upload is no longer available. Upload the file again.';
            continue;
        }

        $rowValues[$tempId] = $row;
        $label = $pending['name'];
        $rowError = null;

        $publicationId = filter_var($row['publication_id'] ?? null, FILTER_VALIDATE_INT);
        $issueNumber = postString($row['issue_number'] ?? null);
        $issueDate = postString($row['issue_date'] ?? null);
        $title = postString($row['title'] ?? null);
        $isSpecial = empty($row['is_special']) ? 0 : 1;
        $pageRaw = postString($row['page_count'] ?? null);
        $pageCount = $pageRaw === '' ? 0 : filter_var($pageRaw, FILTER_VALIDATE_INT);

        $publication = null;

        if (!is_int($publicationId) || $publicationId < 1) {
            $rowError = 'Choose a publication.';
        } elseif ($issueNumber === '' || mb_strlen($issueNumber) > 50) {
            $rowError = 'Issue number is required (max 50 characters).';
        } elseif ($title !== '' && mb_strlen($title) > 200) {
            $rowError = 'Title is too long (max 200 characters).';
        } elseif (!is_int($pageCount) || $pageCount < 0) {
            $rowError = 'Page count must be a whole number.';
        } else {
            $pubStmt->execute([$publicationId]);
            $publication = $pubStmt->fetch(PDO::FETCH_ASSOC);
            if ($publication === false) {
                $rowError = 'Publication not found.';
            } else {
                // Monthly rows edit the date as MM/YYYY selects (the admin
                // issue form's pattern): resolve the active pair server-side
                // before periodicity validation, the same way it does.
                if ($publication['periodicity'] === 'monthly') {
                    $month = filter_var($row['issue_month'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
                    $year = filter_var($row['issue_year'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
                    $issueDate = ($month !== false && $year !== false)
                        ? sprintf('%04d-%02d', $year, $month)
                        : '';
                }
                try {
                    $issueDate = Issues::normaliseDate($issueDate, (string) $publication['periodicity']);
                } catch (IssueException $ex) {
                    $rowError = $ex->getMessage();
                }
                // Blank titles fall back to the "Publication - MM/YYYY" default.
                if ($rowError === null && $title === '') {
                    $title = Issues::defaultTitle((string) $publication['name'], $issueDate, (string) $publication['periodicity']);
                }
            }
        }

        if ($rowError === null) {
            try {
                // Covers are no longer extracted from uploads; the columns
                // stay in the insert as NULL (the admin issue form still sets
                // them when editing an issue).
                $insStmt->execute([
                    $publicationId,
                    $issueNumber,
                    $issueDate,
                    $isSpecial,
                    $title,
                    $pending['file'], // random file name, resolved inside storage/pdfs
                    $pageCount,
                    null,
                    null,
                ]);
                Uploads::forget($tempId);
                unset($rowValues[$tempId]);
                $saved++;
                continue;
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $rowError = "Issue {$issueNumber} already exists for this publication.";
                } else {
                    error_log($ex->getMessage());
                    $rowError = 'Database error. Try again.';
                }
            }
        }

        $errors[] = "{$label}: {$rowError}";
    }

    return ['saved' => $saved, 'errors' => $errors, 'rows' => $rowValues];
}

/**
 * Field values for one review form: the submitted (failed-save) row if
 * present, otherwise the pending entry's defaults. The page count is
 * extracted from the PDF at upload time (Uploads::pdfPageCount); the other
 * fields are filled by hand.
 *
 * @param array<string,mixed> $pending The pending upload entry.
 * @param array<string,array<string,mixed>> $rowValues
 * @return array<string,mixed>
 */
function fieldValues(array $pending, string $tempId, array $rowValues): array
{
    if (!isset($rowValues[$tempId])) {
        return [
            'publication_id' => '',
            'issue_number' => '',
            'issue_date' => '',
            'issue_month' => '',
            'issue_year' => '',
            'title' => '',
            'is_special' => '',
            'page_count' => (string) ($pending['page_count'] ?? ''),
        ];
    }

    $row = $rowValues[$tempId];
    // Normalise every field to a trimmed string: the review forms are
    // re-rendered from these values, and a non-string (an injected array,
    // say) must not reach the escaping helpers as one.
    foreach ($row as $field => $value) {
        $row[$field] = postString($value);
    }

    // Re-render only dates the review form's controls can show: the ISO date
    // feeds the date input, and the month/year selects prefer the posted pair
    // (a monthly row posts blank date inputs) and otherwise derive from it.
    $row['issue_date'] = Issues::toIsoDate($row['issue_date'] ?? '') ?? '';
    $month = filter_var($row['issue_month'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
    $year = filter_var($row['issue_year'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
    if ($month !== false && $year !== false) {
        $row['issue_month'] = sprintf('%02d', $month);
        $row['issue_year'] = (string) $year;
    } else {
        $row['issue_month'] = $row['issue_date'] === '' ? '' : substr($row['issue_date'], 5, 2);
        $row['issue_year'] = $row['issue_date'] === '' ? '' : substr($row['issue_date'], 0, 4);
    }

    return $row;
}

$user = Auth::requireLogin();
$isAdmin = ($user['role'] ?? '') === 'admin';

// Both flash keys are honoured: legacy admin pages used 'flash', this page
// historically used 'user_settings_flash'.
$flash = $_SESSION['user_settings_flash'] ?? $_SESSION['flash'] ?? null;
unset($_SESSION['user_settings_flash'], $_SESSION['flash']);

$adminActions = ['save', 'save_mail', 'save_news_feed', 'test_mail', 'check_updates', 'install_update'];
$userActions = ['user_create', 'user_role', 'user_delete', 'user_reset_password'];
// Issue upload actions (Upload tab) — moved from admin/upload.php. Renamed
// from the old 'upload'/'save' pair because 'save' already belongs to
// $adminActions; the old names must never route to the wrong handler.
$uploadActions = ['issue_upload', 'issue_save'];

// Tab state: admin actions and the ?tab=admin query land on Administration,
// user-management actions and ?tab=users on Users, issue-upload actions and
// ?tab=upload on Upload (all three admin-only).
$tab = 'general';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'save';
    if (in_array($action, $userActions, true)) {
        $tab = 'users';
    } elseif (in_array($action, $adminActions, true)) {
        $tab = 'admin';
    } elseif (in_array($action, $uploadActions, true)) {
        $tab = 'upload';
    }
} elseif ($isAdmin && in_array($_GET['tab'] ?? '', ['admin', 'users', 'upload'], true)) {
    $tab = (string) ($_GET['tab'] ?? '');
}

$errors = [];
// Upload tab state (moved from admin/upload.php). Prefixed names keep these
// apart from the settings forms' own $errors / $values arrays.
$uploadErrors = [];
$uploadRowValues = [];
$uploadSaved = isset($_GET['saved']) ? max(0, (int) $_GET['saved']) : 0;
$values = [
    'site_admin_email'     => (string) Settings::get('site_admin_email', ''),
    'registration_enabled' => Settings::get('registration_enabled', '0') === '1',
];

// "Latest news" feed URL (Administration tab). Kept in its own variable
// because its form posts under a separate action; the POST branch below
// overwrites it with the submitted value, so a validation error re-renders
// the form with what was typed.
$newsFeedInput = (string) Settings::get('news_feed_url', '');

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

    if ((in_array($action, $adminActions, true) || in_array($action, $userActions, true)
        || in_array($action, $uploadActions, true)) && !$isAdmin) {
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
                // Per-user display preferences (theme, reader layout) live in
                // the settings table under "user:<id>:…" keys; drop them with
                // the account. The id is an integer, so the LIKE pattern is
                // safe, and the "user:" prefix cannot collide with global keys.
                $userPdo->prepare('DELETE FROM settings WHERE `key` LIKE ?')->execute(['user:' . $targetId . ':%']);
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
        } elseif ($action === 'save_news_feed') {
            // "Latest news" feed URL. Empty disables the home-page row; a
            // changed URL drops the cached feed so the next page view or
            // sign-in fetches the new one right away.
            $newsFeedInput = postString($_POST['news_feed_url'] ?? null);
            $validFeedUrl = $newsFeedInput === ''
                || (strlen($newsFeedInput) <= 500
                    && filter_var($newsFeedInput, FILTER_VALIDATE_URL) !== false
                    && preg_match('#^https?://#i', $newsFeedInput) === 1);
            if (!$validFeedUrl) {
                $errors[] = 'Enter a valid http(s) feed URL, or leave it empty to hide the news row.';
            } else {
                $previousFeedUrl = (string) Settings::get('news_feed_url', '');
                Settings::set('news_feed_url', $newsFeedInput);
                if ($newsFeedInput !== $previousFeedUrl) {
                    NewsFeed::invalidate();
                }
                $_SESSION['flash'] = ['type' => 'success', 'text' => 'News feed settings saved.'];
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
            // Per-user display preferences live in the settings table under
            // user-scoped keys (see Settings::userKey), so they follow the
            // account on every device. Invalid values fall back to the
            // defaults the rest of the app assumes.
            $theme = (string) ($_POST['theme'] ?? '');
            $readerMode = (string) ($_POST['reader_mode'] ?? '');
            if (!in_array($theme, ['day', 'night', 'system'], true)) {
                $theme = 'system';
            }
            if (!in_array($readerMode, ['magazine', 'single'], true)) {
                $readerMode = 'magazine';
            }
            try {
                Settings::set(Settings::userKey((int) $user['id'], 'theme'), $theme);
                Settings::set(Settings::userKey((int) $user['id'], 'reader_mode'), $readerMode);
            } catch (PDOException $e) {
                app_log_throwable($e);
                $_SESSION['flash'] = ['type' => 'error', 'text' => 'Display settings could not be saved. Please try again.'];
                header('Location: settings.php');
                exit;
            }
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Display settings saved.'];
            header('Location: settings.php');
            exit;
        } elseif (in_array($action, $uploadActions, true)) {
            // Upload actions are handled below, after this dispatcher.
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

    // Issue upload (Upload tab) — moved from admin/upload.php. CSRF is
    // verified above for every POST. 'issue_upload' stores the submitted
    // PDFs for review; 'issue_save' validates and inserts the reviewed rows.
    if (in_array($action, $uploadActions, true)) {
        if ($action === 'issue_upload') {
            $result = Uploads::store($_FILES['pdfs'] ?? []);
            $uploadErrors = $result['errors'];
        } elseif ($action === 'issue_save') {
            $rows = $_POST['issues'] ?? [];
            $result = saveReviewed(is_array($rows) ? $rows : []);
            $uploadRowValues = $result['rows'];
            $uploadErrors = $result['errors'];
            $uploadSaved = $result['saved'];

            if ($uploadErrors === [] && $uploadSaved > 0) {
                header('Location: settings.php?tab=upload&saved=' . $uploadSaved, true, 303);
                exit;
            }
        }
    }
}

$shares = IssueShares::allForUser((int) $user['id']);
$myId = (int) $user['id'];

// Per-user display preferences for the Display section (General tab); the
// save_display action above writes the same user-scoped keys.
$displayTheme = Settings::get(Settings::userKey($myId, 'theme'), 'system');
if (!in_array($displayTheme, ['day', 'night', 'system'], true)) {
    $displayTheme = 'system';
}
$displayReaderMode = Settings::get(Settings::userKey($myId, 'reader_mode'), 'magazine');
if (!in_array($displayReaderMode, ['magazine', 'single'], true)) {
    $displayReaderMode = 'magazine';
}

$users = [];
if ($tab === 'users') {
    $users = Db::pdo()->query('SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC, id DESC')
        ->fetchAll(PDO::FETCH_ASSOC);
}
// Upload tab data: pending PDFs awaiting review plus the publication list
// used by the review forms. Only queried when the tab is actually shown.
$uploadPending = [];
$uploadPublications = [];
$uploadMaxMb = 100;
if ($tab === 'upload') {
    $uploadPending = Uploads::pending();
    $pubStmt = Db::pdo()->prepare('SELECT id, name, periodicity FROM publications ORDER BY name');
    $pubStmt->execute();
    $uploadPublications = $pubStmt->fetchAll(PDO::FETCH_ASSOC);
    $uploadMaxMb = (int) (getenv('UPLOAD_MAX_MB') ?: 100);
    // Month/year select range for the review form's MM/YYYY editing, matching
    // the admin issue form (plus any year a re-rendered row needs).
    $uploadYearOptions = range((int) date('Y') - 8, (int) date('Y') + 1);
}
$h = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$latestRelease = $_SESSION['github_latest_release'] ?? null;
$installedVersion = Settings::get('github_installed_version', '');

// upload.js reads the per-upload size limit from the body attribute, so the
// Upload tab passes it through Layout (the old admin page hard-coded it on
// its own <body>).
Layout::head('Settings', $tab === 'upload' ? 'data-max-mb="' . $uploadMaxMb . '"' : '');
?><section class="page-header">
    <div>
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
        <a class="settings-tab<?= $tab === 'upload' ? ' is-active' : '' ?>"
           href="settings.php?tab=upload"<?= $tab === 'upload' ? ' aria-current="page"' : '' ?>>Upload</a>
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
    <p class="settings-help">Choose the appearance and reader layout for your account. They are saved to your user settings and follow you on every device.</p>
    <form method="post" action="settings.php">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="save_display">
        <div class="field">
            <label class="field__label" for="theme-preference">Appearance</label>
            <select class="select" id="theme-preference" name="theme" data-theme-select>
                <option value="day"<?= $displayTheme === 'day' ? ' selected' : '' ?>>Day</option>
                <option value="night"<?= $displayTheme === 'night' ? ' selected' : '' ?>>Night</option>
                <option value="system"<?= $displayTheme === 'system' ? ' selected' : '' ?>>System</option>
            </select>
            <p class="hint">The readers are always night; this choice applies to the rest of the app.</p>
        </div>
        <div class="field">
            <label class="field__label" for="reader-mode">Reader layout</label>
            <select class="select" id="reader-mode" name="reader_mode" data-reader-select>
                <option value="magazine"<?= $displayReaderMode === 'magazine' ? ' selected' : '' ?>>Magazine spread</option>
                <option value="single"<?= $displayReaderMode === 'single' ? ' selected' : '' ?>>Single page</option>
            </select>
            <p class="hint">Magazine view shows two pages side by side; the first and last pages are always shown alone.</p>
        </div>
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

<?php elseif ($tab === 'upload'): ?>
<section class="settings-section" aria-labelledby="upload-heading">
    <h2 id="upload-heading">Upload issues</h2>
    <p class="settings-help">Drop PDFs, review the rows, then save them into the library.</p>

    <div id="upload-alert" class="alert" role="alert" <?= $uploadErrors === [] ? 'hidden' : '' ?>>
        <?php foreach ($uploadErrors as $error): ?>
            <p><?= e($error) ?></p>
        <?php endforeach; ?>
    </div>

    <?php if ($uploadSaved > 0 && $uploadErrors === []): ?>
        <p class="notice" role="status"><?= (int) $uploadSaved ?> issue(s) saved.</p>
    <?php endif; ?>

    <form id="upload-form" class="dropzone-form" method="post" action="settings.php" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="issue_upload">

        <label id="drop-zone" class="drop-zone" tabindex="0">
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                <polyline points="17 8 12 3 7 8"/>
                <line x1="12" y1="3" x2="12" y2="15"/>
            </svg>
            <span>Drop up to <?= (int) Uploads::MAX_FILES ?> PDFs here, or choose files</span>
            <input id="pdfs" class="visually-hidden" type="file" name="pdfs[]" accept="application/pdf,.pdf" multiple>
        </label>

        <ul id="file-list" class="upload-files" aria-live="polite"></ul>
        <button type="submit" class="button button-primary">Upload and review</button>
    </form>
</section>

<?php if ($uploadPending !== []): ?>
<section class="settings-section" aria-labelledby="upload-review-heading">
    <h2 id="upload-review-heading">Review and save</h2>
    <form id="review-form" method="post" action="settings.php">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="issue_save">

        <?php foreach ($uploadPending as $tempId => $p): ?>
            <?php
            $v = fieldValues($p, (string) $tempId, $uploadRowValues);
            // Which date control is active follows the chosen publication's
            // periodicity, exactly like the admin issue form.
            $reviewMonthly = false;
            foreach ($uploadPublications as $pub) {
                if ((string) $pub['id'] === (string) $v['publication_id'] && $pub['periodicity'] === 'monthly') {
                    $reviewMonthly = true;
                    break;
                }
            }
            $reviewYears = $uploadYearOptions;
            if ($v['issue_year'] !== '' && !in_array((int) $v['issue_year'], $reviewYears, true)) {
                $reviewYears[] = (int) $v['issue_year'];
                sort($reviewYears);
            }
            ?>
            <fieldset class="review-card">
                <legend><?= e($p['name']) ?></legend>

                <label>Publication
                    <select name="issues[<?= e($tempId) ?>][publication_id]" class="review-publication" required>
                        <option value="">Choose…</option>
                        <?php foreach ($uploadPublications as $pub): ?>
                            <option value="<?= e($pub['id']) ?>" data-periodicity="<?= e($pub['periodicity']) ?>"
                                <?= ((string) $v['publication_id'] === (string) $pub['id']) ? 'selected' : '' ?>>
                                <?= e($pub['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Issue number
                    <input type="text" name="issues[<?= e($tempId) ?>][issue_number]" maxlength="50" value="<?= e($v['issue_number']) ?>" required>
                </label>

                <label>Issue date
                    <?php // `required` must only sit on visible controls: browsers block
                          // submission over an invalid control they cannot focus — and show
                          // no bubble for it — so a hidden required field would make the
                          // save button appear dead. upload.js keeps `required` in step
                          // with `hidden` when the publication changes. ?>
                    <span class="issue-date-monthly" data-review-date-monthly<?= $reviewMonthly ? '' : ' hidden' ?>>
                        <select name="issues[<?= e($tempId) ?>][issue_month]"<?= $reviewMonthly ? ' required' : '' ?> aria-label="Month">
                            <?php for ($monthNumber = 1; $monthNumber <= 12; $monthNumber++): ?>
                                <?php $monthValue = sprintf('%02d', $monthNumber); ?>
                                <option value="<?= $monthValue ?>"<?= $v['issue_month'] === $monthValue ? ' selected' : '' ?>><?= $monthValue ?></option>
                            <?php endfor; ?>
                        </select>
                        <span aria-hidden="true">/</span>
                        <select name="issues[<?= e($tempId) ?>][issue_year]"<?= $reviewMonthly ? ' required' : '' ?> aria-label="Year">
                            <?php foreach ($reviewYears as $yearOption): ?>
                                <option value="<?= $yearOption ?>"<?= $v['issue_year'] === (string) $yearOption ? ' selected' : '' ?>><?= $yearOption ?></option>
                            <?php endforeach; ?>
                        </select>
                    </span>
                    <input type="date" class="review-issue-date" name="issues[<?= e($tempId) ?>][issue_date]" value="<?= e($v['issue_date']) ?>"<?= $reviewMonthly ? '' : ' required' ?>><?= $reviewMonthly ? ' hidden' : '' ?>
                </label>

                <label>Title
                    <input type="text" name="issues[<?= e($tempId) ?>][title]" maxlength="200" value="<?= e($v['title']) ?>"
                           placeholder="Leave blank for the default (publication name and issue date)">
                </label>

                <label>Page count
                    <input type="number" min="0" name="issues[<?= e($tempId) ?>][page_count]" value="<?= e($v['page_count']) ?>">
                </label>

                <label class="checkbox">
                    <input type="checkbox" name="issues[<?= e($tempId) ?>][is_special]" value="1" <?= empty($v['is_special']) ? '' : 'checked' ?>>
                    Special issue
                </label>
            </fieldset>
        <?php endforeach; ?>

        <button type="submit" class="button button-primary">Save issues</button>
    </form>
</section>
<?php endif; ?>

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

<section class="settings-section" aria-labelledby="news-feed-heading">
    <h2 id="news-feed-heading">Latest news feed</h2>
    <p class="settings-help">
        RSS or Atom feed shown in the "Latest news" row of the home page (20 latest articles).
        Leave the URL empty to hide the row. The feed is fetched at sign-in, at most once an hour.
    </p>
    <form method="post" action="settings.php" novalidate>
        <input type="hidden" name="_csrf" value="<?= $h(Csrf::token()) ?>">
        <input type="hidden" name="action" value="save_news_feed">

        <div class="field">
            <label class="field__label" for="news_feed_url">Feed URL</label>
            <input type="url" id="news_feed_url" name="news_feed_url" value="<?= $h($newsFeedInput) ?>"
                   maxlength="500" placeholder="https://example.org/feed/" autocomplete="off">
            <p class="hint">Any RSS 2.0 or Atom address, for example a FreshRSS category feed.</p>
        </div>

        <button type="submit" class="btn btn-primary">Save feed settings</button>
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

// Reader layout and theme are account preferences now: the Display form on
// the General tab saves them, and theme-head.php renders them as globals the
// reader and theme.js read — no per-device script needed here.
</script>

<?php if ($tab === 'upload'): ?>
<?php // The module URL is page-relative on purpose: $siteBasePath is computed
      // inside Layout::head()'s template scope (theme-head.php is required
      // there) and is not visible in this file. Resolving against the page's
      // own directory yields the same URL under any APP_BASE_URL, because
      // this page always sits at the app root. ?>
<script type="module" src="assets/js/upload.js"></script>
<?php endif; ?>
<?php
Layout::foot();