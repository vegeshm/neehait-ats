<?php
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/auth-layout.php';

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$row = find_reset_token($token);
$error = '';
$done = false;

if ($row && is_post()) {
    $p1 = (string) ($_POST['password'] ?? '');
    $p2 = (string) ($_POST['password2'] ?? '');
    if (!csrf_valid()) {
        $error = 'Your form expired. Please try again.';
    } elseif ($msg = password_problem($p1)) {
        $error = $msg;
    } elseif ($p1 !== $p2) {
        $error = 'The two passwords do not match.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        // Mark used first; the condition makes a second use of the same link fail
        $st = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ? AND used_at IS NULL');
        $st->execute([$row['id']]);
        if ($st->rowCount() === 1) {
            $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')->execute([password_hash($p1, PASSWORD_DEFAULT), $row['user_id']]);
            $pdo->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$row['user_id']]);
            $pdo->commit();
            log_activity('auth', 'reset', 'Reset password with an emailed link', $row['user_id'], (int) $row['user_id']);
            $done = true;
        } else {
            $pdo->rollBack();
            $row = null;
        }
    }
}

auth_head('Reset password');
?>
    <h2>Choose a new password</h2>
    <?php if ($done): ?>
      <div class="msg-ok" style="margin-top:20px">Your password has been changed. You can now sign in.</div>
      <p style="margin-top:16px"><a class="primary btnlink" href="<?= e(url('login.php')) ?>">Go to sign in</a></p>
    <?php elseif (!$row): ?>
      <div class="msg-err" style="margin-top:20px">This reset link is invalid, has expired or was already used.</div>
      <p style="margin-top:16px"><a href="<?= e(url('forgot-password.php')) ?>">Request a new link</a></p>
    <?php else: ?>
      <small>At least 8 characters, with a letter and a number.</small>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <?php if ($error): ?><div class="msg-err" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?= pw_input('password', 'New password', 'new-password', true) ?>
        <?= pw_input('password2', 'Confirm new password', 'new-password') ?>
        <button class="primary" type="submit">Save new password</button>
      </form>
    <?php endif; ?>
<?php auth_foot();
