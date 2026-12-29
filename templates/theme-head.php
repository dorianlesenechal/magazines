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
?>
<?php // Lets UA-rendered widgets (scrollbars, form controls, default canvas
      // background) match the OS preference from the first paint, before
      // app.css loads; theme.js then resolves the chosen theme onto <html>. ?>
<meta name="color-scheme" content="light dark">
<script src="<?= htmlspecialchars($assetUrl('js/theme.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars($assetUrl('js/sidebar.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
<link rel="stylesheet" href="<?= htmlspecialchars($assetUrl('css/app.css'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
