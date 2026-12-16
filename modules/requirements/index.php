<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('requirements', 'view');
$page = ['key' => 'requirements', 'title' => 'Client Requirements', 'notice' => true, 'config' => module_page_config('requirements'), 'datatables' => true];
require APP_ROOT . '/includes/header.php';
?>
<section id="requirements">
  <div class="toolbar" id="toolbar"></div>
  <div class="panel" id="listPanel"><div id="listTable"></div></div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
