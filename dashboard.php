<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_perm('dashboard', 'view');
$first = explode(' ', trim((string) current_user()['full_name']))[0] ?? '';
$page = ['key' => 'dashboard', 'title' => 'Dashboard', 'subtitle' => 'Welcome back' . ($first !== '' ? ', ' . $first : ''), 'chart' => true, 'scripts' => ['dashboard.js'],
         'config' => [
             'requirements' => can('requirements') ? module_page_config('requirements') : null,
             'submissions'  => can('submissions') ? module_page_config('submissions') : null,
         ]];
require APP_ROOT . '/includes/header.php';

/* v1.9.39: one-screen dashboard - KPI cards with trends, then charts + today's work, then records + activity.
   On a desktop screen everything fits without scrolling the page; long lists scroll inside their own box. */
$subs = can('submissions');
$cands = can('candidates');
$reqs = can('requirements');
$ico = [
    'requirements' => '<path d="M9 4h6a1 1 0 0 1 1 1v1H8V5a1 1 0 0 1 1-1Z"/><path d="M8 6H6a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V7a1 1 0 0 0-1-1h-2"/><path d="M9 12h6M9 16h4"/>',
    'candidates'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5a6.5 6.5 0 0 1 3.5 5.5"/>',
    'submissions'  => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
    'interview'    => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 15 2 2 4-4"/>',
];
$cards = [
    ['requirements', 'active_requirements', 'Active Requirements', 'modules/requirements/index.php?status=Active', 'requirements', 'new'],
    ['candidates',   'candidates',          sees_all() && empty($_SESSION['view_as']) ? 'Candidates' : 'My Candidates', 'modules/candidates/index.php', 'candidates', 'new'],
    ['submissions',  'submissions',         'Submissions', 'modules/submissions/index.php', 'submissions', 'submitted'],
    ['submissions',  'interview_selected',  'Interview / Selected', 'modules/submissions/index.php', 'interview', 'moved to interview'],
];
?>
<section id="dashboard" class="dash2<?= $subs ? '' : ' no-subs' ?>">
  <div class="kpis" id="cards">
    <?php foreach ($cards as $i => $c): if (!can($c[0])) continue; ?>
    <a class="kpi k<?= $i ?>" href="<?= e(url($c[3])) ?>" data-kpi="<?= e($c[1]) ?>">
      <span class="kpi-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $ico[$c[4]] ?></svg></span>
      <span class="kpi-label"><?= e($c[2]) ?></span>
      <span class="kpi-chip" data-chip="<?= e($c[1]) ?>"></span>
      <strong data-stat="<?= e($c[1]) ?>">…</strong>
      <svg class="kpi-spark" data-spark="<?= e($c[1]) ?>" viewBox="0 0 100 36" preserveAspectRatio="none" aria-hidden="true"></svg>
      <span class="kpi-trend" data-trend="<?= e($c[1]) ?>" data-what="<?= e($c[5]) ?>">&nbsp;</span>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if ($subs): ?>
  <div class="panel dp a-trend">
    <div class="dp-head"><h3>Submissions Trend <span class="info">last 6 months</span></h3><span class="dp-meta" id="monthMeta"></span></div>
    <div class="dp-body chart-fill"><canvas id="monthlyChart" aria-label="Submissions per month"></canvas></div>
  </div>
  <div class="panel dp a-pipe">
    <div class="dp-head"><h3>Submission Pipeline</h3><span class="dp-meta" id="pipeMeta"></span></div>
    <div class="dp-body" id="pipeline" aria-label="Submissions by status"><p class="muted">Loading…</p></div>
  </div>
  <?php endif; ?>

  <?php if ($subs || $cands): ?>
  <div class="panel dp a-agenda">
    <div class="dp-head">
      <div class="dtabs" role="tablist" aria-label="Today's work">
        <?php if ($subs): ?><button type="button" role="tab" class="on" data-tab="interviews" aria-selected="true">Interviews <span class="cnt" id="cntIv">0</span></button><?php endif; ?>
        <?php if ($cands): ?><button type="button" role="tab" data-tab="toContact" aria-selected="false" title="Candidates not contacted lately">To Contact <span class="cnt" id="cntTc">0</span></button><?php endif; ?>
        <?php if ($subs): ?><button type="button" role="tab" data-tab="followups" aria-selected="false">Follow-ups <span class="cnt" id="cntFu">0</span></button><?php endif; ?>
      </div>
    </div>
    <div class="dp-body">
      <?php if ($subs): ?><div class="dtab-pane" id="interviews" role="tabpanel"><p class="muted">Loading…</p></div><?php endif; ?>
      <?php if ($cands): ?><div class="dtab-pane" id="toContact" role="tabpanel"<?= $subs ? ' hidden' : '' ?>><p class="muted">Loading…</p></div><?php endif; ?>
      <?php if ($subs): ?><div class="dtab-pane" id="followups" role="tabpanel" hidden><p class="muted">Loading…</p></div><?php endif; ?>
    </div>
    <?php if ($cands): ?><a class="dp-foot" id="toContactAll" href="<?= e(url('modules/candidates/index.php?contact=' . setting_int('followup_stale_days', 5))) ?>" hidden>View all candidates to contact →</a><?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($reqs || $subs): ?>
  <div class="panel dp a-table">
    <div class="dp-head">
      <div class="dtabs" role="tablist" aria-label="Records">
        <?php if ($reqs): ?><button type="button" role="tab" class="on" data-tab="reqPane" aria-selected="true">Priority Requirements</button><?php endif; ?>
        <?php if ($subs): ?><button type="button" role="tab"<?= $reqs ? '' : ' class="on"' ?> data-tab="subPane" aria-selected="<?= $reqs ? 'false' : 'true' ?>">Recent Submissions</button><?php endif; ?>
      </div>
      <a class="info dp-all" id="tableAll" href="<?= e(url($reqs ? 'modules/requirements/index.php?status=Active' : 'modules/submissions/index.php')) ?>"
         data-req="<?= e(url('modules/requirements/index.php?status=Active')) ?>" data-sub="<?= e(url('modules/submissions/index.php')) ?>">View all →</a>
    </div>
    <div class="dp-body">
      <?php if ($reqs): ?><div class="dtab-pane" id="reqPane" role="tabpanel"><div id="reqTable"></div></div><?php endif; ?>
      <?php if ($subs): ?><div class="dtab-pane" id="subPane" role="tabpanel"<?= $reqs ? ' hidden' : '' ?>><div id="subTable"></div></div><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="panel dp a-activity">
    <div class="dp-head"><h3>Recent Activity</h3></div>
    <div class="dp-body" id="activity"><p class="muted">Loading…</p></div>
  </div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
