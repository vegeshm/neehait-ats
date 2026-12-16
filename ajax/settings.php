<?php
/** Application settings. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_ajax_post();
require_perm('settings', 'edit');

$fields = [
    'app_name' => ['App name', 60], 'company_name' => ['Company name', 120], 'tagline' => ['Sidebar tagline', 120],
    'page_subtitle' => ['Page subtitle', 200], 'submission_rule' => ['Client submission rule', 2000], 'recruiter_message' => ['Recruiter message', 2000],
    'rows_per_page' => ['Rows per page', 3, 5, 100], 'session_timeout_minutes' => ['Session timeout', 4, 5, 1440],
    'remember_me_days' => ['Remember me days', 3, 1, 365], 'login_max_attempts' => ['Login attempts', 3, 3, 50],
    'login_lockout_minutes' => ['Lockout minutes', 4, 1, 1440], 'reset_token_minutes' => ['Reset link minutes', 4, 10, 1440],
    'resume_max_mb' => ['Resume size', 3, 1, 50], 'mail_mode' => ['Mail mode', 4], 'mail_from' => ['Mail from', 190],
    'requirement_emails' => ['Requirement emails', 1],
    'followup_stale_days' => ['Follow-up days', 2, 1, 90], 'duplicate_client_days' => ['Duplicate submission days', 3, 0, 730], 'whatsapp_country_code' => ['Country code', 4, 1, 9999],
    'new_candidate_emails' => ['New candidate email', 1], 'new_candidate_email_to' => ['New candidate email to', 190],
    'interview_emails' => ['Interview emails', 1], 'interview_reminder_hours' => ['Reminder hours', 2, 1, 72],
    'hours_per_month' => ['Hours per month', 3, 1, 744], 'days_per_month' => ['Days per month', 2, 1, 31],
    'smtp_host' => ['SMTP server', 190], 'smtp_port' => ['SMTP port', 5, 1, 65535], 'smtp_secure' => ['Encryption', 4],
    'smtp_user' => ['SMTP username', 190], 'smtp_from_email' => ['Sender email', 190], 'smtp_from_name' => ['Sender name', 100],
];
$errors = [];
$save = [];
foreach ($fields as $k => $f) {
    $v = input($k, $f[1] > 10 ? $f[1] : 100);
    if ($k === 'smtp_port' && $v === '') {
        $v = '465';
    }
    if (isset($f[2])) {
        if (!ctype_digit($v) || (int) $v < $f[2] || (int) $v > $f[3]) {
            $errors[$k] = "{$f[0]} must be a number from {$f[2]} to {$f[3]}.";
        }
    } elseif ($k === 'mail_mode' && !in_array($v, MAIL_MODES, true)) {
        $errors[$k] = 'Choose a mail mode.';
    } elseif ($k === 'mail_mode' && $v === 'smtp' && SMTP_HOST === '' && input('smtp_host', 190) === '') {
        $errors['smtp_host'] = 'Enter the SMTP server to use SMTP mode.';
    } elseif ($k === 'smtp_host' && $v !== '' && !preg_match('/^[A-Za-z0-9.-]+$/', $v)) {
        $errors[$k] = 'Enter a server name like mail.neehaitservices.com.';
    } elseif ($k === 'smtp_secure' && !in_array($v, ['ssl', 'tls', 'none'], true)) {
        $errors[$k] = 'Choose the encryption.';
    } elseif (in_array($k, ['smtp_from_email'], true) && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
        $errors[$k] = 'Enter a valid email address.';
    } elseif (in_array($k, ['requirement_emails', 'interview_emails', 'new_candidate_emails'], true) && !in_array($v, ['0', '1'], true)) {
        $errors[$k] = 'Choose Yes or No.';
    } elseif ($k === 'new_candidate_email_to' && ($v === '' ? input('new_candidate_emails', 1) === '1' : !filter_var($v, FILTER_VALIDATE_EMAIL))) {
        $errors[$k] = 'Enter a valid email address (or set "Email when a new candidate is added" to No).';
    } elseif ($k === 'mail_from' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
        $errors[$k] = 'Enter a valid sender email.';
    } elseif ($k === 'mail_from' && input('mail_mode', 10) === 'mail' && preg_match('/@(localhost|.*\.(local|test|invalid|example))$/i', $v)) {
        $errors[$k] = 'For PHP mail() use an address at your website\'s domain, e.g. no-reply@neehaitservices.com.';
    } elseif (in_array($k, ['app_name', 'company_name'], true) && $v === '') {
        $errors[$k] = "{$f[0]} is required.";
    }
    $save[$k] = $v;
}
if ($errors) {
    json_error('Please fix the highlighted fields.', 422, $errors);
}
// SMTP password: write-only. Blank keeps the saved one; "clear" box removes it.
$pass = isset($_POST['smtp_pass']) && is_string($_POST['smtp_pass']) ? str_replace(["\0", "\r", "\n"], '', $_POST['smtp_pass']) : '';
if ($pass !== '') {
    $save['smtp_pass'] = mb_substr($pass, 0, 255);
} elseif (!empty($_POST['smtp_pass_clear'])) {
    $save['smtp_pass'] = '';
}
$st = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
foreach ($save as $k => $v) {
    $st->execute([$k, $v]);
}
log_activity('settings', 'edit', 'Updated application settings');
json_ok([], 'Settings saved.');
