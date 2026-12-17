<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_perm('settings', 'view');
$canEdit = can('settings', 'edit');
// v1.9.46: trending layout for Branding and Email delivery; the email list is paged (10 a page) with
// Delete / Bulk delete for administrators only (same as the Email Log page, checked again on the server).
$page = ['key' => 'settings', 'title' => 'Settings', 'subtitle' => 'Branding, the client submission rule, security and email',
         'scripts' => ['settings.js'], 'config' => ['canDelete' => is_admin()]];
$v = fn($k, $d = '') => e(setting($k, $d));
$dis = $canEdit ? '' : ' disabled';
$isAdmin = is_admin();

/* ---- Email delivery summary: last 30 days vs the 30 days before, and a 14-day daily trend ---- */
$mail = null;
try {
    $rows = db()->query("SELECT DATE(created_at) AS d, status, COUNT(*) AS n FROM email_logs
                         WHERE created_at >= CURDATE() - INTERVAL 59 DAY GROUP BY DATE(created_at), status")->fetchAll();
    $group = fn($s) => $s === 'sent' ? 'sent' : ($s === 'failed' ? 'failed' : 'not_sent');
    $mail = ['cur' => [], 'prev' => [], 'days' => []];
    foreach (['all', 'sent', 'failed', 'not_sent'] as $k) {
        $mail['cur'][$k] = 0; $mail['prev'][$k] = 0; $mail['days'][$k] = array_fill(0, 14, 0);
    }
    $today = new DateTimeImmutable('today');
    foreach ($rows as $r) {
        $age = (int) $today->diff(new DateTimeImmutable($r['d']))->days;
        $n = (int) $r['n'];
        $span = $age < 30 ? 'cur' : 'prev';
        foreach (['all', $group($r['status'])] as $k) {
            $mail[$span][$k] += $n;
            if ($age < 14) {
                $mail['days'][$k][13 - $age] += $n;
            }
        }
    }
} catch (PDOException $e) {
    $mail = null; // migration 004 not imported yet
}
/** Small trend line (viewBox 100 x 36) for a KPI card. */
$spark = function (array $s): string {
    $max = max(1, max($s));
    $n = count($s);
    $pts = [];
    foreach ($s as $i => $val) {
        $pts[] = round($i / ($n - 1) * 100, 1) . ',' . round(33 - $val / $max * 28, 1);
    }
    $p = implode(' ', $pts);
    return '<polygon class="sp-area" points="0,36 ' . $p . ' 100,36"/><polyline class="sp-line" points="' . $p . '"/>';
};
/** Change against the previous 30 days as a chip; for failures an increase is bad. */
$chip = function (int $cur, int $prev, bool $upIsBad = false): string {
    if ($cur === $prev) {
        return '<span class="chip flat">no change</span>';
    }
    $pct = $prev > 0 ? round(abs($cur - $prev) / $prev * 100) . '%' : 'new';
    $up = $cur > $prev;
    return '<span class="chip ' . (($up xor $upIsBad) ? 'up' : 'down') . '">' . ($up ? '▲ ' : '▼ ') . $pct . '</span>';
};
$icoSvg = fn($path) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
$mode = mail_mode();
$modeLabel = ['log' => 'Log only (not delivered)', 'smtp' => 'SMTP', 'mail' => 'PHP mail()'][$mode] ?? $mode;
require APP_ROOT . '/includes/header.php';
$hasLogo = logo_file() !== null;
$bg = logo_bg();
$company = (string) setting('company_name', 'Neeha IT Services');
$appNm = (string) setting('app_name', 'NEEHA ATS');
?>
<section id="settings" class="set2">
<form data-ajax="<?= e(url('ajax/settings.php')) ?>" id="settingsForm">

  <?php /* ---------------- Branding ---------------- */ ?>
  <div class="panel sp" id="brandPanel">
    <div class="sp-head">
      <span class="sp-ico" aria-hidden="true"><?= $icoSvg('<path d="M12 2 2 7l10 5 10-5-10-5z"/><path d="m2 17 10 5 10-5"/><path d="m2 12 10 5 10-5"/>') ?></span>
      <div><h3>Branding</h3><small>How your company appears in the header, the sign-in page and emails</small></div>
    </div>
    <div class="brand-grid<?= $isAdmin ? '' : ' no-logo' ?>">
      <?php if ($isAdmin): /* v1.9.45: company logo, administrators only */ ?>
      <div class="brand-card" id="logoPanel">
        <div class="brand-card-h">Left menu brand <span class="tag info-tag" id="logoSource"><?= $hasLogo ? 'Uploaded' : 'Default' ?></span></div>
        <?php $bMode = brand_mode(); /* v1.9.52: logo or text */ ?>
        <div class="seg brand-mode" role="radiogroup" aria-label="Show in the left menu">
          <label><input type="radio" name="brandModeSel" value="logo" <?= $bMode === 'logo' ? 'checked' : '' ?>><span>Logo</span></label>
          <label><input type="radio" name="brandModeSel" value="text" <?= $bMode === 'text' ? 'checked' : '' ?>><span>Text</span></label>
          <label><input type="radio" name="brandModeSel" value="both" <?= $bMode === 'both' ? 'checked' : '' ?>><span>Logo + Text</span></label>
        </div>
        <div class="brand-text-box<?= $bMode === 'both' ? ' is-both' : '' ?>" id="brandTextBox"<?= $bMode !== 'logo' ? '' : ' hidden' ?>>
          <div class="logo-preview"><span class="text-brand"><img class="text-brand-logo<?= $bg === 'light' ? ' is-light' : '' ?>" src="<?= e(logo_url()) ?>" alt="" onerror="this.remove()"><span class="sb-mark" id="brandTextMark"><?= e(initial_of(brand_text())) ?></span><span id="brandTextPrev"><?= e(brand_text()) ?></span></span></div>
          <label>Text to show<input id="brandText" maxlength="40" value="<?= e(trim((string) setting('brand_text', '')) ?: brand_text()) ?>" placeholder="Neeha ATS"></label>
          <div class="brand-actions"><button class="primary" type="button" id="brandTextSave">Use this text</button></div>
          <p class="hint">Text: its first letter shows in a badge (also when the menu is hidden). Logo + Text: the logo with this text under it.</p>
        </div>
        <div class="brand-logo-box" id="brandLogoBox"<?= $bMode !== 'text' ? '' : ' hidden' ?>>
        <div class="logo-preview">
          <span class="tb-chip is-loaded<?= $bg === 'light' ? ' is-light' : '' ?>" id="logoPreview"><img class="tb-logo" src="<?= e(logo_url()) ?>" onerror="this.parentNode.classList.add('is-fallback');this.remove()" alt="Current logo"><span class="tb-chip-txt">NEEHA</span></span>
        </div>
        <label class="file-drop">
          <input type="file" id="logoFile" accept="image/png,image/jpeg,image/webp">
          <span class="file-drop-txt"><b>Choose a logo</b> <span id="logoFileName">PNG, JPG or WebP, up to 2 MB</span></span>
        </label>
        <label>Background behind the logo
          <select id="logoBg">
            <option value="navy" <?= $bg === 'navy' ? 'selected' : '' ?>>Navy (for a white logo)</option>
            <option value="light" <?= $bg === 'light' ? 'selected' : '' ?>>White (for a coloured logo)</option>
          </select></label>
        <div class="brand-actions">
          <button class="primary" type="button" id="logoUpload">Upload logo</button>
          <button class="secondary" type="button" id="logoReset"<?= $hasLogo ? '' : ' hidden' ?>>Use default</button>
        </div>
        <p class="hint">A wide logo, about 3 to 4 times wider than tall (for example 480 × 130 px), fits best.</p>
        </div>
      </div>
      <?php endif; ?>
      <div class="brand-card brand-names">
        <div class="brand-card-h">Names</div>
        <div class="brand-fields fields">
          <label>Company name<input name="company_name" value="<?= $v('company_name') ?>" maxlength="120"<?= $dis ?>></label>
          <label>App name<input name="app_name" value="<?= $v('app_name') ?>" maxlength="60"<?= $dis ?>></label>
          <label>Sidebar tagline<input name="tagline" value="<?= $v('tagline') ?>" maxlength="120"<?= $dis ?>></label>
          <label>Page subtitle<input name="page_subtitle" value="<?= $v('page_subtitle') ?>" maxlength="200"<?= $dis ?>></label>
        </div>
      </div>
      <div class="brand-card brand-live">
        <div class="brand-card-h">Live preview <small class="muted">header bar</small></div>
        <div class="live-bar">
          <span class="tb-badge" id="liveBadge" aria-hidden="true"><?= e(initial_of($company)) ?></span>
          <span class="tb-company"><b id="liveCompany"><?= e($company) ?></b><small id="liveApp"><?= e($appNm) ?></small></span>
        </div>
        <p class="hint">Updates as you type. Names are saved with <b>Save settings</b>. The left menu logo or text is saved straight away with its own button.</p>
        <?php if ($canEdit): ?><div class="brand-actions"><button class="primary" type="submit">Save settings</button></div><?php endif; ?>
      </div>
    </div>
  </div>

  <?php /* ---------------- Other settings (unchanged) ---------------- */ ?>
  <div class="set-grid" id="otherSettings">
  <div class="set-card c-wide" data-card="rule">
  <div class="set-card-h"><span class="set-ico" aria-hidden="true"><?= $icoSvg('<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>') ?></span><div><h3>Client submission rule</h3><small>Notice and recruiter message text</small></div></div>
  <div class="fields">
    <label class="wide">Notice shown at the top of the recruitment pages (wrap words in **double asterisks** for bold)<textarea name="submission_rule" rows="3"<?= $dis ?>><?= $v('submission_rule') ?></textarea></label>
    <label class="wide">Recruiter communication template. Placeholders: {client}, {end_client}, {payroll}, {location}<textarea name="recruiter_message" rows="2"<?= $dis ?>><?= $v('recruiter_message') ?></textarea></label>
  </div>
  </div>
  <div class="set-card" data-card="lists">
  <div class="set-card-h"><span class="set-ico" aria-hidden="true"><?= $icoSvg('<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/>') ?></span><div><h3>Lists &amp; uploads</h3><small>Table size and resume upload limit</small></div></div>
  <div class="fields">
    <label class="row">Rows per page<input type="number" name="rows_per_page" min="5" max="100" value="<?= $v('rows_per_page', 10) ?>"<?= $dis ?>></label>
    <label class="row">Maximum resume size (MB)<input type="number" name="resume_max_mb" min="1" max="50" value="<?= $v('resume_max_mb', 5) ?>"<?= $dis ?>></label>
  </div>
  <?php $rs = resume_dir_status(); $rsOk = $rs['exists'] && $rs['writable']; ?>
  <p class="info set-note">Resume uploads:
    <b style="color:<?= $rsOk ? '#15803d' : '#b91c1c' ?>"><?= $rsOk ? 'folder OK' : ($rs['exists'] ? 'uploads/resumes is not writable (set permissions 755)' : 'uploads/resumes folder is missing') ?></b>
    · largest file that works now: <b><?= (int) $rs['limit_mb'] ?> MB</b>
    (server PHP limit upload_max_filesize / post_max_size = <?= e($rs['server']) ?>)<?php if ($rs['limit_mb'] < $rs['setting_mb']): ?>
    <br><span style="color:#b45309">The server limit is lower than the size set above. Raise it in cPanel → MultiPHP INI Editor (upload_max_filesize and post_max_size).</span><?php endif; ?>
  </p>
  </div>
  <div class="set-card" data-card="follow">
  <div class="set-card-h"><span class="set-ico" aria-hidden="true"><?= $icoSvg('<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>') ?></span><div><h3>Follow-ups &amp; interviews</h3><small>Reminders, duplicate check and call buttons</small></div></div>
  <div class="fields">
    <label class="row">Dashboard: list candidates not contacted for (days)<input type="number" name="followup_stale_days" min="1" max="90" value="<?= $v('followup_stale_days', 5) ?>"<?= $dis ?>></label>
    <label class="row">Warn when the same person is submitted to the same client within (days)<input type="number" name="duplicate_client_days" min="0" max="730" value="<?= $v('duplicate_client_days', 90) ?>"<?= $dis ?>>
      <span class="hint">Recruiters are stopped; managers can submit again with a reason. 0 = no check.</span></label>
    <label class="row">Country code for call / WhatsApp buttons<input name="whatsapp_country_code" value="<?= $v('whatsapp_country_code', '91') ?>" maxlength="4" inputmode="numeric" placeholder="91"<?= $dis ?>>
      <span class="hint">Added in front of 10-digit mobile numbers. 91 = India.</span></label>
    <label class="row">Email the recruiter when an interview is scheduled, moved or cancelled, and send a reminder
      <select name="interview_emails"<?= $dis ?>>
        <option value="1" <?= setting('interview_emails', '1') === '1' ? 'selected' : '' ?>>Yes</option>
        <option value="0" <?= setting('interview_emails', '1') === '0' ? 'selected' : '' ?>>No</option>
      </select></label>
    <label class="row">Send the interview reminder this many hours before<input type="number" name="interview_reminder_hours" min="1" max="72" value="<?= $v('interview_reminder_hours', 24) ?>"<?= $dis ?>></label>
  </div>
  </div>
  <div class="set-card" data-card="newcand">
  <div class="set-card-h"><span class="set-ico" aria-hidden="true"><?= $icoSvg('<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>') ?></span><div><h3>New candidate email</h3><small>Alert when a candidate is added</small></div></div>
  <div class="fields">
    <label class="row">Email when a new candidate is added (Add Candidate only, not edits or CSV import)
      <select name="new_candidate_emails"<?= $dis ?>>
        <option value="1" <?= setting('new_candidate_emails', '1') === '1' ? 'selected' : '' ?>>Yes</option>
        <option value="0" <?= setting('new_candidate_emails', '1') === '0' ? 'selected' : '' ?>>No</option>
      </select></label>
    <label>Send it to<input type="email" name="new_candidate_email_to" maxlength="190" value="<?= $v('new_candidate_email_to', NEW_CANDIDATE_EMAIL_DEFAULT) ?>" placeholder="name@example.com"<?= $dis ?>></label>
  </div>
  <p class="info set-note">Sent once per candidate, straight after the candidate is saved, with the candidate's details. Date of Birth and PAN are never included. Uses the Email card settings.</p>
  </div>
  <div class="set-card" data-card="place">
  <div class="set-card-h"><span class="set-ico" aria-hidden="true"><?= $icoSvg('<circle cx="12" cy="9" r="6"/><path d="m8.5 13.9-1.5 7.1 5-3 5 3-1.5-7.1"/>') ?></span><div><h3>Placements</h3><small>Converting hourly and daily rates</small></div></div>
  <div class="fields">
    <label class="row">Working hours per month (for hourly rates)<input type="number" name="hours_per_month" min="1" max="744" value="<?= $v('hours_per_month', 176) ?>"<?= $dis ?>></label>
    <label class="row">Working days per month (for daily rates)<input type="number" name="days_per_month" min="1" max="31" value="<?= $v('days_per_month', 22) ?>"<?= $dis ?>></label>
  </div>
  <p class="info set-note">Used to show hourly and daily bill / pay rates as monthly billing and margin on the Placements page. Annual rates are divided by 12.</p>
  </div>
  <div class="set-card" data-card="sec">
  <div class="set-card-h"><span class="set-ico" aria-hidden="true"><?= $icoSvg('<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>') ?></span><div><h3>Security</h3><small>Sessions, lockout and reset links</small></div></div>
  <div class="fields">
    <label class="row">Sign out after inactivity (minutes)<input type="number" name="session_timeout_minutes" min="5" max="1440" value="<?= $v('session_timeout_minutes', 30) ?>"<?= $dis ?>></label>
    <label class="row">“Remember me” lasts (days)<input type="number" name="remember_me_days" min="1" max="365" value="<?= $v('remember_me_days', 30) ?>"<?= $dis ?>></label>
    <label class="row">Failed sign-ins before lockout<input type="number" name="login_max_attempts" min="3" max="50" value="<?= $v('login_max_attempts', 5) ?>"<?= $dis ?>></label>
    <label class="row">Lockout length (minutes)<input type="number" name="login_lockout_minutes" min="1" max="1440" value="<?= $v('login_lockout_minutes', 15) ?>"<?= $dis ?>></label>
    <label class="row">Password reset link valid for (minutes)<input type="number" name="reset_token_minutes" min="10" max="1440" value="<?= $v('reset_token_minutes', 60) ?>"<?= $dis ?>></label>
  </div>
  </div>
  <div class="set-card c-wide" data-card="mail">
  <div class="set-card-h"><span class="set-ico" aria-hidden="true"><?= $icoSvg('<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>') ?></span><div><h3>Email</h3><small>How the ATS sends email</small></div></div>
  <div class="fields">
    <label>Mail mode
      <select name="mail_mode"<?= $dis ?>>
        <option value="mail" <?= setting('mail_mode') === 'mail' ? 'selected' : '' ?>>Send with PHP mail() – the web server's own mail (recommended on cPanel hosting)</option>
        <option value="log" <?= setting('mail_mode', 'log') === 'log' ? 'selected' : '' ?>>Do not send – only write to logs/mail.log (local XAMPP testing)</option>
        <option value="smtp" <?= setting('mail_mode') === 'smtp' ? 'selected' : '' ?>>Send through an SMTP mailbox (needs mailbox login)</option>
      </select></label>
    <label>Sender address<input type="email" name="mail_from" value="<?= $v('mail_from') ?>" placeholder="no-reply@neehaitservices.com"<?= $dis ?>>
      <span class="hint">Use an address at your website's domain (e.g. no-reply@neehaitservices.com), or emails may be rejected or go to spam.</span></label>
    <label class="row">Email the Assigned Recruiter when a requirement is added, updated or reassigned
      <select name="requirement_emails"<?= $dis ?>>
        <option value="1" <?= setting('requirement_emails', '1') === '1' ? 'selected' : '' ?>>Yes</option>
        <option value="0" <?= setting('requirement_emails', '1') === '0' ? 'selected' : '' ?>>No</option>
      </select></label>
  </div>
  <div id="smtpBox"<?= setting('mail_mode') === 'smtp' ? '' : ' hidden' ?>>
  <h4 class="set-sub">SMTP server (for Mail mode = SMTP)</h4>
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
  </div>
  <?php if ($canEdit): ?><div class="set-save"><span class="info">Changes in these cards and in Branding are saved together.</span><button class="primary" type="submit">Save settings</button></div><?php endif; ?>
  </div>
</form>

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

<?php /* ---------------- Email delivery ---------------- */ ?>
<div class="panel sp" id="emailPanel">
  <div class="sp-head">
    <span class="sp-ico" aria-hidden="true"><?= $icoSvg('<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>') ?></span>
    <div><h3>Email delivery</h3><small>Mail mode: <span class="tag <?= $mode === 'log' ? 'warning' : 'success' ?>"><?= e($modeLabel) ?></span></small></div>
    <div class="sp-tools">
      <?php if ($canEdit): ?><button class="secondary" type="button" id="testMailBtn" title="Send a test message to <?= e(current_user()['email']) ?> with the saved mail settings">Send test email</button><?php endif; ?>
      <a class="secondary btnlink" href="<?= e(url('modules/email-log/index.php')) ?>">Open Email Log</a>
    </div>
  </div>
  <?php if ($mail === null): ?>
    <p class="muted">The email log table is missing. Import <code>database/migrations/004_requirement_recruiter_emails.sql</code> in phpMyAdmin.</p>
  <?php else:
    $cards = [['all', 'Emails', 'k0', '<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/>', false],
              ['sent', 'Sent', 'k1', '<path d="M20 6 9 17l-5-5"/>', false],
              ['failed', 'Failed', 'k4', '<circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/>', true],
              ['not_sent', 'Not sent', 'k3', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5"/><path d="M12 16h.01"/>', true]]; ?>
  <div class="kpis">
    <?php foreach ($cards as [$k, $label, $cls, $ico, $bad]): $cur = $mail['cur'][$k]; $prev = $mail['prev'][$k]; ?>
    <button type="button" class="kpi <?= $cls ?>" data-mailtab="<?= $k === 'all' ? '' : $k ?>" title="Show <?= e(strtolower($label)) ?> in the list below">
      <span class="kpi-ico"><?= $icoSvg($ico) ?></span>
      <span class="kpi-label"><?= e($label) ?> · last 30 days</span>
      <strong><?= $cur ?></strong>
      <svg class="kpi-spark" viewBox="0 0 100 36" preserveAspectRatio="none" role="img" aria-label="Daily, last 14 days: <?= e(implode(', ', $mail['days'][$k])) ?>"><?= $spark($mail['days'][$k]) ?></svg>
      <span class="kpi-trend" title="<?= $prev ?> in the 30 days before"><b><?= $prev ?></b> previous 30 days</span>
      <span class="kpi-chip"><?= $chip($cur, $prev, $bad) ?></span>
    </button>
    <?php endforeach; ?>
  </div>
  <div class="mail-list-head">
    <div class="dtabs" id="mailTabs" role="tablist" aria-label="Filter emails by status">
      <button type="button" class="on" data-status="" role="tab" aria-selected="true">All <span class="cnt" data-mc="all">…</span></button>
      <button type="button" data-status="sent" role="tab" aria-selected="false">Sent <span class="cnt" data-mc="sent">…</span></button>
      <button type="button" data-status="failed" role="tab" aria-selected="false">Failed <span class="cnt" data-mc="failed">…</span></button>
      <button type="button" data-status="not_sent" role="tab" aria-selected="false">Not sent <span class="cnt" data-mc="not_sent">…</span></button>
    </div>
    <input type="search" class="search" id="mailQ" placeholder="Search recipient, subject or requirement" aria-label="Search emails">
  </div>
  <div id="setMailTable"></div>
  <?php endif; ?>
</div>
</section>
<?php if ($canEdit): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var $ = window.jQuery;
  $('#testMailBtn').on('click', function () {
    var $b = $(this); ATS.busy($b, true);
    ATS.post('ajax/email.php', { action: 'test' }).done(function (r) { ATS.toast(r.message, r.status === 'sent' ? 'ok' : 'warn'); $(document).trigger('ats:mail-reload'); })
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
