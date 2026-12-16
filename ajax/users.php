<?php
/** User management: list, details, add/edit, activate/deactivate, delete, reset link, custom permissions. */
require dirname(__DIR__) . '/includes/bootstrap.php';

$action = (string) ($_REQUEST['action'] ?? 'list');
$me = in_array($action, ['list', 'get', 'perms_get'], true) ? require_login() : require_ajax_post();

function user_row(int $id): ?array
{
    $st = db()->prepare('SELECT u.id, u.full_name, u.email, u.username, u.phone, u.role_id, u.status, u.must_change_password, u.last_login_at, u.last_login_ip,
                                u.created_at, u.updated_at, r.name AS role_name, r.slug AS role_slug, cb.full_name AS created_by_name
                         FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN users cb ON cb.id = u.created_by WHERE u.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function active_admin_count(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'admin' AND u.status = 'active'")->fetchColumn();
}

/** Non-admins (e.g. a manager given Users permissions) may not touch administrator accounts. */
function guard_target(array $target, array $me): void
{
    if ($target['role_slug'] === 'admin' && !is_admin($me)) {
        json_error('Only an administrator can change administrator accounts.', 403);
    }
}

switch ($action) {
    case 'list':
        require_perm('users', 'view');
        $where = ['1=1'];
        $bind = [];
        if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') {
            $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($bind, $like, $like, $like);
        }
        if ($rid = input_int('role_id', $_GET)) {
            $where[] = 'u.role_id = ?';
            $bind[] = $rid;
        }
        if (in_array($_GET['status'] ?? '', ['active', 'inactive'], true)) {
            $where[] = 'u.status = ?';
            $bind[] = $_GET['status'];
        }
        $sorts = ['id' => 'u.id', 'name' => 'u.full_name', 'email' => 'u.email', 'username' => 'u.username', 'role' => 'r.name',
                  'status' => 'u.status', 'last_login' => 'u.last_login_at', 'created' => 'u.created_at'];
        $sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'id';
        $dir = ($_GET['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $sqlFrom = 'FROM users u JOIN roles r ON r.id = u.role_id WHERE ' . implode(' AND ', $where);
        $st = db()->prepare("SELECT COUNT(*) $sqlFrom");
        $st->execute($bind);
        $total = (int) $st->fetchColumn();
        $per = in_array((int) ($_GET['per_page'] ?? 0), [10, 25, 50, 100], true) ? (int) $_GET['per_page'] : setting_int('rows_per_page', 10);
        $pages = max(1, (int) ceil($total / $per));
        $page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
        $st = db()->prepare("SELECT u.id, u.full_name, u.email, u.username, u.status, u.last_login_at, u.created_at, u.role_id, r.name AS role_name, r.slug AS role_slug,
                                    (SELECT COUNT(*) FROM user_permissions p WHERE p.user_id = u.id) AS override_count
                             $sqlFrom ORDER BY {$sorts[$sort]} $dir, u.id LIMIT $per OFFSET " . (($page - 1) * $per));
        $st->execute($bind);
        json_ok(['rows' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $per, 'sort' => $sort, 'dir' => strtolower($dir)]);

    case 'get':
        require_perm('users', 'view');
        $u = user_row(input_int('id', $_GET));
        if (!$u) {
            json_error('User not found.', 404);
        }
        $st = db()->prepare('SELECT login_name, ip, user_agent, success, reason, created_at FROM login_history WHERE user_id = ? ORDER BY id DESC LIMIT 25');
        $st->execute([$u['id']]);
        $logins = $st->fetchAll();
        $st = db()->prepare('SELECT module, action, description, created_at FROM activity_logs WHERE user_id = ? ORDER BY id DESC LIMIT 15');
        $st->execute([$u['id']]);
        json_ok(['row' => $u, 'logins' => $logins, 'activity' => $st->fetchAll()]);

    case 'save':
        $id = input_int('id');
        require_perm('users', $id ? 'edit' : 'add');
        $target = $id ? user_row($id) : null;
        if ($id && !$target) {
            json_error('User not found.', 404);
        }
        if ($target) {
            guard_target($target, $me);
        }
        $d = [
            'full_name' => input('full_name', 150),
            'email'     => mb_strtolower(input('email', 190)),
            'username'  => input('username', 60),
            'phone'     => input('phone', 40),
            'role_id'   => input_int('role_id'),
            'status'    => input('status', 10) === 'inactive' ? 'inactive' : 'active',
            'must_change_password' => !empty($_POST['must_change_password']) ? 1 : 0,
        ];
        $password = (string) ($_POST['password'] ?? '');
        $errors = [];
        if ($d['full_name'] === '') $errors['full_name'] = 'Full name is required.';
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $d['username'])) $errors['username'] = 'Username: 3-60 letters, numbers, dot, dash or underscore.';
        $role = db()->prepare('SELECT * FROM roles WHERE id = ?');
        $role->execute([$d['role_id']]);
        $role = $role->fetch();
        if (!$role) $errors['role_id'] = 'Choose a role.';
        elseif ($role['slug'] === 'admin' && !is_admin($me)) $errors['role_id'] = 'Only an administrator can assign the administrator role.';
        if (!$id || $password !== '') {
            if ($p = password_problem($password)) $errors['password'] = $p;
        }
        foreach (['email', 'username'] as $col) {
            if (empty($errors[$col])) {
                $st = db()->prepare("SELECT 1 FROM users WHERE $col = ? AND id <> ?");
                $st->execute([$d[$col], $id]);
                if ($st->fetchColumn()) $errors[$col] = ucfirst($col) . ' is already used by another account.';
            }
        }
        if ($target && (int) $target['id'] === (int) $me['id']) {
            if ($d['status'] !== 'active') $errors['status'] = 'You cannot deactivate your own account.';
            if ((int) $d['role_id'] !== (int) $target['role_id']) $errors['role_id'] = 'You cannot change your own role.';
        }
        if ($target && $target['role_slug'] === 'admin' && $target['status'] === 'active' && active_admin_count() <= 1
            && ($d['status'] !== 'active' || ($role && $role['slug'] !== 'admin'))) {
            $errors['role_id'] = 'This is the last active administrator. Add another administrator first.';
        }
        if ($errors) {
            json_error('Please fix the highlighted fields.', 422, $errors);
        }
        if ($d['phone'] === '') $d['phone'] = null;
        if ($password !== '') $d['password_hash'] = password_hash($password, PASSWORD_DEFAULT);

        if ($id) {
            $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($d)));
            db()->prepare("UPDATE users SET $sets WHERE id = ?")->execute([...array_values($d), $id]);
            if ($password !== '' || $d['status'] !== 'active') {
                db()->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$id]);
            }
            log_activity('users', 'edit', "Updated user {$d['username']}" . ($password !== '' ? ' (password changed)' : ''), $id);
        } else {
            $d['created_by'] = $me['id'];
            $cols = array_keys($d);
            db()->prepare('INSERT INTO users (`' . implode('`,`', $cols) . '`) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')')->execute(array_values($d));
            $id = (int) db()->lastInsertId();
            log_activity('users', 'add', "Added user {$d['username']} ({$role['name']})", $id);
        }
        json_ok(['row' => user_row($id)], 'User saved.');

    case 'toggle':
        require_perm('users', 'edit');
        $t = user_row(input_int('id'));
        if (!$t) json_error('User not found.', 404);
        guard_target($t, $me);
        if ((int) $t['id'] === (int) $me['id']) json_error('You cannot deactivate your own account.', 422);
        $new = $t['status'] === 'active' ? 'inactive' : 'active';
        if ($new === 'inactive' && $t['role_slug'] === 'admin' && active_admin_count() <= 1) json_error('This is the last active administrator.', 422);
        db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$new, $t['id']]);
        if ($new === 'inactive') db()->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$t['id']]);
        log_activity('users', 'edit', ($new === 'active' ? 'Activated' : 'Deactivated') . " user {$t['username']}", $t['id']);
        json_ok(['status' => $new], 'User ' . ($new === 'active' ? 'activated.' : 'deactivated.'));

    case 'delete':
        require_perm('users', 'delete');
        $t = user_row(input_int('id'));
        if (!$t) json_error('User not found.', 404);
        guard_target($t, $me);
        if ((int) $t['id'] === (int) $me['id']) json_error('You cannot delete your own account.', 422);
        if ($t['role_slug'] === 'admin' && $t['status'] === 'active' && active_admin_count() <= 1) json_error('This is the last active administrator.', 422);
        // Records assigned to this user become "Unassigned" (foreign keys use ON DELETE SET NULL)
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$t['id']]);
        log_activity('users', 'delete', "Deleted user {$t['username']} ({$t['full_name']}); their records are now unassigned", $t['id']);
        json_ok([], 'User deleted.');

    case 'reset':
        require_perm('users', 'edit');
        $t = user_row(input_int('id'));
        if (!$t) json_error('User not found.', 404);
        guard_target($t, $me);
        $raw = create_reset_token((int) $t['id']);
        $sent = send_reset_email($t, $raw);
        log_activity('users', 'reset', "Created a password reset link for {$t['username']}", $t['id']);
        json_ok(['link' => absolute_url('reset-password.php?token=' . $raw), 'mail_mode' => setting('mail_mode', 'log'), 'sent' => $sent],
            'Password reset link created.');

    case 'perms_get':
        require_perm('users', 'edit');
        if (!is_admin($me)) json_error('Only an administrator can change custom permissions.', 403);
        $t = user_row(input_int('id', $_GET));
        if (!$t) json_error('User not found.', 404);
        $full = find_user((int) $t['id']);
        json_ok([
            'user' => $t,
            'modules' => array_values(app_modules()),
            'role' => role_permission_set((int) $t['role_id']),
            'overrides' => user_overrides((int) $t['id']),
            'effective' => effective_permissions($full),
            'is_admin_role' => $t['role_slug'] === 'admin',
        ]);

    case 'perms_save':
        require_perm('users', 'edit');
        if (!is_admin($me)) json_error('Only an administrator can change custom permissions.', 403);
        $t = user_row(input_int('id'));
        if (!$t) json_error('User not found.', 404);
        if ($t['role_slug'] === 'admin') json_error('Administrators always have full access.', 422);
        $role = role_permission_set((int) $t['role_id']);
        $want = $_POST['perm'] ?? [];
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM user_permissions WHERE user_id = ?')->execute([$t['id']]);
        $ins = $pdo->prepare('INSERT INTO user_permissions (user_id, module_key, action, allowed) VALUES (?,?,?,?)');
        $n = 0;
        if (empty($_POST['reset'])) {
            foreach (app_modules() as $key => $m) {
                foreach ($m['actions'] as $act) {
                    $checked = !empty($want[$key][$act]);
                    $byRole = !empty($role[$key][$act]);
                    if ($checked !== $byRole) {
                        $ins->execute([$t['id'], $key, $act, $checked ? 1 : 0]);
                        $n++;
                    }
                }
            }
        }
        $pdo->commit();
        log_activity('users', 'permissions', "Saved custom permissions for {$t['username']} ($n override(s))", $t['id']);
        json_ok(['overrides' => $n], $n ? "Saved $n custom permission(s)." : 'Permissions now follow the role defaults.');

    default:
        json_error('Unknown action.', 400);
}
