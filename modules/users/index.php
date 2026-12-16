<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('users', 'view');
$roles = db()->query('SELECT id, name, slug FROM roles ORDER BY is_system DESC, id')->fetchAll();
if (!is_admin()) {
    $roles = array_values(array_filter($roles, fn($r) => $r['slug'] !== 'admin'));
}
$page = ['key' => 'users', 'title' => 'User Management', 'subtitle' => 'Accounts, roles, custom permissions and login history', 'scripts' => ['users.js'],
         'config' => ['roles' => $roles, 'allRoles' => db()->query('SELECT id, name FROM roles ORDER BY is_system DESC, id')->fetchAll(),
                      'can' => ['add' => can('users', 'add'), 'edit' => can('users', 'edit'), 'delete' => can('users', 'delete')], 'isAdmin' => is_admin()]];
require APP_ROOT . '/includes/header.php';
?>
<section id="users">
  <div class="toolbar">
    <input type="search" class="search" id="userSearch" placeholder="Search users by name, email or username" aria-label="Search users">
    <select id="userRole" class="filters" aria-label="Role"><option value="">All roles</option><?php foreach ($page['config']['allRoles'] as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?></select>
    <select id="userStatus" aria-label="Status"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select>
    <?php if (can('users', 'add')): ?><button class="primary" id="addUser">+ Add User</button><?php endif; ?>
  </div>
  <div class="panel" id="listPanel"><div id="listTable"></div></div>
</section>

<dialog id="permModal" class="wide-dialog">
  <h3 id="permTitle">Custom permissions</h3>
  <p class="legend">Ticked = allowed. Boxes with <span class="sw"></span>an outline differ from the role's defaults and are saved as custom permissions for this user.</p>
  <form id="permForm"><div class="dlg-scroll"><div id="permBody"></div></div>
    <div class="actions">
      <button type="button" class="secondary" id="permReset">Reset to role defaults</button>
      <span style="flex:1"></span>
      <button type="button" class="secondary" data-close>Cancel</button>
      <button class="primary" type="submit">Save permissions</button>
    </div>
  </form>
</dialog>
<?php require APP_ROOT . '/includes/footer.php';
