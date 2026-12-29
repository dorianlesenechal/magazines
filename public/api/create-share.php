<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$user = Auth::user();
if ($user === null) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$submitted = $_POST['csrf_token'] ?? $_POST['_csrf'] ?? null;
if (!Csrf::verify(is_string($submitted) ? $submitted : null)) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit;
}

$issueId = filter_var($_POST['issue_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($issueId === false) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid issue']);
    exit;
}

$duration = (string) ($_POST['duration'] ?? '1_month');

try {
    $url = IssueShares::create((int) $user['id'], (int) $issueId, $duration);
    echo json_encode(['ok' => true, 'url' => $url]);
} catch (IssueShareException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Share creation failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not create the share link.']);
}