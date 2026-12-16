<?php
/** Activity log listing and CSV export. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$action = (string) ($_GET['action'] ?? 'list');

// v1.9.38: delete one or many activity log entries (Administrator role only, checked here on the server).
// The deletion itself is written to the activity log afterwards, so there is always a record of who removed entries.
if (($_POST['action'] ?? '') === 'delete') {
    $user = require_ajax_post();
    if (!is_admin($user)) {
        log_activity('activity_logs', 'denied', 'Tried to delete activity log entries without the Administrator role');
        json_error('Only an administrator can delete activity log entries.', 403);
    }
    $ids = log_delete_ids();
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("DELETE FROM activity_logs WHERE id IN ($ph)");
    $st->execute($ids);
    $n = $st->rowCount();
    log_activity('activity_logs', 'delete', 'Deleted ' . $n . ' activity log ' . ($n === 1 ? 'entry' : 'entries') . ($n <= 20 ? ' (#' . implode(', #', $ids) . ')' : ''));
    json_ok(['deleted' => $n], $n === 1 ? 'Activity log entry deleted.' : $n . ' activity log entries deleted.');
}
require_perm('activity_logs', $action === 'export' ? 'export' : 'view');

$where = ['1=1'];
$bind = [];
if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') {
    $where[] = '(a.description LIKE ? OR a.record_id = ?)';
    $bind[] = '%' . addcslashes($q, '%_\\') . '%';
    $bind[] = $q;
}
if ($uid = input_int('user_id', $_GET)) {
    $where[] = 'a.user_id = ?';
    $bind[] = $uid;
}
if (($m = (string) ($_GET['module'] ?? '')) !== '' && (isset(app_modules()[$m]) || in_array($m, ['profile', 'auth'], true))) {
    $where[] = 'a.module = ?';
    $bind[] = $m;
}
if (($act = (string) ($_GET['act'] ?? '')) !== '' && preg_match('/^[a-z_]{2,30}$/', $act)) {
    $where[] = 'a.action = ?';
    $bind[] = $act;
}
foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
    $v = (string) ($_GET[$k] ?? '');
    if ($v !== '' && DateTime::createFromFormat('!Y-m-d', $v)) {
        $where[] = "DATE(a.created_at) $op ?";
        $bind[] = $v;
    }
}
$from = 'FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE ' . implode(' AND ', $where);
$sorts = ['created' => 'a.id', 'user' => 'u.full_name', 'module' => 'a.module', 'action' => 'a.action'];
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'created';
$dir = ($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
$select = "SELECT a.id, a.created_at, u.full_name AS user_name, a.module, a.action, a.record_id, a.description, a.ip $from ORDER BY {$sorts[$sort]} $dir, a.id DESC";

if ($action === 'export') {
    $st = db()->prepare($select . ' LIMIT 50000');
    $st->execute($bind);
    log_activity('activity_logs', 'export', 'Exported activity log');
    send_csv('Neeha_ATS_activity_' . date('Ymd_His') . '.csv', ['ID', 'Date', 'User', 'Module', 'Action', 'Record', 'Description', 'IP'],
        (function () use ($st) { foreach ($st as $r) yield array_values($r); })());
}

$st = db()->prepare("SELECT COUNT(*) $from");
$st->execute($bind);
$total = (int) $st->fetchColumn();
$per = in_array((int) ($_GET['per_page'] ?? 0), [10, 25, 50, 100], true) ? (int) $_GET['per_page'] : 25;
$pages = max(1, (int) ceil($total / $per));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$st = db()->prepare($select . " LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($bind);
json_ok(['rows' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $per, 'sort' => $sort, 'dir' => strtolower($dir)]);
