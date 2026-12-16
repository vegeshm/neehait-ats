<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('placements', 'view');
if (!v19_ready()) {
    throw new PDOException('Placements table missing', 1146);
}
$page = ['key' => 'placements', 'title' => 'Placements', 'subtitle' => 'Joined candidates: start date, bill rate, pay rate and margin',
         'config' => module_page_config('placements') + ['summary' => placement_summary(date('Y-01-01'), date('Y-m-d'))]];
require APP_ROOT . '/includes/header.php';
?>
<section id="placements">
  <div class="grid plc-cards" id="plcCards"></div>
  <div class="toolbar" id="toolbar"></div>
  <div class="panel" id="listPanel"><div id="listTable"></div></div>
  <div class="panel" id="plcClients" hidden><h3>Active placements by client (monthly)</h3><div id="plcClientTable"></div></div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
