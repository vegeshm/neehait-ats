<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_perm('dashboard', 'view');
$page = ['key' => 'dashboard', 'title' => 'Dashboard', 'chart' => true, 'scripts' => ['dashboard.js'],
         'config' => [
             'requirements' => can('requirements') ? module_page_config('requirements') : null,
             'submissions'  => can('submissions') ? module_page_config('submissions') : null,
         ]];
require APP_ROOT . '/includes/header.php';
?>
<section id="dashboard">
  <div class="grid" id="cards">
    <?php
    $cards = [
        ['requirements', 'active_requirements', 'Active Requirements', 'modules/requirements/index.php?status=Active'],
        ['candidates',   'candidates',          sees_all() && empty($_SESSION['view_as']) ? 'Candidates' : 'My Candidates', 'modules/candidates/index.php'],
        ['submissions',  'submissions',         'Submissions', 'modules/submissions/index.php'],
        ['submissions',  'interview_selected',  'Interview / Selected', 'modules/submissions/index.php'],
    ];
    foreach ($cards as $c): if (!can($c[0])) continue; ?>
      <div class="card clickable" data-href="<?= e(url($c[3])) ?>"><a href="<?= e(url($c[3])) ?>"><span class="muted"><?= e($c[2]) ?></span><strong data-stat="<?= e($c[1]) ?>">…</strong></a></div>
    <?php endforeach; ?>
  </div>

  <?php /* v1.9.36: compact layout - three lists side by side, then charts + activity, then the two tables */ ?>
  <?php if (can('submissions') || can('candidates')): ?>
  <div class="dash-row" id="todayPanels">
    <?php if (can('submissions')): ?>
    <div class="panel dash-list"><div class="panel-head"><h3>Upcoming Interviews <span class="info">next 7 days</span></h3></div><div id="interviews" class="muted dash-scroll">Loading…</div></div>
    <?php endif; ?>
    <?php if (can('candidates')): ?>
    <div class="panel dash-list"><div class="panel-head"><h3 id="toContactTitle">Candidates to Contact</h3><a class="info" id="toContactAll" href="<?= e(url('modules/candidates/index.php?contact=' . setting_int('followup_stale_days', 5))) ?>">View all</a></div>
      <div id="toContact" class="muted dash-scroll">Loading…</div></div>
    <?php endif; ?>
    <?php if (can('submissions')): ?>
    <div class="panel dash-list"><div class="panel-head"><h3>Follow-ups Due <span class="info">next 7 days</span></h3></div><div id="followups" class="muted dash-scroll">Loading…</div></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="dash-row">
    <?php if (can('submissions')): ?>
    <div class="panel"><h3>Submission Pipeline</h3><div class="chartbox"><canvas id="pipelineChart" aria-label="Submissions by status"></canvas></div></div>
    <div class="panel"><h3>Submissions per Month</h3><div class="chartbox"><canvas id="monthlyChart" aria-label="Submissions per month"></canvas></div></div>
    <?php endif; ?>
    <div class="panel dash-list"><h3>Recent Activity</h3><div id="activity" class="muted dash-scroll">Loading…</div></div>
  </div>

  <?php if (can('requirements')): ?>
  <div class="panel" id="reqPanel"><h3>Priority Requirements</h3><div id="reqTable"></div></div>
  <?php endif; ?>
  <?php if (can('submissions')): ?>
  <div class="panel" id="subPanel"><h3>Recent Submissions</h3><div id="subTable"></div></div>
  <?php endif; ?>

</section>
<?php require APP_ROOT . '/includes/footer.php';
