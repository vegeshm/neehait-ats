<?php
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/auth-layout.php';

/** Only allow redirects back into this app. */
function safe_next(string $next): string
{
    $base = base_url() . '/';
    if ($next !== '' && str_starts_with($next, $base) && !str_contains($next, '//', ) && !preg_match('#[\r\n\\\\]#', $next) && !str_contains($next, '/ajax/')) {
        return $next;
    }
    return url('dashboard.php');
}

if (current_user()) {
    redirect(safe_next((string) ($_GET['next'] ?? '')));
}

$error = '';
$login = '';
$flash = $_SESSION['flash_login'] ?? '';
unset($_SESSION['flash_login']);

if (is_post()) {
    $login = input('login', 190);
    if (!csrf_valid()) {
        $error = 'Your form expired. Please try again.';
    } else {
        [$ok, $res] = attempt_login($login, (string) ($_POST['password'] ?? ''));
        if ($ok) {
            login_user($res);
            if (!empty($_POST['remember'])) {
                set_remember_cookie((int) $res['id']);
            }
            log_activity('auth', 'login', 'Signed in', $res['id'], (int) $res['id']);
            redirect(safe_next((string) ($_POST['next'] ?? '')));
        }
        $error = $res;
    }
}

auth_head('Sign in');
?>
    <h2>Welcome Back</h2>
    <small>Sign in with your username or email and password.</small>
    <form method="post" action="<?= e(url('login.php')) ?>" autocomplete="on">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e((string) ($_POST['next'] ?? $_GET['next'] ?? '')) ?>">
      <?php if ($flash): ?><div class="msg-ok" role="status"><?= e($flash) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="msg-err" role="alert"><?= e($error) ?></div><?php endif; ?>
      <label>Username or email
        <input type="text" name="login" value="<?= e($login) ?>" required autocomplete="username" <?= $login === '' ? 'autofocus' : '' ?>>
      </label>
      <?= pw_input('password', 'Password', 'current-password', $login !== '') ?>
      <div class="auth-row">
        <label><input type="checkbox" name="remember" value="1"> Remember me for <?= setting_int('remember_me_days', 30) ?> days</label>
        <a href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a>
      </div>
      <button class="primary" type="submit">Sign in</button>
    </form>
<?php auth_foot();
