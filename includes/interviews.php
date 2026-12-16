<?php
/**
 * v1.7.0 recruiter tools:
 *  - Interview scheduling on client submissions (rounds, feedback, recruiter emails + reminders)
 *  - Candidate contact log ("Last contacted", call / WhatsApp / email buttons)
 *  - Bulk actions on the Requirements, Candidates and Submissions lists
 * Access always follows the submission / candidate the user may already see (entity_find).
 */
defined('APP_ROOT') or exit;

const INTERVIEW_ROUNDS   = ['L1', 'L2', 'L3', 'Client', 'Managerial', 'HR', 'Final'];
const INTERVIEW_MODES    = ['Video call', 'Phone', 'In person'];
const INTERVIEW_STATUSES = ['Scheduled', 'Completed', 'Cancelled', 'No show'];
const INTERVIEW_RESULTS  = ['Selected', 'Next round', 'On hold', 'Rejected'];
const CONTACT_CHANNELS   = ['call' => 'Call', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'sms' => 'SMS', 'meeting' => 'Meeting', 'other' => 'Other'];
// Submission statuses that move to "Interview" when an interview is scheduled
const PRE_INTERVIEW_STATUSES = ['Submitted', 'Client Review', 'Shortlisted', 'On Hold'];

/** Has migration 008 been imported? (keeps the rest of the app working if the SQL was forgotten) */
function v17_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT 1 FROM interviews LIMIT 0');
            db()->query('SELECT last_contacted_at FROM candidates LIMIT 0');
            $ok = true;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/* ============================== Interviews ============================== */

/** Interviews of one submission (the caller has already checked access to the submission). */
function interviews_for_submission(int $submissionId): array
{
    $st = db()->prepare('SELECT i.*, cu.full_name AS created_by_name, uu.full_name AS updated_by_name FROM interviews i
                         LEFT JOIN users cu ON cu.id = i.created_by LEFT JOIN users uu ON uu.id = i.updated_by
                         WHERE i.submission_id = ? AND i.deleted_at IS NULL ORDER BY i.scheduled_at DESC, i.id DESC');
    $st->execute([$submissionId]);
    return $st->fetchAll();
}

/** One interview the current user may access (through its submission), with submission details. */
function interview_find(int $id): ?array
{
    $st = db()->prepare('SELECT submission_id FROM interviews WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$id]);
    $sid = (int) $st->fetchColumn();
    if (!$sid || !entity_find('submissions', $sid, true)) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM interviews WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** "2026-11-27T10:30" or "2026-11-27 10:30[:00]" -> "2026-11-27 10:30:00", or null. */
function interview_parse_when(string $v): ?string
{
    $v = str_replace('T', ' ', trim($v));
    foreach (['Y-m-d H:i', 'Y-m-d H:i:s'] as $f) {
        $d = DateTime::createFromFormat('!' . $f, $v);
        if ($d && $d->format($f) === $v) {
            return $d->format('Y-m-d H:i:00');
        }
    }
    return null;
}

/** Validates the interview form. Returns [data, errors]. */
function interview_validate(array $in, ?array $existing): array
{
    $errors = [];
    $s = fn(string $k, int $max) => mb_substr(trim(str_replace("\0", '', (string) (is_string($in[$k] ?? null) ? $in[$k] : ''))), 0, $max);
    $data = [
        'round'       => $s('round', 40),
        'mode'        => $s('mode', 30),
        'location'    => $s('location', 500) ?: null,
        'interviewer' => $s('interviewer', 200) ?: null,
        'status'      => $s('status', 20) ?: 'Scheduled',
        'result'      => $s('result', 20) ?: null,
        'feedback'    => rich_clean(is_string($in['feedback'] ?? null) ? $in['feedback'] : '', 200000) ?: null, // v1.9.11: formatted feedback, sanitized
    ];
    if (!in_array($data['round'], INTERVIEW_ROUNDS, true)) {
        $errors['round'] = 'Choose the interview round.';
    }
    if (!in_array($data['mode'], INTERVIEW_MODES, true)) {
        $errors['mode'] = 'Choose how the interview happens.';
    }
    if (!in_array($data['status'], INTERVIEW_STATUSES, true)) {
        $errors['status'] = 'Choose a valid interview status.';
    }
    if ($data['result'] !== null && !in_array($data['result'], INTERVIEW_RESULTS, true)) {
        $errors['result'] = 'Choose a valid result.';
    }
    $when = interview_parse_when($s('scheduled_at', 25));
    if (!$when) {
        $errors['scheduled_at'] = 'Enter the interview date and time.';
    } elseif (!$existing && $data['status'] === 'Scheduled' && strtotime($when) < time() - 86400) {
        $errors['scheduled_at'] = 'This date is in the past. Check the date, or record a past interview with status "Completed".';
    }
    $data['scheduled_at'] = $when;
    $dur = $s('duration_min', 4);
    $data['duration_min'] = $dur === '' ? 60 : (int) $dur;
    if (!ctype_digit($dur === '' ? '60' : $dur) || $data['duration_min'] < 5 || $data['duration_min'] > 600) {
        $errors['duration_min'] = 'Duration must be 5 to 600 minutes.';
    }
    return [$data, $errors];
}

/**
 * Adds or updates an interview. Scheduling moves the submission (and the candidate) to "Interview".
 * Returns ['interview' => row, 'email' => toast info|null, 'status_changed' => bool].
 */
function interview_save(int $submissionId, int $id, array $in): array
{
    $sub = entity_find('submissions', $submissionId, true);
    if (!$sub) {
        throw new DomainException('Submission not found, or you do not have access to it.');
    }
    $existing = null;
    if ($id) {
        $existing = interview_find($id);
        if (!$existing || (int) $existing['submission_id'] !== $submissionId) {
            throw new DomainException('Interview not found, or you do not have access to it.');
        }
    }
    [$data, $errors] = interview_validate($in, $existing);
    if ($errors) {
        $ex = new ValidationError('Please fix the highlighted fields.');
        $ex->errors = $errors;
        throw $ex;
    }
    $me = (int) current_user()['id'];
    $windowEnd = time() + setting_int('interview_reminder_hours', 24) * 3600;
    $statusChanged = false;

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($existing) {
            $moved = $existing['scheduled_at'] !== $data['scheduled_at'];
            // Rescheduled: a new reminder is due, unless the new time is already inside the reminder window
            $reminder = $moved ? (strtotime($data['scheduled_at']) <= $windowEnd ? now() : null) : $existing['reminder_sent_at'];
            $pdo->prepare('UPDATE interviews SET round = ?, scheduled_at = ?, duration_min = ?, mode = ?, location = ?, interviewer = ?, status = ?, result = ?, feedback = ?,
                           reminder_sent_at = ?, updated_by = ? WHERE id = ?')
                ->execute([$data['round'], $data['scheduled_at'], $data['duration_min'], $data['mode'], $data['location'], $data['interviewer'],
                           $data['status'], $data['result'], $data['feedback'], $reminder, $me, $id]);
        } else {
            // The "scheduled" email already covers an interview inside the reminder window
            $reminder = strtotime($data['scheduled_at']) <= $windowEnd ? now() : null;
            $pdo->prepare('INSERT INTO interviews (submission_id, round, scheduled_at, duration_min, mode, location, interviewer, status, result, feedback, reminder_sent_at, created_by, updated_by)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$submissionId, $data['round'], $data['scheduled_at'], $data['duration_min'], $data['mode'], $data['location'], $data['interviewer'],
                           $data['status'], $data['result'], $data['feedback'], $reminder, $me, $me]);
            $id = (int) $pdo->lastInsertId();
            if ($data['status'] === 'Scheduled' && in_array($sub['status'], PRE_INTERVIEW_STATUSES, true)) {
                $pdo->prepare("UPDATE submissions SET status = 'Interview' WHERE id = ?")->execute([$submissionId]);
                $pdo->prepare('INSERT INTO submission_history (submission_id, old_status, new_status, note, user_id) VALUES (?,?,?,?,?)')
                    ->execute([$submissionId, $sub['status'], 'Interview', 'Interview scheduled (' . $data['round'] . ')', $me]);
                $statusChanged = true;
            }
            $pdo->prepare("UPDATE candidates SET status = 'Interview' WHERE id = ? AND status IN ('New','Screening','Shortlisted','Submitted')")
                ->execute([$sub['candidate_id']]);
        }
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }

    $when = fmt_date($data['scheduled_at'], true);
    log_activity('submissions', $existing ? 'edit' : 'add', ($existing ? 'Updated' : 'Scheduled') . " {$data['round']} interview for {$sub['sub_code']} ({$sub['candidate_name']}) on $when"
        . ($existing && $data['status'] !== $existing['status'] ? " · {$data['status']}" : '') . ($data['result'] ? " · result {$data['result']}" : ''), $submissionId);

    // Recruiter email after the commit: new, moved or cancelled interviews only (feedback edits send nothing)
    $event = null;
    if (!$existing && $data['status'] === 'Scheduled') {
        $event = 'interview_scheduled';
    } elseif ($existing && $data['status'] === 'Cancelled' && $existing['status'] !== 'Cancelled') {
        $event = 'interview_cancelled';
    } elseif ($existing && $data['status'] === 'Scheduled' && ($existing['scheduled_at'] !== $data['scheduled_at'] || $existing['status'] !== 'Scheduled')) {
        $event = 'interview_rescheduled';
    }
    $email = $event ? notify_interview($id, $event) : null;
    $row = interview_find($id);
    return ['interview' => $row, 'email' => $email, 'status_changed' => $statusChanged];
}

/** Soft-deletes an interview entered by mistake. */
function interview_delete(int $id): array
{
    $row = interview_find($id);
    if (!$row) {
        throw new DomainException('Interview not found, or you do not have access to it.');
    }
    db()->prepare('UPDATE interviews SET deleted_at = NOW(), updated_by = ? WHERE id = ?')->execute([current_user()['id'], $id]);
    log_activity('submissions', 'delete', "Deleted {$row['round']} interview of " . fmt_date($row['scheduled_at'], true), $row['submission_id']);
    return $row;
}

/** Scheduled interviews from an hour ago (an interview in progress stays visible) for the next $days days, in the user's scope. */
function interviews_upcoming(int $days = 7, int $limit = 10): array
{
    $scope = scope_recruiter_id();
    $sql = "SELECT i.id, i.submission_id, i.round, i.scheduled_at, i.duration_min, i.mode, i.location, i.interviewer,
                   s.sub_code, s.status AS submission_status, c.id AS candidate_id, c.full_name AS candidate_name, c.phone AS candidate_phone, c.email AS candidate_email,
                   r.req_code, r.title AS requirement_title, sc.name AS client_name, u.full_name AS recruiter_name
            FROM interviews i
            JOIN submissions s ON s.id = i.submission_id AND s.deleted_at IS NULL
            JOIN candidates c ON c.id = s.candidate_id
            JOIN requirements r ON r.id = s.requirement_id
            JOIN clients sc ON sc.id = s.submitted_to_client_id
            LEFT JOIN users u ON u.id = s.recruiter_id
            WHERE i.deleted_at IS NULL AND i.status = 'Scheduled'
              AND i.scheduled_at >= (NOW() - INTERVAL 1 HOUR) AND i.scheduled_at < DATE_ADD(CURDATE(), INTERVAL ? DAY)";
    $bind = [$days + 1];
    if ($scope > 0) {
        $sql .= ' AND s.recruiter_id = ?';
        $bind[] = $scope;
    }
    $st = db()->prepare($sql . ' ORDER BY i.scheduled_at LIMIT ' . max(1, min(50, $limit)));
    $st->execute($bind);
    return $st->fetchAll();
}

/** Scheduled interviews whose time has passed without feedback (so nobody forgets to record the result). */
function interviews_awaiting_feedback(int $limit = 10): array
{
    $scope = scope_recruiter_id();
    $sql = "SELECT i.id, i.submission_id, i.round, i.scheduled_at, s.sub_code, c.full_name AS candidate_name, r.req_code
            FROM interviews i JOIN submissions s ON s.id = i.submission_id AND s.deleted_at IS NULL
            JOIN candidates c ON c.id = s.candidate_id JOIN requirements r ON r.id = s.requirement_id
            WHERE i.deleted_at IS NULL AND i.status = 'Scheduled' AND i.scheduled_at < NOW() - INTERVAL 1 HOUR AND i.scheduled_at >= NOW() - INTERVAL 30 DAY";
    $bind = [];
    if ($scope > 0) {
        $sql .= ' AND s.recruiter_id = ?';
        $bind[] = $scope;
    }
    $st = db()->prepare($sql . ' ORDER BY i.scheduled_at DESC LIMIT ' . max(1, min(50, $limit)));
    $st->execute($bind);
    return $st->fetchAll();
}

/**
 * Emails the submission's recruiter about an interview. $event = interview_scheduled | interview_rescheduled |
 * interview_cancelled | interview_reminder. Never throws; returns ['status', 'message'] for the toast.
 */
function notify_interview(int $interviewId, string $event): array
{
    try {
        if (setting('interview_emails', '1') !== '1') {
            return ['status' => 'none', 'message' => ''];
        }
        $st = db()->prepare("SELECT i.*, s.sub_code, s.status AS submission_status, c.full_name AS candidate_name, c.phone AS candidate_phone, c.email AS candidate_email,
                                    r.req_code, r.title AS requirement_title, sc.name AS client_name,
                                    COALESCE(u.id, cu.id) AS rec_id, COALESCE(u.full_name, cu.full_name) AS rec_name,
                                    COALESCE(u.email, cu.email) AS rec_email, COALESCE(u.status, cu.status) AS rec_status
                             FROM interviews i JOIN submissions s ON s.id = i.submission_id
                             JOIN candidates c ON c.id = s.candidate_id JOIN requirements r ON r.id = s.requirement_id
                             JOIN clients sc ON sc.id = s.submitted_to_client_id
                             LEFT JOIN users u ON u.id = s.recruiter_id LEFT JOIN users cu ON cu.id = i.created_by
                             WHERE i.id = ?");
        $st->execute([$interviewId]);
        $r = $st->fetch();
        if (!$r || !$r['rec_id']) {
            return ['status' => 'none', 'message' => ''];
        }
        $name = (string) $r['rec_name'];
        $log = ['module' => 'interviews', 'record_id' => $interviewId, 'event' => $event, 'recipient_user_id' => (int) $r['rec_id'],
                'recipient_name' => $name, 'recipient_email' => $r['rec_email']];
        if ($r['rec_status'] !== 'active' || !valid_email($r['rec_email'])) {
            email_log_write($log + ['subject' => '', 'status' => 'skipped', 'error' => $r['rec_status'] !== 'active' ? 'Recruiter account is inactive.' : 'Recruiter has no valid email address.']);
            return ['status' => 'skipped', 'message' => "Interview saved. No email sent to $name: " . ($r['rec_status'] !== 'active' ? 'the account is inactive.' : 'no valid email address in the user profile.')];
        }
        $when = fmt_date($r['scheduled_at'], true);
        [$heading, $intro] = match ($event) {
            'interview_rescheduled' => ['Interview Rescheduled', 'An interview for your candidate has been moved to a new time.'],
            'interview_cancelled'   => ['Interview Cancelled', 'An interview for your candidate has been cancelled.'],
            'interview_reminder'    => ['Interview Reminder', 'Reminder: your candidate has an interview coming up.'],
            default                 => ['Interview Scheduled', 'An interview has been scheduled for your candidate.'],
        };
        $subject = "$heading – {$r['candidate_name']} · {$r['round']} · $when | Neeha IT ATS";
        $rows = [
            'Candidate'    => $r['candidate_name'],
            'Phone'        => $r['candidate_phone'],
            'Requirement'  => $r['req_code'] . ' – ' . $r['requirement_title'],
            'Submitted To' => $r['client_name'],
            'Round'        => $r['round'],
            'Date & Time'  => $when . ' (' . (int) $r['duration_min'] . ' min)',
            'Mode'         => $r['mode'],
            'Link / Place' => $r['location'],
            'Interviewer'  => $r['interviewer'],
            'Submission'   => $r['sub_code'],
        ];
        $link = absolute_url('modules/submissions/index.php?view=' . (int) $r['submission_id']);
        $action = $event === 'interview_cancelled' ? 'Please inform the candidate and update the submission if needed.'
            : 'Please confirm the slot with the candidate, share the interview details and record the feedback in Neeha IT ATS afterwards.';
        $html = email_template($heading, "Dear $name,", [$intro], $rows, $link, 'Open Submission', ['<b>Action Required:</b><br>' . e($action)]);
        $text = "Dear $name,\n\n$intro\n\n";
        foreach ($rows as $k => $v) {
            $text .= "* $k: " . ($v !== null && $v !== '' ? $v : '—') . "\n";
        }
        $text .= "\nAction Required:\n$action\n\nOpen Submission: $link\n\nRegards,\nNeeha IT ATS Team\n";

        $hash = hash('sha256', $event . '|' . $r['rec_id'] . '|' . $subject . '|' . $text);
        $dup = db()->prepare("SELECT 1 FROM email_logs WHERE content_hash = ? AND status IN ('sent','logged') AND created_at >= (NOW() - INTERVAL 10 MINUTE) LIMIT 1");
        $dup->execute([$hash]);
        if ($dup->fetchColumn()) {
            return ['status' => 'none', 'message' => ''];
        }
        $res = mailer_send((string) $r['rec_email'], $name, $subject, $html, $text);
        email_log_write($log + ['subject' => $subject, 'status' => $res['status'], 'mode' => $res['mode'], 'error' => $res['error'], 'hash' => $hash]);
        $msg = match ($res['status']) {
            'sent'   => "Interview email sent to $name.",
            'logged' => "Interview email for $name written to logs/mail.log (Mail mode is \"Log\", so no email was actually sent).",
            default  => "Interview saved, but the email to $name could not be sent (see Email Log).",
        };
        return ['status' => $res['status'] === 'sent' || $res['status'] === 'logged' ? $res['status'] : 'failed', 'message' => $msg];
    } catch (Throwable $t) {
        error_log('[' . date('c') . '] interview notification failed: ' . $t->getMessage());
        email_log_write(['module' => 'interviews', 'record_id' => $interviewId, 'event' => $event, 'subject' => '', 'status' => 'failed', 'error' => mail_safe_error($t->getMessage())]);
        return ['status' => 'failed', 'message' => 'Interview saved, but the email could not be sent. The failure is recorded in the email log.'];
    }
}

/**
 * Sends reminder emails for interviews inside the reminder window (default: next 24 hours).
 * Runs at most every 10 minutes, whenever someone opens the Dashboard or the Submissions list,
 * so no cron job is needed on the hosting. Returns the number of reminders processed.
 */
function interview_send_due_reminders(bool $force = false): int
{
    try {
        if (!v17_ready() || setting('interview_emails', '1') !== '1') {
            return 0;
        }
        $pdo = db();
        if (!$force) {
            $last = (int) $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'interview_reminders_run'")->fetchColumn();
            if (time() - $last < 600) {
                return 0;
            }
            // Claim the run atomically so two open dashboards do not both send
            $claim = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('interview_reminders_run', ?)
                                    ON DUPLICATE KEY UPDATE setting_value = IF(setting_value < ?, VALUES(setting_value), setting_value)");
            $nowTs = (string) time();
            $claim->execute([$nowTs, (string) (time() - 600)]);
            $check = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'interview_reminders_run'")->fetchColumn();
            if ($check !== $nowTs) {
                return 0;
            }
        }
        $hours = setting_int('interview_reminder_hours', 24);
        $st = $pdo->prepare("SELECT i.id FROM interviews i JOIN submissions s ON s.id = i.submission_id AND s.deleted_at IS NULL
                             WHERE i.deleted_at IS NULL AND i.status = 'Scheduled' AND i.reminder_sent_at IS NULL
                               AND i.scheduled_at > NOW() AND i.scheduled_at <= DATE_ADD(NOW(), INTERVAL ? HOUR) ORDER BY i.scheduled_at LIMIT 25");
        $st->execute([$hours]);
        $n = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            // Mark first: a slow or failing mail server never causes repeated reminders
            $mark = $pdo->prepare('UPDATE interviews SET reminder_sent_at = NOW() WHERE id = ? AND reminder_sent_at IS NULL');
            $mark->execute([$id]);
            if ($mark->rowCount()) {
                notify_interview((int) $id, 'interview_reminder');
                $n++;
            }
        }
        return $n;
    } catch (Throwable $t) {
        error_log('[' . date('c') . '] interview reminders failed: ' . $t->getMessage());
        return 0;
    }
}

/* ============================== Contact log ============================== */

/**
 * Candidate the user may contact: one they can see in the tracker, or the candidate of one of
 * their own submissions. Returns the candidate row or null.
 */
function contact_candidate(int $candidateId): ?array
{
    $row = entity_find('candidates', $candidateId, true);
    if ($row) {
        return $row;
    }
    if ($o = owner_restriction()) {
        $st = db()->prepare('SELECT 1 FROM submissions WHERE candidate_id = ? AND recruiter_id = ? AND deleted_at IS NULL LIMIT 1');
        $st->execute([$candidateId, $o]);
        if ($st->fetchColumn()) {
            $st = db()->prepare('SELECT * FROM candidates WHERE id = ? AND deleted_at IS NULL');
            $st->execute([$candidateId]);
            return $st->fetch() ?: null;
        }
    }
    return null;
}

/** Records one contact and updates "Last contacted". Returns the new last-contacted values. */
function contact_log(int $candidateId, string $channel, ?string $note): array
{
    $cand = contact_candidate($candidateId);
    if (!$cand) {
        throw new DomainException('Candidate not found, or you do not have access to it.');
    }
    if (!isset(CONTACT_CHANNELS[$channel])) {
        throw new InvalidArgumentException('Choose how you contacted the candidate.');
    }
    $note = $note !== null ? mb_substr(trim(str_replace("\0", '', $note)), 0, 500) : null;
    $me = current_user();
    $pdo = db();
    // A second click on the same button within 2 minutes is one contact, not two
    $recent = $pdo->prepare('SELECT id FROM contact_logs WHERE candidate_id = ? AND user_id = ? AND channel = ? AND note IS NULL AND created_at >= NOW() - INTERVAL 2 MINUTE LIMIT 1');
    $recent->execute([$candidateId, $me['id'], $channel]);
    if (!$note && $recent->fetchColumn()) {
        $pdo->prepare('UPDATE candidates SET last_contacted_at = NOW(), last_contacted_by = ?, last_contact_channel = ? WHERE id = ?')->execute([$me['id'], $channel, $candidateId]);
    } else {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO contact_logs (candidate_id, channel, note, user_id) VALUES (?,?,?,?)')->execute([$candidateId, $channel, $note ?: null, $me['id']]);
        $pdo->prepare('UPDATE candidates SET last_contacted_at = NOW(), last_contacted_by = ?, last_contact_channel = ? WHERE id = ?')->execute([$me['id'], $channel, $candidateId]);
        $pdo->commit();
        log_activity('candidates', 'contact', CONTACT_CHANNELS[$channel] . " with {$cand['cand_code']} {$cand['full_name']}" . ($note ? ': ' . mb_substr($note, 0, 120) : ''), $candidateId);
    }
    return ['last_contacted_at' => now(), 'last_contacted_by_name' => $me['full_name'], 'last_contact_channel' => $channel];
}

function contact_history(int $candidateId, int $limit = 20): array
{
    $st = db()->prepare('SELECT l.channel, l.note, l.created_at, u.full_name AS user_name FROM contact_logs l LEFT JOIN users u ON u.id = l.user_id
                         WHERE l.candidate_id = ? ORDER BY l.id DESC LIMIT ' . max(1, min(100, $limit)));
    $st->execute([$candidateId]);
    return $st->fetchAll();
}

/** Active candidates nobody has contacted for $days days (never contacted = since they were added). */
function candidates_to_contact(int $days, int $limit = 8): array
{
    $scope = scope_recruiter_id();
    $where = "c.deleted_at IS NULL AND c.status NOT IN ('Placed','Rejected') AND COALESCE(c.last_contacted_at, c.created_at) < (NOW() - INTERVAL ? DAY)";
    $bind = [$days];
    if ($scope > 0) {
        $where .= ' AND c.recruiter_id = ?';
        $bind[] = $scope;
    }
    $count = db()->prepare("SELECT COUNT(*) FROM candidates c WHERE $where");
    $count->execute($bind);
    $st = db()->prepare("SELECT c.id, c.cand_code, c.full_name, c.phone, c.email, c.status, c.last_contacted_at, c.last_contact_channel, c.created_at,
                                r.req_code, r.title AS requirement_title, DATEDIFF(NOW(), COALESCE(c.last_contacted_at, c.created_at)) AS days_since
                         FROM candidates c LEFT JOIN requirements r ON r.id = c.requirement_id
                         WHERE $where ORDER BY COALESCE(c.last_contacted_at, c.created_at) LIMIT " . max(1, min(50, $limit)));
    $st->execute($bind);
    return ['total' => (int) $count->fetchColumn(), 'rows' => $st->fetchAll()];
}

/* ============================== Bulk actions ============================== */

/** Which bulk operations each list offers (op => permission action). */
function bulk_ops(string $key): array
{
    return match ($key) {
        'requirements' => ['status' => 'edit'],
        'candidates'   => ['status' => 'edit', 'recruiter' => 'edit'],
        'submissions'  => ['status' => 'edit', 'followup' => 'edit', 'recruiter' => 'edit'],
        default        => [],
    };
}

/**
 * Applies one change to many records. Every record is checked with entity_find (recruiter scope),
 * so a user can only change what they could change one by one.
 * Returns ['updated' => n, 'unchanged' => n, 'skipped' => n].
 */
function entity_bulk(string $key, array $ids, string $op, string $value): array
{
    $def = entity($key);
    $ops = bulk_ops($key);
    if (!$def || !isset($ops[$op])) {
        throw new InvalidArgumentException('This change is not available for this list.');
    }
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 500);
    if (!$ids) {
        throw new InvalidArgumentException('Select at least one row.');
    }
    $value = trim($value);
    $col = null;
    $label = '';
    $newVal = null;
    switch ($op) {
        case 'status':
            $options = $def['fields']['status']['options'];
            if (!in_array($value, $options, true)) {
                throw new InvalidArgumentException('Choose a valid status.');
            }
            [$col, $newVal, $label] = ['status', $value, "status to $value"];
            break;
        case 'followup':
            if ($value !== '') {
                $d = DateTime::createFromFormat('!Y-m-d', $value);
                if (!$d || $d->format('Y-m-d') !== $value) {
                    throw new InvalidArgumentException('Choose a valid follow-up date.');
                }
            }
            [$col, $newVal, $label] = ['followup_date', $value === '' ? null : $value, $value === '' ? 'follow-up date cleared' : 'next follow-up to ' . fmt_date($value)];
            break;
        case 'recruiter':
            if (!sees_all()) {
                throw new InvalidArgumentException('Only managers can reassign records.');
            }
            if ($value === 'none' || $value === '') {
                [$col, $newVal, $label] = ['recruiter_id', null, 'recruiter to Unassigned'];
            } else {
                $st = db()->prepare("SELECT full_name FROM users WHERE id = ? AND status = 'active'");
                $st->execute([(int) $value]);
                $nm = $st->fetchColumn();
                if (!$nm) {
                    throw new InvalidArgumentException('Choose an active user.');
                }
                [$col, $newVal, $label] = ['recruiter_id', (int) $value, "recruiter to $nm"];
            }
            break;
    }

    $me = (int) current_user()['id'];
    $done = $same = $skipped = 0;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($ids as $id) {
            $row = entity_find($key, $id, true);
            if (!$row) {
                $skipped++;
                continue;
            }
            if ((string) ($row[$col] ?? '') === (string) ($newVal ?? '')) {
                $same++;
                continue;
            }
            // v1.9.30: a bulk status / recruiter change also updates the requirement's Updated date
            $pdo->prepare("UPDATE {$def['table']} SET `$col` = ?" . ($key === 'requirements' ? ', updated_at = NOW()' : '') . ' WHERE id = ?')->execute([$newVal, $id]);
            if ($key === 'submissions' && $col === 'status') {
                $pdo->prepare('INSERT INTO submission_history (submission_id, old_status, new_status, note, user_id) VALUES (?,?,?,?,?)')
                    ->execute([$id, $row['status'], $newVal, 'Status changed (bulk)', $me]);
            }
            $done++;
        }
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }
    if ($done) {
        log_activity($key, $op === 'status' ? 'status' : 'edit', "Bulk change: set $label on $done {$key}" . ($skipped ? " ($skipped skipped: no access)" : ''));
    }
    return ['updated' => $done, 'unchanged' => $same, 'skipped' => $skipped];
}
