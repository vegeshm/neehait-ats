<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('submissions', 'view');
$page = ['key' => 'submissions', 'title' => 'Client Submissions', 'notice' => true, 'config' => module_page_config('submissions')];
require APP_ROOT . '/includes/header.php';
?>
<section id="submissions">
  <div class="toolbar" id="toolbar"></div>
  <div class="panel" id="listPanel"><div id="listTable"></div></div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
