<?php
/**
 * Neeha IT ATS - application configuration.
 * The same file works on both servers: it picks the settings by the address
 * the site is opened on (localhost = XAMPP, anything else = live hosting).
 * Example file: copy to config/config.php and fill in real values. config.php is not in git.
 */
defined('APP_ROOT') or define('APP_ROOT', dirname(__DIR__));

$__host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost'));
define('APP_IS_LOCAL', PHP_SAPI === 'cli' || in_array($__host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($__host, '.local') || str_ends_with($__host, '.test'));

if (APP_IS_LOCAL) {
    // ---- Local XAMPP: http://localhost/neehait_ats/ ----
    define('DB_HOST', 'localhost');
    define('DB_PORT', 3306);
    define('DB_NAME', 'CHANGE_ME');
    define('DB_USER', 'CHANGE_ME');
    define('DB_PASS', 'CHANGE_ME');
} else {
    // ---- Live: https://neehaitservices.com/neehait_ats/ (cPanel MySQL) ----
    define('DB_HOST', 'localhost');
    define('DB_PORT', 3306);
    define('DB_NAME', 'CHANGE_ME');
    define('DB_USER', 'CHANGE_ME');
    define('DB_PASS', 'CHANGE_ME');
}
unset($__host);

// ---- Application ----
// URL path of the app. Leave '' to detect it automatically (/neehait_ats on both servers).
define('APP_BASE_URL', '');
// Set to true only while developing: shows PHP errors in the browser.
define('APP_DEBUG', false);
define('APP_TIMEZONE', 'Asia/Kolkata');

// ---- Files ----
define('UPLOAD_DIR', APP_ROOT . '/uploads/resumes');
define('LOG_DIR',    APP_ROOT . '/logs');
