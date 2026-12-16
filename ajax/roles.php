<?php
/** Roles & permission matrix. */
require dirname(__DIR__) . '/includes/bootstrap.php';

$action = (string) ($_REQUEST['action'] ?? 'list');
$me = in_array($action, ['list', 'get'], true) ? require_login() : require_ajax_post();

function role_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM roles WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

switch ($action) {
    case 'list':
        require_perm('roles', 'view');
        $rows = db()->query('SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count FROM roles r ORDER BY r.is_system DESC, r.id')->fetchAll();
        json_ok(['rows' => $rows, 'modules' => array_values(app_modules())]);

    case 'get':
        require_perm('roles', 'view');
        $r = role_by_id(input_int('id', $_GET));
        if (!$r) json_error('Role not found.', 404);
        json_ok(['row' => $r, 'modules' => array_values(app_modules()), 'perms' => role_permission_set((int) $r['id'])]);

    case 'save_perms':
        require_perm('roles', 'edit');
        $r = role_by_id(input_int('id'));
        if (!$r) json_error('Role not found.', 404);
        if ($r['slug'] === 'admin') json_error('The administrator role always has full access and cannot be limited.', 422);
        if ((int) $me['role_id'] === (int) $r['id'] && !is_admin($me)) json_error('You cannot change the permissions of your own role.', 403);
        $want = $_POST['perm'] ?? [];
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$r['id']]);
        $ins = $pdo->prepare('INSERT INTO role_permissions (role_id, module_key, action) VALUES (?,?,?)');
        $n = 0;
        foreach (app_modules() as $key => $m) {
            foreach ($m['actions'] as $act) {
                if (!empty($want[$key][$act])) {
                    $ins->execute([$r['id'], $key, $act]);
                    $n++;
                }
            }
        }
        $pdo->commit();
        log_activity('roles', 'permissions', "Saved permissions for role {$r['name']} ($n granted)", $r['id']);
        json_ok([], "Permissions for {$r['name']} saved.");

    case 'save':
        require_perm('roles', 'edit');
        $id = input_int('id');
        $name = input('name', 100);
        $desc = input('description', 255);
        if ($name === '') json_error('Please fix the highlighted fields.', 422, ['name' => 'Role name is required.']);
        if ($id) {
            $r = role_by_id($id);
            if (!$r) json_error('Role not found.', 404);
            db()->prepare('UPDATE roles SET name = ?, description = ? WHERE id = ?')->execute([$name, $desc ?: null, $id]);
            log_activity('roles', 'edit', "Renamed role to $name", $id);
        } else {
            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-') ?: 'role';
            $base = $slug;
            for ($i = 2; valid_id_in('SELECT 1 FROM roles WHERE slug = ?', [$slug]); $i++) $slug = "$base-$i";
            db()->prepare('INSERT INTO roles (slug, name, description, is_system) VALUES (?,?,?,0)')->execute([$slug, $name, $desc ?: null]);
            $id = (int) db()->lastInsertId();
            // Start new roles with dashboard access only
            db()->prepare("INSERT INTO role_permissions (role_id, module_key, action) VALUES (?, 'dashboard', 'view')")->execute([$id]);
            log_activity('roles', 'add', "Added role $name", $id);
        }
        json_ok(['id' => $id], 'Role saved.');

    case 'delete':
        require_perm('roles', 'edit');
        $r = role_by_id(input_int('id'));
        if (!$r) json_error('Role not found.', 404);
        if ((int) $r['is_system']) json_error('The three built-in roles cannot be deleted.', 422);
        if (valid_id_in('SELECT 1 FROM users WHERE role_id = ?', [$r['id']])) json_error('Move the users in this role to another role first.', 409);
        db()->prepare('DELETE FROM roles WHERE id = ?')->execute([$r['id']]);
        log_activity('roles', 'delete', "Deleted role {$r['name']}", $r['id']);
        json_ok([], 'Role deleted.');

    default:
        json_error('Unknown action.', 400);
}
