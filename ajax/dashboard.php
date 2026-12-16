<?php
/** Dashboard statistics (cards, charts, recent activity). Scoped like the lists. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_login();
require_perm('dashboard', 'view');

$scope = scope_recruiter_id();
$own = fn(string $alias) => $scope <= 0 ? '' : ($alias === 'r'
    ? ' AND (r.recruiter_id = ' . (int) $scope . ' OR EXISTS (SELECT 1 FROM requirement_recruiters rr WHERE rr.requirement_id = r.id AND rr.user_id = ' . (int) $scope . '))'
    : " AND $alias.recruiter_id = " . (int) $scope);
$count = fn(string $sql) => (int) db()->query($sql)->fetchColumn();

$stats = [
    'active_requirements' => can('requirements') ? $count("SELECT COUNT(*) FROM requirements r WHERE r.deleted_at IS NULL AND r.status = 'Active'" . $own('r')) : null,
    'candidates'          => can('candidates') ? $count('SELECT COUNT(*) FROM candidates c WHERE c.deleted_at IS NULL' . $own('c')) : null,
    'submissions'         => can('submissions') ? $count('SELECT COUNT(*) FROM submissions s WHERE s.deleted_at IS NULL' . $own('s')) : null,
    'interview_selected'  => can('submissions') ? $count("SELECT COUNT(*) FROM submissions s WHERE s.deleted_at IS NULL AND s.status IN ('Interview','Selected')" . $own('s')) : null,
];

// v1.9.39: trend for each count card - weekly counts for the last 8 weeks (sparkline)
// and the last 30 days compared with the 30 days before (the up/down % on the card)
$trend = function (string $from, string $col, string $where) {
    $row = db()->query("SELECT SUM($col >= CURDATE() - INTERVAL 29 DAY) AS cur,
                               SUM($col >= CURDATE() - INTERVAL 59 DAY AND $col < CURDATE() - INTERVAL 29 DAY) AS prev
                        FROM $from WHERE $col >= CURDATE() - INTERVAL 59 DAY AND $where")->fetch();
    $wk = db()->query("SELECT FLOOR(DATEDIFF(CURDATE(), $col) / 7) AS w, COUNT(*) AS n
                       FROM $from WHERE $col >= CURDATE() - INTERVAL 55 DAY AND $where GROUP BY w")->fetchAll(PDO::FETCH_KEY_PAIR);
    $series = [];
    for ($w = 7; $w >= 0; $w--) {
        $series[] = (int) ($wk[$w] ?? 0);
    }
    return ['cur' => (int) ($row['cur'] ?? 0), 'prev' => (int) ($row['prev'] ?? 0), 'series' => $series];
};
$trends = [];
if (can('requirements')) {
    $trends['active_requirements'] = $trend('requirements r', 'r.created_at', 'r.deleted_at IS NULL' . $own('r'));
}
if (can('candidates')) {
    $trends['candidates'] = $trend('candidates c', 'c.created_at', 'c.deleted_at IS NULL' . $own('c'));
}
if (can('submissions')) {
    $trends['submissions'] = $trend('submissions s', 's.submitted_at', 's.deleted_at IS NULL' . $own('s'));
    $trends['interview_selected'] = $trend('submission_history h JOIN submissions s ON s.id = h.submission_id', 'h.created_at',
        "s.deleted_at IS NULL AND h.new_status IN ('Interview','Selected')" . $own('s'));
}

$pipeline = [];
$monthly = [];
if (can('submissions')) {
    $rows = db()->query('SELECT s.status, COUNT(*) AS n FROM submissions s WHERE s.deleted_at IS NULL' . $own('s') . ' GROUP BY s.status')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (SUBMISSION_STATUSES as $st) {
        $pipeline[] = ['status' => $st, 'count' => (int) ($rows[$st] ?? 0)];
    }
    $rows = db()->query("SELECT DATE_FORMAT(s.submitted_at, '%Y-%m') AS m, COUNT(*) AS n FROM submissions s
                         WHERE s.deleted_at IS NULL AND s.submitted_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)" . $own('s') . ' GROUP BY m')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    for ($i = 5; $i >= 0; $i--) {
        $m = date('Y-m', strtotime(date('Y-m-01') . " -$i month"));
        $monthly[] = ['month' => date('M Y', strtotime($m . '-01')), 'count' => (int) ($rows[$m] ?? 0)];
    }
}

// Follow-ups due in the next 7 days (or overdue)
$followups = [];
if (can('submissions')) {
    $followups = db()->query("SELECT s.id, s.sub_code, s.followup_date, s.status, c.id AS candidate_id, c.full_name AS candidate_name, c.phone AS candidate_phone, c.email AS candidate_email,
                                     r.req_code, r.title AS requirement_title
                              FROM submissions s JOIN candidates c ON c.id = s.candidate_id JOIN requirements r ON r.id = s.requirement_id
                              WHERE s.deleted_at IS NULL AND s.followup_date IS NOT NULL AND s.followup_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                                AND s.status NOT IN ('Rejected','Joined')" . $own('s') . ' ORDER BY s.followup_date LIMIT 8')->fetchAll();
}

// v1.7: upcoming interviews, interviews waiting for feedback, candidates nobody has contacted lately
$interviews = $awaiting = [];
$toContact = ['total' => 0, 'rows' => [], 'days' => setting_int('followup_stale_days', 5)];
if (v17_ready()) {
    interview_send_due_reminders(); // reminder emails (at most every 10 minutes; also works without a cron job)
    if (can('submissions')) {
        $interviews = interviews_upcoming(7, 10);
        $awaiting = interviews_awaiting_feedback(5);
    }
    if (can('candidates')) {
        $toContact = candidates_to_contact($toContact['days'], 8) + ['days' => $toContact['days']];
    }
}

// Recent activity: everyone's for users who can see all records, otherwise your own
$sql = "SELECT a.module, a.action, a.description, a.created_at, u.full_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id
        WHERE a.action <> 'denied' AND a.module IN ('requirements','candidates','submissions','clients')";
$bind = [];
if (!sees_all() || $scope > 0) {
    $sql .= ' AND a.user_id = ?';
    $bind[] = $scope > 0 ? $scope : current_user()['id'];
}
$st = db()->prepare($sql . ' ORDER BY a.id DESC LIMIT 8');
$st->execute($bind);

json_ok(['stats' => $stats, 'trends' => $trends, 'pipeline' => $pipeline, 'monthly' => $monthly, 'followups' => $followups, 'activity' => $st->fetchAll(),
         'interviews' => $interviews, 'awaiting_feedback' => $awaiting, 'to_contact' => $toContact]);
