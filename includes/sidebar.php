<?php
/**
 * Sidebar navigation: only modules the user may view are shown.
 * v1.9.34: Hide / show button. Hidden (collapsed) = icons only, the menu name shows on mouse over;
 * shown = icon + name. The choice is remembered in this browser (localStorage "ats.sidebar").
 * v1.9.35: company, user and Sign out moved from the menu foot to the top header bar (includes/header.php).
 * v1.9.50: company logo at the top of the menu (moved from the top header bar).
 * v1.9.43: menu grouped under headings (Overview, Recruitment, Reporting, Administration); a heading shows only
 *          when the user can open at least one of its items. My Profile removed (it is in the top-right user menu).
 * v1.9.53: trending look - icons in small tiles, glowing active pill with an accent bar, heading rules,
 *          menu stays in view while the page scrolls, app name + version card at the foot.
 */
defined('APP_ROOT') or exit;
$appName = setting('app_name', 'NEEHA ATS');
$parts = explode(' ', $appName, 2);
// Inline SVG icons (stroke = currentColor), no icon font to download.
$ico = [
    'dashboard'   => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>',
    'requirements'=> '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
    'candidates'  => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
    'cdb'         => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
    'submissions' => '<path d="M12 15V3"/><path d="m7 8 5-5 5 5"/><path d="M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/>',
    'placements'  => '<circle cx="12" cy="9" r="6"/><path d="m8.5 13.9-1.5 7.1 5-3 5 3-1.5-7.1"/>',
    'clients'     => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M3 13h18"/>',
    'reports'     => '<path d="M4 20V14M9.5 20V9M15 20V4M20.5 20v-8"/>',
    'activity'    => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>',
    'email'       => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    'users'       => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a7 7 0 0 1 14 0v1"/>',
    'roles'       => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
    'logs'        => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
];
$svg = fn($k) => '<svg class="nav-ico" viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ico[$k] . '</svg>';
// v1.9.43: [permission key, url, icon, label, optional permission override]; null permission = everyone
$groups = [
    'Overview' => [
        ['dashboard',     'dashboard.php',                  'dashboard',    'Dashboard'],
    ],
    'Recruitment' => [
        ['requirements',  'modules/requirements/index.php', 'requirements', 'Requirements'],
        ['candidates',    'modules/candidates/index.php',   'candidates',   'Candidate Tracker'],
        ['candidate_database', 'modules/candidate-database/index.php', 'cdb', 'Candidate Database'],
        ['submissions',   'modules/submissions/index.php',  'submissions',  'Submissions'],
        ['placements',    'modules/placements/index.php',   'placements',   'Placements'],
        ['clients',       'modules/clients/index.php',      'clients',      'Clients'],
    ],
    'Reporting' => [
        ['reports',       'modules/reports/index.php',      'reports',      'Reports'],
        // v1.9.7: daily / weekly / monthly activity per user (same permission as Reports)
        ['activity_report', 'modules/reports/activity.php', 'activity',     'Activity Report', 'reports'],
        // Email Log is open to every signed-in user (records are scoped on the page)
        ['email_log',     'modules/email-log/index.php',    'email',        'Email Log', false],
    ],
    'Administration' => [
        ['users',         'modules/users/index.php',        'users',    'Users'],
        ['roles',         'modules/roles/index.php',        'roles',    'Roles & Permissions'],
        ['activity_logs', 'modules/activity/index.php',     'logs',     'Activity Logs'],
        ['settings',      'modules/settings/index.php',     'settings', 'Settings'],
    ],
];
$allowed = function ($n) { $perm = $n[4] ?? $n[0]; return $perm === false || can($perm); };
$current = $page['key'] ?? '';
$link = fn($n) => '<a class="navlink' . ($current === $n[0] ? ' active' : '') . '" href="' . e(url($n[1])) . '" data-tip="' . e($n[3]) . '"'
    . ($current === $n[0] ? ' aria-current="page"' : '') . '><span class="nav-tile">' . $svg($n[2]) . '</span><span class="nav-txt">' . e($n[3]) . '</span></a>';
$mark = strtoupper(mb_substr(trim($appName), 0, 1)) ?: 'N';
?>
<aside id="sidebar">
  <div class="sb-head">
    <?php /* v1.9.52: brand = the logo, or the administrator's text with its first letter in a badge (Settings > Branding) */
    $bMode = brand_mode(); $isText = $bMode !== 'logo'; $bText = brand_text(); /* v1.9.54: 'both' = logo with the text under it */ ?>
    <a class="sb-brand<?= $bMode === 'text' ? ' is-text' : ($bMode === 'both' ? ' is-both' : '') ?>" id="sbBrand" href="<?= e(url('dashboard.php')) ?>" title="<?= e($isText ? $bText : $appName) ?>">
      <?php /* v1.9.50: the company logo sits here (moved from the header). The letter badge shows when the menu is
               collapsed, and the badge + name show if the logo cannot load. */ ?>
      <img class="sb-logo<?= logo_bg() === 'light' ? ' is-light' : '' ?>" id="sbLogo" src="<?= e(logo_url()) ?>" alt="<?= e(setting('company_name', 'Neeha IT Services')) ?>" onerror="this.parentNode.classList.add('no-logo');this.remove()">
      <img class="sb-icon" src="<?= e(url('assets/images/nav-icon.png')) ?>?v=<?= APP_VERSION ?>" alt="" aria-hidden="true"><?php /* v1.9.51: shown when the menu is hidden */ ?>
      <span class="sb-mark" aria-hidden="true" id="sbMark"><?= e($isText ? initial_of($bText) : $mark) ?></span>
      <span class="sb-name" id="sbName"><?= e($isText ? $bText : $appName) ?></span>
    </a>
    <button type="button" class="sb-toggle" id="sbToggle" aria-controls="sidebar" aria-expanded="true" title="Hide menu" aria-label="Hide menu">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path class="sb-chev" d="m16 15-3-3 3-3"/></svg>
    </button>
  </div>
  <nav aria-label="Main menu">
    <?php foreach ($groups as $title => $items):
        $items = array_filter($items, $allowed);
        if (!$items) continue; ?>
      <div class="nav-group">
        <div class="navsection" role="presentation"><span class="nav-txt"><?= e($title) ?></span></div>
        <?php foreach ($items as $n) echo $link($n); ?>
      </div>
    <?php endforeach; ?>
  </nav>
  <div class="sb-foot" aria-hidden="true"><span class="sb-foot-dot"></span><span class="nav-txt"><?= e($appName) ?> <small>v<?= e(APP_VERSION) ?></small></span></div>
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
