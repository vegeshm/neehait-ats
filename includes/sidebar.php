<?php
/**
 * Sidebar navigation: only modules the user may view are shown.
 * v1.9.34: Hide / show button. Hidden (collapsed) = icons only, the menu name shows on mouse over;
 * shown = icon + name. The choice is remembered in this browser (localStorage "ats.sidebar").
 * v1.9.35: company, user and Sign out moved from the menu foot to the top header bar (includes/header.php).
 */
defined('APP_ROOT') or exit;
$appName = setting('app_name', 'NEEHA ATS');
$parts = explode(' ', $appName, 2);
// Inline SVG icons (stroke = currentColor), no icon font to download.
$ico = [
    'dashboard'   => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    'requirements'=> '<path d="M9 3h6a1 1 0 0 1 1 1v2H8V4a1 1 0 0 1 1-1z"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M8 11h8M8 15h8M8 19h5"/>',
    'candidates'  => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
    'cdb'         => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
    'submissions' => '<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4 20-7z"/>',
    'placements'  => '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
    'clients'     => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/>',
    'reports'     => '<path d="M21.2 15.9A10 10 0 1 1 8 2.8"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>',
    'activity'    => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    'email'       => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    'users'       => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a7 7 0 0 1 14 0v1"/>',
    'roles'       => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
    'logs'        => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
    'settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
    'profile'     => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M6.2 18.8a7 7 0 0 1 11.6 0"/>',
];
$svg = fn($k) => '<svg class="nav-ico" viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ico[$k] . '</svg>';
$nav = [
    ['dashboard',     'dashboard.php',                  'dashboard',    'Dashboard'],
    ['requirements',  'modules/requirements/index.php', 'requirements', 'Requirements'],
    ['candidates',    'modules/candidates/index.php',   'candidates',   'Candidates'],
    ['candidate_database', 'modules/candidate-database/index.php', 'cdb', 'Candidate Database'],
    ['submissions',   'modules/submissions/index.php',  'submissions',  'Submissions'],
    ['placements',    'modules/placements/index.php',   'placements',   'Placements'],
    ['clients',       'modules/clients/index.php',      'clients',      'Clients'],
    ['reports',       'modules/reports/index.php',      'reports',      'Reports'],
    // v1.9.7: daily / weekly / monthly activity per user (same permission as Reports)
    ['activity_report', 'modules/reports/activity.php', 'activity',     'Activity Report', 'reports'],
];
$admin = [
    ['users',         'modules/users/index.php',        'users',    'Users'],
    ['roles',         'modules/roles/index.php',        'roles',    'Roles & Permissions'],
    ['activity_logs', 'modules/activity/index.php',     'logs',     'Activity Logs'],
    ['settings',      'modules/settings/index.php',     'settings', 'Settings'],
];
$current = $page['key'] ?? '';
$link = fn($n) => '<a class="navlink' . ($current === $n[0] ? ' active' : '') . '" href="' . e(url($n[1])) . '" data-tip="' . e($n[3]) . '"'
    . ($current === $n[0] ? ' aria-current="page"' : '') . '>' . $svg($n[2]) . '<span class="nav-txt">' . e($n[3]) . '</span></a>';
?>
<aside id="sidebar">
  <div class="sb-head">
    <div class="sb-brand">
      <h1><?= e($parts[0]) ?><?php if (isset($parts[1])): ?> <span style="color:#6bb8ff"><?= e($parts[1]) ?></span><?php endif; ?></h1>
      <p><?= e(setting('tagline', 'Recruitment Operations Workspace')) ?></p>
    </div>
    <button type="button" class="sb-toggle" id="sbToggle" aria-controls="sidebar" aria-expanded="true" title="Hide menu" aria-label="Hide menu">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path class="sb-chev" d="m16 15-3-3 3-3"/></svg>
    </button>
  </div>
  <nav aria-label="Main menu">
    <?php foreach ($nav as $n) if (can($n[4] ?? $n[0])) echo $link($n); ?>
    <?= $link(['email_log', 'modules/email-log/index.php', 'email', 'Email Log']) ?>
    <?php $adm = array_filter($admin, fn($n) => can($n[0])); if ($adm): ?>
      <div class="navsection"><span class="nav-txt">Administration</span></div>
      <?php foreach ($adm as $n) echo $link($n); ?>
    <?php endif; ?>
    <?= $link(['profile', 'modules/profile/index.php', 'profile', 'My Profile']) ?>
  </nav>
</aside>
<script>
(function () {
  var root = document.documentElement, btn = document.getElementById('sbToggle');
  function sync() {
    var hidden = root.classList.contains('sb-collapsed'), t = hidden ? 'Show menu' : 'Hide menu';
    btn.setAttribute('aria-expanded', hidden ? 'false' : 'true'); btn.title = t; btn.setAttribute('aria-label', t);
  }
  btn.addEventListener('click', function () {
    var hidden = root.classList.toggle('sb-collapsed');
    try { localStorage.setItem('ats.sidebar', hidden ? 'collapsed' : 'expanded'); } catch (e) {}
    sync();
    // tables / charts re-measure their width after the slide
    setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 230);
  });
  sync();
})();
</script>
