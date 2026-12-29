<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

// Issue upload moved to the unified Settings page (public/settings.php),
// where the Upload tab is admin-gated. Keep old bookmarks working.
Auth::requireLogin();
header('Location: ../settings.php?tab=upload', true, 302);
exit;
