<?php
$themeBaseUrl = defined('APP_BASE_URL')
    ? (string) APP_BASE_URL
    : (function_exists('env')
        ? (string) env('APP_BASE_URL', '')
        : (class_exists(Installer::class) ? Installer::suggestedBaseUrl() : ''));
$siteBasePath = rtrim((string) (parse_url($themeBaseUrl, PHP_URL_PATH) ?: ''), '/');
$siteAssetPath = $siteBasePath . '/assets';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
<script src="<?= htmlspecialchars($siteAssetPath . '/js/theme.js', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
<link rel="stylesheet" href="<?= htmlspecialchars($siteAssetPath . '/css/app.css', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
