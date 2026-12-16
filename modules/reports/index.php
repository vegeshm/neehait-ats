<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('reports', 'view');
$page = ['key' => 'reports', 'title' => 'Reports', 'chart' => true, 'datatables' => true, 'scripts' => ['reports.js'],
         'subtitle' => sees_all() && empty($_SESSION['view_as']) ? 'Submissions, interviews and placements for the whole team' : 'Your submissions, interviews and placements',
         'config' => ['canExport' => can('reports', 'export'), 'team' => sees_all() && empty($_SESSION['view_as'])]];
require APP_ROOT . '/includes/header.php';
?>
<section id="reports">
  <div class="toolbar report-toolbar">
    <label class="info">From <input type="date" id="repFrom"></label>
    <label class="info">To <input type="date" id="repTo"></label>
    <select id="repPreset" aria-label="Quick period">
      <option value="">Quick period…</option><option value="this_month">This month</option><option value="last_month">Last month</option>
      <option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="this_year">This year</option><option value="365">Last 12 months</option>
    </select>
    <span class="info" id="repNote"></span>
  </div>
  <div class="grid" id="repCards"></div>
  <div class="split">
    <div class="panel"><h3>Submission Funnel</h3><div class="chartbox"><canvas id="funnelChart" aria-label="Submission funnel"></canvas></div></div>
    <div class="panel"><h3>By Month</h3><div class="chartbox"><canvas id="monthChart" aria-label="Submissions and placements per month"></canvas></div></div>
  </div>
  <div class="panel"><div class="panel-head"><h3 id="recTitle">Recruiter Performance</h3><span data-export="recruiters"></span></div><div id="repRecruiters"></div></div>
  <div class="panel"><div class="panel-head"><h3>Client Performance</h3><span data-export="clients"></span></div><div id="repClients"></div></div>
  <div class="split">
    <div class="panel"><h3>Speed</h3><div id="repSpeed"></div></div>
    <div class="panel"><h3>Interviews in the Period</h3><div id="repInterviews"></div></div>
  </div>
  <div class="panel"><div class="panel-head"><h3>Open Requirements (oldest and without submissions first)</h3><span data-export="ageing"></span></div><div id="repAgeing"></div></div>
  <p class="info">Submissions are counted by their submission date. "Interviewed" includes submissions that reached Interview or have an interview recorded; "Selected" includes Selected and Joined, even if they changed later.</p>
</section>
<?php require APP_ROOT . '/includes/footer.php';
