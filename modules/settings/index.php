<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('settings', 'view');
$canEdit = can('settings', 'edit');
$page = ['key' => 'settings', 'title' => 'Settings', 'subtitle' => 'Branding, the client submission rule, security and email'];
$v = fn($k, $d = '') => e(setting($k, $d));
$dis = $canEdit ? '' : ' disabled';
require APP_ROOT . '/includes/header.php';
?>
<?php if (is_admin()): $hasLogo = logo_file() !== null; $bg = logo_bg(); ?>
<?php /* v1.9.45: company logo, administrators only. Shown in the top header bar and on the sign-in page. */ ?>
<div class="panel" id="logoPanel">
  <h3>Company logo</h3>
  <div class="logo-set">
    <div class="logo-preview">
      <span class="tb-chip is-loaded<?= $bg === 'light' ? ' is-light' : '' ?>" id="logoPreview"><img class="tb-logo" src="<?= e(logo_url()) ?>" alt="Current logo"></span>
      <span class="info" id="logoSource"><?= $hasLogo ? 'Your uploaded logo' : 'Default website logo' ?></span>
    </div>
    <div class="logo-controls">
      <label>Upload a new logo<input type="file" id="logoFile" accept="image/png,image/jpeg,image/webp">
        <span class="hint">PNG, JPG or WebP, up to 2 MB. A wide logo about 3 to 4 times wider than it is tall fits best (for example 480 × 130 px). A transparent PNG looks best.</span></label>
      <label>Background behind the logo
        <select id="logoBg">
          <option value="navy" <?= $bg === 'navy' ? 'selected' : '' ?>>Navy (for a white logo)</option>
          <option value="light" <?= $bg === 'light' ? 'selected' : '' ?>>White (for a coloured logo)</option>
        </select></label>
      <div class="actions" style="justify-content:flex-start">
        <button class="primary" type="button" id="logoUpload">Upload logo</button>
        <button class="secondary" type="button" id="logoReset"<?= $hasLogo ? '' : ' hidden' ?>>Use default logo</button>
      </div>
    </div>
  </div>
  <p class="info" style="margin-top:6px">The logo shows in the top header bar on every page and on the sign-in page. The sign-in page always shows it on its navy panel.</p>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var $ = window.jQuery, $prev = $('#logoPreview'), $head = $('#tbChip');
  function failed(x) { if (x.status === 422) ATS.toast((x.responseJSON || {}).message || 'Please check the file and try again.', 'error'); }
  function show(url, bg) {
    [$prev, $head].forEach(function ($c) {
      if (!$c.length) return;
      if (bg) $c.toggleClass('is-light', bg === 'light');
      if (url) {
        $c.removeClass('is-fallback');
        var $img = $c.find('img.tb-logo');
        if (!$img.length) $img = $('<img class="tb-logo" alt="">').prependTo($c);
        $img.attr('src', url);
      }
    });
  }
  $('#logoUpload').on('click', function () {
    var f = $('#logoFile')[0].files[0], $b = $(this);
    if (!f) { ATS.toast('Choose an image file first.', 'warn'); return; }
    if (f.size > 2 * 1024 * 1024) { ATS.toast('The logo must be 2 MB or smaller.', 'warn'); return; }
    var fd = new FormData(); fd.append('action', 'upload'); fd.append('logo', f);
    ATS.busy($b, true);
    ATS.post('ajax/logo.php', fd).done(function (r) {
      show(r.url); $('#logoSource').text('Your uploaded logo'); $('#logoReset').prop('hidden', false); $('#logoFile').val(''); ATS.toast(r.message);
    }).fail(failed).always(function () { ATS.busy($b, false); });
  });
  $('#logoBg').on('change', function () {
    var bg = this.value;
    ATS.post('ajax/logo.php', { action: 'background', logo_bg: bg }).done(function (r) { show(null, r.logo_bg); ATS.toast(r.message); });
  });
  $('#logoReset').on('click', function () {
    var $b = $(this); ATS.busy($b, true);
    ATS.post('ajax/logo.php', { action: 'reset' }).done(function (r) {
      show(r.url, r.logo_bg); $('#logoBg').val('navy'); $('#logoSource').text('Default website logo'); $b.prop('hidden', true); ATS.toast(r.message);
    }).always(function () { ATS.busy($b, false); });
  });
});
</script>
<?php endif; ?>
<form class="panel" data-ajax="<?= e(url('ajax/settings.php')) ?>" id="settingsForm">
  <h3>Branding</h3>
  <div class="fields">
    <label>App name (second word shows in blue)<input name="app_name" value="<?= $v('app_name') ?>" maxlength="60"<?= $dis ?>></label>
    <label>Company name<input name="company_name" value="<?= $v('company_name') ?>" maxlength="120"<?= $dis ?>></label>
    <label>Sidebar tagline<input name="tagline" value="<?= $v('tagline') ?>" maxlength="120"<?= $dis ?>></label>
    <label>Page subtitle<input name="page_subtitle" value="<?= $v('page_subtitle') ?>" maxlength="200"<?= $dis ?>></label>
  </div>
  <h3 style="margin-top:24px">Client submission rule</h3>
  <div class="fields">
    <label class="wide">Notice shown at the top of the recruitment pages (wrap words in **double asterisks** for bold)<textarea name="submission_rule" rows="3"<?= $dis ?>><?= $v('submission_rule') ?></textarea></label>
    <label class="wide">Recruiter communication template. Placeholders: {client}, {end_client}, {payroll}, {location}<textarea name="recruiter_message" rows="2"<?= $dis ?>><?= $v('recruiter_message') ?></textarea></label>
  </div>
  <h3 style="margin-top:24px">Lists &amp; uploads</h3>
  <div class="fields">
    <label>Rows per page<input type="number" name="rows_per_page" min="5" max="100" value="<?= $v('rows_per_page', 10) ?>"<?= $dis ?>></label>
    <label>Maximum resume size (MB)<input type="number" name="resume_max_mb" min="1" max="50" value="<?= $v('resume_max_mb', 5) ?>"<?= $dis ?>></label>
  </div>
  <?php $rs = resume_dir_status(); $rsOk = $rs['exists'] && $rs['writable']; ?>
  <p class="info" style="margin-top:8px">Resume uploads:
    <b style="color:<?= $rsOk ? '#15803d' : '#b91c1c' ?>"><?= $rsOk ? 'folder OK' : ($rs['exists'] ? 'uploads/resumes is not writable (set permissions 755)' : 'uploads/resumes folder is missing') ?></b>
    · largest file that works now: <b><?= (int) $rs['limit_mb'] ?> MB</b>
    (server PHP limit upload_max_filesize / post_max_size = <?= e($rs['server']) ?>)<?php if ($rs['limit_mb'] < $rs['setting_mb']): ?>
    <br><span style="color:#b45309">The server limit is lower than the size set above. Raise it in cPanel → MultiPHP INI Editor (upload_max_filesize and post_max_size).</span><?php endif; ?>
  </p>
  <h3 style="margin-top:24px">Follow-ups &amp; interviews</h3>
  <div class="fields">
    <label>Dashboard: list candidates not contacted for (days)<input type="number" name="followup_stale_days" min="1" max="90" value="<?= $v('followup_stale_days', 5) ?>"<?= $dis ?>></label>
    <label>Warn when the same person is submitted to the same client within (days)<input type="number" name="duplicate_client_days" min="0" max="730" value="<?= $v('duplicate_client_days', 90) ?>"<?= $dis ?>>
      <span class="hint">Recruiters are stopped; managers can submit again with a reason. 0 = no check.</span></label>
    <label>Country code for call / WhatsApp buttons<input name="whatsapp_country_code" value="<?= $v('whatsapp_country_code', '91') ?>" maxlength="4" inputmode="numeric" placeholder="91"<?= $dis ?>>
      <span class="hint">Added in front of 10-digit mobile numbers. 91 = India.</span></label>
    <label>Email the recruiter when an interview is scheduled, moved or cancelled, and send a reminder
      <select name="interview_emails"<?= $dis ?>>
        <option value="1" <?= setting('interview_emails', '1') === '1' ? 'selected' : '' ?>>Yes</option>
        <option value="0" <?= setting('interview_emails', '1') === '0' ? 'selected' : '' ?>>No</option>
      </select></label>
    <label>Send the interview reminder this many hours before<input type="number" name="interview_reminder_hours" min="1" max="72" value="<?= $v('interview_reminder_hours', 24) ?>"<?= $dis ?>></label>
  </div>
  <h3 style="margin-top:24px">New candidate email</h3>
  <div class="fields">
    <label>Email when a new candidate is added (Add Candidate only, not edits or CSV import)
      <select name="new_candidate_emails"<?= $dis ?>>
        <option value="1" <?= setting('new_candidate_emails', '1') === '1' ? 'selected' : '' ?>>Yes</option>
        <option value="0" <?= setting('new_candidate_emails', '1') === '0' ? 'selected' : '' ?>>No</option>
      </select></label>
    <label>Send it to<input type="email" name="new_candidate_email_to" maxlength="190" value="<?= $v('new_candidate_email_to', NEW_CANDIDATE_EMAIL_DEFAULT) ?>" placeholder="name@example.com"<?= $dis ?>></label>
  </div>
  <p class="info" style="margin-top:8px">Sent once per candidate, straight after the candidate is saved, with the candidate's details. Date of Birth and PAN are never included. Uses the mail settings above.</p>
  <h3 style="margin-top:24px">Placements</h3>
  <div class="fields">
    <label>Working hours per month (for hourly rates)<input type="number" name="hours_per_month" min="1" max="744" value="<?= $v('hours_per_month', 176) ?>"<?= $dis ?>></label>
    <label>Working days per month (for daily rates)<input type="number" name="days_per_month" min="1" max="31" value="<?= $v('days_per_month', 22) ?>"<?= $dis ?>></label>
  </div>
  <p class="info" style="margin-top:8px">Used to show hourly and daily bill / pay rates as monthly billing and margin on the Placements page. Annual rates are divided by 12.</p>
  <h3 style="margin-top:24px">Security</h3>
  <div class="fields">
    <label>Sign out after inactivity (minutes)<input type="number" name="session_timeout_minutes" min="5" max="1440" value="<?= $v('session_timeout_minutes', 30) ?>"<?= $dis ?>></label>
    <label>“Remember me” lasts (days)<input type="number" name="remember_me_days" min="1" max="365" value="<?= $v('remember_me_days', 30) ?>"<?= $dis ?>></label>
    <label>Failed sign-ins before lockout<input type="number" name="login_max_attempts" min="3" max="50" value="<?= $v('login_max_attempts', 5) ?>"<?= $dis ?>></label>
    <label>Lockout length (minutes)<input type="number" name="login_lockout_minutes" min="1" max="1440" value="<?= $v('login_lockout_minutes', 15) ?>"<?= $dis ?>></label>
    <label>Password reset link valid for (minutes)<input type="number" name="reset_token_minutes" min="10" max="1440" value="<?= $v('reset_token_minutes', 60) ?>"<?= $dis ?>></label>
  </div>
  <h3 style="margin-top:24px">Email</h3>
  <div class="fields">
    <label>Mail mode
      <select name="mail_mode"<?= $dis ?>>
        <option value="mail" <?= setting('mail_mode') === 'mail' ? 'selected' : '' ?>>Send with PHP mail() – the web server's own mail (recommended on cPanel hosting)</option>
        <option value="log" <?= setting('mail_mode', 'log') === 'log' ? 'selected' : '' ?>>Do not send – only write to logs/mail.log (local XAMPP testing)</option>
        <option value="smtp" <?= setting('mail_mode') === 'smtp' ? 'selected' : '' ?>>Send through an SMTP mailbox (needs mailbox login)</option>
      </select></label>
    <label>Sender address<input type="email" name="mail_from" value="<?= $v('mail_from') ?>" placeholder="no-reply@neehaitservices.com"<?= $dis ?>>
      <span class="hint">Use an address at your website's domain (e.g. no-reply@neehaitservices.com), or emails may be rejected or go to spam.</span></label>
    <label>Email the Assigned Recruiter when a requirement is added, updated or reassigned
      <select name="requirement_emails"<?= $dis ?>>
        <option value="1" <?= setting('requirement_emails', '1') === '1' ? 'selected' : '' ?>>Yes</option>
        <option value="0" <?= setting('requirement_emails', '1') === '0' ? 'selected' : '' ?>>No</option>
      </select></label>
  </div>
  <div id="smtpBox"<?= setting('mail_mode') === 'smtp' ? '' : ' hidden' ?>>
  <h3 style="margin-top:24px">SMTP server (for Mail mode = SMTP)</h3>
  <?php if (SMTP_HOST !== ''): ?>
  <div class="info">SMTP is set in <code>config/mail.php</code> (<b><?= e(SMTP_HOST) ?>:<?= (int) SMTP_PORT ?></b>), which takes priority over the fields below.</div>
  <?php else: ?>
  <p class="muted" style="margin:0 0 10px">For a cPanel mailbox use your mail server (e.g. <b>mail.neehaitservices.com</b>), port <b>465</b> with <b>SSL</b>, the full mailbox address as username and that mailbox's password. Gmail: smtp.gmail.com, 587, TLS and an App Password.</p>
  <?php endif; ?>
  <div class="fields">
    <label>SMTP server<input name="smtp_host" value="<?= $v('smtp_host') ?>" maxlength="190" placeholder="mail.neehaitservices.com" autocomplete="off"<?= $dis ?>></label>
    <label>Port<input type="number" name="smtp_port" min="1" max="65535" value="<?= $v('smtp_port', 465) ?>"<?= $dis ?>></label>
    <label>Encryption
      <select name="smtp_secure"<?= $dis ?>>
        <?php foreach (['ssl' => 'SSL (port 465)', 'tls' => 'TLS / STARTTLS (port 587)', 'none' => 'None (not recommended)'] as $k => $l): ?>
        <option value="<?= $k ?>" <?= setting('smtp_secure', 'ssl') === $k ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select></label>
    <label>Username (full mailbox address)<input name="smtp_user" value="<?= $v('smtp_user') ?>" maxlength="190" placeholder="ats@neehaitservices.com" autocomplete="off"<?= $dis ?>></label>
    <label>Password<input type="password" name="smtp_pass" value="" maxlength="255" autocomplete="new-password" placeholder="<?= setting('smtp_pass', '') !== '' ? '•••••••• saved — leave blank to keep' : 'Mailbox password' ?>"<?= $dis ?>>
      <?php if (setting('smtp_pass', '') !== '' && $canEdit): ?><span class="hint"><input type="checkbox" name="smtp_pass_clear" value="1" id="smtpPassClear"> remove saved password</span><?php endif; ?></label>
    <label>Sender email (blank = the username)<input type="email" name="smtp_from_email" value="<?= $v('smtp_from_email') ?>" maxlength="190"<?= $dis ?>></label>
    <label>Sender name<input name="smtp_from_name" value="<?= $v('smtp_from_name', 'Neeha IT ATS') ?>" maxlength="100"<?= $dis ?>></label>
  </div>
  </div>
  <script>document.querySelector('[name=mail_mode]').addEventListener('change', function () { document.getElementById('smtpBox').hidden = this.value !== 'smtp'; });</script>
  <?php if ($canEdit): ?><div class="actions"><button class="primary" type="submit">Save settings</button></div><?php endif; ?>
</form>

<?php
$mailLog = [];
try {
    $mailLog = db()->query('SELECT l.*, r.req_code FROM email_logs l LEFT JOIN requirements r ON r.id = l.record_id AND l.module = \'requirements\' ORDER BY l.id DESC LIMIT 50')->fetchAll();
} catch (PDOException $e) {
    $mailLog = null; // migration 004 not imported yet
}
?>
<?php if (v19_ready()): $rts = resume_text_status(); ?>
<div class="panel" id="resumeTextPanel">
  <h3>Resume text search</h3>
  <p class="muted">Resumes uploaded from v1.9.0 on are read automatically, so the Candidates search also finds words inside them.
    Resumes uploaded before need to be read once.</p>
  <p id="rtStatus"><b><?= (int) $rts['done'] ?></b> of <b><?= (int) $rts['total'] ?></b> stored resumes read
    (<?= (int) $rts['with_text'] ?> with text; scanned images have none).</p>
  <?php if ($canEdit && $rts['pending'] > 0): ?>
  <div class="actions" style="justify-content:flex-start"><button class="secondary" type="button" id="rtBackfill">Read <?= (int) $rts['pending'] ?> existing resume(s)</button></div>
  <?php endif; ?>
</div>
<?php endif; ?>
<div class="panel" id="emailPanel">
  <h3>Email delivery</h3>
  <?php if ($canEdit): ?>
  <p class="muted">Send a test message to your own address (<?= e(current_user()['email']) ?>) with the saved mail settings.</p>
  <div class="actions" style="justify-content:flex-start"><button class="secondary" type="button" id="testMailBtn">Send test email</button></div>
  <?php endif; ?>
  <h4 style="margin-top:18px;font-size:15px">Email log (latest 50)</h4>
  <?php if ($mailLog === null): ?>
    <p class="muted">The email log table is missing. Import <code>database/migrations/004_requirement_recruiter_emails.sql</code> in phpMyAdmin.</p>
  <?php elseif (!$mailLog): ?>
    <p class="muted">No emails yet.</p>
  <?php else: ?>
  <div class="tablewrap"><table>
    <thead><tr><th>When</th><th>Event</th><th>Requirement</th><th>To</th><th>Mode</th><th>Status</th><?= is_admin() ? '<th>Error</th>' : '' ?></tr></thead>
    <tbody>
    <?php foreach ($mailLog as $m): ?>
      <tr>
        <td><?= e(fmt_date($m['created_at'], true)) ?></td>
        <td><?= e($m['event']) ?></td>
        <td><?= e($m['req_code'] ?? '—') ?></td>
        <td><?= e($m['recipient_name'] ?? '') ?><br><span class="info"><?= e($m['recipient_email'] ?? '') ?></span></td>
        <td><?= e($m['mail_mode']) ?></td>
        <td><span class="tag <?= $m['status'] === 'sent' ? 'success' : ($m['status'] === 'failed' ? 'danger' : 'warning') ?>"><?= e($m['status']) ?></span></td>
        <?php if (is_admin()): ?><td class="info"><?= e($m['error_message'] ?? '') ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php if ($canEdit): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var $ = window.jQuery;
  $('#testMailBtn').on('click', function () {
    var $b = $(this); ATS.busy($b, true);
    ATS.post('ajax/email.php', { action: 'test' }).done(function (r) { ATS.toast(r.message, r.status === 'sent' ? 'ok' : 'warn'); setTimeout(function () { location.reload(); }, 1500); })
      .always(function () { ATS.busy($b, false); });
  });
  // v1.9: read stored resumes in small batches until all are done
  $('#rtBackfill').on('click', function () {
    var $b = $(this); ATS.busy($b, true);
    (function next() {
      ATS.post('ajax/resume-parse.php', { action: 'backfill' }).done(function (r) {
        $('#rtStatus').html('<b>' + r.done + '</b> of <b>' + r.total + '</b> stored resumes read (' + r.with_text + ' with text; scanned images have none).');
        if (r.pending > 0 && r.read > 0) next(); else { ATS.busy($b, false); $b.remove(); ATS.toast('All stored resumes have been read.'); }
      }).fail(function () { ATS.busy($b, false); });
    })();
  });
});
</script>
<?php endif; ?>
<?php require APP_ROOT . '/includes/footer.php';
