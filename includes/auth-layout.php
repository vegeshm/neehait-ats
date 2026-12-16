<?php
/** Shared layout for login / forgot / reset / setup pages (brand panel + form card). */
defined('APP_ROOT') or exit;

function auth_head(string $title, bool $showRule = false): void
{
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> | <?= e(app_title()) ?></title>
<link rel="icon" href="<?= e(url('assets/images/favicon.png')) ?>?v=<?= APP_VERSION ?>" type="image/png" sizes="64x64"><?php /* v1.9.51: Neeha icon */ ?>
<link rel="apple-touch-icon" href="<?= e(url('assets/images/apple-touch-icon.png')) ?>?v=<?= APP_VERSION ?>">
<link rel="stylesheet" href="<?= e(url('assets/plugins/bootstrap/bootstrap.min.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>?v=<?= APP_VERSION ?>">
</head>
<body class="auth-body">
<div class="auth-wrap">
 <div class="auth-frame">
  <div class="auth-main"><div class="auth-card">
    <div class="auth-mark"><span class="dot"></span> Neeha IT <b>ATS</b></div>
<?php
}

function auth_foot(): void
{
    ?>
  </div></div>
  <div class="auth-art">
    <div class="auth-art-brand">
      <img class="auth-logo" src="<?= e(logo_url()) ?>" alt="<?= e(setting('company_name', 'Neeha IT Services')) ?>">
      <h1>Applicant Tracking System</h1>
      <p>Manage requirements, track candidates and follow up on submissions.</p>
    </div>
    <img class="auth-illustration" src="<?= e(url('assets/images/login-illustration.svg')) ?>" alt="" aria-hidden="true">
  </div>
 </div>
</div>
<script>
document.querySelectorAll('.pw button').forEach(function (b) {
  b.addEventListener('click', function () {
    var i = b.parentNode.querySelector('input');
    var show = i.type === 'password';
    i.type = show ? 'text' : 'password';
    b.textContent = show ? 'Hide' : 'Show';
    b.setAttribute('aria-pressed', show ? 'true' : 'false');
  });
});
</script>
</body>
</html>
<?php
}

function pw_input(string $name, string $label, string $autocomplete = 'current-password', bool $autofocus = false): string
{
    return '<label>' . e($label) . '<span class="pw"><input type="password" name="' . e($name) . '" id="' . e($name) . '" required autocomplete="' . e($autocomplete) . '"'
        . ($autofocus ? ' autofocus' : '') . '><button type="button" aria-label="Show password" aria-pressed="false">Show</button></span></label>';
}
