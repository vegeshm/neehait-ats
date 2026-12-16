<?php
/**
 * Loaded first by every page and AJAX endpoint.
 * Sets up error handling, the session, the database and the auth helpers.
 */
define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.9.40');

require APP_ROOT . '/config/config.php';
require APP_ROOT . '/config/database.php';
require APP_ROOT . '/includes/functions.php';
require APP_ROOT . '/includes/auth.php';
require APP_ROOT . '/includes/permissions.php';
require APP_ROOT . '/includes/modules.php';
require APP_ROOT . '/includes/crud.php';
require APP_ROOT . '/includes/candidate-db.php';
require APP_ROOT . '/includes/mailer.php';
require APP_ROOT . '/includes/interviews.php';
require APP_ROOT . '/includes/candidate-notify.php';
require APP_ROOT . '/includes/reports.php';
require APP_ROOT . '/includes/client-email.php';
require APP_ROOT . '/includes/match.php';
require APP_ROOT . '/includes/resume-parse.php';
require APP_ROOT . '/includes/client-links.php';
require APP_ROOT . '/includes/placements.php';
require APP_ROOT . '/includes/client-contacts.php';
require APP_ROOT . '/includes/activity-report.php'; // v1.9.7
require APP_ROOT . '/includes/rich-text.php'; // v1.9.11 rich text editor

date_default_timezone_set(APP_TIMEZONE);

// ---- Errors: never show details to users; log them instead ----
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', LOG_DIR . '/php-error.log');

set_exception_handler(function (Throwable $e) {
    error_log('[' . date('c') . '] ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (is_ajax()) {
        json_error(APP_DEBUG ? $e->getMessage() : 'Something went wrong on the server. Please try again.', 500);
    }
    http_response_code(500);
    $msg = APP_DEBUG ? e($e->getMessage()) : 'Something went wrong on the server. Please try again, or contact your administrator.';
    if ($e instanceof PDOException && !APP_DEBUG) {
        // Say which part is wrong (never shows the password)
        $code = (int) ($e->errorInfo[1] ?? $e->getCode());
        $msg = match ($code) {
            1045 => 'MySQL refused the username or password in config/config.php (error 1045). Check DB_USER and DB_PASS.',
            1044 => 'The MySQL user in config/config.php has no access to the database "' . e(DB_NAME) . '" (error 1044). Check DB_NAME (on cPanel it starts with your account prefix) and add the user to that database with ALL PRIVILEGES.',
            1049 => 'The database "' . e(DB_NAME) . '" does not exist (error 1049). Check DB_NAME in config/config.php.',
            1054, 1146 => 'The database is missing the latest update for this version of the app (error ' . $code . '). In phpMyAdmin select the database "' . e(DB_NAME) . '", click Import and import the newest file from the app\'s database/migrations folder (for v1.6: 006_candidate_database.sql). Your data is not affected.',
            2002, 2003, 2005 => 'Cannot connect to the MySQL server at "' . e(DB_HOST) . '" (error ' . $code . '). On XAMPP start MySQL; on hosting use the DB host your provider gives (usually localhost).',
            default => 'The database is not reachable (error ' . $code . '). Check MySQL and the database settings in config/config.php.',
        };
    }
    echo '<!doctype html><meta charset="utf-8"><title>Error</title><div style="font-family:Segoe UI,Arial;max-width:560px;margin:80px auto;padding:24px;border:1px solid #e3e9f2;border-radius:14px;color:#1c2940"><h2 style="margin-top:0">Error</h2><p>' . $msg . '</p></div>';
    exit;
});

// ---- Secure session ----
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
session_name('NEEHAATS');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => (base_url() ?: '') . '/',
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

// ---- Not installed yet? Send everything to the setup page ----
if (!defined('SKIP_INSTALL_CHECK') && !app_installed()) {
    if (is_ajax()) {
        json_error('The application is not installed yet. Open setup.php.', 503);
    }
    redirect('setup.php');
}
