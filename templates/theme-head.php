<?php
$themeBaseUrl = defined('APP_BASE_URL')
    ? (string) APP_BASE_URL
    : (function_exists('env')
        ? (string) env('APP_BASE_URL', '')
        : (class_exists(Installer::class) ? Installer::suggestedBaseUrl() : ''));
$siteBasePath = rtrim((string) (parse_url($themeBaseUrl, PHP_URL_PATH) ?: ''), '/');
$siteAssetPath = $siteBasePath . '/assets';

// Append the file's modification time as a cache-busting query string so
// browsers always fetch the current asset after an update instead of
// reusing a stale cached copy (e.g. an app.css from before the fonts move).
$assetUrl = static function (string $relativePath) use ($siteAssetPath): string {
    $mtime = filemtime(APP_ROOT . '/public/assets/' . $relativePath);
    $url = $siteAssetPath . '/' . $relativePath;
    return $mtime === false ? $url : $url . '?v=' . $mtime;
};
// The readers force the night theme: viewer.php and share.php set this flag
// before requiring this template, and mark <html> with the matching
// data-force-theme attribute that theme.js honours.
$forceNightTheme = !empty($forceNightTheme);

// Per-user display preferences (theme, reader layout) live in the settings
// table under user-scoped keys, so they follow the account on every device.
// They are rendered here — before theme.js and the reader modules run — as
// globals those scripts prefer over their localStorage fallbacks, which stay
// in charge for signed-out visitors. Any failure (e.g. no database yet on
// the setup pages) falls back silently: a preference must never break a page.
$userTheme = null;
$userReaderMode = null;
try {
    $prefsUser = class_exists('Auth') ? Auth::user() : null;
    if (is_array($prefsUser) && isset($prefsUser['id'])) {
        $prefsUserId = (int) $prefsUser['id'];
        // The theme is always defined for a signed-in user (defaulting to
        // "system"), so theme.js knows the account owns it and never falls
        // back to this device's localStorage.
        $themePref = Settings::get(Settings::userKey($prefsUserId, 'theme'), 'system');
        $userTheme = in_array($themePref, ['day', 'night', 'system'], true) ? $themePref : 'system';
        $modePref = Settings::get(Settings::userKey($prefsUserId, 'reader_mode'));
        if (in_array($modePref, ['magazine', 'single'], true)) {
            $userReaderMode = $modePref;
        }
    }
} catch (Throwable $e) {
    // Preferences are a convenience only; fall back to device storage.
}
?>
<?php if ($forceNightTheme): ?>
<meta name="color-scheme" content="dark">
<?php else: ?>
<?php // Lets UA-rendered widgets (scrollbars, form controls, default canvas
      // background) match the OS preference from the first paint, before
      // app.css loads; theme.js then resolves the chosen theme onto <html>. ?>
<meta name="color-scheme" content="light dark">
<?php endif; ?>
<link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars($assetUrl('images/favicon.svg'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<link rel="alternate icon" type="image/png" href="<?= htmlspecialchars($assetUrl('images/favicon.png'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<link rel="apple-touch-icon" href="<?= htmlspecialchars($assetUrl('images/apple-touch-icon.png'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php if ($userTheme !== null): ?>
<script>window.__LS_THEME__ = <?= json_encode($userTheme, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php endif; ?>
<?php if ($userReaderMode !== null): ?>
<script>window.__LS_READER_MODE__ = <?= json_encode($userReaderMode, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php endif; ?>
<script src="<?= htmlspecialchars($assetUrl('js/theme.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars($assetUrl('js/sidebar.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
<link rel="stylesheet" href="<?= htmlspecialchars($assetUrl('css/app.css'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
