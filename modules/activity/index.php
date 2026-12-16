<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('activity_logs', 'view');
$users = db()->query('SELECT id, full_name FROM users ORDER BY full_name')->fetchAll();
$modules = array_merge(array_map(fn($m) => [$m['module_key'], $m['name']], array_values(app_modules())), [['auth', 'Sign-in / sign-out'], ['profile', 'Profile']]);
$page = ['key' => 'activity_logs', 'title' => 'Activity Logs', 'subtitle' => 'Every change, sign-in and denied access attempt', 'scripts' => ['activity.js'],
         'config' => ['canExport' => can('activity_logs', 'export'), 'canDelete' => is_admin()]]; // v1.9.38: delete = administrators only
require APP_ROOT . '/includes/header.php';
?>
<section id="activity">
  <div class="toolbar">
    <input type="search" class="search" id="logSearch" placeholder="Search descriptions or record id" aria-label="Search activity">
    <select id="logUser" aria-label="User"><option value="">All users</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['full_name']) ?></option><?php endforeach; ?></select>
    <select id="logModule" aria-label="Module"><option value="">All modules</option><?php foreach ($modules as $m): ?><option value="<?= e($m[0]) ?>"><?= e($m[1]) ?></option><?php endforeach; ?></select>
    <select id="logAction" aria-label="Action"><option value="">All actions</option><?php foreach (['add', 'edit', 'delete', 'status', 'assign', 'import', 'export', 'download', 'login', 'logout', 'reset', 'password', 'permissions', 'denied'] as $a): ?><option><?= e($a) ?></option><?php endforeach; ?></select>
    <input type="date" id="logFrom" aria-label="From date"> <input type="date" id="logTo" aria-label="To date">
    <?php if (can('activity_logs', 'export')): ?><button class="secondary" id="logExport">Export CSV</button><?php endif; ?>
  </div>
  <div class="panel" id="listPanel"><div id="listTable"></div></div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
