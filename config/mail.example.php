<?php
/**
 * Neeha IT ATS - SMTP settings (used when Settings -> Email -> Mail mode = "SMTP").
 * Example file: copy to config/mail.php and fill in real values. mail.php is not in git. The config folder is
 * blocked from the web by config/.htaccess. Passwords are never shown in the app.
 *
 * Examples
 *   Gmail / Google Workspace : smtp.gmail.com,   587, 'tls'  (use an App Password)
 *   Microsoft 365 / Outlook  : smtp.office365.com, 587, 'tls'
 *   cPanel mailbox           : mail.yourdomain.com, 465, 'ssl'  (or 587, 'tls')
 */
defined('APP_ROOT') or exit;

if (APP_IS_LOCAL) {
    // ---- Local XAMPP ----
    define('SMTP_HOST', '');          // e.g. 'smtp.gmail.com'  (blank = SMTP not configured)
    define('SMTP_PORT', 587);
    define('SMTP_SECURE', 'tls');     // 'tls' = STARTTLS (587), 'ssl' = SMTPS (465), '' = none
    define('SMTP_USER', '');          // full mailbox address
    define('SMTP_PASS', '');
} else {
    // ---- Live hosting ----
    define('SMTP_HOST', '');
    define('SMTP_PORT', 587);
    define('SMTP_SECURE', 'tls');
    define('SMTP_USER', '');
    define('SMTP_PASS', '');
}

// Sender shown on emails. Blank = the "Sender address" saved in Settings.
// Many providers require this to be the same mailbox as SMTP_USER.
define('SMTP_FROM_EMAIL', '');
define('SMTP_FROM_NAME', 'Neeha IT ATS');
define('SMTP_TIMEOUT', 15);           // seconds
