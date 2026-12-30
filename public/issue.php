<?php
declare(strict_types=1);

// Included by the front controller only. Refuse direct web access.
if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

$user = Auth::requireLogin();

$issueId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if ($issueId === false || $issueId === null) {
    http_response_code(404);
    return View::render('error', [
        'code' => 404,
        'message' => 'Issue not found.',
        'title' => '404',
    ]);
}

// Fetch the issue joined with its publication.
$stmt = Db::pdo()->prepare(
    'SELECT i.id, i.publication_id, i.issue_number, i.issue_date, i.title, i.is_special,
            i.page_count, (i.cover_mime IS NOT NULL) AS has_cover,
            p.name AS publication_name, p.periodicity,
            p.is_subscriber, p.is_out_of_print, p.website,
            COALESCE(s.status, \'unread\') AS status,
            COALESCE(s.last_page, 1) AS last_page
     FROM issues i
     JOIN publications p ON p.id = i.publication_id
     LEFT JOIN user_issue_state s ON s.issue_id = i.id AND s.user_id = :uid
     WHERE i.id = :id
     LIMIT 1'
);
$stmt->execute([
    'uid' => (int) $user['id'],
    'id' => (int) $issueId,
]);
$issue = $stmt->fetch(PDO::FETCH_ASSOC);

if ($issue === false) {
    http_response_code(404);
    return View::render('error', [
        'code' => 404,
        'message' => 'Issue not found.',
        'title' => '404',
    ]);
}

$issue = decorate_issue($issue);

// Fetch the publication logo for display.
$logo = Publications::logo((int) $issue['publication_id']);

// Format the date label at the publication's natural granularity — the
// same split dateLabel() uses site-wide, in the detail page's fuller
// style: day-level (29 December 2026) for daily, weekly and irregular
// issues, whose dates are entered to the day; month-level (December
// 2026) for monthly and quarterly; year-level (2026) for yearly. Monthly
// dates are stored padded to the 1st (normaliseDate), so showing the day
// there would invent one.
$dateFormat = match ((string) $issue['periodicity']) {
    'monthly', 'quarterly' => 'F Y',
    'yearly' => 'Y',
    default => 'j M Y',
};
$dateFull = (new DateTimeImmutable((string) $issue['issue_date']))->format($dateFormat);

return View::render('issue', [
    'title' => ($issue['title'] ?: $issue['issue_number']) . ' · ' . $issue['publication_name'],
    'issue' => $issue,
    'logo' => $logo,
    'dateFull' => $dateFull,
    'isAdmin' => (string) ($user['role'] ?? '') === Auth::ROLE_ADMIN,
]);