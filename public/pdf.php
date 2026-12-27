<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/PdfStream.php';

// Only GET is supported.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

// Authenticated users only.
if (!Auth::check()) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Unauthorized';
    exit;
}

// Validate issue id from query string.
$issueId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if ($issueId === false || $issueId === null) {
    http_response_code(404);
    exit;
}

$pdo = Db::pdo();
$stmt = $pdo->prepare(
    'SELECT i.pdf_path, i.issue_number, p.name AS publication_name
       FROM issues i
       JOIN publications p ON p.id = i.publication_id
      WHERE i.id = :id
      LIMIT 1'
);
$stmt->execute([':id' => $issueId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if ($row === false) {
    http_response_code(404);
    exit;
}

$absPath = PdfStream::resolve((string) $row['pdf_path']);
if ($absPath === null) {
    error_log('pdf.php: missing or invalid file for issue ' . $issueId);
    http_response_code(404);
    exit;
}

$downloadName = $row['publication_name'] . '-' . $row['issue_number'];
$rangeHeader = $_SERVER['HTTP_RANGE'] ?? null;

PdfStream::send($absPath, $downloadName, $rangeHeader);
