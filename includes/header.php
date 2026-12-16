<?php
/**
 * Page header + sidebar. Before including, set:
 *   $page = ['key' => 'requirements', 'title' => 'Client Requirements', 'subtitle' => optional, 'notice' => bool]
 */
defined('APP_ROOT') or exit;
$user = current_user();
$page = ($page ?? []) + ['key' => '', 'title' => '', 'subtitle' => setting('page_subtitle', 'Track client requirements, recruiters and submissions'), 'notice' => false, 'scripts' => []];
$appName = setting('app_name', 'NEEHA ATS');
$recruiters = sees_all() ? db()->query("SELECT id, full_name FROM users WHERE status = 'active' ORDER BY full_name")->fetchAll() : [];
$viewAs = (int) ($_SESSION['view_as'] ?? 0);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(base_url()) ?>">
<title><?= e($page['title']) ?> | <?= e(app_title()) ?></title>
<link rel="icon" href="<?= e(url('assets/images/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(url('assets/plugins/bootstrap/bootstrap.min.css')) ?>">
<?php if (!empty($page['datatables'])): ?><link rel="stylesheet" href="<?= e(url('assets/plugins/datatables/dataTables.dataTables.min.css')) ?>?v=2.1.8">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>?v=<?= APP_VERSION ?>">
<script>try{if(localStorage.getItem('ats.sidebar')==='collapsed')document.documentElement.classList.add('sb-collapsed')}catch(e){}</script>
</head>
<body>
<div class="app">
<?php require APP_ROOT . '/includes/sidebar.php'; ?>
<main>
<?php
// v1.9.35: top header bar - company on the left, profile menu (My Profile, Change password, Sign out) on the right
$company = (string) setting('company_name', 'Neeha IT Services');
$initials = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($user['full_name'])) ?: [], 0, 2))));
?>
<div class="topbar" role="banner">
  <a class="tb-brand" href="<?= e(url('dashboard.php')) ?>" title="<?= e($company) ?>">
    <?php /* v1.9.44: fixed-size navy chip (matches the brand reference) so nothing moves while the logo loads;
             the logo fades in once loaded, and if it cannot load the chip shows "NEEHA" instead.
             v1.9.45: the logo is the one an administrator uploaded in Settings (or the default website logo). */ ?>
    <span class="tb-chip<?= logo_bg() === 'light' ? ' is-light' : '' ?>" id="tbChip" aria-hidden="true"><img class="tb-logo" src="<?= e(logo_url()) ?>" alt="" width="116" height="30" decoding="async" onload="this.parentNode.classList.add('is-loaded')" onerror="this.parentNode.classList.add('is-fallback');this.remove()"><span class="tb-chip-txt">NEEHA</span></span>
    <span class="tb-company"><b><?= e($company) ?></b><small><?= e($appName) ?></small></span>
  </a>
  <div class="tb-right">
    <div class="tb-user" id="tbUser">
      <button type="button" class="tb-user-btn" id="tbUserBtn" aria-haspopup="true" aria-expanded="false" aria-controls="tbMenu" title="Profile and sign out">
        <span class="tb-avatar" aria-hidden="true"><?= e($initials ?: '?') ?></span>
        <span class="tb-who"><b><?= e($user['full_name']) ?></b><small><?= e($user['role_name']) ?></small></span>
        <svg class="tb-caret" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
      </button>
      <div class="tb-menu" id="tbMenu" role="menu" hidden>
        <div class="tb-menu-head">
          <span class="tb-avatar lg" aria-hidden="true"><?= e($initials ?: '?') ?></span>
          <div><b><?= e($user['full_name']) ?></b><small><?= e($user['email']) ?></small><small><?= e($user['role_name']) ?><?= sees_all() ? ' · all records' : ' · your records' ?></small></div>
        </div>
        <div class="tb-menu-company"><?= e($company) ?></div>
        <a role="menuitem" href="<?= e(url('modules/profile/index.php')) ?>"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M6.2 18.8a7 7 0 0 1 11.6 0"/></svg>My Profile</a>
        <a role="menuitem" href="<?= e(url('modules/profile/index.php')) ?>#pwForm"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/></svg>Change password</a>
        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button type="submit" role="menuitem" class="tb-logout"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>Sign out</button></form>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  var wrap = document.getElementById('tbUser'), btn = document.getElementById('tbUserBtn'), menu = document.getElementById('tbMenu');
  function items() { return Array.prototype.slice.call(menu.querySelectorAll('[role=menuitem]')); }
  function setOpen(on, focusFirst) {
    menu.hidden = !on; btn.setAttribute('aria-expanded', on ? 'true' : 'false'); wrap.classList.toggle('open', on);
    if (on && focusFirst) items()[0].focus();
  }
  btn.addEventListener('click', function () { setOpen(menu.hidden, false); });
  btn.addEventListener('keydown', function (e) { if (e.key === 'ArrowDown') { e.preventDefault(); setOpen(true, true); } });
  menu.addEventListener('keydown', function (e) {
    var list = items(), i = list.indexOf(document.activeElement);
    if (e.key === 'ArrowDown') { e.preventDefault(); list[(i + 1) % list.length].focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); list[(i - 1 + list.length) % list.length].focus(); }
  });
  document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) setOpen(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !menu.hidden) { setOpen(false); btn.focus(); } });
})();
</script>
<?php
// v1.9.40: the page's menu icon next to its title
$pageIco = ['email_log' => $ico['email'] ?? null, 'profile' => $ico['profile'] ?? null][$page['key']] ?? null;
foreach (array_merge($nav ?? [], $admin ?? []) as $n) {
    if ($n[0] === $page['key'] || ($page['key'] === 'submission_board' && $n[0] === 'submissions')) { $pageIco = $ico[$n[2]] ?? null; break; }
}
?>
<header class="top">
  <div class="page-head">
    <?php if ($pageIco): ?><span class="page-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $pageIco ?></svg></span><?php endif; ?>
    <div>
      <h2 id="pageTitle"><?= e($page['title']) ?></h2>
      <small><?= e($page['subtitle']) ?></small>
    </div>
  </div>
  <?php if (sees_all() && in_array($page['key'], ['dashboard', 'requirements', 'candidates', 'submissions', 'reports', 'submission_board', 'placements'], true)): ?>
  <div class="viewas">
    <label for="viewAs">View as &nbsp;</label>
    <select id="viewAs" aria-label="View records as">
      <option value="0">HR Director — All Records</option>
      <?php foreach ($recruiters as $r): ?>
      <option value="<?= (int) $r['id'] ?>" <?= $viewAs === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['full_name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>
</header>
<?php if (stripos(basename(APP_ROOT), 'staging') !== false): ?>
<div class="notice staging-banner"><b>STAGING COPY</b> · for testing only. Changes here do not affect the live ATS (separate database <?= e(DB_NAME) ?>).</div>
<?php endif; ?>
<?php if ($page['notice'] && trim((string) setting('submission_rule', '')) !== ''): ?>
<div class="notice"><?= rich(setting('submission_rule', '')) ?></div>
<?php endif; ?>
