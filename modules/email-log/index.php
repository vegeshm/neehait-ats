<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
$seeAll = is_admin() || sees_all();
$page = ['key' => 'email_log', 'title' => 'Email Log', 'scripts' => ['email-log.js'],
         'subtitle' => $seeAll ? 'Status of every email the ATS has tried to send' : 'Emails sent to you or triggered by you',
         'config' => ['canExport' => $seeAll, 'canDelete' => is_admin()]]; // v1.9.38: delete = administrators only
$mode = mail_mode();
require APP_ROOT . '/includes/header.php';
?>
<section id="emailLog">
  <?php if ($mode === 'log'): ?>
  <div class="notice" style="border-left-color:#d99a00;background:#fff4d9">
    <b>Emails are not being delivered.</b> Mail mode is “Log”: messages are only written to logs/mail.log and appear below as “Not sent (log mode)”.
    <?php if (can('settings', 'edit')): ?>To send real email, enter your mailbox's SMTP details and choose SMTP under <a href="<?= e(url('modules/settings/index.php')) ?>">Settings → Email</a>.<?php else: ?>Ask an administrator to set up SMTP.<?php endif; ?>
  </div>
  <?php endif; ?>
  <div class="grid" id="mailCards">
    <div class="card" style="cursor:pointer" role="button" tabindex="0" data-status=""><span class="muted">All emails</span><strong data-count="all">…</strong></div>
    <div class="card" style="cursor:pointer" role="button" tabindex="0" data-status="sent"><span class="muted">Sent</span><strong data-count="sent" style="color:#1a8f4c">…</strong></div>
    <div class="card" style="cursor:pointer" role="button" tabindex="0" data-status="failed"><span class="muted">Failed</span><strong data-count="failed" style="color:#c9372c">…</strong></div>
    <div class="card" style="cursor:pointer" role="button" tabindex="0" data-status="not_sent"><span class="muted">Not sent</span><strong data-count="not_sent" style="color:#b7791f">…</strong></div>
  </div>
  <div class="toolbar">
    <input type="search" class="search" id="mailSearch" placeholder="Search recipient, email, subject or requirement" aria-label="Search">
    <select id="mailStatus" aria-label="Status">
      <option value="">All statuses</option><option value="sent">Sent</option><option value="failed">Failed</option>
      <option value="not_sent">Not sent (any)</option><option value="skipped">Not sent (no valid recipient)</option><option value="logged">Not sent (log mode)</option>
    </select>
    <select id="mailEvent" aria-label="Event">
      <option value="">All emails</option><option value="new">New requirement</option><option value="updated">Requirement updated</option>
      <option value="reassigned">Requirement assigned</option><option value="password_reset">Password reset</option><option value="test">Test email</option>
      <option value="interview_scheduled">Interview scheduled</option><option value="interview_rescheduled">Interview rescheduled</option>
      <option value="interview_cancelled">Interview cancelled</option><option value="interview_reminder">Interview reminder</option><option value="client_submission">Profile sent to client</option><option value="new_candidate">New candidate added</option>
    </select>
    <input type="date" id="mailFrom" aria-label="From date"> <input type="date" id="mailTo" aria-label="To date">
    <?php if ($seeAll): ?><button class="secondary" id="mailExport">Export CSV</button><?php endif; ?>
  </div>
  <div class="panel" id="listPanel"><div id="listTable"></div></div>
</section>
<?php require APP_ROOT . '/includes/footer.php';
