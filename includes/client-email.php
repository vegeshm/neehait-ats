<?php
/**
 * Client submission email (v1.8.0): sends a candidate's profile summary (and resume) to the
 * client the submission was made to. The routing rule is kept: the email goes to the
 * submission's "Submitted To" client, and addresses of other End Clients are refused.
 */
defined('APP_ROOT') or exit;

/** Submission + candidate + requirement + client details the email is built from (null if no access). */
function client_email_context(int $subId): ?array
{
    $sub = entity_find('submissions', $subId, true);
    if (!$sub) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM candidates WHERE id = ?');
    $st->execute([$sub['candidate_id']]);
    $cand = $st->fetch() ?: [];
    $st = db()->prepare('SELECT * FROM requirements WHERE id = ?');
    $st->execute([$sub['requirement_id']]);
    $req = $st->fetch() ?: [];
    $st = db()->prepare('SELECT * FROM clients WHERE id = ?');
    $st->execute([$sub['submitted_to_client_id']]);
    $client = $st->fetch() ?: [];
    return ['sub' => $sub, 'cand' => $cand, 'req' => $req, 'client' => $client];
}

/** Editable draft: to, cc, subject and a plain-text body. */
function client_email_draft(array $ctx, bool $withCtc, bool $withContact): array
{
    $me = current_user();
    $c = $ctx['cand'];
    $r = $ctx['req'];
    $client = $ctx['client'];
    $company = (string) setting('company_name', 'Neeha IT Services');
    $contact = trim((string) ($client['contact_person'] ?? ''));
    $lines = [
        'Candidate name'   => $c['full_name'] ?? '',
        'Total experience' => $c['experience'] ?? '',
        'Current location' => $c['current_location'] ?? '',
        'Notice period'    => $c['notice_period'] ?? '',
        'Key skills'       => mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string) ($c['skills'] ?? ''))), 0, 400, '…'),
        'Certification'    => $c['certification'] ?? '',
    ];
    if ($withCtc) {
        $lines['Current CTC'] = $c['current_ctc'] ?? '';
        $lines['Expected CTC'] = $c['expected_ctc'] ?? '';
    }
    if ($withContact) {
        $lines['Mobile'] = $c['phone'] ?? '';
        $lines['Email'] = $c['email'] ?? '';
    }
    // Which mandatory skills of the requirement the profile shows (same rules as the match score)
    $terms = match_requirement_terms($r);
    $fit = $terms['mandatory'] ? match_score(['skills' => $c['skills'] ?? '', 'certification' => $c['certification'] ?? ''], $terms) : null;

    $body = 'Dear ' . ($contact !== '' ? $contact : (($client['name'] ?? '') . ' Team')) . ",\n\n"
          . 'Please find below the profile of ' . ($c['full_name'] ?? 'the candidate') . ' for the ' . ($r['title'] ?? '') . ' position'
          . client_email_refs($r) . ".\n\n";
    foreach ($lines as $k => $v) {
        if (trim((string) $v) !== '') {
            $body .= "• $k: " . trim((string) $v) . "\n";
        }
    }
    if ($fit && $fit['matched']) {
        $body .= '• Matches the required skills: ' . implode(', ', array_map(fn($s) => mb_convert_case($s, MB_CASE_TITLE), array_slice($fit['matched'], 0, 10))) . "\n";
    }
    // v1.9.11: the Candidate Profile Summary (plain text in the email)
    $summary = rich_to_text($c['profile_summary'] ?? '');
    if ($summary !== '') {
        $body .= "\nProfile summary:\n" . mb_strimwidth($summary, 0, 3000, '…') . "\n";
    }
    $body .= "\n" . (!empty($c['resume_file']) ? "The candidate's resume is attached.\n\n" : '')
           . "Please let us know your feedback and suitable interview slots.\n\n"
           . "Regards,\n" . $me['full_name'] . "\n" . $company . (valid_email($me['email'] ?? '') ? "\n" . $me['email'] : '') . "\n";

    return [
        'to'          => (string) ($client['email'] ?? ''),
        'to_name'     => $contact !== '' ? $contact : (string) ($client['name'] ?? ''),
        'client_name' => (string) ($client['name'] ?? ''),
        'client_type' => (string) ($client['type'] ?? ''),
        'cc'          => valid_email($me['email'] ?? '') ? (string) $me['email'] : '',
        // v1.9.13: the client's own Requirement ID leads the subject when it is saved
        'subject'     => 'Profile Submission – ' . ($r['title'] ?? '') . (trim((string) ($r['client_req_id'] ?? '')) !== '' ? ' (' . trim($r['client_req_id']) . ')' : (!empty($r['req_code']) ? ' (' . $r['req_code'] . ')' : '')) . ' – ' . ($c['full_name'] ?? ''),
        'body'        => $body,
        'has_resume'  => !empty($c['resume_file']),
        'resume_name' => (string) ($c['resume_original'] ?? ''),
        'status'      => (string) $ctx['sub']['status'],
        'emailed_at'  => $ctx['sub']['client_emailed_at'] ?? null,
    ];
}

/** "a@x.com, b@y.com; c@z.com" -> valid unique addresses (or an error message). */
function client_email_list(string $raw, int $max, string $label, bool $required): array
{
    $out = [];
    foreach (preg_split('/[\s,;]+/', trim($raw)) as $a) {
        if ($a === '') {
            continue;
        }
        if (!valid_email($a)) {
            return [null, "\"$a\" in $label is not a valid email address."];
        }
        $out[strtolower($a)] = $a;
    }
    if ($required && !$out) {
        return [null, "Enter the client's email address in $label."];
    }
    if (count($out) > $max) {
        return [null, "At most $max addresses in $label."];
    }
    return [array_values($out), null];
}

/**
 * Routing rule: an address that belongs to an End Client in the Client Directory (same address, or the
 * same company domain) may only be used when the submission itself went to that End Client
 * (direct submission authorised on the requirement). Returns an error message or null.
 */
function client_email_route_problem(array $ctx, array $addresses): ?string
{
    $toId = (int) $ctx['sub']['submitted_to_client_id'];
    $public = ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'rediffmail.com', 'live.com', 'icloud.com', 'yahoo.co.in'];
    $own = strtolower((string) substr(strrchr((string) ($ctx['client']['email'] ?? ''), '@') ?: '', 1));
    $rows = db()->query("SELECT id, name, email FROM clients WHERE deleted_at IS NULL AND type = 'End Client' AND email IS NOT NULL AND email <> ''")->fetchAll();
    // v1.9.4: an end client can have several email addresses; check all of them
    $more = $rows ? client_all_emails(array_column($rows, "id")) : [];
    $byId = array_column($rows, null, 'id');
    foreach ($more as $cid => $list) {
        foreach ($list as $em) {
            if (strcasecmp($em, (string) $byId[$cid]['email']) !== 0) {
                $rows[] = ['id' => $cid, 'name' => $byId[$cid]['name'], 'email' => $em];
            }
        }
    }
    foreach ($addresses as $a) {
        $a = strtolower($a);
        $dom = substr(strrchr($a, '@'), 1);
        foreach ($rows as $ec) {
            if ((int) $ec['id'] === $toId) {
                continue;
            }
            $ecMail = strtolower($ec['email']);
            $ecDom = substr(strrchr($ecMail, '@'), 1);
            if ($a === $ecMail || ($dom === $ecDom && !in_array($dom, $public, true) && $dom !== $own)) {
                return "$a belongs to the end client {$ec['name']}. Profiles go to {$ctx['client']['name']} only, unless direct submission to the end client is authorised and recorded on the submission.";
            }
        }
    }
    return null;
}

/** Sends the email. Returns ['status', 'message']; throws InvalidArgumentException for input problems. */
function client_email_send(int $subId, array $in): array
{
    $ctx = client_email_context($subId);
    if (!$ctx) {
        throw new DomainException('Submission not found, or you do not have access to it.');
    }
    $str = fn(string $k, int $max) => mb_substr(trim(str_replace("\0", '', is_string($in[$k] ?? null) ? $in[$k] : '')), 0, $max);
    $errors = [];
    [$to, $e1] = client_email_list($str('to', 1000), 5, 'To', true);
    [$cc, $e2] = client_email_list($str('cc', 1000), 5, 'Cc', false);
    if ($e1) {
        $errors['to'] = $e1;
    }
    if ($e2) {
        $errors['cc'] = $e2;
    }
    $subject = trim(preg_replace('/[\r\n]+/', ' ', $str('subject', 200)));
    $body = str_replace("\r\n", "\n", $str('body', 10000));
    if ($subject === '') {
        $errors['subject'] = 'Enter a subject.';
    }
    if (trim($body) === '') {
        $errors['body'] = 'Write the message.';
    }
    if (!$errors && ($route = client_email_route_problem($ctx, array_merge($to, $cc)))) {
        $errors['to'] = $route;
    }
    if ($errors) {
        $ex = new ValidationError('Please fix the highlighted fields.');
        $ex->errors = $errors;
        throw $ex;
    }
    $me = current_user();
    $attach = [];
    $c = $ctx['cand'];
    if (!empty($in['attach_resume']) && !empty($c['resume_file'])) {
        $path = UPLOAD_DIR . '/' . basename((string) $c['resume_file']);
        if (is_file($path)) {
            $ext = strtolower(pathinfo((string) $c['resume_file'], PATHINFO_EXTENSION));
            $attach[] = [$path, preg_replace('/[^\w\-]+/u', '_', (string) $c['full_name']) . '_Resume.' . $ext];
        }
    }
    $company = (string) setting('company_name', 'Neeha IT Services');
    $html = '<!doctype html><html><head><meta charset="utf-8"></head><body style="font-family:Segoe UI,Helvetica,Arial,sans-serif;font-size:14px;line-height:1.55;color:#1c2940">'
          . nl2br(e($body)) . '</body></html>';
    $opts = ['cc' => array_slice($cc, 0), 'reply_to' => [valid_email($me['email'] ?? '') ? $me['email'] : '', $me['full_name']],
             'from_name' => $me['full_name'] . ' – ' . $company, 'attachments' => $attach];
    // Extra To addresses go as Cc (the first one is the main recipient)
    $opts['cc'] = array_values(array_unique(array_merge(array_slice($to, 1), $cc)));
    $res = mailer_send($to[0], (string) ($ctx['client']['contact_person'] ?: $ctx['client']['name']), $subject, $html, $body, $opts);
    email_log_write(['module' => 'submissions', 'record_id' => $subId, 'event' => 'client_submission', 'recipient_name' => $ctx['client']['name'] ?? '',
                     'recipient_email' => implode(', ', $to), 'subject' => $subject, 'status' => $res['status'], 'mode' => $res['mode'], 'error' => $res['error']]);
    if (!in_array($res['status'], ['sent', 'logged'], true)) {
        return ['status' => 'failed', 'message' => 'The email could not be sent: ' . ($res['error'] ?: 'unknown error') . '. Nothing was changed; you can copy the text and send it from your mailbox.'];
    }

    $sub = $ctx['sub'];
    $pdo = db();
    $pdo->beginTransaction();
    $newStatus = $sub['status'];
    if (!empty($in['move_status']) && $sub['status'] === 'Submitted') {
        $newStatus = 'Client Review';
        $pdo->prepare("UPDATE submissions SET status = 'Client Review' WHERE id = ?")->execute([$subId]);
    }
    $pdo->prepare('UPDATE submissions SET client_emailed_at = NOW(), client_emailed_by = ? WHERE id = ?')->execute([$me['id'], $subId]);
    $pdo->prepare('INSERT INTO submission_history (submission_id, old_status, new_status, note, user_id) VALUES (?,?,?,?,?)')
        ->execute([$subId, $sub['status'], $newStatus, mb_substr('Profile emailed to ' . ($ctx['client']['name'] ?? 'client') . ' (' . implode(', ', $to) . ')' . ($attach ? ' with resume' : ''), 0, 500), $me['id']]);
    $pdo->commit();
    log_activity('submissions', 'email', "Profile of {$sub['candidate_name']} ({$sub['sub_code']}) emailed to {$ctx['client']['name']}" . ($attach ? ' with resume' : '') . ": {$res['status']}", $subId);

    $msg = $res['status'] === 'sent' ? 'Profile emailed to ' . implode(', ', $to) . '.'
        : 'Mail mode is "Log": the email was written to logs/mail.log and not actually sent.';
    if ($newStatus !== $sub['status']) {
        $msg .= ' Status set to Client Review.';
    }
    return ['status' => $res['status'], 'message' => $msg];
}

/** v1.9.13: " (your ref. JR-123, our ref. NEEHA-REQ-0001)" for the email body; either part only when saved. */
function client_email_refs(array $r): string
{
    $parts = [];
    if (trim((string) ($r['client_req_id'] ?? '')) !== '') {
        $parts[] = 'your ref. ' . trim($r['client_req_id']);
    }
    if (!empty($r['req_code'])) {
        $parts[] = 'our ref. ' . $r['req_code'];
    }
    return $parts ? ' (' . implode(', ', $parts) . ')' : '';
}
