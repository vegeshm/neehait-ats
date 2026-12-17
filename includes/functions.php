<?php
/** Shared helpers: escaping, URLs, settings, CSRF, JSON responses, audit log, mail. */
defined('APP_ROOT') or exit;

/** HTML-escape for output. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Escape, then turn **bold** into <b>bold</b> (used for admin-edited notices). */
function rich($text): string
{
    return nl2br(preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', e($text)));
}

function base_url(): string
{
    static $base = null;
    if ($base === null) {
        if (APP_BASE_URL !== '') {
            $base = rtrim(APP_BASE_URL, '/');
        } else {
            // URL of the running script minus its path inside the app = the app's URL prefix.
            // Works with XAMPP sub-folders, aliases and symlinks.
            $norm = fn($p) => str_replace('\\', '/', (string) $p);
            $app = $norm(realpath(APP_ROOT) ?: APP_ROOT);
            $file = $norm(realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
            $script = $norm($_SERVER['SCRIPT_NAME'] ?? '');
            $rel = '';
            if ($file !== '' && stripos($file, $app) === 0) {
                $inner = substr($file, strlen($app));               // e.g. /ajax/crud.php
                if ($inner !== '' && strcasecmp(substr($script, -strlen($inner)), $inner) === 0) {
                    $rel = substr($script, 0, -strlen($inner));      // e.g. /neehait_ats
                }
            }
            $base = rtrim($rel, '/');
        }
    }
    return $base;
}

function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    // Absolute paths ("/neehait_ats/...") and full URLs are used as given; anything else is relative to the app
    header('Location: ' . (preg_match('#^(https?://|/)#', $path) ? $path : url($path)));
    exit;
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

function user_agent(): string
{
    return substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; // hosts behind a proxy / CDN
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/* ---------------- Settings ---------------- */

function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $r) {
                $cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== null && $cache[$key] !== '' ? $cache[$key] : $default;
}

function setting_int(string $key, int $default): int
{
    $v = (int) setting($key, $default);
    return $v > 0 ? $v : $default;
}

/* ---------------- CSRF ---------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

/* ---------------- Requests & responses ---------------- */

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_ajax(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
        || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/ajax/');
}

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_ok(array $data = [], string $message = ''): void
{
    json_out(['ok' => true, 'message' => $message] + $data);
}

function json_error(string $message, int $status = 400, array $errors = []): void
{
    json_out(['ok' => false, 'message' => $message, 'errors' => (object) $errors], $status);
}

/** Trimmed string from POST/GET input, length-limited. */
function input(string $key, int $max = 1000, ?array $src = null): string
{
    $src ??= $_POST;
    $v = $src[$key] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = trim(str_replace("\0", '', $v));
    return mb_substr($v, 0, $max);
}

function input_int(string $key, ?array $src = null): int
{
    $src ??= $_POST;
    return (int) filter_var($src[$key] ?? 0, FILTER_VALIDATE_INT, ['options' => ['default' => 0]]);
}

/* ---------------- Audit log ---------------- */

function log_activity(string $module, string $action, string $description, $recordId = null, ?int $userId = null): void
{
    try {
        $st = db()->prepare('INSERT INTO activity_logs (user_id, module, action, record_id, description, ip) VALUES (?,?,?,?,?,?)');
        $st->execute([$userId ?? (current_user()['id'] ?? null), $module, $action, $recordId === null ? null : (string) $recordId, mb_substr($description, 0, 500), client_ip()]);
    } catch (Throwable $e) {
        error_log('activity log failed: ' . $e->getMessage());
    }
}

/* ---------------- Mail ---------------- */

/**
 * Sends a plain-text email (used by password reset). Delivery goes through the
 * shared PHPMailer layer in includes/mailer.php, so it follows Settings -> Email:
 * "log" (default, XAMPP without a mail server) writes to logs/mail.log,
 * "smtp" uses config/mail.php, "mail" uses PHP mail().
 */
function send_mail(string $to, string $subject, string $body): bool
{
    $res = mailer_send($to, '', $subject, null, $body);
    email_log_write(['module' => 'auth', 'event' => 'password_reset', 'recipient_email' => $to, 'subject' => $subject,
                     'status' => $res['status'], 'mode' => $res['mode'], 'error' => $res['error']]);
    return $res['ok'];
}

function absolute_url(string $path): string
{
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return (is_https() ? 'https' : 'http') . '://' . $host . url($path);
}

function fmt_date(?string $dt, bool $time = false): string
{
    if (!$dt) {
        return '';
    }
    $ts = strtotime($dt);
    return $ts ? date($time ? 'd M Y, h:i A' : 'd M Y', $ts) : '';
}

/** "NEEHA ATS" -> "Neeha ATS" for browser titles. */
function app_title(): string
{
    $parts = explode(' ', (string) setting('app_name', 'NEEHA ATS'), 2);
    return ucfirst(strtolower($parts[0])) . (isset($parts[1]) ? ' ' . $parts[1] : '');
}

/** v1.9.38: ids=1,2,3 from a log delete request (positive whole numbers, at most 1000). Stops with 422 when none. */
function log_delete_ids(): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_POST['ids'] ?? ''))), fn($i) => $i > 0)));
    if (!$ids) {
        json_error('Choose at least one entry to delete.', 422);
    }
    if (count($ids) > 1000) {
        json_error('You can delete at most 1000 entries at a time.', 422);
    }
    return $ids;
}

/* ---------------- v1.9.45: company logo (an administrator can upload it in Settings) ---------------- */

const LOGO_DEFAULT_URL = 'https://neehaitservices.com/images/logo.png';
const LOGO_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

/** Folder for the uploaded logo: uploads/branding (not reachable from the web; logo.php serves it). */
function logo_dir(): string
{
    return dirname(UPLOAD_DIR) . '/branding';
}

/** Full path of the uploaded logo, or null when none is set / the file is missing. */
function logo_file(): ?string
{
    $f = basename((string) setting('logo_file', ''));
    if ($f === '' || !isset(LOGO_TYPES[strtolower(pathinfo($f, PATHINFO_EXTENSION))])) {
        return null;
    }
    $path = logo_dir() . '/' . $f;
    return is_file($path) ? $path : null;
}

/** Address of the logo to show: the uploaded one (with a cache-busting version) or the default website logo. */
function logo_url(): string
{
    $path = logo_file();
    return $path ? url('logo.php') . '?v=' . filemtime($path) : LOGO_DEFAULT_URL;
}

/** Background behind the logo in the header chip: navy (for white logos) or light (for coloured logos). */
function logo_bg(): string
{
    return setting('logo_bg', 'navy') === 'light' ? 'light' : 'navy';
}

/* ---------------- v1.9.52: left-menu brand = uploaded logo or typed text ---------------- */
/** 'logo' (default), 'text', or 'both' (v1.9.54: logo with the text under it). */
function brand_mode(): string
{
    $m = (string) setting('brand_mode', 'logo');
    return in_array($m, ['text', 'both'], true) ? $m : 'logo';
}

/** Text shown at the top of the left menu when the brand is text (defaults to the app name). */
function brand_text(): string
{
    $t = trim((string) setting('brand_text', ''));
    return $t !== '' ? $t : (string) setting('app_name', 'NEEHA ATS');
}

/** First letter of a name, upper case, for the letter badge. */
function initial_of(string $name, string $fallback = 'N'): string
{
    $c = mb_strtoupper(mb_substr(trim($name), 0, 1));
    return $c !== '' ? $c : $fallback;
}
