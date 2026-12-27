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
$siteLogoSvg = str_replace(
    ["'STAMPA-Regular', 'STAMPA'", "'Novela-DisplayRegular', 'Novela'"],
    'var(--font-sans)',
    $siteLogoSvg
);

$navUser = class_exists('Auth', false) ? Auth::user() : null;
$navBasePath = rtrim((string) ($siteBasePath ?? ''), '/');
$navRequestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$navRequestPath = is_string($navRequestPath) ? $navRequestPath : '/';
if ($navBasePath !== '' && ($navRequestPath === $navBasePath || str_starts_with($navRequestPath, $navBasePath . '/'))) {
    $navRequestPath = substr($navRequestPath, strlen($navBasePath)) ?: '/';
}

$navItems = [
    [
        'label' => 'Home',
        'path' => '/',
        'matches' => ['/', '/index.php'],
        'mobile' => true,
        'icon' => '<path d="m3 10 9-7 9 7"/><path d="M5 9v12h14V9"/><path d="M9 21v-7h6v7"/>',
    ],
    [
        'label' => 'Continue',
        'path' => '/recent',
        'matches' => ['/recent', '/viewer.php'],
        'mobile' => true,
        'icon' => '<circle cx="12" cy="12" r="10"/><path d="m10 8 6 4-6 4z"/>',
    ],
    [
        'label' => 'Library',
        'path' => '/library',
        'matches' => ['/library', '/library.php'],
        'mobile' => true,
        'icon' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
    ],
    [
        'label' => 'My settings',
        'path' => '/settings.php',
        'matches' => ['/settings.php'],
        'mobile' => true,
        'icon' => '<path d="M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7z"/><path d="m19.4 15 .1.1a1.8 1.8 0 1 1-2.5 2.5l-.1-.1a1.8 1.8 0 0 0-3 .9v.2a1.8 1.8 0 1 1-3.6 0v-.2a1.8 1.8 0 0 0-3-.9l-.1.1a1.8 1.8 0 1 1-2.5-2.5l.1-.1a1.8 1.8 0 0 0-.9-3h-.2a1.8 1.8 0 1 1 0-3.6h.2a1.8 1.8 0 0 0 .9-3l-.1-.1a1.8 1.8 0 1 1 2.5-2.5l.1.1a1.8 1.8 0 0 0 3-.9v-.2a1.8 1.8 0 1 1 3.6 0v.2a1.8 1.8 0 0 0 3 .9l.1-.1a1.8 1.8 0 1 1 2.5 2.5l-.1.1a1.8 1.8 0 0 0 .9 3h.2a1.8 1.8 0 1 1 0 3.6h-.2a1.8 1.8 0 0 0-.9 3z"/>',
    ],
];

if (is_array($navUser) && ($navUser['role'] ?? '') === 'admin') {
    $navItems[] = [
        'label' => 'Upload',
        'path' => '/admin/upload.php',
        'matches' => ['/admin/upload.php'],
        'mobile' => true,
        'icon' => '<path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M20 16.5v3A1.5 1.5 0 0 1 18.5 21h-13A1.5 1.5 0 0 1 4 19.5v-3"/>',
    ];
    $navItems[] = [
        'label' => 'Publications',
        'path' => '/admin/publications.php',
        'matches' => ['/admin/publications.php'],
        'mobile' => false,
        'icon' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
    ];
    $navItems[] = [
        'label' => 'Issues',
        'path' => '/admin/issues.php',
        'matches' => ['/admin/issues.php'],
        'mobile' => false,
        'icon' => '<path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5z"/><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>',
    ];
    $navItems[] = [
        'label' => 'Admin settings',
        'path' => '/admin/settings.php',
        'matches' => ['/admin/settings.php', '/admin/mail.php'],
        'mobile' => true,
        'icon' => '<path d="M4 21v-7m0-4V3"/><path d="M12 21v-9m0-4V3"/><path d="M20 21v-5m0-4V3"/><path d="M2 14h4m4-4h4m4 6h4"/>',
    ];
    $navItems[] = [
        'label' => 'Users',
        'path' => '/admin/users.php',
        'matches' => ['/admin/users.php'],
        'mobile' => true,
        'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    ];
}

$navUrl = static fn(string $path): string => $navBasePath . ($path === '/' ? '/' : $path);
$mobileNavItems = array_values(array_filter(
    $navItems,
    static fn(array $item): bool => $item['mobile']
));
?>
<header class="site-header">
    <a class="site-brand" href="<?= htmlspecialchars($siteHomeUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" aria-label="LS.eu Newsstand home">
        <span class="visually-hidden">LS.eu Newsstand</span>
        <span class="site-brand__logo" aria-hidden="true"><?= $siteLogoSvg ?></span>
    </a>
</header>

<?php if ($navUser !== null): ?>
    <nav class="app-sidebar" aria-label="Main navigation">
        <?php foreach ($navItems as $item): ?>
            <a class="app-nav-link" href="<?= htmlspecialchars($navUrl($item['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= in_array($navRequestPath, $item['matches'], true) ? ' aria-current="page"' : '' ?>>
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $item['icon'] ?></svg>
                <span><?= htmlspecialchars($item['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <nav class="app-tabbar" aria-label="Main navigation">
        <?php foreach ($mobileNavItems as $item): ?>
            <a class="app-nav-link" href="<?= htmlspecialchars($navUrl($item['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= in_array($navRequestPath, $item['matches'], true) ? ' aria-current="page"' : '' ?>>
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $item['icon'] ?></svg>
                <span><?= htmlspecialchars($item['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
