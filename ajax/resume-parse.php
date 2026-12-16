<?php
/**
 * Resume parsing (v1.9.0).
 *   POST action=parse    (file "resume")   -> fields read from the resume, to fill the candidate form (nothing is saved)
 *   GET  action=status                     -> how many stored resumes have been read for search
 *   POST action=backfill                   -> reads the next batch of stored resumes (Settings, admins)
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_error('The file is too large for the server (limit ' . resume_limit_mb() . ' MB).', 413);
}
$action = (string) ($_REQUEST['action'] ?? 'parse');
$user = $action === 'status' ? require_login() : require_ajax_post();
if (!v19_ready()) {
    json_error('Import the v1.9.0 database update (LIVE-neehaits_ats-update-v1.9.0.sql) first.', 503);
}
@set_time_limit(60);

switch ($action) {
    case 'parse':
        if (!can('candidates', 'add') && !can('candidates', 'edit')) {
            json_error('You do not have permission to do this.', 403);
        }
        $f = $_FILES['resume'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            json_error('Choose a resume file.', 422);
        }
        $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'doc', 'docx'], true) || $f['size'] > resume_limit_mb() * 1048576 || !resume_content_ok($f['tmp_name'], $ext)) {
            json_error('Resume must be a PDF, DOC or DOCX file of ' . resume_limit_mb() . ' MB or less.', 422);
        }
        $res = resume_extract_text($f['tmp_name'], $ext);
        if ($res['text'] === '') {
            json_ok(['fields' => (object) [], 'chars' => 0], 'No text could be read from this resume (it may be a scanned image). Fill in the details by hand.');
        }
        $fields = resume_fields($res['text']);
        json_ok(['fields' => (object) $fields, 'chars' => mb_strlen($res['text'])],
            $fields ? 'Details read from the resume. Check them before saving.' : 'The resume was read, but no contact details were recognised.');

    case 'status':
        require_perm('settings', 'view');
        json_ok(resume_text_status());

    case 'backfill':
        require_perm('settings', 'edit');
        $res = resume_text_backfill(15);
        if ($res['read']) {
            log_activity('settings', 'edit', "Read the text of {$res['read']} stored resume(s) for search");
        }
        json_ok($res);

    default:
        json_error('Unknown action.', 400);
}
