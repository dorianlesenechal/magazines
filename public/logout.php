<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Settings.php';
require_once __DIR__ . '/../src/Csrf.php';
require_once __DIR__ . '/../src/Auth.php';

Auth::startSession();

// Logout is POST-only with CSRF protection, so a third-party page cannot log users out.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (!Csrf::validate()) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Invalid request.';
    exit;
}

Auth::logout();

header('Location: login.php');
exit;
