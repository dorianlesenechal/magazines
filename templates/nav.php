<?php

declare(strict_types=1);

/**
 * Navigation partial: desktop sidebar (min-width 900px) and mobile bottom tab bar.
 *
 * Variables read from the including template (all optional except as noted):
 *   $appName     string  Brand text in the sidebar. Default 'Reader'.
 *   $basePath    string  Path prefix without trailing slash, e.g. '' or '/reader'.
 *   $currentPage string  Key of the active item, e.g. 'library'.
 *   $currentUser array   Logged-in user row; 'role' decides admin-only items.
 *   $csrfToken   string  CSRF token for the logout form (required for logout).
 */

if (!function_exists('nav_e')) {
    /** Escape a value for safe HTML output. */
    function nav_e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('nav_icon')) {
    /**
     * Return an inline SVG from public/assets/icons/ with the class "icon".
     * Icon files are trusted static assets; the name is validated first.
     */
    function nav_icon(string $name): string
    {
        static $cache = [];

        if (!preg_match('/^[a-z][a-z-]*$/', $name)) {
            return '';
        }

        if (!array_key_exists($name, $cache)) {
            $file = dirname(__DIR__) . '/public/assets/icons/' . $name . '.svg';
            $svg = is_file($file) ? file_get_contents($file) : false;

            if ($svg === false) {
                $cache[$name] = '';
            } else {
                $inline = preg_replace('/<svg\s/', '<svg class="icon" ', $svg, 1);
                $cache[$name] = trim($inline ?? '');
            }
        }

        return $cache[$name];
    }
}

$navCurrent = (string) ($currentPage ?? '');
$navBase    = rtrim((string) ($basePath ?? ''), '/');
$navName    = (string) ($appName ?? 'Reader');
$navIsAdmin = (($currentUser['role'] ?? '') === 'admin');

/** Escaped link target with the base path prefixed. */
$navHref = static fn (string $path): string => nav_e($navBase . $path);

/*
 * Navigation model.
 * 'tab'   => shown in the mobile tab bar (keep at five entries or fewer).
 * 'admin' => visible to the admin role only.
 */
$navItems = [
    ['key' => 'home',     'label' => 'Home',     'href' => '/',            'icon' => 'home',     'tab' => true,  'admin' => false],
    ['key' => 'library',  'label' => 'Library',  'href' => '/library',     'icon' => 'library',  'tab' => true,  'admin' => false],
    ['key' => 'continue', 'label' => 'Continue', 'href' => '/continue',    'icon' => 'play',     'tab' => true,  'admin' => false],
    ['key' => 'history',  'label' => 'History',  'href' => '/history',     'icon' => 'clock',    'tab' => false, 'admin' => false],
    ['key' => 'upload',   'label' => 'Upload',   'href' => '/upload',      'icon' => 'upload',   'tab' => true,  'admin' => true],
    ['key' => 'users',    'label' => 'Users',    'href' => '/admin/users', 'icon' => 'users',    'tab' => false, 'admin' => true],
    ['key' => 'mail',     'label' => 'Mail',     'href' => '/admin/mail',  'icon' => 'mail',     'tab' => false, 'admin' => true],
    ['key' => 'settings', 'label' => 'Settings', 'href' => '/settings',    'icon' => 'settings', 'tab' => true,  'admin' => false],
];

$navSidebarItems = array_values(array_filter(
    $navItems,
    static fn (array $item): bool => !$item['admin'] || $navIsAdmin
));

$navTabItems = array_values(array_filter(
    $navItems,
    static fn (array $item): bool => $item['tab'] && (!$item['admin'] || $navIsAdmin)
));
?>
<aside class="sidebar" aria-label="Sidebar">
    <div class="sidebar__brand">
        <span class="sidebar__mark"><?= nav_icon('book') ?></span>
        <span class="sidebar__title"><?= nav_e($navName) ?></span>
    </div>

    <nav aria-label="Main">
        <ul class="sidebar__list">
            <?php foreach ($navSidebarItems as $item): ?>
                <?php $isActive = ($item['key'] === $navCurrent); ?>
                <li>
                    <a class="nav-link" href="<?= $navHref($item['href']) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                        <?= nav_icon($item['icon']) ?>
                        <span><?= nav_e($item['label']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>

    <div class="sidebar__footer">
        <button type="button" class="theme-switch" role="switch" aria-checked="false" data-theme-toggle>
            <span>Dark mode</span>
            <span class="theme-switch__track" aria-hidden="true">
                <span class="theme-switch__thumb"></span>
            </span>
        </button>

        <form method="post" action="<?= $navHref('/logout') ?>">
            <input type="hidden" name="_csrf" value="<?= nav_e((string) ($csrfToken ?? '')) ?>">
            <button type="submit" class="nav-link">
                <?= nav_icon('logout') ?>
                <span>Log out</span>
            </button>
        </form>
    </div>
</aside>

<nav class="tabbar" aria-label="Primary">
    <ul class="tabbar__list">
        <?php foreach ($navTabItems as $item): ?>
            <?php $isActive = ($item['key'] === $navCurrent); ?>
            <li class="tabbar__item">
                <a class="tabbar__link" href="<?= $navHref($item['href']) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                    <?= nav_icon($item['icon']) ?>
                    <span class="tabbar__label"><?= nav_e($item['label']) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>
