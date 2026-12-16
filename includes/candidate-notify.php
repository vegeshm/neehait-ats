<?php
/**
 * v1.9.3 - "New candidate added" email.
 * Sent once, right after a candidate added through Add Candidate is committed to the database.
 * Never sent on edit, CSV import or Candidate Database links. Never throws: a mail problem cannot undo the save.
 * Date of Birth and PAN are deliberately left out of the email (personal data).
 */

const NEW_CANDIDATE_EMAIL_DEFAULT = 'visitchaitanya2005@gmail.com';

function notify_new_candidate(int $candidateId): array
{
    $log = ['module' => 'candidates', 'record_id' => $candidateId, 'event' => 'new_candidate'];
    try {
        if (setting('new_candidate_emails', '1') !== '1') {
            return ['status' => 'none', 'message' => ''];
        }
        $to = trim((string) setting('new_candidate_email_to', NEW_CANDIDATE_EMAIL_DEFAULT));
        $log += ['recipient_email' => $to];
        if (!valid_email($to)) {
            email_log_write($log + ['subject' => '', 'status' => 'skipped', 'error' => 'No valid recipient in Settings > New candidate email.']);
            return ['status' => 'skipped', 'message' => 'Candidate saved. No notification email sent: the recipient address in Settings is not valid.'];
        }
        // Once per candidate: if an email for this candidate already went out (or was logged), do nothing.
        $dup = db()->prepare("SELECT 1 FROM email_logs WHERE module = 'candidates' AND record_id = ? AND event = 'new_candidate' AND status IN ('sent','logged') LIMIT 1");
        $dup->execute([$candidateId]);
        if ($dup->fetchColumn()) {
            return ['status' => 'none', 'message' => ''];
        }
        $st = db()->prepare("SELECT c.*, r.req_code, r.title AS requirement_title, rc.full_name AS recruiter_name, cb.full_name AS created_by_name
                             FROM candidates c LEFT JOIN requirements r ON r.id = c.requirement_id
                             LEFT JOIN users rc ON rc.id = c.recruiter_id LEFT JOIN users cb ON cb.id = c.created_by
                             WHERE c.id = ? AND c.deleted_at IS NULL");
        $st->execute([$candidateId]);
        $c = $st->fetch();
        if (!$c) {
            return ['status' => 'none', 'message' => ''];
        }
        $rows = [
            'Date'                => $c['sourced_on'] ? fmt_date($c['sourced_on']) : fmt_date($c['created_at']),
            'Candidate Code'      => $c['cand_code'],
            'Candidate Name'      => $c['full_name'],
            'Requirement'         => $c['req_code'] ? $c['req_code'] . ' – ' . $c['requirement_title'] : '',
            'Skills'              => $c['skills'],
            'Contact Number'      => $c['phone'],
            'Alternate Number'    => $c['alternate_phone'],
            'Email'               => $c['email'],
            'Current Company'     => $c['current_company'],
            'Total Experience'    => $c['experience'],
            'Relevant Experience' => $c['relevant_experience'],
            'Current CTC'         => $c['current_ctc'],
            'Expected CTC'        => $c['expected_ctc'],
            'Notice Period'       => $c['notice_period'],
            'Current Location'    => $c['current_location'],
            'Preferred Location'  => $c['preferred_locations'],
            'Certification'       => $c['certification'],
            'Status'              => $c['status'],
            'Recruiter'           => $c['recruiter_name'],
            'Added By'            => $c['created_by_name'],
            'Added On'            => fmt_date($c['created_at'], true),
            'Resume'              => $c['resume_file'] ? 'Uploaded (' . $c['resume_original'] . ')' : 'Not uploaded',
        ];
        $rows = array_filter($rows, fn($v) => $v !== null && $v !== '');
        $subject = 'New Candidate Added – ' . $c['full_name'] . ($c['req_code'] ? ' · ' . $c['req_code'] : '') . ' | Neeha IT ATS';
        $intro = 'A new candidate has been added to Neeha IT ATS' . ($c['created_by_name'] ? ' by ' . $c['created_by_name'] : '') . '.';
        $link = absolute_url('modules/candidates/index.php?view=' . $candidateId);
        $html = email_template('New Candidate Added', 'Hello,', [$intro], $rows, $link, 'Open Candidate');
        $text = "Hello,\n\n$intro\n\n";
        foreach ($rows as $k => $v) {
            $text .= "* $k: $v\n";
        }
        $text .= "\nOpen Candidate: $link\n\nRegards,\nNeeha IT ATS Team\n";

        $res = mailer_send($to, '', $subject, $html, $text);
        email_log_write($log + ['subject' => $subject, 'status' => $res['status'], 'mode' => $res['mode'], 'error' => $res['error']]);
        return match ($res['status']) {
            'sent'   => ['status' => 'sent', 'message' => "Candidate saved. Notification email sent to $to."],
            'logged' => ['status' => 'logged', 'message' => "Candidate saved. Notification email written to logs/mail.log (Mail mode is \"Log\", so no email was actually sent)."],
            default  => ['status' => 'failed', 'message' => 'Candidate saved, but the notification email could not be sent (see Email Log).'],
        };
    } catch (Throwable $t) {
        error_log('[' . date('c') . '] new candidate notification failed: ' . $t->getMessage());
        email_log_write($log + ['subject' => '', 'status' => 'failed', 'error' => mail_safe_error($t->getMessage())]);
        return ['status' => 'failed', 'message' => 'Candidate saved, but the notification email could not be sent. The failure is recorded in the Email Log.'];
    }
}
