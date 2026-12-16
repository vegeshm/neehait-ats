<?php
/** Authentication: sessions, remember-me, login throttling, password resets. */
defined('APP_ROOT') or exit;

const REMEMBER_COOKIE = 'NEEHAATS_REMEMBER';

function app_installed(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            $ok = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
        } catch (PDOException $e) {
            if (in_array((int) ($e->errorInfo[1] ?? 0), [1146, 1049], true)) { // table / database missing
                $ok = false;
            } else {
                throw $e;
            }
        }
    }
    return $ok;
}

function find_user(int $id): ?array
{
    $st = db()->prepare('SELECT u.*, r.slug AS role_slug, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** The signed-in user (re-read from the database on every request), or null. */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['user_id'])) {
        $timeout = setting_int('session_timeout_minutes', 30) * 60;
        if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > $timeout && empty($_SESSION['remembered'])) {
            logout_user();
            $_SESSION['flash_login'] = 'Your session expired after ' . ($timeout / 60) . ' minutes of inactivity. Please sign in again.';
            return null;
        }
        $u = find_user((int) $_SESSION['user_id']);
        if (!$u || $u['status'] !== 'active') {
            logout_user();
            $_SESSION['flash_login'] = 'Your account is not active. Contact your administrator.';
            return null;
        }
        $_SESSION['last_activity'] = time();
        $user = $u;
        return $user;
    }
    // Remember-me cookie
    if (!empty($_COOKIE[REMEMBER_COOKIE])) {
        $u = login_from_remember_cookie($_COOKIE[REMEMBER_COOKIE]);
        if ($u) {
            $user = $u;
        }
    }
    return $user;
}

function login_user(array $user, bool $remembered = false): void
{
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['login_time'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['remembered'] = $remembered;
    $_SESSION['view_as'] = 0;
    db()->prepare('UPDATE users SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?')->execute([client_ip(), $user['id']]);
}

function logout_user(): void
{
    if (!empty($_COOKIE[REMEMBER_COOKIE])) {
        [$selector] = explode(':', (string) $_COOKIE[REMEMBER_COOKIE]) + [''];
        db()->prepare('DELETE FROM auth_tokens WHERE selector = ?')->execute([$selector]);
        clear_remember_cookie();
    }
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/* ---------------- Remember me ---------------- */

function set_remember_cookie(int $userId): void
{
    $days = setting_int('remember_me_days', 30);
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO auth_tokens (user_id, selector, validator_hash, user_agent, expires_at) VALUES (?,?,?,?, DATE_ADD(NOW(), INTERVAL ? DAY))')
        ->execute([$userId, $selector, hash('sha256', $validator), user_agent(), $days]);
    setcookie(REMEMBER_COOKIE, $selector . ':' . $validator, [
        'expires' => time() + $days * 86400, 'path' => (base_url() ?: '') . '/',
        'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function clear_remember_cookie(): void
{
    setcookie(REMEMBER_COOKIE, '', ['expires' => time() - 3600, 'path' => (base_url() ?: '') . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

function login_from_remember_cookie(string $cookie): ?array
{
    $parts = explode(':', $cookie);
    if (count($parts) !== 2 || !ctype_xdigit($parts[0]) || !ctype_xdigit($parts[1])) {
        clear_remember_cookie();
        return null;
    }
    [$selector, $validator] = $parts;
    $st = db()->prepare('SELECT * FROM auth_tokens WHERE selector = ? AND expires_at > NOW()');
    $st->execute([$selector]);
    $tok = $st->fetch();
    if (!$tok || !hash_equals($tok['validator_hash'], hash('sha256', $validator))) {
        if ($tok) { // selector known but validator wrong: possible theft, revoke
            db()->prepare('DELETE FROM auth_tokens WHERE id = ?')->execute([$tok['id']]);
        }
        clear_remember_cookie();
        return null;
    }
    $user = find_user((int) $tok['user_id']);
    db()->prepare('DELETE FROM auth_tokens WHERE id = ?')->execute([$tok['id']]); // single use: rotate
    if (!$user || $user['status'] !== 'active') {
        clear_remember_cookie();
        return null;
    }
    login_user($user, true);
    set_remember_cookie((int) $user['id']);
    record_login((int) $user['id'], $user['username'], true, 'remember-me');
    return $user;
}

/* ---------------- Login with throttling ---------------- */

function record_login(?int $userId, string $loginName, bool $success, string $reason = ''): void
{
    db()->prepare('INSERT INTO login_history (user_id, login_name, ip, user_agent, success, reason) VALUES (?,?,?,?,?,?)')
        ->execute([$userId, mb_substr(mb_strtolower($loginName), 0, 190), client_ip(), user_agent(), $success ? 1 : 0, $reason ?: null]);
}

/** Minutes left on a lockout for this login name / IP, or 0. */
function login_locked_minutes(string $loginName): int
{
    $max = setting_int('login_max_attempts', 5);
    $window = setting_int('login_lockout_minutes', 15);
    $st = db()->prepare('SELECT COUNT(*) AS n, MIN(created_at) AS first_at FROM (
            SELECT created_at FROM login_history
            WHERE success = 0 AND login_name = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)
            ORDER BY created_at DESC LIMIT ' . (int) $max . ') t');
    $st->execute([mb_strtolower($loginName), $window]);
    $row = $st->fetch();
    $ipSt = db()->prepare('SELECT COUNT(*) FROM login_history WHERE success = 0 AND ip = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)');
    $ipSt->execute([client_ip(), $window]);
    $ipFails = (int) $ipSt->fetchColumn();
    if ((int) $row['n'] >= $max || $ipFails >= $max * 4) {
        $first = $row['first_at'] ? strtotime($row['first_at']) : time();
        return max(1, (int) ceil(($first + $window * 60 - time()) / 60));
    }
    return 0;
}

/**
 * Returns [true, user] or [false, message].
 */
function attempt_login(string $login, string $password): array
{
    $login = trim($login);
    if ($login === '' || $password === '') {
        return [false, 'Enter your username or email and your password.'];
    }
    if ($mins = login_locked_minutes($login)) {
        record_login(null, $login, false, 'locked');
        return [false, "Too many failed attempts. Try again in $mins minute" . ($mins > 1 ? 's' : '') . '.'];
    }
    $st = db()->prepare('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = ? OR u.email = ? LIMIT 1');
    $st->execute([$login, $login]);
    $user = $st->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        record_login($user ? (int) $user['id'] : null, $login, false, 'bad credentials');
        return [false, 'Invalid username/email or password.'];
    }
    if ($user['status'] !== 'active') {
        record_login((int) $user['id'], $login, false, 'inactive');
        return [false, 'Your account is inactive. Contact your administrator.'];
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    record_login((int) $user['id'], $login, true);
    return [true, $user];
}

/** Null if the password is acceptable, otherwise the reason. */
function password_problem(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must contain at least one letter and one number.';
    }
    if (strlen($password) > 200) {
        return 'Password is too long.';
    }
    return null;
}

/* ---------------- Password reset ---------------- */

function create_reset_token(int $userId): string
{
    $raw = bin2hex(random_bytes(32));
    db()->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$userId]);
    db()->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_ip) VALUES (?,?, DATE_ADD(NOW(), INTERVAL ? MINUTE), ?)')
        ->execute([$userId, hash('sha256', $raw), setting_int('reset_token_minutes', 60), client_ip()]);
    return $raw;
}

function find_reset_token(string $raw): ?array
{
    if (!ctype_xdigit($raw) || strlen($raw) !== 64) {
        return null;
    }
    $st = db()->prepare('SELECT pr.*, u.status FROM password_resets pr JOIN users u ON u.id = pr.user_id
                         WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()');
    $st->execute([hash('sha256', $raw)]);
    $row = $st->fetch();
    return ($row && $row['status'] === 'active') ? $row : null;
}

function send_reset_email(array $user, string $raw): bool
{
    $link = absolute_url('reset-password.php?token=' . $raw);
    $mins = setting_int('reset_token_minutes', 60);
    $body = "Hello {$user['full_name']},\n\nA password reset was requested for your " . setting('app_name', 'Neeha ATS') . " account ({$user['username']}).\n\n"
          . "Open this link to choose a new password (valid for $mins minutes, single use):\n$link\n\n"
          . "If you did not ask for this, you can ignore this email.\n";
    return send_mail($user['email'], 'Reset your password', $body);
}

/* ---------------- Guards ---------------- */

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        if (is_ajax()) {
            json_error('Your session has ended. Please sign in again.', 401);
        }
        $next = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login.php' . ($next ? '?next=' . rawurlencode($next) : ''));
    }
    // Forced password change (new accounts / admin resets)
    if ((int) $user['must_change_password'] === 1 && !defined('ALLOW_PASSWORD_CHANGE_PAGE')) {
        if (is_ajax()) {
            json_error('Please change your password first.', 403);
        }
        redirect('modules/profile/index.php?change=1');
    }
    return $user;
}

/** For AJAX POSTs: login + CSRF check. */
function require_ajax_post(): array
{
    $user = require_login();
    if (!is_post()) {
        json_error('Method not allowed.', 405);
    }
    if (!csrf_valid()) {
        json_error('Your form has expired. Reload the page and try again.', 403);
    }
    return $user;
}
