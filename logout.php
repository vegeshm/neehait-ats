<?php
require __DIR__ . '/includes/bootstrap.php';
// Logout is a POST with a CSRF token, so other sites cannot sign users out.
if (is_post() && csrf_valid()) {
    $u = current_user();
    if ($u) {
        log_activity('auth', 'logout', 'Signed out', $u['id'], (int) $u['id']);
    }
    logout_user();
    $_SESSION['flash_login'] = 'You have been signed out.';
}
redirect('login.php');
