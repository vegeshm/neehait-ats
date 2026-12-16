<?php
/**
 * Interviews of client submissions (v1.7.0).
 *   GET  action=list&submission_id=N | upcoming
 *   POST action=save (submission_id, id, fields) | delete (id)      (CSRF required)
 * Uses the Submissions permissions: view to see, edit to schedule / record feedback, delete to delete.
 * Access to each interview follows its submission (the recruiter scope of entity_find).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

$action = (string) ($_REQUEST['action'] ?? 'list');
$user = in_array($action, ['list', 'upcoming'], true) ? require_login() : require_ajax_post();
if (!v17_ready()) {
    json_error('The database update for v1.7.0 is missing. Import database/migrations/008_interviews_followups.sql in phpMyAdmin.', 500);
}

switch ($action) {
    case 'list':
        require_perm('submissions', 'view');
        $sid = input_int('submission_id', $_GET);
        if (!entity_find('submissions', $sid)) {
            json_error('Submission not found, or you do not have access to it.', 404);
        }
        json_ok(['rows' => interviews_for_submission($sid)]);

    case 'upcoming':
        require_perm('submissions', 'view');
        json_ok(['rows' => interviews_upcoming(min(60, max(1, input_int('days', $_GET) ?: 7)), 50)]);

    case 'save':
        require_perm('submissions', 'edit');
        try {
            $res = interview_save(input_int('submission_id'), input_int('id'), $_POST);
        } catch (ValidationError $ve) {
            json_error($ve->getMessage(), 422, $ve->errors);
        } catch (DomainException $de) {
            json_error($de->getMessage(), 404);
        }
        $msg = input_int('id') ? 'Interview updated.' : 'Interview scheduled.';
        if ($res['status_changed']) {
            $msg .= ' Submission status set to Interview.';
        }
        json_ok($res, $msg);

    case 'delete':
        require_perm('submissions', 'delete');
        try {
            interview_delete(input_int('id'));
        } catch (DomainException $de) {
            json_error($de->getMessage(), 404);
        }
        json_ok([], 'Interview deleted.');

    default:
        json_error('Unknown action.', 400);
}
