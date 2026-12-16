<?php
define('ALLOW_PASSWORD_CHANGE_PAGE', true);
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$me = require_login();
$page = ['key' => 'profile', 'title' => 'My Profile', 'subtitle' => 'Your details and password'];
$st = db()->prepare('SELECT success, ip, reason, created_at FROM login_history WHERE user_id = ? ORDER BY id DESC LIMIT 8');
$st->execute([$me['id']]);
$logins = $st->fetchAll();
require APP_ROOT . '/includes/header.php';
?>
<?php if ((int) $me['must_change_password'] === 1): ?>
  <div class="notice" style="border-left-color:#d99a00;background:#fff4d9"><b>Please choose a new password</b> before continuing. Your administrator set a temporary one.</div>
<?php endif; ?>
<div class="split">
  <form class="panel" data-ajax="<?= e(url('ajax/profile.php')) ?>">
    <h3>Profile</h3>
    <input type="hidden" name="action" value="profile">
    <div class="stack">
      <label>Full name<input name="full_name" value="<?= e($me['full_name']) ?>" required maxlength="150"></label>
      <label>Email<input type="email" name="email" value="<?= e($me['email']) ?>" required maxlength="190"></label>
      <label>Phone<input name="phone" value="<?= e($me['phone']) ?>" maxlength="40"></label>
      <label>Username<input value="<?= e($me['username']) ?>" disabled></label>
      <label>Role<input value="<?= e($me['role_name']) ?>" disabled></label>
    </div>
    <div class="actions"><button class="primary" type="submit">Save profile</button></div>
  </form>
  <form class="panel" data-ajax="<?= e(url('ajax/profile.php')) ?>" data-reload="1" id="pwForm">
    <h3>Change password</h3>
    <input type="hidden" name="action" value="password">
    <div class="stack">
      <label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
      <label>New password<input type="password" name="new_password" required autocomplete="new-password"><span class="hint">At least 8 characters, with a letter and a number.</span></label>
      <label>Confirm new password<input type="password" name="confirm_password" required autocomplete="new-password"></label>
    </div>
    <div class="actions"><button class="primary" type="submit">Change password</button></div>
  </form>
</div>
<div class="panel">
  <h3>Your recent sign-ins</h3>
  <div class="tablewrap"><table><thead><tr><th>When</th><th>Result</th><th>IP address</th></tr></thead><tbody>
  <?php foreach ($logins as $l): ?>
    <tr><td><?= e(fmt_date($l['created_at'], true)) ?></td><td><?= $l['success'] ? '<span class="tag success">Signed in</span>' : '<span class="tag danger">Failed</span> <span class="muted">' . e($l['reason']) . '</span>' ?></td><td><?= e($l['ip']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$logins): ?><tr><td colspan="3" class="empty">No sign-ins recorded yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>
<?php require APP_ROOT . '/includes/footer.php';
