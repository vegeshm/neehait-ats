<?php
/**
 * Role-based access control.
 * Effective permissions = the role's permissions + the user's own overrides
 * (user_permissions.allowed 1 = grant, 0 = deny). The admin role always has
 * every permission. Every page and AJAX endpoint checks these on the server.
 */
defined('APP_ROOT') or exit;

const PERMISSION_ACTIONS = ['view', 'add', 'edit', 'delete', 'export', 'import', 'approve'];

/** All modules: key => [name, section, actions[], description]. */
function app_modules(): array
{
    static $mods = null;
    if ($mods === null) {
        $mods = [];
        foreach (db()->query('SELECT * FROM app_modules ORDER BY sort_order, name') as $m) {
            $m['actions'] = array_values(array_filter(array_map('trim', explode(',', $m['actions']))));
            $mods[$m['module_key']] = $m;
        }
    }
    return $mods;
}

function is_admin(?array $user = null): bool
{
    $user ??= current_user();
    return $user && $user['role_slug'] === 'admin';
}

function role_permission_set(int $roleId): array
{
    $st = db()->prepare('SELECT module_key, action FROM role_permissions WHERE role_id = ?');
    $st->execute([$roleId]);
    $set = [];
    foreach ($st as $r) {
        $set[$r['module_key']][$r['action']] = true;
    }
    return $set;
}

function user_overrides(int $userId): array
{
    $st = db()->prepare('SELECT module_key, action, allowed FROM user_permissions WHERE user_id = ?');
    $st->execute([$userId]);
    $o = [];
    foreach ($st as $r) {
        $o[$r['module_key']][$r['action']] = (bool) $r['allowed'];
    }
    return $o;
}

/** module => [action => true] for a user. */
function effective_permissions(array $user): array
{
    $mods = app_modules();
    if ($user['role_slug'] === 'admin') {
        $all = [];
        foreach ($mods as $k => $m) {
            $all[$k] = array_fill_keys($m['actions'], true);
        }
        return $all;
    }
    $set = role_permission_set((int) $user['role_id']);
    foreach (user_overrides((int) $user['id']) as $mod => $acts) {
        foreach ($acts as $act => $allowed) {
            if ($allowed) {
                $set[$mod][$act] = true;
            } else {
                unset($set[$mod][$act]);
            }
        }
    }
    // Only keep actions that apply to the module
    $out = [];
    foreach ($set as $mod => $acts) {
        if (!isset($mods[$mod])) {
            continue;
        }
        foreach ($acts as $act => $_) {
            if (in_array($act, $mods[$mod]['actions'], true)) {
                $out[$mod][$act] = true;
            }
        }
    }
    return $out;
}

function can(string $module, string $action = 'view', ?array $user = null): bool
{
    static $cache = [];
    $user ??= current_user();
    if (!$user) {
        return false;
    }
    $uid = (int) $user['id'];
    if (!isset($cache[$uid])) {
        $cache[$uid] = effective_permissions($user);
    }
    // Any action other than view implies the module must be viewable too
    if ($action !== 'view' && empty($cache[$uid][$module]['view'])) {
        return false;
    }
    return !empty($cache[$uid][$module][$action]);
}

/** Stops the request with 403 if the permission is missing. */
function require_perm(string $module, string $action = 'view'): void
{
    if (can($module, $action)) {
        return;
    }
    log_activity($module, 'denied', "Access denied: $action on $module", null);
    if (is_ajax()) {
        json_error('You do not have permission to ' . $action . ' ' . str_replace('_', ' ', $module) . '.', 403);
    }
    http_response_code(403);
    $page = ['key' => $module, 'title' => 'Access denied'];
    require APP_ROOT . '/includes/header.php';
    echo '<div class="panel"><h3>Access denied</h3><p class="muted">Your role does not include permission to ' . e($action) . ' this page. Ask an administrator if you need access.</p><p><a class="primary btnlink" href="' . e(url('dashboard.php')) . '">Back to dashboard</a></p></div>';
    require APP_ROOT . '/includes/footer.php';
    exit;
}

/** May this user see every recruiter's records (HR Director view)? */
function sees_all(): bool
{
    return can('all_records', 'view');
}

/**
 * Recruiter filter applied to records:
 *  - users without the all-records permission: always their own id
 *  - others: the "View as" choice (0 = everyone)
 */
function scope_recruiter_id(): int
{
    $u = current_user();
    if (!$u) {
        return -1;
    }
    if (!sees_all()) {
        return (int) $u['id'];
    }
    return (int) ($_SESSION['view_as'] ?? 0);
}

/** Permissions of the current user, for the front-end (buttons only; the server re-checks). */
function permissions_for_js(): array
{
    $u = current_user();
    return $u ? effective_permissions($u) : [];
}
