<?php
/**
 * Reusable email layer (PHPMailer 6, vendored in includes/vendor/PHPMailer - no Composer needed).
 *
 *   mailer_send()            one message, any module. Honours Settings -> Email -> Mail mode:
 *                              smtp = PHPMailer over SMTP (config/mail.php)
 *                              mail = PHPMailer through PHP mail()
 *                              log  = written to logs/mail.log only (nothing is sent)
 *   email_log_write()        records every attempt in the email_logs table
 *   email_template()         professional responsive HTML wrapper used by every email
 *   notify_requirement_recruiter()  "requirement assigned / updated" email to the Assigned Recruiter
 *
 * SMTP passwords and raw transport errors are never returned to the browser;
 * the full error goes to email_logs (visible to administrators only).
 */
defined('APP_ROOT') or exit;

if (is_file(APP_ROOT . '/config/mail.php')) {
    require_once APP_ROOT . '/config/mail.php';
}
foreach (['SMTP_HOST' => '', 'SMTP_PORT' => 587, 'SMTP_SECURE' => 'tls', 'SMTP_USER' => '', 'SMTP_PASS' => '',
          'SMTP_FROM_EMAIL' => '', 'SMTP_FROM_NAME' => 'Neeha IT ATS', 'SMTP_TIMEOUT' => 15] as $__k => $__v) {
    defined($__k) or define($__k, $__v);
}
unset($__k, $__v);

require_once APP_ROOT . '/includes/vendor/PHPMailer/Exception.php';
require_once APP_ROOT . '/includes/vendor/PHPMailer/PHPMailer.php';
require_once APP_ROOT . '/includes/vendor/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

const MAIL_MODES = ['log', 'mail', 'smtp'];

function mail_mode(): string
{
    $m = (string) setting('mail_mode', 'log');
    return in_array($m, MAIL_MODES, true) ? $m : 'log';
}

/**
 * SMTP settings in use: config/mail.php when SMTP_HOST is filled in there,
 * otherwise the values saved under Settings -> Email (stored in the settings table;
 * the password is never sent back to the browser).
 */
function smtp_conf(): array
{
    static $c = null;
    if ($c === null) {
        if (SMTP_HOST !== '') {
            $c = ['source' => 'config/mail.php', 'host' => SMTP_HOST, 'port' => (int) SMTP_PORT, 'secure' => strtolower((string) SMTP_SECURE),
                  'user' => SMTP_USER, 'pass' => SMTP_PASS, 'from_email' => SMTP_FROM_EMAIL, 'from_name' => SMTP_FROM_NAME];
        } else {
            $c = ['source' => 'settings', 'host' => trim((string) setting('smtp_host', '')), 'port' => (int) setting('smtp_port', 465),
                  'secure' => strtolower((string) setting('smtp_secure', 'ssl')), 'user' => trim((string) setting('smtp_user', '')),
                  'pass' => (string) setting('smtp_pass', ''), 'from_email' => trim((string) setting('smtp_from_email', '')),
                  'from_name' => (string) setting('smtp_from_name', SMTP_FROM_NAME)];
        }
        if ($c['secure'] === 'none') {
            $c['secure'] = '';
        }
    }
    return $c;
}

function smtp_configured(): bool
{
    return smtp_conf()['host'] !== '';
}

function valid_email(?string $email): bool
{
    $email = trim((string) $email);
    return $email !== '' && mb_strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && !preg_match('/[\r\n]/', $email);
}

/** Removes anything that might be a credential from a transport error before it is stored. */
function mail_safe_error(string $msg): string
{
    $pass = smtp_conf()['pass'];
    if ($pass !== '') {
        $msg = str_replace($pass, '********', $msg);
    }
    $msg = preg_replace('/\s+/', ' ', strip_tags($msg));
    return mb_substr(trim($msg), 0, 500);
}

/**
 * Sends one email. Returns ['ok' => bool, 'status' => sent|logged|failed, 'mode' => ..., 'error' => ?string].
 * $html may be null for plain-text mail. Never throws.
 */
function mailer_send(string $toEmail, string $toName, string $subject, ?string $html, string $text, array $opts = []): array
{
    // v1.8 $opts: 'cc' => [email, ...], 'reply_to' => [email, name], 'from_name' => text, 'attachments' => [[path, file name], ...]
    $mode = mail_mode();
    if (!valid_email($toEmail)) {
        return ['ok' => false, 'status' => 'failed', 'mode' => $mode, 'error' => 'Invalid recipient email address.'];
    }
    $cc = array_values(array_filter((array) ($opts['cc'] ?? []), 'valid_email'));
    $attach = array_values(array_filter((array) ($opts['attachments'] ?? []), fn($a) => is_array($a) && is_file((string) ($a[0] ?? ''))));
    $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject));

    if ($mode === 'log') {
        $entry = '[' . now() . "] To: $toName <$toEmail>\n" . ($cc ? 'Cc: ' . implode(', ', $cc) . "\n" : '')
            . (!empty($opts['reply_to'][0]) ? 'Reply-To: ' . $opts['reply_to'][0] . "\n" : '')
            . ($attach ? 'Attachments: ' . implode(', ', array_map(fn($a) => $a[1] ?? basename($a[0]), $attach)) . "\n" : '')
            . "Subject: $subject\n\n$text\n" . str_repeat('-', 60) . "\n";
        $ok = (bool) @file_put_contents(LOG_DIR . '/mail.log', $entry, FILE_APPEND | LOCK_EX);
        return ['ok' => $ok, 'status' => $ok ? 'logged' : 'failed', 'mode' => $mode, 'error' => $ok ? null : 'Could not write logs/mail.log.'];
    }
    if ($mode === 'smtp' && !smtp_configured()) {
        return ['ok' => false, 'status' => 'failed', 'mode' => $mode, 'error' => 'SMTP is selected but no SMTP server is saved (Settings -> Email).'];
    }

    $cfg = smtp_conf();
    $fromEmail = $mode === 'smtp' && $cfg['from_email'] !== '' ? $cfg['from_email'] : (string) setting('mail_from', $cfg['user'] ?: 'no-reply@localhost');
    if ($mode === 'smtp' && $cfg['user'] !== '' && valid_email($cfg['user']) && $cfg['from_email'] === '') {
        $fromEmail = $cfg['user']; // most providers only accept the mailbox you log in with as sender
    }
    $m = new PHPMailer(true);
    try {
        $m->CharSet = PHPMailer::CHARSET_UTF8;
        $m->XMailer = ' ';
        if ($mode === 'smtp') {
            $m->isSMTP();
            $m->Host = $cfg['host'];
            $m->Port = $cfg['port'] ?: 587;
            $m->Timeout = (int) SMTP_TIMEOUT;
            $m->SMTPDebug = 0;
            $secure = $cfg['secure'];
            if ($secure === 'ssl') {
                $m->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($secure === 'tls') {
                $m->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $m->SMTPSecure = '';
                $m->SMTPAutoTLS = false;
            }
            if ($cfg['user'] !== '') {
                $m->SMTPAuth = true;
                $m->Username = $cfg['user'];
                $m->Password = $cfg['pass'];
            }
        } else {
            $m->isMail();
        }
        $m->setFrom($fromEmail, !empty($opts['from_name']) ? (string) $opts['from_name'] : ($cfg['from_name'] ?: SMTP_FROM_NAME));
        $m->Sender = $fromEmail; // envelope sender (helps PHP mail() delivery on cPanel)
        $m->addAddress($toEmail, $toName);
        foreach ($cc as $c) {
            $m->addCC($c);
        }
        if (!empty($opts['reply_to'][0]) && valid_email($opts['reply_to'][0])) {
            $m->addReplyTo($opts['reply_to'][0], (string) ($opts['reply_to'][1] ?? ''));
        }
        foreach ($attach as $a) {
            $m->addAttachment($a[0], (string) ($a[1] ?? basename($a[0])));
        }
        $m->Subject = $subject;
        if ($html !== null) {
            $m->isHTML(true);
            $m->Body = $html;
            $m->AltBody = $text;
        } else {
            $m->isHTML(false);
            $m->Body = $text;
        }
        $m->send();
        return ['ok' => true, 'status' => 'sent', 'mode' => $mode, 'error' => null];
    } catch (MailerException $ex) {
        $err = mail_safe_error($m->ErrorInfo ?: $ex->getMessage());
    } catch (Throwable $t) {
        $err = mail_safe_error($t->getMessage());
    }
    error_log('[' . date('c') . "] mail to $toEmail failed: $err");
    return ['ok' => false, 'status' => 'failed', 'mode' => $mode, 'error' => $err];
}

/** Stores one attempt in email_logs. Never throws (a logging problem must not break a save). */
function email_log_write(array $r): void
{
    try {
        db()->prepare('INSERT INTO email_logs (module, record_id, event, recipient_user_id, recipient_name, recipient_email, subject, mail_mode, status, error_message, content_hash, triggered_by)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([
                $r['module'] ?? 'system', $r['record_id'] ?? null, $r['event'] ?? 'other', $r['recipient_user_id'] ?? null,
                mb_substr((string) ($r['recipient_name'] ?? ''), 0, 150) ?: null, mb_substr((string) ($r['recipient_email'] ?? ''), 0, 190) ?: null,
                mb_substr((string) ($r['subject'] ?? ''), 0, 255), $r['mode'] ?? mail_mode(), $r['status'] ?? 'failed',
                isset($r['error']) ? mb_substr((string) $r['error'], 0, 500) : null, $r['hash'] ?? null, current_user()['id'] ?? null,
            ]);
    } catch (Throwable $t) {
        error_log('email log failed: ' . $t->getMessage());
    }
}

/**
 * Responsive HTML email: table layout + inline styles (works in Outlook, Gmail and phones).
 * $rows = [label => value] rendered as a details table. All values are escaped here.
 */
function email_template(string $heading, string $greeting, array $paragraphs, array $rows, ?string $buttonUrl, string $buttonText, array $after = []): string
{
    $company = e(setting('company_name', 'Neeha IT Services'));
    $p = fn(string $t) => '<p style="margin:0 0 14px;font-size:15px;line-height:1.55;color:#1c2940">' . $t . '</p>';
    $body = $p(e($greeting));
    foreach ($paragraphs as $para) {
        $body .= $p(e($para));
    }
    if ($rows) {
        $body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:6px 0 20px;border:1px solid #e3e9f2;border-radius:8px">';
        $i = 0;
        foreach ($rows as $label => $value) {
            $bg = $i++ % 2 ? '#ffffff' : '#f6f9fd';
            $body .= '<tr><td style="padding:9px 12px;background:' . $bg . ';font-size:13px;color:#6e7c92;width:38%;vertical-align:top;border-bottom:1px solid #eef2f7">' . e($label) . '</td>'
                   . '<td style="padding:9px 12px;background:' . $bg . ';font-size:14px;color:#1c2940;vertical-align:top;border-bottom:1px solid #eef2f7;word-break:break-word">' . nl2br(e($value !== null && $value !== '' ? $value : '—')) . '</td></tr>';
        }
        $body .= '</table>';
    }
    foreach ($after as $para) {
        $body .= $p($para); // already-built HTML (escaped by the caller)
    }
    if ($buttonUrl) {
        $body .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:4px 0 22px"><tr><td style="border-radius:8px;background:#1758ba">'
               . '<a href="' . e($buttonUrl) . '" style="display:inline-block;padding:12px 22px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:8px">' . e($buttonText) . '</a></td></tr></table>'
               . '<p style="margin:0 0 14px;font-size:12px;color:#6e7c92;word-break:break-all">If the button does not work, open: <a href="' . e($buttonUrl) . '" style="color:#1758ba">' . e($buttonUrl) . '</a></p>';
    }
    $body .= $p('Regards,<br><b>Neeha IT ATS Team</b>');

    return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($heading) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#eef2f7;font-family:Segoe UI,Helvetica,Arial,sans-serif">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7"><tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;background:#ffffff;border-radius:12px;overflow:hidden">'
        . '<tr><td style="background:#0f2a4d;padding:18px 24px;color:#ffffff;font-size:19px;font-weight:700;letter-spacing:.3px">NEEHA <span style="color:#6bb8ff">ATS</span>'
        . '<div style="font-size:12px;font-weight:400;color:#b8c8de;margin-top:3px">' . $company . ' · Applicant Tracking System</div></td></tr>'
        . '<tr><td style="padding:24px 24px 8px"><h1 style="margin:0 0 16px;font-size:19px;line-height:1.35;color:#0f2a4d">' . e($heading) . '</h1>' . $body . '</td></tr>'
        . '<tr><td style="padding:14px 24px;background:#f6f9fd;font-size:12px;color:#6e7c92">This is an automatic message from Neeha IT ATS. Please do not reply to this email.</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/* ======================= Client Requirement notifications ======================= */

/** Fields compared to decide whether an edit is worth an "updated" email (column => label). */
function requirement_tracked_fields(): array
{
    return ['title' => 'Job Title', 'client_req_id' => 'Client Requirement ID', 'client_id' => 'Client Name', 'end_client' => 'End Client', 'payroll_company' => 'Payroll Company',
        'location' => 'Job Location', 'work_mode' => 'Work Mode', 'shift' => 'Shift', 'experience' => 'Experience Required', 'skills' => 'Mandatory Skills', 'preferred_skills' => 'Preferred Skills', 'job_description' => 'Full Job Description',
        'responsibilities' => 'Roles and Responsibilities', 'candidate_requirements' => 'Candidate Requirements', 'client_instructions' => 'Additional Client Instructions',
        'employment_type' => 'Employment Type', 'status' => 'Requirement Status', 'industry' => 'Industry', 'budget' => 'Budget / Commercial Terms',
        'joining' => 'Joining Timeline', 'interview_process' => 'Interview Process', 'certification' => 'Mandatory Certification',
        'openings' => 'Openings', 'notes' => 'Internal Recruiter Instructions', 'direct_submit_authorized' => 'Direct submission authorisation'];
}

/**
 * Emails several recruiters of one requirement. $plan = [user_id => 'new'|'reassigned'|'updated'].
 * Returns one combined ['status' => worst status, 'message' => summary for the toast].
 */
function notify_requirement_recruiters(int $reqId, array $plan, array $changed = []): array
{
    $by = ['sent' => [], 'logged' => [], 'failed' => [], 'skipped' => []];
    $notes = [];
    foreach ($plan as $uid => $event) {
        $res = notify_requirement_recruiter($reqId, $event, $changed, (int) $uid);
        if (isset($by[$res['status']])) {
            $by[$res['status']][] = $res['name'] ?? '';
            if ($res['status'] === 'skipped') {
                $notes[] = $res['message'];
            }
        }
    }
    $parts = [];
    if ($by['sent']) {
        $parts[] = 'Notification emailed to ' . implode(', ', $by['sent']) . '.';
    }
    if ($by['logged']) {
        $parts[] = 'Notification for ' . implode(', ', $by['logged']) . ' written to logs/mail.log (Mail mode is "Log", so no email was actually sent).';
    }
    if ($by['failed']) {
        $parts[] = 'The requirement was saved, but the email to ' . implode(', ', $by['failed']) . ' could not be sent (see Email Log).';
    }
    $parts = array_merge($parts, $notes);
    foreach (['failed', 'skipped', 'logged', 'sent'] as $s) {
        if ($by[$s]) {
            return ['status' => $s, 'message' => implode(' ', $parts)];
        }
    }
    return ['status' => 'none', 'message' => implode(' ', $parts)];
}

function requirement_changed_fields(array $before, array $after): array
{
    $changed = [];
    foreach (requirement_tracked_fields() as $col => $label) {
        if (!array_key_exists($col, $after)) {
            continue;
        }
        // v1.9.11: compared as text, so re-saving an old plain-text field in the editor is not reported as a change
        if (rich_compare_key((string) ($before[$col] ?? '')) !== rich_compare_key((string) ($after[$col] ?? ''))) {
            $changed[] = $label;
        }
    }
    return $changed;
}

/**
 * Emails one Assigned Recruiter ($userId) of a requirement. Call only AFTER the requirement is committed.
 * Returns ['status' => sent|logged|failed|skipped|none, 'message' => text safe to show the user, 'name' => recipient].
 * Never throws: a mail problem must never undo or block a saved requirement.
 */
function notify_requirement_recruiter(int $reqId, string $event, array $changed, int $userId): array
{
    try {
        if (setting('requirement_emails', '1') !== '1') {
            return ['status' => 'none', 'message' => ''];
        }
        $st = db()->prepare("SELECT r.*, c.name AS client_name,
                                    COALESCE(NULLIF(r.end_client, ''), ec.name) AS end_client_name,
                                    COALESCE(NULLIF(r.payroll_company, ''), pc.name) AS payroll_name,
                                    u.id AS rec_id, u.full_name AS rec_name, u.email AS rec_email, u.status AS rec_status,
                                    cu.full_name AS created_by_name,
                                    (SELECT GROUP_CONCAT(ru.full_name ORDER BY ru.full_name SEPARATOR ', ') FROM requirement_recruiters rr
                                       JOIN users ru ON ru.id = rr.user_id WHERE rr.requirement_id = r.id) AS all_recruiters
                             FROM requirements r
                             JOIN clients c ON c.id = r.client_id
                             LEFT JOIN clients ec ON ec.id = r.end_client_id
                             LEFT JOIN clients pc ON pc.id = r.payroll_client_id
                             LEFT JOIN users u ON u.id = ?
                             LEFT JOIN users cu ON cu.id = r.created_by
                             WHERE r.id = ? AND r.deleted_at IS NULL");
        $st->execute([$userId, $reqId]);
        $r = $st->fetch();
        if (!$r || !$r['rec_id']) {
            return ['status' => 'none', 'message' => ''];
        }
        $log = ['module' => 'requirements', 'record_id' => $reqId, 'event' => $event, 'recipient_user_id' => (int) $r['rec_id'],
                'recipient_name' => $r['rec_name'], 'recipient_email' => $r['rec_email']];
        $name = (string) $r['rec_name'];

        if ($r['rec_status'] !== 'active') {
            email_log_write($log + ['subject' => '', 'status' => 'skipped', 'error' => 'Recruiter account is inactive.']);
            return ['status' => 'skipped', 'name' => $name, 'message' => "No email sent to $name: the account is inactive."];
        }
        if (!valid_email($r['rec_email'])) {
            email_log_write($log + ['subject' => '', 'status' => 'skipped', 'error' => 'Recruiter has no valid email address.']);
            return ['status' => 'skipped', 'name' => $name, 'message' => "No email sent to $name: no valid email address in the user profile."];
        }

        $isUpdate = $event === 'updated';
        $subject = ($isUpdate ? 'Client Requirement Updated – ' : 'New Client Requirement Assigned – ') . $r['title'] . ' | Neeha IT ATS';
        $link = absolute_url('modules/requirements/index.php?view=' . $reqId);
        $location = trim((string) $r['location']) . ($r['work_mode'] ? ' (' . $r['work_mode'] . ')' : '');
        $rows = [
            'Requirement ID'      => $r['req_code'],
            'Client Requirement ID' => $r['client_req_id'] ?? '', // v1.9.13
            'Job Title'           => $r['title'],
            'Client Name'         => $r['client_name'],
            'End Client'          => $r['end_client_name'],
            'Payroll Company'     => $r['payroll_name'],
            'Job Location'        => $location,
            'Shift'               => $r['shift'] ?? '', // v1.9.22
            'Experience Required' => $r['experience'],
            'Mandatory Skills'    => rich_to_text($r['skills']), // v1.9.11: formatted fields as plain text
            'Preferred Skills'    => rich_to_text($r['preferred_skills'] ?? ''),
            'Employment Type'     => $r['employment_type'] ?? '',
            'Assigned Recruiter'  => $r['all_recruiters'] ?: $name,
            'Requirement Status'  => $r['status'],
            'Created By'          => $r['created_by_name'] ?: '—',
            'Created Date'        => fmt_date($r['created_at'], true),
        ];
        $intro = match ($event) {
            'updated'    => 'A Client Requirement assigned to you in the Neeha IT Applicant Tracking System has been updated.',
            'reassigned' => 'A Client Requirement has been assigned to you in the Neeha IT Applicant Tracking System.',
            default      => 'A new Client Requirement has been assigned to you in the Neeha IT Applicant Tracking System.',
        };
        $paras = [$intro];
        if ($isUpdate && $changed) {
            $paras[] = 'Updated: ' . implode(', ', $changed) . '.';
        }
        $paras[] = 'Requirement Details:';
        $after = ['<b>Action Required:</b><br>' . e($isUpdate
            ? 'Please log in to Neeha IT ATS to review the updated requirement.'
            : 'Please log in to Neeha IT ATS to review the requirement and start the recruitment process.')];
        $html = email_template($isUpdate ? 'Client Requirement Updated' : 'New Client Requirement Assigned', "Dear $name,", $paras, $rows, $link, 'View Requirement', $after);

        $text = "Dear $name,\n\n" . implode("\n\n", $paras) . "\n\n";
        foreach ($rows as $k => $v) {
            $text .= "* $k: " . ($v !== null && $v !== '' ? $v : '—') . "\n";
        }
        $text .= "\nAction Required:\n" . ($isUpdate ? 'Please log in to Neeha IT ATS to review the updated requirement.' : 'Please log in to Neeha IT ATS to review the requirement and start the recruitment process.')
               . "\n\nView Requirement: $link\n\nRegards,\nNeeha IT ATS Team\n";

        // Duplicate guard: the same message to the same person within 10 minutes is sent once
        $hash = hash('sha256', $event . '|' . $r['rec_id'] . '|' . $r['rec_email'] . '|' . $subject . '|' . $text);
        $dup = db()->prepare("SELECT 1 FROM email_logs WHERE content_hash = ? AND status IN ('sent','logged') AND created_at >= (NOW() - INTERVAL 10 MINUTE) LIMIT 1");
        $dup->execute([$hash]);
        if ($dup->fetchColumn()) {
            return ['status' => 'none', 'name' => $name, 'message' => "$name was already notified about this."];
        }

        $res = mailer_send((string) $r['rec_email'], $name, $subject, $html, $text);
        email_log_write($log + ['subject' => $subject, 'status' => $res['status'], 'mode' => $res['mode'], 'error' => $res['error'], 'hash' => $hash]);
        log_activity('requirements', 'email', "Email ({$event}) for {$r['req_code']} to $name: {$res['status']}", $reqId);

        return ['status' => $res['status'] === 'sent' || $res['status'] === 'logged' ? $res['status'] : 'failed', 'name' => $name, 'message' => ''];
    } catch (Throwable $t) {
        error_log('[' . date('c') . '] requirement notification failed: ' . $t->getMessage());
        email_log_write(['module' => 'requirements', 'record_id' => $reqId, 'event' => $event, 'subject' => '', 'status' => 'failed', 'error' => mail_safe_error($t->getMessage())]);
        return ['status' => 'failed', 'message' => 'The requirement was saved, but the notification email could not be sent. The failure is recorded in the email log.'];
    }
}
