<?php
/**
 * Email log listing / CSV export.
 *   GET action=list|export, filters: q, status, event, from, to
 *   POST action=delete, ids=1,2,3   (v1.9.38: administrators only, CSRF required)
 * Administrators and users who see all records get every email; everyone else
 * sees only emails sent to them or triggered by them. Raw SMTP errors are shown
 * to administrators only.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$action = (string) ($_GET['action'] ?? 'list');

// v1.9.38: delete one or many email log entries (Administrator role only, checked here on the server)
if (($_POST['action'] ?? '') === 'delete') {
    $user = require_ajax_post();
    if (!is_admin($user)) {
        log_activity('settings', 'denied', 'Tried to delete email log entries without the Administrator role');
        json_error('Only an administrator can delete email log entries.', 403);
    }
    $ids = log_delete_ids();
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("DELETE FROM email_logs WHERE id IN ($ph)");
    $st->execute($ids);
    $n = $st->rowCount();
    log_activity('settings', 'delete', 'Deleted ' . $n . ' email log ' . ($n === 1 ? 'entry' : 'entries') . ($n <= 20 ? ' (#' . implode(', #', $ids) . ')' : ''), count($ids) === 1 ? $ids[0] : null);
    json_ok(['deleted' => $n], $n === 1 ? 'Email log entry deleted.' : $n . ' email log entries deleted.');
}

const EMAIL_STATUS_LABELS = ['sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'Not sent', 'logged' => 'Not sent (log mode)'];
const EMAIL_EVENT_LABELS = ['new' => 'New requirement', 'updated' => 'Requirement updated', 'reassigned' => 'Requirement assigned',
                            'password_reset' => 'Password reset', 'test' => 'Test email',
                            'interview_scheduled' => 'Interview scheduled', 'interview_rescheduled' => 'Interview rescheduled',
                            'interview_cancelled' => 'Interview cancelled', 'interview_reminder' => 'Interview reminder',
                            'client_submission' => 'Profile sent to client', 'new_candidate' => 'New candidate added'];

$seeAll = is_admin() || sees_all();
$where = ['1=1'];
$bind = [];
if (!$seeAll) {
    $where[] = '(l.recipient_user_id = ? OR l.triggered_by = ?)';
    array_push($bind, (int) $user['id'], (int) $user['id']);
}
if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(l.recipient_name LIKE ? OR l.recipient_email LIKE ? OR l.subject LIKE ? OR r.req_code LIKE ? OR r.title LIKE ?)';
    array_push($bind, $like, $like, $like, $like, $like);
}
if (($ev = (string) ($_GET['event'] ?? '')) !== '' && isset(EMAIL_EVENT_LABELS[$ev])) {
    $where[] = 'l.event = ?';
    $bind[] = $ev;
}
foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
    $v = (string) ($_GET[$k] ?? '');
    if ($v !== '' && DateTime::createFromFormat('!Y-m-d', $v)) {
        $where[] = "DATE(l.created_at) $op ?";
        $bind[] = $v;
    }
}
$base = 'FROM email_logs l LEFT JOIN requirements r ON r.id = l.record_id AND l.module = \'requirements\'
         LEFT JOIN users t ON t.id = l.triggered_by WHERE ' . implode(' AND ', $where);

// Counts per status for the summary cards (all filters except status)
$st = db()->prepare("SELECT l.status, COUNT(*) AS n $base GROUP BY l.status");
$st->execute($bind);
$counts = array_fill_keys(array_keys(EMAIL_STATUS_LABELS), 0);
foreach ($st as $c) {
    $counts[$c['status']] = (int) $c['n'];
}

$status = (string) ($_GET['status'] ?? '');
if ($status === 'not_sent') {
    $base .= " AND l.status IN ('skipped','logged')";
} elseif (isset(EMAIL_STATUS_LABELS[$status])) {
    $base .= ' AND l.status = ?';
    $bind[] = $status;
}

$sorts = ['created' => 'l.id', 'status' => 'l.status', 'recipient' => 'l.recipient_name', 'requirement' => 'r.req_code', 'event' => 'l.event'];
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'created';
$dir = ($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
$select = "SELECT l.id, l.created_at, l.event, l.module, l.record_id, r.req_code, r.title AS req_title, l.recipient_name, l.recipient_email,
                  l.subject, l.mail_mode, l.status, l.error_message, t.full_name AS triggered_by_name
           $base ORDER BY {$sorts[$sort]} $dir, l.id DESC";

/** Status text + reason a user may see. */
$present = function (array $r): array {
    $r['status_label'] = EMAIL_STATUS_LABELS[$r['status']] ?? $r['status'];
    $r['event_label'] = EMAIL_EVENT_LABELS[$r['event']] ?? $r['event'];
    $r['reason'] = match ($r['status']) {
        'sent'    => 'Accepted by the mail server',
        'logged'  => 'Mail mode is "Log": written to logs/mail.log, not emailed',
        'skipped' => (string) ($r['error_message'] ?: 'Not sent'),
        default   => is_admin() ? (string) ($r['error_message'] ?: 'Unknown error') : 'Delivery failed. Ask an administrator to check the email settings.',
    };
    unset($r['error_message']);
    return $r;
};

if ($action === 'export') {
    if (!$seeAll) {
        json_error('Only administrators can export the email log.', 403);
    }
    $st = db()->prepare($select . ' LIMIT 50000');
    $st->execute($bind);
    log_activity('settings', 'export', 'Exported email log');
    send_csv('Neeha_ATS_email_log_' . date('Ymd_His') . '.csv',
        ['Date', 'Event', 'Requirement', 'Job Title', 'Recipient', 'Recipient Email', 'Subject', 'Mode', 'Status', 'Reason', 'Triggered By'],
        (function () use ($st, $present) {
            foreach ($st as $r) {
                $r = $present($r);
                yield [$r['created_at'], $r['event_label'], $r['req_code'], $r['req_title'], $r['recipient_name'], $r['recipient_email'],
                       $r['subject'], $r['mail_mode'], $r['status_label'], $r['reason'], $r['triggered_by_name']];
            }
        })());
}

$st = db()->prepare("SELECT COUNT(*) $base");
$st->execute($bind);
$total = (int) $st->fetchColumn();
$per = in_array((int) ($_GET['per_page'] ?? 0), [10, 25, 50, 100], true) ? (int) $_GET['per_page'] : 25;
$pages = max(1, (int) ceil($total / $per));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$st = db()->prepare($select . " LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($bind);
json_ok(['rows' => array_map($present, $st->fetchAll()), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $per,
         'sort' => $sort, 'dir' => strtolower($dir), 'counts' => $counts, 'mode' => mail_mode()]);
