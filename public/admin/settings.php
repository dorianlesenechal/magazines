<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

// Settings moved to the unified Settings page (public/settings.php), where
// the Administration tab is role-gated. Keep old bookmarks working.
Auth::requireLogin();
header('Location: ../settings.php?tab=admin', true, 302);
exit;