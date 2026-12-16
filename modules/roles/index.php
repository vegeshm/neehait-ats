<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('roles', 'view');
$page = ['key' => 'roles', 'title' => 'Roles & Permissions', 'subtitle' => 'Choose what each role can view, add, edit, delete, export, import and approve',
         'scripts' => ['roles.js'], 'config' => ['canEdit' => can('roles', 'edit')]];
require APP_ROOT . '/includes/header.php';
?>
<section id="roles">
  <div class="toolbar">
    <select id="roleSelect" aria-label="Role"></select>
    <?php if (can('roles', 'edit')): ?>
      <button class="secondary" id="renameRole">Rename</button>
      <button class="secondary" id="addRole">+ New Role</button>
      <button class="dangerbtn hidden" id="deleteRole">Delete role</button>
    <?php endif; ?>
  </div>
  <div class="notice" id="roleInfo"></div>
  <form id="roleForm" class="panel">
    <div class="tablewrap" id="matrix"></div>
    <?php if (can('roles', 'edit')): ?><div class="actions"><button class="primary" type="submit" id="saveMatrix">Save permissions</button></div><?php endif; ?>
  </form>
  <p class="info">Users who cannot see “All recruiters' records” only see requirements, candidates and submissions assigned to them. Approve on Requirements lets a user authorise direct submission to an end client. Individual users can get extra or fewer permissions from Users → Permissions.</p>
</section>
<?php require APP_ROOT . '/includes/footer.php';
