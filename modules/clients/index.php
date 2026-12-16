<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('clients', 'view');
$page = ['key' => 'clients', 'title' => 'Client Directory', 'notice' => true, 'config' => module_page_config('clients')];

require APP_ROOT . '/includes/header.php';
?>
<section id="clients">
  <div class="toolbar" id="toolbar"></div>
  <div class="panel" id="listPanel"><h3>Clients</h3><div id="listTable"></div></div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
