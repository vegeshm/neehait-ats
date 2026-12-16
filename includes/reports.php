<?php
/**
 * Reports (v1.8.0): submission funnel by recruiter, client and month, time to submit,
 * time to fill and requirement ageing. Recruiter scope is the same as the lists:
 * users without "All recruiters' records" only ever see their own numbers.
 */
defined('APP_ROOT') or exit;

/** Validated period: [from 'Y-m-d', to 'Y-m-d']. Default = the last 90 days. */
function report_period(array $p): array
{
    $ok = function ($v) {
        $d = DateTime::createFromFormat('!Y-m-d', (string) $v);
        return $d && $d->format('Y-m-d') === $v ? $v : null;
    };
    $to = $ok($p['to'] ?? '') ?? date('Y-m-d');
    $from = $ok($p['from'] ?? '') ?? date('Y-m-d', strtotime($to . ' -89 days'));
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    // At most 5 years at once keeps the queries quick
    if (strtotime($to) - strtotime($from) > 5 * 366 * 86400) {
        $from = date('Y-m-d', strtotime($to . ' -5 years'));
    }
    return [$from, $to];
}

/**
 * One row per submission in the period with the furthest stage it reached.
 * "Interviewed" counts a submission that is or was at Interview, or has an interview recorded;
 * "Selected" counts Selected or Joined (now or in its history), so later rejections do not hide them.
 */
function report_base_sql(int $scope): array
{
    $sql = "SELECT s.id, s.recruiter_id, s.submitted_to_client_id, s.requirement_id, s.submitted_at, s.status,
                   (s.status IN ('Interview','Selected','Joined')
                     OR EXISTS (SELECT 1 FROM submission_history h WHERE h.submission_id = s.id AND h.new_status IN ('Interview','Selected','Joined'))
                     OR EXISTS (SELECT 1 FROM interviews i WHERE i.submission_id = s.id AND i.deleted_at IS NULL)) AS reached_interview,
                   (s.status IN ('Selected','Joined')
                     OR EXISTS (SELECT 1 FROM submission_history h WHERE h.submission_id = s.id AND h.new_status IN ('Selected','Joined'))) AS reached_selected,
                   (s.status = 'Joined'
                     OR EXISTS (SELECT 1 FROM submission_history h WHERE h.submission_id = s.id AND h.new_status = 'Joined')) AS reached_joined,
                   (s.status = 'Rejected') AS is_rejected
            FROM submissions s
            WHERE s.deleted_at IS NULL AND s.submitted_at >= ? AND s.submitted_at < DATE_ADD(?, INTERVAL 1 DAY)";
    return [$scope > 0 ? $sql . ' AND s.recruiter_id = ' . (int) $scope : $sql];
}

/** Funnel totals of a grouped query. */
function report_funnel_cols(): string
{
    return 'COUNT(*) AS submitted, SUM(b.reached_interview) AS interviewed, SUM(b.reached_selected) AS selected,
            SUM(b.reached_joined) AS joined, SUM(b.is_rejected) AS rejected';
}

/** Adds conversion percentages to funnel rows. */
function report_rates(array $rows): array
{
    foreach ($rows as &$r) {
        foreach (['submitted', 'interviewed', 'selected', 'joined', 'rejected'] as $k) {
            $r[$k] = (int) ($r[$k] ?? 0);
        }
        $n = max(1, $r['submitted']);
        $r['interview_rate'] = $r['submitted'] ? round($r['interviewed'] * 100 / $n) : 0;
        $r['selection_rate'] = $r['submitted'] ? round($r['selected'] * 100 / $n) : 0;
        $r['join_rate'] = $r['submitted'] ? round($r['joined'] * 100 / $n) : 0;
    }
    return $rows;
}

function report_data(array $params): array
{
    [$from, $to] = report_period($params);
    $scope = scope_recruiter_id();
    [$base] = report_base_sql($scope);
    $bind = [$from, $to];
    $pdo = db();
    $q = function (string $sql, array $b) use ($pdo) {
        $st = $pdo->prepare($sql);
        $st->execute($b);
        return $st->fetchAll();
    };

    $totals = report_rates($q('SELECT ' . report_funnel_cols() . " FROM ($base) b", $bind))[0];
    // v1.9.42: the same funnel for the previous period of the same length, for the trend chips
    $len = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
    $prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
    $prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($len - 1) . ' days'));
    $prev = report_rates($q('SELECT ' . report_funnel_cols() . " FROM ($base) b", [$prevFrom, $prevTo]))[0];
    $prev['from'] = $prevFrom;
    $prev['to'] = $prevTo;

    $byRecruiter = report_rates($q('SELECT COALESCE(u.full_name, \'Unassigned\') AS name, b.recruiter_id AS id, ' . report_funnel_cols() . ",
                                           COUNT(DISTINCT b.requirement_id) AS requirements
                                    FROM ($base) b LEFT JOIN users u ON u.id = b.recruiter_id
                                    GROUP BY b.recruiter_id, u.full_name ORDER BY submitted DESC, name", $bind));
    $byClient = report_rates($q('SELECT c.name, ' . report_funnel_cols() . ", COUNT(DISTINCT b.requirement_id) AS requirements
                                 FROM ($base) b JOIN clients c ON c.id = b.submitted_to_client_id
                                 GROUP BY c.id, c.name ORDER BY submitted DESC, c.name", $bind));
    $byMonth = report_rates($q("SELECT DATE_FORMAT(b.submitted_at, '%Y-%m') AS month, " . report_funnel_cols() . "
                                FROM ($base) b GROUP BY month ORDER BY month", $bind));
    foreach ($byMonth as &$m) {
        $m['label'] = date('M Y', strtotime($m['month'] . '-01'));
    }
    unset($m);

    // Interviews held in the period (by interview date) and their results
    $ivSql = "SELECT i.status, i.result, COUNT(*) AS n FROM interviews i JOIN submissions s ON s.id = i.submission_id AND s.deleted_at IS NULL
              WHERE i.deleted_at IS NULL AND i.scheduled_at >= ? AND i.scheduled_at < DATE_ADD(?, INTERVAL 1 DAY)" . ($scope > 0 ? ' AND s.recruiter_id = ' . (int) $scope : '') . '
              GROUP BY i.status, i.result';
    $iv = ['total' => 0, 'completed' => 0, 'cancelled' => 0, 'no_show' => 0, 'scheduled' => 0, 'results' => []];
    foreach ($q($ivSql, $bind) as $r) {
        $n = (int) $r['n'];
        $iv['total'] += $n;
        $key = ['Completed' => 'completed', 'Cancelled' => 'cancelled', 'No show' => 'no_show', 'Scheduled' => 'scheduled'][$r['status']] ?? null;
        if ($key) {
            $iv[$key] += $n;
        }
        if ($r['result']) {
            $iv['results'][$r['result']] = ($iv['results'][$r['result']] ?? 0) + $n;
        }
    }

    // Requirements created in the period: time to first submission and time to fill (first Selected / Joined)
    $reqScope = $scope > 0 ? ' AND (r.recruiter_id = ' . (int) $scope . ' OR EXISTS (SELECT 1 FROM requirement_recruiters rr WHERE rr.requirement_id = r.id AND rr.user_id = ' . (int) $scope . '))' : '';
    $subScope = $scope > 0 ? ' AND s.recruiter_id = ' . (int) $scope : '';
    $reqRows = $q("SELECT r.id, r.created_at,
                          (SELECT MIN(s.submitted_at) FROM submissions s WHERE s.requirement_id = r.id AND s.deleted_at IS NULL$subScope) AS first_sub,
                          (SELECT MIN(h.created_at) FROM submission_history h JOIN submissions s ON s.id = h.submission_id
                             WHERE s.requirement_id = r.id AND s.deleted_at IS NULL AND h.new_status IN ('Selected','Joined')$subScope) AS first_fill
                   FROM requirements r WHERE r.deleted_at IS NULL AND r.created_at >= ? AND r.created_at < DATE_ADD(?, INTERVAL 1 DAY)$reqScope", $bind);
    $days = fn($a, $b) => max(0, (strtotime($b) - strtotime($a)) / 86400);
    $toSub = $toFill = [];
    foreach ($reqRows as $r) {
        if ($r['first_sub']) {
            $toSub[] = $days($r['created_at'], $r['first_sub']);
        }
        if ($r['first_fill']) {
            $toFill[] = $days($r['created_at'], $r['first_fill']);
        }
    }
    $avg = fn(array $a) => $a ? round(array_sum($a) / count($a), 1) : null;
    $reqStats = ['created' => count($reqRows), 'with_submission' => count($toSub), 'filled' => count($toFill),
                 'avg_days_to_submit' => $avg($toSub), 'avg_days_to_fill' => $avg($toFill)];

    // Ageing: active requirements (today, not limited to the period), oldest first
    // v1.9.41: up to 1000 rows (was 25); the page shows them 5 per page in a DataTable
    $ageing = $q("SELECT r.id, r.req_code, r.title, c.name AS client_name, r.created_at, DATEDIFF(NOW(), r.created_at) AS age_days,
                         (SELECT COUNT(*) FROM submissions s WHERE s.requirement_id = r.id AND s.deleted_at IS NULL$subScope) AS submissions,
                         (SELECT COUNT(*) FROM submissions s WHERE s.requirement_id = r.id AND s.deleted_at IS NULL AND s.status IN ('Interview','Selected','Joined')$subScope) AS in_interview,
                         (SELECT MAX(s.submitted_at) FROM submissions s WHERE s.requirement_id = r.id AND s.deleted_at IS NULL$subScope) AS last_submission
                  FROM requirements r JOIN clients c ON c.id = r.client_id
                  WHERE r.deleted_at IS NULL AND r.status = 'Active'$reqScope
                  ORDER BY submissions = 0 DESC, r.created_at ASC LIMIT 1000", []);

    return ['from' => $from, 'to' => $to, 'scope' => $scope, 'totals' => $totals, 'prev' => $prev, 'days' => $len, 'recruiters' => $byRecruiter, 'clients' => $byClient,
            'months' => $byMonth, 'interviews' => $iv, 'requirements' => $reqStats, 'ageing' => $ageing];
}

/** CSV sections for Export. Returns [file label, headers, rows]. */
function report_csv(array $data, string $section): array
{
    $funnel = fn(array $rows, string $first, string $key) => array_map(fn($r) => [$r[$key], $r['submitted'], $r['interviewed'], $r['selected'], $r['joined'], $r['rejected'],
        $r['interview_rate'] . '%', $r['selection_rate'] . '%', $r['join_rate'] . '%'], $rows);
    $head = fn(string $first) => [$first, 'Submitted', 'Interviewed', 'Selected', 'Joined', 'Rejected', 'Interview %', 'Selection %', 'Join %'];
    return match ($section) {
        'clients' => ['clients', $head('Client'), $funnel($data['clients'], 'Client', 'name')],
        'months'  => ['months', $head('Month'), $funnel($data['months'], 'Month', 'label')],
        'ageing'  => ['open_requirements', ['Requirement', 'Job Title', 'Client', 'Created', 'Age (days)', 'Submissions', 'At interview or later', 'Last submission'],
                      array_map(fn($r) => [$r['req_code'], $r['title'], $r['client_name'], $r['created_at'], $r['age_days'], $r['submissions'], $r['in_interview'], $r['last_submission']], $data['ageing'])],
        default   => ['recruiters', $head('Recruiter'), $funnel($data['recruiters'], 'Recruiter', 'name')],
    };
}
