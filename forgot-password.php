<?php
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/auth-layout.php';

$done = false;
$error = '';
if (is_post()) {
    if (!csrf_valid()) {
        $error = 'Your form expired. Please try again.';
    } else {
        $login = input('login', 190);
        // Throttle: max 5 requests per IP per 15 minutes
        $st = db()->prepare("SELECT COUNT(*) FROM password_resets WHERE created_ip = ? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
        $st->execute([client_ip()]);
        if ((int) $st->fetchColumn() >= 5) {
            $error = 'Too many reset requests. Try again in 15 minutes.';
        } else {
            $st = db()->prepare("SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE (u.username = ? OR u.email = ?) AND u.status = 'active' LIMIT 1");
            $st->execute([$login, $login]);
            if ($user = $st->fetch()) {
                send_reset_email($user, create_reset_token((int) $user['id']));
                log_activity('auth', 'reset', 'Requested a password reset link', $user['id'], (int) $user['id']);
            }
            $done = true; // same message whether or not the account exists
        }
    }
}

auth_head('Forgot password');
?>
    <h2>Forgot password</h2>
    <small>We will send a single-use link to the email on your account.</small>
    <form method="post">
      <?= csrf_field() ?>
      <?php if ($done): ?>
        <div class="msg-ok" role="status">If an active account matches, a reset link has been sent. It is valid for <?= setting_int('reset_token_minutes', 60) ?> minutes.
        <?php if (setting('mail_mode', 'log') === 'log'): ?><br><br><span style="font-size:12px">This server is set to write emails to <code>logs/mail.log</code> instead of sending them. Ask your administrator for the link, or have them create one from Users.</span><?php endif; ?></div>
      <?php endif; ?>
      <?php if ($error): ?><div class="msg-err" role="alert"><?= e($error) ?></div><?php endif; ?>
      <label>Username or email<input type="text" name="login" required autofocus autocomplete="username"></label>
      <button class="primary" type="submit">Send reset link</button>
      <div class="auth-row"><a href="<?= e(url('login.php')) ?>">← Back to sign in</a></div>
    </form>
<?php auth_foot();
