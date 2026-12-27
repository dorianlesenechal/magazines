<?php
declare(strict_types=1);

// Included by the front controller only. Refuse direct web access.
if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

$user = Auth::requireLogin();
$uid = (int) $user['id'];
$pdo = Db::pdo();

// Issues the user has interacted with, most recently updated first.
$stmt = $pdo->prepare(
    'SELECT i.id, i.issue_number, i.issue_date, i.title, i.is_special,
            p.name AS publication_name,
            (i.cover_mime IS NOT NULL) AS has_cover,
            s.status, s.last_page, s.updated_at
     FROM user_issue_state s
     JOIN issues i ON i.id = s.issue_id
     JOIN publications p ON p.id = i.publication_id
     WHERE s.user_id = :uid
     ORDER BY s.updated_at DESC, i.id DESC
     LIMIT 50'
);
$stmt->execute(['uid' => $uid]);

$issues = array_map('decorate_issue', $stmt->fetchAll());

// Resume target: the most recent in_progress issue across all history.
$stmt = $pdo->prepare(
    'SELECT i.id, s.last_page
     FROM user_issue_state s
     JOIN issues i ON i.id = s.issue_id
     WHERE s.user_id = :uid AND s.status = \'in_progress\'
     ORDER BY s.updated_at DESC, i.id DESC
     LIMIT 1'
);
$stmt->execute(['uid' => $uid]);
$row = $stmt->fetch();

$resumeUrl = null;
if ($row !== false) {
    $page = max(1, (int) $row['last_page']);
    $resumeUrl = app_url('/read?issue=' . (int) $row['id'] . '&page=' . $page);
}

return View::render('recent', [
    'title'     => 'Recent',
    'issues'    => $issues,
    'resumeUrl' => $resumeUrl,
]);
