<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('reports', 'view');
$team = sees_all();
$page = ['key' => 'activity_report', 'title' => 'Activity Report', 'scripts' => ['activity-report.js'],
         'subtitle' => $team ? 'Daily, weekly and monthly work of every staff member, recruiter and manager' : 'Your daily, weekly and monthly work',
         'config' => ['canExport' => can('reports', 'export'), 'team' => $team]];
require APP_ROOT . '/includes/header.php';
?>
<section id="activityReport">
  <div class="toolbar report-toolbar act-toolbar">
    <?php /* v1.9.20 (audit ATS-03): a real radio group, so screen readers announce the selected period */ ?>
    <div class="seg" role="radiogroup" aria-label="Report period" id="actPeriod">
      <button type="button" class="seg-btn on" role="radio" aria-checked="true" tabindex="0" data-period="daily">Daily</button>
      <button type="button" class="seg-btn" role="radio" aria-checked="false" tabindex="-1" data-period="weekly">Weekly</button>
      <button type="button" class="seg-btn" role="radio" aria-checked="false" tabindex="-1" data-period="monthly">Monthly</button>
    </div>
    <button type="button" class="secondary" id="actPrev" aria-label="Previous period">‹</button>
    <input type="date" id="actDate" aria-label="Date">
    <button type="button" class="secondary" id="actNext" aria-label="Next period">›</button>
    <button type="button" class="secondary" id="actToday">Today</button>
    <?php if ($team): ?>
    <select id="actRole" aria-label="Role"><option value="">All roles</option></select>
    <select id="actUser" aria-label="User"><option value="">All users</option></select>
    <?php endif; ?>
    <span id="actExport"></span>
  </div>
  <h3 class="act-label" id="actLabel" aria-live="polite"></h3>
  <div class="grid" id="actCards"></div>
  <div class="panel"><div class="panel-head"><h3><?= $team ? 'By user' : 'My activity' ?></h3><span class="info" id="actCount"></span></div><div id="actTable"></div></div>
  <div class="panel" id="actDayPanel"><h3><?= $team ? 'Day by day (team totals)' : 'Day by day' ?></h3><div id="actDays"></div></div>
  <p class="info">Counts come from the records themselves: who added a requirement, profile or tracker candidate, who logged a call,
    who submitted a profile, scheduled an interview or moved a submission to Selected, Rejected or Joined. Follow-ups belong to the
    submission's recruiter. Inactive users appear only when they did something in the period.</p>
</section>
<?php require APP_ROOT . '/includes/footer.php';
