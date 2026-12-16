<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('candidates', 'view');
$page = ['key' => 'candidates', 'title' => 'Candidate Tracker', 'notice' => true, 'config' => module_page_config('candidates'), 'datatables' => true];
require APP_ROOT . '/includes/header.php';
?>
<section id="candidates">
  <div class="toolbar" id="toolbar"></div>
  <div class="panel" id="listPanel"><div id="listTable"></div></div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
