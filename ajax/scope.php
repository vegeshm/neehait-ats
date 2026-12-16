<?php
/** "View as" switch for users who can see every recruiter's records. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_ajax_post();
if (!sees_all()) {
    json_error('Your view is limited to your own records.', 403);
}
$id = input_int('view_as');
if ($id && !valid_id_in('SELECT 1 FROM users WHERE id = ?', [$id])) {
    json_error('Unknown user.', 422);
}
$_SESSION['view_as'] = $id;
json_ok(['view_as' => $id]);
