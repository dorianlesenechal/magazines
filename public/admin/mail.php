<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

Auth::requireRole('admin');

// Mail settings moved to the Settings page; keep the old address working.
header('Location: settings.php');
exit;
