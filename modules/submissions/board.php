<?php
/** Pipeline board (v1.8.0): the submissions of one requirement (or all) as columns per status, drag to change. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('submissions', 'view');
$cfg = module_page_config('submissions');
$cfg['statuses'] = SUBMISSION_STATUSES;
$cfg['requirements'] = array_map(fn($r) => ['id' => (int) $r['id'], 'label' => $r['req_code'] . ' · ' . $r['title'], 'status' => $r['status']], lookup_requirements());
$page = ['key' => 'submissions', 'title' => 'Pipeline Board', 'notice' => true, 'scripts' => ['board.js'],
         'subtitle' => 'Submissions by stage. Drag a card to another column to change its status.', 'config' => $cfg];
require APP_ROOT . '/includes/header.php';
?>
<section id="board">
  <div class="toolbar">
    <select id="boardReq" aria-label="Requirement"><option value="">All requirements</option></select>
    <input type="search" class="search" id="boardSearch" placeholder="Filter cards by candidate, recruiter or client" aria-label="Filter cards">
    <label class="info check"><input type="checkbox" id="boardHideClosed"> Hide Rejected and Joined</label>
    <a class="secondary btnlink" href="<?= e(url('modules/submissions/index.php')) ?>">List view</a>
  </div>
  <p class="info" id="boardNote"></p>
  <div class="board" id="boardCols" aria-live="polite"></div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
