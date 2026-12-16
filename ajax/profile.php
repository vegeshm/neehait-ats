<?php
/** The signed-in user's own profile and password. */
define('ALLOW_PASSWORD_CHANGE_PAGE', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_ajax_post();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'profile') {
    $name = input('full_name', 150);
    $email = mb_strtolower(input('email', 190));
    $phone = input('phone', 40);
    $errors = [];
    if ($name === '') $errors['full_name'] = 'Full name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    elseif (valid_id_in('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $me['id']])) $errors['email'] = 'This email is used by another account.';
    if ($errors) json_error('Please fix the highlighted fields.', 422, $errors);
    db()->prepare('UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?')->execute([$name, $email, $phone ?: null, $me['id']]);
    log_activity('profile', 'edit', 'Updated own profile', $me['id']);
    json_ok([], 'Profile updated.');
}

if ($action === 'password') {
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    $errors = [];
    $hash = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $hash->execute([$me['id']]);
    if (!password_verify($current, (string) $hash->fetchColumn())) $errors['current_password'] = 'Your current password is not correct.';
    if ($p = password_problem($new)) $errors['new_password'] = $p;
    elseif ($new === $current) $errors['new_password'] = 'Choose a password different from the current one.';
    if ($new !== $confirm) $errors['confirm_password'] = 'The two passwords do not match.';
    if ($errors) json_error('Please fix the highlighted fields.', 422, $errors);
    db()->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
    // Sign out other devices
    db()->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$me['id']]);
    session_regenerate_id(true);
    log_activity('profile', 'password', 'Changed own password', $me['id']);
    json_ok([], 'Password changed.');
}
json_error('Unknown action.', 400);
