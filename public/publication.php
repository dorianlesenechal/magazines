<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

$user = Auth::requireLogin();
$publicationId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if ($publicationId === false || $publicationId === null) {
    http_response_code(404);
    return View::render('error', [
        'code' => 404,
        'message' => 'Publication not found.',
        'title' => '404',
    ]);
}

$publication = Publications::get((int) $publicationId);
if ($publication === null) {
    http_response_code(404);
    return View::render('error', [
        'code' => 404,
        'message' => 'Publication not found.',
        'title' => '404',
    ]);
}

$stmt = Db::pdo()->prepare(
    'SELECT i.id, i.publication_id, i.issue_number, i.issue_date, i.title, i.is_special,
            p.name AS publication_name, p.periodicity,
            (i.cover_mime IS NOT NULL) AS has_cover,
            COALESCE(s.status, \'unread\') AS status
       FROM issues i
       JOIN publications p ON p.id = i.publication_id
       LEFT JOIN user_issue_state s ON s.issue_id = i.id AND s.user_id = :uid
      WHERE i.publication_id = :publication_id
      ORDER BY i.issue_date DESC, i.id DESC'
);
$stmt->execute([
    'uid' => (int) $user['id'],
    'publication_id' => (int) $publicationId,
]);
$issues = array_map('decorate_issue', $stmt->fetchAll());

return View::render('publication', [
    'title' => (string) $publication['name'],
    'publication' => $publication,
    'logo' => Publications::logo((int) $publicationId),
    'issues' => $issues,
    'isAdmin' => (string) ($user['role'] ?? '') === Auth::ROLE_ADMIN,
]);
