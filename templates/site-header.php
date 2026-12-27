<?php
$siteHomeUrl = $siteBasePath . '/';
$siteLogoSvg = file_get_contents(APP_ROOT . '/public/assets/images/lseu_newsstand.svg');
if ($siteLogoSvg === false) {
    throw new RuntimeException('The site logo could not be read.');
}
$siteLogoSvg = preg_replace('/\A<\?xml[^>]*\?>\s*<!DOCTYPE[^>]*>\s*/', '', $siteLogoSvg);
if ($siteLogoSvg === null) {
    throw new RuntimeException('The site logo could not be prepared.');
}
$siteLogoSvg = str_replace('fill:#fff;', 'fill:currentColor;', $siteLogoSvg);
?>
<header class="site-header">
    <a class="site-brand" href="<?= htmlspecialchars($siteHomeUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" aria-label="LS.eu Newsstand home">
        <span class="visually-hidden">LS.eu Newsstand</span>
        <span class="site-brand__logo" aria-hidden="true"><?= $siteLogoSvg ?></span>
    </a>
    <label class="theme-control">
        <span>Theme</span>
        <select data-theme-select aria-label="Theme">
            <option value="day">Day</option>
            <option value="night">Night</option>
            <option value="system">System</option>
        </select>
    </label>
</header>
