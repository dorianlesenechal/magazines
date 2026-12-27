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

$issueStmt = Db::pdo()->prepare('SELECT 1 FROM issues WHERE id = ? LIMIT 1');
$issueStmt->execute([(int) $issueId]);
if ($issueStmt->fetchColumn() === false) {
    http_response_code(404);
    echo json_encode(['error' => 'Issue not found']);
    exit;
}

$action = (string) ($_POST['action'] ?? '');

try {
    if ($action === 'status') {
        $status = (string) ($_POST['status'] ?? '');
        ReadState::setStatus((int) $user['id'], (int) $issueId, $status);
        echo json_encode(['ok' => true, 'status' => $status]);
        exit;
    }

    if ($action === 'progress') {
        $page = filter_var($_POST['last_page'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($page === false) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid page']);
            exit;
        }

        $status = ReadState::saveLastPage((int) $user['id'], (int) $issueId, (int) $page);
        echo json_encode(['ok' => true, 'status' => $status]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Invalid action']);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
