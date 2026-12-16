<?php
/**
 * Email tools for administrators.
 *   POST action=test   sends a test message to the signed-in user's own address (CSRF required)
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_ajax_post();
require_perm('settings', 'edit');

if (($_POST['action'] ?? '') !== 'test') {
    json_error('Unknown action.', 400);
}
$to = (string) $user['email'];
if (!valid_email($to)) {
    json_error('Your user profile has no valid email address.', 422);
}
$subject = 'Test email | Neeha IT ATS';
$text = "Dear {$user['full_name']},\n\nThis is a test message from Neeha IT ATS. If you can read it, email delivery works.\n\nRegards,\nNeeha IT ATS Team\n";
$html = email_template('Test email', "Dear {$user['full_name']},", ['This is a test message from Neeha IT ATS. If you can read it, email delivery works.',
    'Mode: ' . mail_mode() . (mail_mode() === 'smtp' ? ' · Server: ' . smtp_conf()['host'] . ':' . smtp_conf()['port'] : '')], [], null, '');
$res = mailer_send($to, (string) $user['full_name'], $subject, $html, $text);
email_log_write(['module' => 'system', 'event' => 'test', 'recipient_user_id' => (int) $user['id'], 'recipient_name' => $user['full_name'],
    'recipient_email' => $to, 'subject' => $subject, 'status' => $res['status'], 'mode' => $res['mode'], 'error' => $res['error']]);
log_activity('settings', 'email', 'Sent a test email: ' . $res['status']);

$msg = match ($res['status']) {
    'sent'   => "Test email sent to $to. Check the inbox (and spam folder).",
    'logged' => 'Mail mode is "Log": the test message was written to logs/mail.log, not sent. Choose SMTP to send real email.',
    default  => 'The test email could not be sent.' . (is_admin() ? ' See the error in the email log below.' : ''),
};
json_ok(['status' => $res['status']], $msg);
