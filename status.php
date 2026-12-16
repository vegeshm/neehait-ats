<?php
/**
 * Client status page (v1.9.0): opened from a status link, no login.
 * Shows only what is safe to share: candidate name (or initials), requirement, experience, notice
 * period, location, status, submitted date and the next interview. Never phone, email, CTC,
 * recruiter details or internal notes.
 */
require __DIR__ . '/includes/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, max-age=0');

$token = (string) ($_GET['t'] ?? '');
$link = v19_ready() ? client_link_open($token) : null;
$company = (string) setting('company_name', 'Neeha IT Services');
$fmt = fn(?string $d, bool $time = false) => $d ? date($time ? 'd M Y, g:i A' : 'd M Y', strtotime($d)) : '—';

$rows = [];
if ($link) {
    $rows = client_link_rows($link);
    client_link_viewed((int) $link['id']);
} else {
    http_response_code(404);
}
// Grouped by requirement, with counts per status
$groups = [];
foreach ($rows as $r) {
    $k = $r['req_code'];
    $groups[$k] ??= ['code' => $r['req_code'], 'title' => $r['requirement_title'], 'status' => $r['requirement_status'], 'rows' => []];
    $groups[$k]['rows'][] = $r;
}
$counts = array_count_values(array_column($rows, 'status'));
$tag = fn(string $s) => match ($s) {
    'Selected', 'Joined' => 'ok', 'Interview', 'Client Review', 'Shortlisted', 'On Hold' => 'warn', 'Rejected' => 'bad', default => '',
};
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $link ? 'Candidate status · ' . e($link['client_name']) : 'Link not available' ?> · <?= e($company) ?></title>
<style>
  :root { --ink:#1c2940; --muted:#6e7c92; --line:#e3e9f2; --bg:#f4f7fb; --brand:#1758ba; }
  * { box-sizing:border-box; }
  body { margin:0; font-family:"Segoe UI", Inter, Helvetica, Arial, sans-serif; color:var(--ink); background:var(--bg); font-size:15px; line-height:1.5; }
  header { background:#10213f; color:#fff; padding:22px 16px; }
  header .in, main { max-width:1100px; margin:0 auto; }
  header h1 { margin:0; font-size:22px; }
  header p { margin:4px 0 0; color:#b9c7dd; font-size:14px; }
  main { padding:20px 16px 40px; }
  .cards { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:18px; }
  .card { background:#fff; border:1px solid var(--line); border-radius:12px; padding:10px 16px; min-width:120px; }
  .card b { display:block; font-size:22px; }
  .card span { color:var(--muted); font-size:13px; }
  section { background:#fff; border:1px solid var(--line); border-radius:14px; padding:16px; margin-bottom:16px; }
  section h2 { margin:0 0 10px; font-size:17px; }
  section h2 small { color:var(--muted); font-weight:400; font-size:13px; }
  .tw { overflow-x:auto; }
  table { width:100%; border-collapse:collapse; font-size:14px; }
  th { text-align:left; color:var(--muted); font-weight:600; font-size:12px; text-transform:uppercase; letter-spacing:.03em; padding:8px; border-bottom:1px solid var(--line); background:#f8fafd; white-space:nowrap; }
  td { padding:9px 8px; border-bottom:1px solid var(--line); vertical-align:top; }
  tr:last-child td { border-bottom:0; }
  .tag { display:inline-block; padding:2px 10px; border-radius:999px; font-size:12px; font-weight:600; background:#e8f0fb; color:var(--brand); white-space:nowrap; }
  .tag.ok { background:#e3f5ea; color:#187344; } .tag.warn { background:#fff4dc; color:#8a5a00; } .tag.bad { background:#fde8e7; color:#a8322c; }
  .muted { color:var(--muted); }
  .empty { text-align:center; padding:40px 16px; }
  footer { text-align:center; color:var(--muted); font-size:12px; padding:0 16px 30px; }
  @media (max-width:700px) {
    thead { display:none; }
    table, tbody, tr, td { display:block; width:100%; }
    tr { border-bottom:1px solid var(--line); padding:8px 0; }
    td { border:0; padding:3px 0; }
    td[data-l]::before { content:attr(data-l) ": "; color:var(--muted); font-size:13px; }
  }
</style>
</head>
<body>
<header><div class="in">
  <h1><?= e($company) ?></h1>
  <p><?= $link ? 'Candidate status for ' . e($link['client_name']) . ($link['req_code'] ? ' · ' . e($link['req_code'] . ' ' . $link['requirement_title']) : '') : 'Candidate status' ?></p>
</div></header>
<main>
<?php if (!$link): ?>
  <section class="empty">
    <h2>This link is not available</h2>
    <p class="muted">It may have expired or been turned off. Please ask your <?= e($company) ?> contact for a new link.</p>
  </section>
<?php else: ?>
  <div class="cards">
    <div class="card"><b><?= count($rows) ?></b><span>Profiles shared</span></div>
    <?php foreach (['Client Review', 'Shortlisted', 'Interview', 'Selected', 'Joined', 'Rejected'] as $s): if (!empty($counts[$s])): ?>
      <div class="card"><b><?= (int) $counts[$s] ?></b><span><?= e($s) ?></span></div>
    <?php endif; endforeach; ?>
  </div>
  <?php if (!$groups): ?>
    <section class="empty"><h2>No profiles yet</h2><p class="muted">Profiles will appear here as soon as they are submitted.</p></section>
  <?php endif; ?>
  <?php foreach ($groups as $g): ?>
    <section>
      <h2><?= e($g['code']) ?> · <?= e($g['title']) ?> <small>(<?= count($g['rows']) ?> profile<?= count($g['rows']) === 1 ? '' : 's' ?><?= $g['status'] !== 'Active' ? ' · requirement ' . e(strtolower($g['status'])) : '' ?>)</small></h2>
      <div class="tw"><table>
        <thead><tr><th>Candidate</th><th>Experience</th><th>Notice period</th><th>Location</th><th>Status</th><th>Next interview</th><th>Submitted</th><th>Last update</th></tr></thead>
        <tbody>
        <?php foreach ($g['rows'] as $r): $iv = $r['next_interview'] ? explode('|', $r['next_interview']) : null; ?>
          <tr>
            <td><b><?= e($r['candidate']) ?></b><br><span class="muted"><?= e($r['sub_code']) ?></span></td>
            <td data-l="Experience"><?= e($r['experience'] ?: '—') ?></td>
            <td data-l="Notice period"><?= e($r['notice_period'] ?: '—') ?></td>
            <td data-l="Location"><?= e($r['current_location'] ?: '—') ?></td>
            <td data-l="Status"><span class="tag <?= $tag($r['status']) ?>"><?= e($r['status']) ?></span></td>
            <td data-l="Next interview"><?= $iv ? e($iv[1]) . ' · ' . e($fmt($iv[0], true)) . ($iv[2] ? '<br><span class="muted">' . e($iv[2]) . '</span>' : '') : '<span class="muted">—</span>' ?></td>
            <td data-l="Submitted"><?= e($fmt($r['submitted_at'])) ?></td>
            <td data-l="Last update"><?= e($fmt($r['last_change'] ?: $r['updated_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </section>
  <?php endforeach; ?>
  <p class="muted" style="font-size:13px">Updated live from our tracker. Contact details are shared by your <?= e($company) ?> recruiter on request.
    <?= $link['expires_at'] ? 'This link works until ' . e($fmt($link['expires_at'])) . '.' : '' ?></p>
<?php endif; ?>
</main>
<footer><?= e($company) ?> · read-only status page</footer>
</body>
</html>
