<?php
/**
 * Placements (v1.9.0): once a candidate joins, record the start date, bill rate and pay rate.
 * Margin = bill rate - pay rate (a one-time fee is all margin). Monthly totals convert hourly and
 * daily rates with Settings > Placements (hours / days per month) and annual rates / 12.
 */
defined('APP_ROOT') or exit;

/** Submissions a placement can be recorded for: Selected or Joined, not placed yet, within the user's scope. */
function lookup_placeable_submissions(): array
{
    $sql = "SELECT s.id, s.sub_code, s.status, c.full_name AS candidate_name, r.req_code, r.title, sc.name AS client_name,
                   (SELECT pl.id FROM placements pl WHERE pl.submission_id = s.id AND pl.deleted_at IS NULL LIMIT 1) AS placement_id
            FROM submissions s JOIN candidates c ON c.id = s.candidate_id JOIN requirements r ON r.id = s.requirement_id
            JOIN clients sc ON sc.id = s.submitted_to_client_id
            WHERE s.deleted_at IS NULL AND s.status IN ('Selected', 'Joined')";
    $bind = [];
    if ($o = owner_restriction()) {
        $sql .= ' AND s.recruiter_id = ?';
        $bind[] = $o;
    }
    $st = db()->prepare($sql . ' ORDER BY s.id DESC LIMIT 2000');
    $st->execute($bind);
    return $st->fetchAll();
}

/** Module rules: the submission must be visible and not placed already; dates and rates must make sense. */
function placement_rules(array &$data, ?array $existing, array &$errors): void
{
    $subId = (int) ($data['submission_id'] ?? 0);
    if ($existing && (int) $existing['submission_id'] !== $subId) {
        $errors['submission_id'] = 'The submission of a placement cannot be changed. Delete this placement and record a new one.';
        return;
    }
    $sub = $subId ? entity_find('submissions', $subId, true) : null;
    if (!$sub) {
        $errors['submission_id'] = 'Choose a valid submission.';
        return;
    }
    if (!$existing && !in_array($sub['status'], ['Selected', 'Joined'], true)) {
        $errors['submission_id'] = 'Only a Selected or Joined submission can be recorded as a placement (this one is ' . $sub['status'] . ').';
        return;
    }
    $st = db()->prepare('SELECT plc_code FROM placements WHERE submission_id = ? AND deleted_at IS NULL AND id <> ?');
    $st->execute([$subId, $existing['id'] ?? 0]);
    if ($code = $st->fetchColumn()) {
        $errors['submission_id'] = "This submission already has a placement ($code).";
    }
    if (!empty($data['end_date']) && !empty($data['start_date']) && $data['end_date'] < $data['start_date']) {
        $errors['end_date'] = 'The end date cannot be before the start date.';
    }
    if (($data['rate_type'] ?? '') === 'One-time fee') {
        $data['pay_rate'] = null;
    }
    // The placement belongs to the submission's recruiter (so "View as" and recruiter scope work)
    $data['recruiter_id'] = $sub['recruiter_id'] !== null ? (int) $sub['recruiter_id'] : null;
}

/** Inside the save transaction: the submission becomes Joined and the candidate Placed. */
function placement_in_transaction(PDO $pdo, int $id, array $data, ?array $existing): void
{
    $st = $pdo->prepare('SELECT id, status, candidate_id FROM submissions WHERE id = ?');
    $st->execute([$data['submission_id']]);
    $sub = $st->fetch();
    if (!$sub) {
        return;
    }
    $active = in_array($data['status'], ['Active', 'Completed'], true);
    if ($active && $sub['status'] !== 'Joined') {
        $pdo->prepare("UPDATE submissions SET status = 'Joined' WHERE id = ?")->execute([$sub['id']]);
        $pdo->prepare('INSERT INTO submission_history (submission_id, old_status, new_status, note, user_id) VALUES (?,?,?,?,?)')
            ->execute([$sub['id'], $sub['status'], 'Joined', 'Placement recorded, start ' . $data['start_date'], current_user()['id']]);
    }
    if ($active) {
        $pdo->prepare("UPDATE candidates SET status = 'Placed' WHERE id = ? AND status <> 'Placed'")->execute([$sub['candidate_id']]);
    }
    if (!$existing || $existing['status'] !== $data['status']) {
        if ($existing) {
            $pdo->prepare('INSERT INTO submission_history (submission_id, old_status, new_status, note, user_id) VALUES (?,?,?,?,?)')
                ->execute([$sub['id'], $sub['status'], $active ? 'Joined' : $sub['status'], 'Placement ' . $data['status'], current_user()['id']]);
        }
    }
}

/** Monthly equivalent of a rate (null for a one-time fee). */
function placement_monthly(float $amount, string $type): ?float
{
    return match ($type) {
        'Monthly' => $amount,
        'Hourly'  => $amount * max(1, setting_int('hours_per_month', 176)),
        'Daily'   => $amount * max(1, setting_int('days_per_month', 22)),
        'Annual'  => $amount / 12,
        default   => null,
    };
}

/**
 * Totals for the Placements page and Reports, per currency, within the user's scope.
 * $from/$to (Y-m-d) limit "started" and fees to placements that started in the period.
 */
function placement_summary(?string $from = null, ?string $to = null): array
{
    $def = entity('placements');
    [$where, $bind] = entity_where($def, [], true);
    $st = db()->prepare("SELECT pl.status, pl.rate_type, pl.currency, pl.bill_rate, pl.pay_rate, pl.start_date, pl.end_date, sc.name AS client_name
                         FROM {$def['from']} WHERE " . implode(' AND ', $where));
    $st->execute($bind);
    $today = date('Y-m-d');
    $cur = [];
    $clients = [];
    $active = $started = 0;
    foreach ($st->fetchAll() as $p) {
        $c = $p['currency'];
        $cur[$c] ??= ['currency' => $c, 'monthly_billing' => 0.0, 'monthly_pay' => 0.0, 'monthly_margin' => 0.0, 'fees' => 0.0, 'active' => 0];
        $inPeriod = (!$from || $p['start_date'] >= $from) && (!$to || $p['start_date'] <= $to);
        if ($inPeriod) {
            $started++;
        }
        if ($p['rate_type'] === 'One-time fee') {
            if ($inPeriod && in_array($p['status'], ['Active', 'Completed'], true)) {
                $cur[$c]['fees'] += (float) $p['bill_rate'];
            }
            continue;
        }
        $running = $p['status'] === 'Active' && $p['start_date'] <= $today && (!$p['end_date'] || $p['end_date'] >= $today);
        if (!$running) {
            continue;
        }
        $active++;
        $bill = placement_monthly((float) $p['bill_rate'], $p['rate_type']);
        $pay = $p['pay_rate'] !== null ? placement_monthly((float) $p['pay_rate'], $p['rate_type']) : 0.0;
        $cur[$c]['active']++;
        $cur[$c]['monthly_billing'] += $bill;
        $cur[$c]['monthly_pay'] += $pay;
        $cur[$c]['monthly_margin'] += $bill - $pay;
        $k = $p['client_name'] . '|' . $c;
        $clients[$k] ??= ['client' => $p['client_name'], 'currency' => $c, 'active' => 0, 'monthly_billing' => 0.0, 'monthly_margin' => 0.0];
        $clients[$k]['active']++;
        $clients[$k]['monthly_billing'] += $bill;
        $clients[$k]['monthly_margin'] += $bill - $pay;
    }
    foreach ($cur as &$x) {
        $x['margin_pct'] = $x['monthly_billing'] > 0 ? round($x['monthly_margin'] * 100 / $x['monthly_billing'], 1) : null;
        foreach (['monthly_billing', 'monthly_pay', 'monthly_margin', 'fees'] as $f) {
            $x[$f] = round($x[$f], 2);
        }
    }
    unset($x);
    usort($clients, fn($a, $b) => $b['monthly_billing'] <=> $a['monthly_billing']);
    foreach ($clients as &$x) {
        $x['monthly_billing'] = round($x['monthly_billing'], 2);
        $x['monthly_margin'] = round($x['monthly_margin'], 2);
        $x['margin_pct'] = $x['monthly_billing'] > 0 ? round($x['monthly_margin'] * 100 / $x['monthly_billing'], 1) : null;
    }
    unset($x);
    return ['active' => $active, 'started' => $started, 'currencies' => array_values($cur), 'clients' => array_values($clients),
            'hours_per_month' => setting_int('hours_per_month', 176), 'days_per_month' => setting_int('days_per_month', 22)];
}
