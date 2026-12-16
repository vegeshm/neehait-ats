<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('reports', 'view');
$team = sees_all() && empty($_SESSION['view_as']);
$page = ['key' => 'reports', 'title' => 'Reports', 'chart' => true, 'datatables' => true, 'scripts' => ['reports.js'],
         'subtitle' => $team ? 'Submissions, interviews and placements for the whole team' : 'Your submissions, interviews and placements',
         'config' => ['canExport' => can('reports', 'export'), 'team' => $team]];
require APP_ROOT . '/includes/header.php';

/* v1.9.42: one-screen "trending" Reports - period bar, KPI cards with trends, funnel + month chart + speed/interviews,
   then the Recruiters / Clients / Open Requirements tables in tabs, 5 rows per page. On a desktop screen the page
   does not scroll; a box that has more than fits scrolls inside itself. */
$ico = [
    'submitted'   => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
    'interviewed' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 15 2 2 4-4"/>',
    'selected'    => '<circle cx="12" cy="8" r="5"/><path d="m8.5 12.5-1.5 9 5-3 5 3-1.5-9"/>',
    'joined'      => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="m16 11 2 2 4-4"/>',
];
$cards = [['submitted', 'Submitted', 'submitted'], ['interviewed', 'Interviewed', 'of submitted'], ['selected', 'Selected', 'of submitted'], ['joined', 'Joined', 'of submitted']];
$note = 'Submissions are counted by their submission date. "Interviewed" includes submissions that reached Interview or have an interview recorded; "Selected" includes Selected and Joined, even if they changed later.';
?>
<section id="reports" class="rep2">
  <div class="rep-bar">
    <div class="dtabs rep-presets" role="group" aria-label="Quick period">
      <button type="button" data-preset="30">30 days</button>
      <button type="button" data-preset="90" class="on">90 days</button>
      <button type="button" data-preset="this_month">This month</button>
      <button type="button" data-preset="last_month">Last month</button>
      <button type="button" data-preset="this_year">This year</button>
      <button type="button" data-preset="365">12 months</button>
    </div>
    <label class="rep-date">From <input type="date" id="repFrom"></label>
    <label class="rep-date">To <input type="date" id="repTo"></label>
    <span class="info" id="repNote"></span>
    <span class="rep-help" tabindex="0" title="<?= e($note) ?>" aria-label="<?= e($note) ?>">i</span>
  </div>

  <div class="kpis" id="repCards">
    <?php foreach ($cards as $i => $c): ?>
    <div class="kpi k<?= $i ?>" data-kpi="<?= e($c[0]) ?>">
      <span class="kpi-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $ico[$c[0]] ?></svg></span>
      <span class="kpi-label"><?= e($c[1]) ?></span>
      <span class="kpi-chip" data-chip="<?= e($c[0]) ?>"></span>
      <strong data-stat="<?= e($c[0]) ?>">…</strong>
      <svg class="kpi-spark" data-spark="<?= e($c[0]) ?>" viewBox="0 0 100 36" preserveAspectRatio="none" aria-hidden="true"></svg>
      <span class="kpi-trend" data-trend="<?= e($c[0]) ?>">&nbsp;</span>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="panel dp a-month">
    <div class="dp-head">
      <div class="dtabs" role="tablist" aria-label="Trend and funnel">
        <button type="button" role="tab" class="on" data-tab="repMonth" aria-selected="true">By Month</button>
        <button type="button" role="tab" data-tab="repFunnel" aria-selected="false">Funnel</button>
      </div>
      <span class="dp-meta"><span id="monthMeta"></span><span id="funnelMeta" hidden></span><span data-export="months"></span></span>
    </div>
    <div class="dp-body">
      <div class="dtab-pane chart-fill" id="repMonth" role="tabpanel"><canvas id="monthChart" aria-label="Submissions, interviews and joins per month"></canvas></div>
      <div class="dtab-pane" id="repFunnel" role="tabpanel" hidden><p class="muted">Loading…</p></div>
    </div>
  </div>
  <div class="panel dp a-speed">
    <div class="dp-head">
      <div class="dtabs" role="tablist" aria-label="Speed and interviews">
        <button type="button" role="tab" class="on" data-tab="repSpeed" aria-selected="true">Speed</button>
        <button type="button" role="tab" data-tab="repInterviews" aria-selected="false">Interviews <span class="cnt" id="cntIv">0</span></button>
      </div>
    </div>
    <div class="dp-body">
      <div class="dtab-pane" id="repSpeed" role="tabpanel"><p class="muted">Loading…</p></div>
      <div class="dtab-pane" id="repInterviews" role="tabpanel" hidden><p class="muted">Loading…</p></div>
    </div>
  </div>

  <div class="panel dp a-tables">
    <div class="dp-head">
      <div class="dtabs" role="tablist" aria-label="Report tables">
        <button type="button" role="tab" class="on" data-tab="repRecruiters" aria-selected="true"><span id="recTitle"><?= $team ? 'Recruiters' : 'My Performance' ?></span> <span class="cnt" id="cntRec">0</span></button>
        <button type="button" role="tab" data-tab="repClients" aria-selected="false">Clients <span class="cnt" id="cntCli">0</span></button>
        <button type="button" role="tab" data-tab="repAgeing" aria-selected="false" title="Oldest and without submissions first">Open Requirements <span class="cnt" id="cntAge">0</span></button>
      </div>
      <span class="dp-meta" id="tableExport"></span>
    </div>
    <div class="dp-body">
      <div class="dtab-pane" id="repRecruiters" role="tabpanel" data-section="recruiters"><p class="muted">Loading…</p></div>
      <div class="dtab-pane" id="repClients" role="tabpanel" data-section="clients" hidden><p class="muted">Loading…</p></div>
      <div class="dtab-pane" id="repAgeing" role="tabpanel" data-section="ageing" hidden><p class="muted">Loading…</p></div>
    </div>
  </div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
