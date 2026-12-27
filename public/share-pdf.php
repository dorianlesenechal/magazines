<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/PdfStream.php';

header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

$token = $_GET['token'] ?? null;
if (!is_string($token)) {
    http_response_code(404);
    exit;
}

$issue = IssueShares::findActiveByToken($token);
if ($issue === null) {
    http_response_code(404);
    exit;
}

$path = PdfStream::resolve((string) $issue['pdf_path']);
if ($path === null) {
    error_log('share-pdf.php: missing or invalid file for issue ' . (int) $issue['id']);
    http_response_code(404);
    exit;
}

PdfStream::send(
    $path,
    (string) $issue['publication_name'] . '-' . (string) $issue['issue_number'],
    $_SERVER['HTTP_RANGE'] ?? null
);
