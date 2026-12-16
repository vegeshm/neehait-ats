<?php
/**
 * v1.9.7 Activity Report: what each user did in one day, week or month.
 *   - Counts are taken from the records themselves (who created them, who changed a status, who logged a call),
 *     so nothing has to be filled in by hand.
 *   - Users without "All recruiters' records" see only their own row; HR Director / Manager / Admin accounts
 *     see every user and can filter by role or user.
 */
defined('APP_ROOT') or exit;

const ACTIVITY_PERIODS = ['daily', 'weekly', 'monthly'];

/**
 * Metric key => [column title, short hint]. Order = column order on the page and in the CSV.
 * Commercial values (rates, margins) are never part of this report.
 */
function activity_metrics(): array
{
    return [
        'requirements'   => ['Requirements created', 'Client requirements added'],
        'profiles'       => ['CDB profiles', 'New people added to the Candidate Database'],
        'candidates'     => ['Candidates mapped', 'Tracker entries added (Add Candidate or Add to Requirement)'],
        'contacts'       => ['Calls / messages', 'Calls, WhatsApp, emails and notes logged with candidates'],
        'submissions'    => ['Submissions', 'Profiles submitted to clients'],
        'client_emails'  => ['Profiles emailed', 'Profiles emailed to clients from the ATS'],
        'interviews'     => ['Interviews scheduled', 'Interviews scheduled'],
        'selected'       => ['Selected', 'Submissions moved to Selected'],
        'rejected'       => ['Rejected', 'Submissions moved to Rejected'],
        'joined'         => ['Joined', 'Submissions moved to Joined'],
        'followups_due'  => ['Follow-ups due', 'Open submissions with the next follow-up date in the period'],
        'followups_late' => ['Follow-ups overdue', 'Of those, follow-up date passed and status not updated since'],
        'logins'         => ['Days signed in', 'Days with at least one successful sign-in'],
    ];
}

/** [mode, from, to, label, prev anchor, next anchor] for an anchor date. Weeks run Monday to Sunday. */
function activity_period(string $mode, string $date): array
{
    $mode = in_array($mode, ACTIVITY_PERIODS, true) ? $mode : 'daily';
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        $d = new DateTime('today');
    }
    switch ($mode) {
        case 'weekly':
            $from = (clone $d)->modify('monday this week');
            $to = (clone $from)->modify('+6 days');
            $label = 'Week ' . $from->format('d M') . ' – ' . $to->format('d M Y');
            $prev = (clone $from)->modify('-7 days');
            $next = (clone $from)->modify('+7 days');
            break;
        case 'monthly':
            $from = (clone $d)->modify('first day of this month');
            $to = (clone $d)->modify('last day of this month');
            $label = $from->format('F Y');
            $prev = (clone $from)->modify('-1 month');
            $next = (clone $from)->modify('+1 month');
            break;
        default:
            $from = $to = $d;
            $label = $d->format('l, d M Y');
            $prev = (clone $d)->modify('-1 day');
            $next = (clone $d)->modify('+1 day');
    }
    return [$mode, $from->format('Y-m-d'), $to->format('Y-m-d'), $label, $prev->format('Y-m-d'), $next->format('Y-m-d')];
}

/** Users that may appear: everyone for HR Director accounts (optionally one role / one user), else only yourself. */
function activity_users(string $role, int $userId): array
{
    if (!sees_all()) {
        $u = current_user();
        $st = db()->prepare('SELECT u.id, u.full_name, u.status, r.slug AS role_slug, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
        $st->execute([(int) $u['id']]);
        return $st->fetchAll();
    }
    $sql = 'SELECT u.id, u.full_name, u.status, r.slug AS role_slug, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE 1 = 1';
    $bind = [];
    if ($role !== '') {
        $sql .= ' AND r.slug = ?';
        $bind[] = $role;
    }
    if ($userId > 0) {
        $sql .= ' AND u.id = ?';
        $bind[] = $userId;
    }
    $st = db()->prepare($sql . ' ORDER BY u.full_name');
    $st->execute($bind);
    return $st->fetchAll();
}

/** One query per metric: user id => count, for [from, to] (whole days). */
function activity_counts(string $from, string $to, array $userIds): array
{
    $out = array_fill_keys(array_keys(activity_metrics()), []);
    if (!$userIds) {
        return $out;
    }
    $in = implode(',', array_map('intval', $userIds));
    $range = '>= ? AND %s < DATE_ADD(?, INTERVAL 1 DAY)';
    $r = fn(string $col) => "$col " . sprintf($range, $col);
    $queries = [
        'requirements'  => "SELECT created_by AS uid, COUNT(*) n FROM requirements WHERE deleted_at IS NULL AND created_by IN ($in) AND {$r('created_at')} GROUP BY created_by",
        'profiles'      => "SELECT created_by AS uid, COUNT(*) n FROM candidate_profiles WHERE deleted_at IS NULL AND created_by IN ($in) AND {$r('created_at')} GROUP BY created_by",
        'candidates'    => "SELECT created_by AS uid, COUNT(*) n FROM candidates WHERE deleted_at IS NULL AND created_by IN ($in) AND {$r('created_at')} GROUP BY created_by",
        'submissions'   => "SELECT created_by AS uid, COUNT(*) n FROM submissions WHERE deleted_at IS NULL AND created_by IN ($in) AND {$r('submitted_at')} GROUP BY created_by",
        'client_emails' => "SELECT triggered_by AS uid, COUNT(*) n FROM email_logs WHERE event = 'client_submission' AND status IN ('sent','logged') AND triggered_by IN ($in) AND {$r('created_at')} GROUP BY triggered_by",
        'logins'        => "SELECT user_id AS uid, COUNT(DISTINCT DATE(created_at)) n FROM login_history WHERE success = 1 AND user_id IN ($in) AND {$r('created_at')} GROUP BY user_id",
    ];
    foreach (['selected' => 'Selected', 'rejected' => 'Rejected', 'joined' => 'Joined'] as $k => $status) {
        $queries[$k] = "SELECT h.user_id AS uid, COUNT(DISTINCT h.submission_id) n FROM submission_history h JOIN submissions s ON s.id = h.submission_id AND s.deleted_at IS NULL
                        WHERE h.new_status = '$status' AND (h.old_status IS NULL OR h.old_status <> '$status') AND h.user_id IN ($in) AND {$r('h.created_at')} GROUP BY h.user_id";
    }
    if (v17_ready()) {
        $queries['contacts'] = "SELECT user_id AS uid, COUNT(*) n FROM contact_logs WHERE user_id IN ($in) AND {$r('created_at')} GROUP BY user_id";
        $queries['interviews'] = "SELECT i.created_by AS uid, COUNT(*) n FROM interviews i JOIN submissions s ON s.id = i.submission_id AND s.deleted_at IS NULL
                                  WHERE i.deleted_at IS NULL AND i.created_by IN ($in) AND {$r('i.created_at')} GROUP BY i.created_by";
    }
    // Follow-ups belong to the submission's recruiter; "overdue" = date passed and nothing changed on the submission since
    $open = "s.deleted_at IS NULL AND s.status NOT IN ('Rejected','Joined') AND s.recruiter_id IN ($in) AND s.followup_date BETWEEN ? AND ?";
    $queries['followups_due'] = "SELECT s.recruiter_id AS uid, COUNT(*) n FROM submissions s WHERE $open GROUP BY s.recruiter_id";
    $queries['followups_late'] = "SELECT s.recruiter_id AS uid, COUNT(*) n FROM submissions s WHERE $open AND s.followup_date < CURDATE()
                                  AND NOT EXISTS (SELECT 1 FROM submission_history h WHERE h.submission_id = s.id AND h.created_at >= s.followup_date) GROUP BY s.recruiter_id";
    foreach ($queries as $k => $sql) {
        try {
            $st = db()->prepare($sql);
            $st->execute([$from, $to]);
            foreach ($st->fetchAll() as $row) {
                $out[$k][(int) $row['uid']] = (int) $row['n'];
            }
        } catch (PDOException $e) {
            error_log('[' . date('c') . "] activity report $k: " . $e->getMessage()); // a missing older table only empties that column
        }
    }
    return $out;
}

/** Team totals per day (weekly and monthly views): candidates mapped, submissions, interviews, selected, joined. */
function activity_by_day(string $from, string $to, array $userIds): array
{
    if (!$userIds || $from === $to) {
        return [];
    }
    $in = implode(',', array_map('intval', $userIds));
    $days = [];
    for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
        $days[date('Y-m-d', $t)] = ['date' => date('Y-m-d', $t), 'candidates' => 0, 'submissions' => 0, 'interviews' => 0, 'selected' => 0, 'joined' => 0];
    }
    $queries = [
        'candidates'  => "SELECT DATE(created_at) d, COUNT(*) n FROM candidates WHERE deleted_at IS NULL AND created_by IN ($in) AND created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY d",
        'submissions' => "SELECT DATE(submitted_at) d, COUNT(*) n FROM submissions WHERE deleted_at IS NULL AND created_by IN ($in) AND submitted_at >= ? AND submitted_at < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY d",
        'selected'    => "SELECT DATE(h.created_at) d, COUNT(DISTINCT h.submission_id) n FROM submission_history h WHERE h.new_status = 'Selected' AND (h.old_status IS NULL OR h.old_status <> 'Selected') AND h.user_id IN ($in) AND h.created_at >= ? AND h.created_at < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY d",
        'joined'      => "SELECT DATE(h.created_at) d, COUNT(DISTINCT h.submission_id) n FROM submission_history h WHERE h.new_status = 'Joined' AND (h.old_status IS NULL OR h.old_status <> 'Joined') AND h.user_id IN ($in) AND h.created_at >= ? AND h.created_at < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY d",
    ];
    if (v17_ready()) {
        $queries['interviews'] = "SELECT DATE(created_at) d, COUNT(*) n FROM interviews WHERE deleted_at IS NULL AND created_by IN ($in) AND created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY d";
    }
    foreach ($queries as $k => $sql) {
        try {
            $st = db()->prepare($sql);
            $st->execute([$from, $to]);
            foreach ($st->fetchAll() as $row) {
                if (isset($days[$row['d']])) {
                    $days[$row['d']][$k] = (int) $row['n'];
                }
            }
        } catch (PDOException $e) {
            error_log('[' . date('c') . "] activity report by day $k: " . $e->getMessage());
        }
    }
    return array_values($days);
}

function activity_report(array $p): array
{
    [$mode, $from, $to, $label, $prev, $next] = activity_period((string) ($p['period'] ?? 'daily'), (string) ($p['date'] ?? ''));
    $role = sees_all() ? preg_replace('/[^a-z0-9_-]/', '', (string) ($p['role'] ?? '')) : '';
    $userId = sees_all() ? (int) ($p['user'] ?? 0) : 0;
    $users = activity_users($role, $userId);
    $ids = array_map(fn($u) => (int) $u['id'], $users);
    $counts = activity_counts($from, $to, $ids);
    $metrics = activity_metrics();
    $rows = [];
    $totals = array_fill_keys(array_keys($metrics), 0);
    foreach ($users as $u) {
        $row = ['id' => (int) $u['id'], 'name' => $u['full_name'], 'role' => $u['role_name'], 'role_slug' => $u['role_slug'], 'inactive' => $u['status'] !== 'active'];
        $any = 0;
        foreach ($metrics as $k => $m) {
            $row[$k] = $counts[$k][(int) $u['id']] ?? 0;
            $totals[$k] += $row[$k];
            $any += $row[$k];
        }
        // Inactive accounts appear only when they did something in the period
        if ($row['inactive'] && !$any) {
            continue;
        }
        $row['active_in_period'] = $any > 0;
        $rows[] = $row;
    }
    usort($rows, fn($a, $b) => [$b['submissions'], $b['candidates'], $b['contacts']] <=> [$a['submissions'], $a['candidates'], $a['contacts']] ?: strcmp($a['name'], $b['name']));
    $roles = sees_all() ? db()->query('SELECT slug, name FROM roles ORDER BY name')->fetchAll() : [];
    $people = sees_all() ? db()->query("SELECT u.id, u.full_name, u.status FROM users u ORDER BY u.status = 'active' DESC, u.full_name")->fetchAll() : [];
    return [
        'period' => $mode, 'from' => $from, 'to' => $to, 'label' => $label, 'prev' => $prev, 'next' => $next,
        'is_current' => $to >= date('Y-m-d') && $from <= date('Y-m-d'), 'future' => $from > date('Y-m-d'),
        'team' => sees_all(), 'role' => $role, 'user' => $userId,
        'metrics' => array_map(fn($k, $m) => ['key' => $k, 'label' => $m[0], 'hint' => $m[1]], array_keys($metrics), $metrics),
        'rows' => $rows, 'totals' => $totals, 'by_day' => activity_by_day($from, $to, $ids),
        'roles' => $roles, 'users' => $people,
    ];
}

/** CSV: one row per user plus a total row. */
function activity_csv(array $d): array
{
    $metrics = activity_metrics();
    $headers = array_merge(['User', 'Role'], array_map(fn($m) => $m[0], array_values($metrics)));
    $rows = array_map(fn($r) => array_merge([$r['name'] . ($r['inactive'] ? ' (inactive)' : ''), $r['role']], array_map(fn($k) => $r[$k], array_keys($metrics))), $d['rows']);
    $rows[] = array_merge(['Total', ''], array_values($d['totals']));
    return [$headers, $rows];
}
