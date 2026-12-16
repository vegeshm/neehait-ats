<?php
/**
 * Client submission email (v1.8.0).
 *   GET  action=draft&submission_id=N&ctc=0|1&contact=0|1   -> editable draft
 *   POST action=send (submission_id, to, cc, subject, body, attach_resume, move_status)   (CSRF required)
 * Needs Submissions edit; the submission must be one the user may see (recruiter scope).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$action = (string) ($_REQUEST['action'] ?? 'draft');
$user = $action === 'draft' ? require_login() : require_ajax_post();
require_perm('submissions', 'edit');

switch ($action) {
    case 'draft':
        $ctx = client_email_context(input_int('submission_id', $_GET));
        if (!$ctx) {
            json_error('Submission not found, or you do not have access to it.', 404);
        }
        json_ok(['draft' => client_email_draft($ctx, ($_GET['ctc'] ?? '') === '1', ($_GET['contact'] ?? '') === '1')]);

    case 'send':
        try {
            $res = client_email_send(input_int('submission_id'), $_POST);
        } catch (ValidationError $ve) {
            json_error($ve->getMessage(), 422, $ve->errors);
        } catch (DomainException $de) {
            json_error($de->getMessage(), 404);
        }
        if ($res['status'] === 'failed') {
            json_error($res['message'], 502);
        }
        json_ok($res, $res['message']);

    default:
        json_error('Unknown action.', 400);
}
