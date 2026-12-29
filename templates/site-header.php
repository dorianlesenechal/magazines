<?php
$siteHomeUrl = $siteBasePath . '/';

$navUser = class_exists('Auth', false) ? Auth::user() : null;
$navBasePath = rtrim((string) ($siteBasePath ?? ''), '/');
$navRequestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$navRequestPath = is_string($navRequestPath) ? $navRequestPath : '/';
if ($navBasePath !== '' && ($navRequestPath === $navBasePath || str_starts_with($navRequestPath, $navBasePath . '/'))) {
    $navRequestPath = substr($navRequestPath, strlen($navBasePath)) ?: '/';
}

// The "Continue reading" list lives on the home page, so the Library
// submenu only carries the admin management pages.
$libraryChildren = [];

if (is_array($navUser) && ($navUser['role'] ?? '') === 'admin') {
    $libraryChildren[] = [
        'label' => 'Issues',
        'path' => '/admin/issues.php',
        'matches' => ['/admin/issues.php'],
    ];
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
        'label' => 'Library',
        'path' => '/library',
        'matches' => ['/library', '/library.php'],
        'children' => $libraryChildren,
        'mobile' => true,
        'icon' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
    ],
];

if (is_array($navUser) && ($navUser['role'] ?? '') === 'admin') {
    $navItems[] = [
        'label' => 'Publications',
        'path' => '/admin/publications.php',
        'matches' => ['/admin/publications.php'],
        'mobile' => true,
        'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    ];
    $navItems[] = [
        'label' => 'Upload',
        'path' => '/admin/upload.php',
        'matches' => ['/admin/upload.php'],
        'mobile' => true,
        'icon' => '<path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M20 16.5v3A1.5 1.5 0 0 1 18.5 21h-13A1.5 1.5 0 0 1 4 19.5v-3"/>',
    ];
}

$navItems[] = [
    'label' => 'Settings',
    'path' => '/settings.php',
    'matches' => ['/settings.php'],
    'mobile' => true,
    'bottom' => true,
    'icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
];

// Admin settings and user management live as tabs on the Settings page,
// so the menu carries a single "Settings" entry for everyone.

$navUrl = static fn(string $path): string => $navBasePath . ($path === '/' ? '/' : $path);
$mobileNavItems = array_values(array_filter(
    $navItems,
    static fn(array $item): bool => $item['mobile']
));
?>
<header class="site-header">
    <a class="site-brand" href="<?= htmlspecialchars($siteHomeUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" aria-label="LS.eu Newsstand home">
        <span class="visually-hidden">LS.eu Newsstand</span>
        <span class="site-brand__logo" aria-hidden="true">
            <?php // Day and night files are served as-is; app.css shows the one matching the active theme. ?>
            <img class="site-brand__logo-img site-brand__logo-img--day"
                 src="<?= htmlspecialchars($siteAssetPath . '/images/lseu_newsstand_day.svg', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                 alt="" width="240" height="56">
            <img class="site-brand__logo-img site-brand__logo-img--night"
                 src="<?= htmlspecialchars($siteAssetPath . '/images/lseu_newsstand_night.svg', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                 alt="" width="240" height="56">
        </span>
    </a>
</header>

<?php if ($navUser !== null): ?>
    <nav class="app-sidebar" aria-label="Main navigation">
        <button type="button" class="app-nav-collapse" data-sidebar-toggle
                aria-expanded="true" title="Collapse sidebar">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4.5" width="18" height="15" rx="3.5"/><path d="M9.25 4.5v15"/></svg>
        </button>
        <?php foreach ($navItems as $item): ?>
            <?php if (!empty($item['bottom'])) {
                continue;
            } ?>
            <?php
            $itemIsCurrent = in_array($navRequestPath, $item['matches'], true);
            $children = $item['children'] ?? [];
            $childIsCurrent = array_filter(
                $children,
                static fn(array $child): bool => in_array($navRequestPath, $child['matches'], true)
            ) !== [];
            ?>
            <div class="app-nav-group<?= $childIsCurrent ? ' app-nav-group--active' : '' ?>">
                <a class="app-nav-link" href="<?= htmlspecialchars($navUrl($item['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $itemIsCurrent ? ' aria-current="page"' : '' ?>>
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $item['icon'] ?></svg>
                    <span><?= htmlspecialchars($item['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                </a>
                <?php if ($children !== []): ?>
                    <ul class="app-nav-submenu" aria-label="Library submenu">
                        <?php foreach ($children as $child): ?>
                            <li>
                                <a class="app-nav-sublink" href="<?= htmlspecialchars($navUrl($child['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= in_array($navRequestPath, $child['matches'], true) ? ' aria-current="page"' : '' ?>>
                                    <?= htmlspecialchars($child['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <div class="app-nav-bottom">
            <?php foreach ($navItems as $item): ?>
                <?php if (empty($item['bottom'])) {
                    continue;
                } ?>
                <a class="app-nav-link" href="<?= htmlspecialchars($navUrl($item['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= in_array($navRequestPath, $item['matches'], true) ? ' aria-current="page"' : '' ?>>
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $item['icon'] ?></svg>
                    <span><?= htmlspecialchars($item['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                </a>
            <?php endforeach; ?>

            <form class="app-nav-logout" method="post" action="<?= htmlspecialchars($navUrl('/logout.php'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <?= Csrf::field() ?>
                <button type="submit" class="app-nav-link app-nav-logout__button">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
                    <span>Log out</span>
                </button>
            </form>
        </div>
    </nav>

    <nav class="app-tabbar" aria-label="Main navigation">
        <?php foreach ($mobileNavItems as $item): ?>
            <?php
            $itemIsCurrent = in_array($navRequestPath, $item['matches'], true)
                || array_filter(
                    $item['children'] ?? [],
                    static fn(array $child): bool => in_array($navRequestPath, $child['matches'], true)
                ) !== [];
            ?>
            <?php if (!empty($item['children'])): ?>
                <details class="app-tab-library">
                    <summary class="app-nav-link<?= $itemIsCurrent ? ' app-nav-link--active' : '' ?>">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $item['icon'] ?></svg>
                        <span><?= htmlspecialchars($item['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                    </summary>
                    <ul class="app-tab-library__menu" aria-label="Library submenu">
                        <li><a class="app-nav-sublink" href="<?= htmlspecialchars($navUrl($item['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Browse library</a></li>
                        <?php foreach ($item['children'] as $child): ?>
                            <li>
                                <a class="app-nav-sublink" href="<?= htmlspecialchars($navUrl($child['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= in_array($navRequestPath, $child['matches'], true) ? ' aria-current="page"' : '' ?>>
                                    <?= htmlspecialchars($child['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php else: ?>
                <a class="app-nav-link" href="<?= htmlspecialchars($navUrl($item['path']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?= $itemIsCurrent ? ' aria-current="page"' : '' ?>>
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $item['icon'] ?></svg>
                    <span><?= htmlspecialchars($item['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
