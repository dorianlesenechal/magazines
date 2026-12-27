<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

Auth::requireLogin();

$issueId = filter_input(INPUT_GET, 'issue', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($issueId === false || $issueId === null) {
    http_response_code(404);
    exit;
}

$stmt = Db::pdo()->prepare('SELECT cover, cover_mime FROM issues WHERE id = ? LIMIT 1');
$stmt->execute([$issueId]);
$cover = $stmt->fetch(PDO::FETCH_ASSOC);

if ($cover === false || !is_string($cover['cover']) || $cover['cover'] === ''
    || !in_array($cover['cover_mime'], ['image/webp', 'image/jpeg'], true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $cover['cover_mime']);
header('Content-Length: ' . strlen($cover['cover']));
echo $cover['cover'];
