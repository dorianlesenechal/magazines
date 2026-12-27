<?php
declare(strict_types=1);

// Included by the front controller only. Refuse direct web access.
if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

$user = Auth::requireLogin();
$uid = (int) $user['id'];

// Query-string filters. Invalid values are ignored.
$flag = static function (string $key): ?int {
    $value = $_GET[$key] ?? null;

    return is_string($value) && in_array($value, ['0', '1'], true) ? (int) $value : null;
};

$publicationId = filter_var($_GET['publication'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]) ?: null;

$status = $_GET['status'] ?? '';
if (!is_string($status) || !array_key_exists($status, ISSUE_STATUS_LABELS)) {
    $status = '';
}

$subscriber = $flag('subscriber');
$outOfPrint = $flag('out_of_print');
$view = $_GET['view'] ?? 'grid';
if (!is_string($view) || !in_array($view, ['grid', 'list'], true)) {
    $view = 'grid';
}

$where = [];
$params = ['uid' => $uid];

if ($publicationId !== null) {
    $where[] = 'i.publication_id = :pub';
    $params['pub'] = $publicationId;
}
if ($status !== '') {
    $where[] = 'COALESCE(s.status, \'unread\') = :status';
    $params['status'] = $status;
}
if ($subscriber !== null) {
    $where[] = 'p.is_subscriber = :subscriber';
    $params['subscriber'] = $subscriber;
}
if ($outOfPrint !== null) {
    $where[] = 'p.is_out_of_print = :out_of_print';
    $params['out_of_print'] = $outOfPrint;
}

$sql = 'SELECT i.id, i.publication_id, i.issue_number, i.issue_date, i.title, i.is_special,
               p.name AS publication_name, p.periodicity,
               (i.cover_mime IS NOT NULL) AS has_cover,
               COALESCE(s.status, \'unread\') AS status
        FROM issues i
        JOIN publications p ON p.id = i.publication_id
        LEFT JOIN user_issue_state s ON s.issue_id = i.id AND s.user_id = :uid'
    . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY i.issue_date DESC, i.id DESC
        LIMIT 200';

$stmt = Db::pdo()->prepare($sql);
$stmt->execute($params);

$issues = array_map('decorate_issue', $stmt->fetchAll());

return View::render('library', [
    'title'        => 'Library',
    'issues'       => $issues,
    'publications' => Publications::list(),
    'statuses'     => ISSUE_STATUS_LABELS,
    'view'         => $view,
    'filters'      => [
        'publication'  => $publicationId,
        'status'       => $status,
        'subscriber'   => $subscriber,
        'out_of_print' => $outOfPrint,
    ],
]);
