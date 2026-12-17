<?php
/**
 * AJAX endpoint for Requirements, Candidates, Submissions and Clients.
 *   GET  ?module=x&action=list|get|lookups|export|template
 *   POST module=x&action=save|delete|status|import   (CSRF required)
 * Every action checks login, the module permission and the recruiter scope.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

// A file bigger than PHP's post_max_size makes PHP drop the whole form, so say that clearly.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_error('The upload is too large for the server (each file up to ' . resume_limit_mb() . ' MB, all files of one save together up to ' . ini_get('post_max_size') . 'B). '
        . 'Choose smaller or fewer files, or ask the administrator to raise the PHP upload limit.', 413);
}

$module = (string) ($_REQUEST['module'] ?? '');
$action = (string) ($_REQUEST['action'] ?? 'list');
$def = entity($module);
if (!$def) {
    json_error('Unknown module.', 404);
}

$readActions = ['list', 'get', 'lookups', 'export', 'template', 'board'];
if (in_array($action, $readActions, true)) {
    $user = require_login();
} else {
    $user = require_ajax_post();
}

switch ($action) {
    case 'list':
        require_perm($module, 'view');
        if ($module === 'submissions' && v17_ready()) {
            interview_send_due_reminders(); // v1.7: due interview reminders (throttled to once every 10 minutes)
        }
        $list = entity_list($module, $_GET);
        // v1.9: where the search words were found in the resume, show that piece of text
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($module === 'candidates' && $q !== '' && $list['rows'] && v19_ready()) {
            $ids = implode(',', array_map(fn($r) => (int) $r['id'], $list['rows']));
            $st = db()->prepare("SELECT candidate_id, content FROM resume_texts WHERE candidate_id IN ($ids) AND content LIKE ?");
            $st->execute(['%' . addcslashes($q, '%_\\') . '%']);
            $hits = $st->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($list['rows'] as &$r) {
                if (isset($hits[$r['id']])) {
                    $r['resume_snippet'] = resume_snippet($hits[$r['id']], $q);
                }
            }
            unset($r);
        }
        json_ok($list);

    case 'get':
        require_perm($module, 'view');
        $row = entity_find($module, input_int('id', $_GET));
        if (!$row) {
            json_error('Record not found, or you do not have access to it.', 404);
        }
        $extra = [];
        if ($module === 'candidates') {
            $st = db()->prepare('SELECT s.id, s.sub_code, s.status, s.submitted_at, s.followup_date, r.req_code, r.title, c.name AS client_name
                                 FROM submissions s JOIN requirements r ON r.id = s.requirement_id JOIN clients c ON c.id = s.submitted_to_client_id
                                 WHERE s.candidate_id = ? AND s.deleted_at IS NULL ORDER BY s.id DESC');
            $st->execute([$row['id']]);
            $extra['submissions'] = $st->fetchAll();
            $st = db()->prepare('SELECT h.old_status, h.new_status, h.note, h.created_at, s.sub_code, u.full_name AS user_name
                                 FROM submission_history h JOIN submissions s ON s.id = h.submission_id LEFT JOIN users u ON u.id = h.user_id
                                 WHERE s.candidate_id = ? ORDER BY h.id DESC LIMIT 50');
            $st->execute([$row['id']]);
            $extra['history'] = $st->fetchAll();
            $extra['contacts'] = contact_history((int) $row['id']);
        }
        if ($module === 'submissions') {
            if (v19_ready() && can('placements', 'view')) {
                $st = db()->prepare('SELECT id FROM placements WHERE submission_id = ? AND deleted_at IS NULL LIMIT 1');
                $st->execute([$row['id']]);
                $pid = (int) $st->fetchColumn();
                $extra['placement'] = $pid ? entity_find('placements', $pid) : null;
            }
            $extra['interviews'] = interviews_for_submission((int) $row['id']);
            $st = db()->prepare('SELECT h.old_status, h.new_status, h.note, h.created_at, u.full_name AS user_name
                                 FROM submission_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.submission_id = ? ORDER BY h.id DESC');
            $st->execute([$row['id']]);
            $extra['history'] = $st->fetchAll();
        }
        if ($module === 'requirements') {
            if (samples_ready()) {
                $row['sample_resumes'] = requirement_samples_public((int) $row['id']); // v1.9.58: shown in the view and as chips on Edit
            }
            $tpl = (string) setting('recruiter_message', '');
            // Notification history for this requirement (status only; error details stay in Settings for admins)
            try {
                $st = db()->prepare('SELECT event, recipient_name, status, created_at FROM email_logs WHERE module = ? AND record_id = ? ORDER BY id DESC LIMIT 10');
                $st->execute(['requirements', $row['id']]);
                $extra['emails'] = $st->fetchAll();
            } catch (PDOException $e) {
                $extra['emails'] = [];
            }
            $extra['recruiter_message'] = strtr($tpl, [
                '{client}' => $row['client_name'] ?? '', '{end_client}' => $row['end_client_name'] ?: ($row['client_name'] ?? ''),
                '{payroll}' => $row['payroll_name'] ?: 'the client', '{location}' => $row['location'] ?? '',
            ]);
        }
        json_ok(['row' => $row] + $extra);

    case 'lookups':
        require_perm($module, 'view');
        json_ok(lookups_for($module));

    case 'save':
        $id = input_int('id');
        require_perm($module, $id ? 'edit' : 'add');
        // v1.9.14: "Add Candidate" on a Client Requirements row = new tracker entry + client submission in one step
        $autoSubmit = $module === 'candidates' && !$id && (string) ($_POST['auto_submit'] ?? '') === '1';
        if ($autoSubmit) {
            require_perm('submissions', 'add');
        }
        try {
            if ($autoSubmit) {
                $res = candidate_add_and_submit(input_int('requirement_id'), $_POST, $_FILES);
                $s = $res['submission'];
                json_ok(['row' => $res['candidate'], 'submission' => $s, 'email' => $res['email']],
                    "{$res['candidate']['cand_code']} {$res['candidate']['full_name']} added and submitted to {$s['client_name']} ({$s['sub_code']}, {$s['status']}).");
            }
            $row = entity_save($module, $id, $_POST, $_FILES);
        } catch (ValidationError $ve) {
            json_error($ve->getMessage(), 422, $ve->errors);
        } catch (DomainException $de) {
            json_error($de->getMessage(), 404);
        } catch (ClientDuplicate $cd) {
            // v1.9.5: same person, same client, recently. Managers can send it again with a reason.
            json_out(['ok' => false, 'message' => $cd->getMessage(), 'client_duplicate' => true, 'can_override' => $cd->canOverride, 'errors' => (object) []], 409);
        } catch (ProfileMatch $pm) {
            // The user confirms in the browser, then the form is sent again with use_profile = this id
            json_out(['ok' => false, 'message' => $pm->getMessage(), 'duplicate' => $pm->profile, 'errors' => (object) []], 409);
        }
        $email = $row['_email'] ?? null;
        $notice = $row['_notice'] ?? null; // v1.9.6: e.g. "The JD text was filled in from client-jd.pdf."
        unset($row['_email'], $row['_notice']);
        json_ok(['row' => $row, 'email' => $email], ucfirst($def['singular']) . ($id ? ' updated.' : ' added.') . ($notice ? ' ' . $notice : ''));

    case 'delete':
        require_perm($module, 'delete');
        try {
            entity_delete($module, input_int('id'));
        } catch (DomainException $de) {
            json_error($de->getMessage(), 409);
        }
        json_ok([], ucfirst($def['singular']) . ' deleted.');

    case 'assign': // Recruiters are now assigned (several at once) in the Add / Edit form
        json_error('Assign recruiters with Edit on the requirement.', 400);

    case 'status': // Inline status change from the submissions table (and, v1.9.12, the requirements table; v1.9.16, the candidates table)
        if ($module === 'requirements') {
            // v1.9.12: same rules as the Edit form: requirements Edit permission + recruiter scope (entity_find)
            require_perm('requirements', 'edit');
            $row = entity_find('requirements', input_int('id'), true);
            if (!$row) {
                json_error('Requirement not found, or you do not have access to it.', 404);
            }
            $status = input('status', 30);
            if (!in_array($status, REQUIREMENT_STATUSES, true)) {
                json_error('Choose a valid status.', 422);
            }
            $old = (string) $row['status'];
            if ($status !== $old) {
                // v1.9.30: a status change counts as an update (Updated column + latest-first order)
                db()->prepare('UPDATE requirements SET status = ?, updated_at = NOW() WHERE id = ? AND deleted_at IS NULL')->execute([$status, $row['id']]);
                log_activity('requirements', 'status', trim("{$row['req_code']} {$row['title']}") . ": $old → $status", (int) $row['id']);
            }
            $fresh = entity_find('requirements', (int) $row['id']);
            json_ok(['row' => $fresh, 'old_status' => $old, 'changed' => $status !== $old],
                $status !== $old ? "{$row['req_code']} status changed to $status." : "{$row['req_code']} is already $status.");
        }
        if ($module === 'candidates') {
            // v1.9.16: inline status in the Candidate Tracker list. Same rules as the Edit form and the bulk
            // "Change status": candidates Edit permission + recruiter scope (entity_find), only the listed statuses.
            require_perm('candidates', 'edit');
            $row = entity_find('candidates', input_int('id'), true);
            if (!$row) {
                json_error('Candidate not found, or you do not have access to it.', 404);
            }
            $status = input('status', 30);
            if (!in_array($status, entity('candidates')['fields']['status']['options'], true)) {
                json_error('Choose a valid status.', 422);
            }
            $old = (string) $row['status'];
            if ($status !== $old) {
                db()->prepare('UPDATE candidates SET status = ? WHERE id = ? AND deleted_at IS NULL')->execute([$status, $row['id']]);
                log_activity('candidates', 'status', trim("{$row['cand_code']} {$row['full_name']}") . ": $old → $status", (int) $row['id']);
            }
            $fresh = entity_find('candidates', (int) $row['id']);
            json_ok(['row' => $fresh, 'old_status' => $old, 'changed' => $status !== $old],
                $status !== $old ? "{$row['cand_code']} {$row['full_name']} status changed to $status." : "{$row['cand_code']} is already $status.");
        }
        if ($module !== 'submissions') {
            json_error('Not supported.', 400);
        }
        require_perm('submissions', 'edit');
        $row = entity_find('submissions', input_int('id'), true);
        if (!$row) {
            json_error('Submission not found.', 404);
        }
        $status = input('status', 30);
        if (!in_array($status, SUBMISSION_STATUSES, true)) {
            json_error('Choose a valid status.', 422);
        }
        if ($status !== $row['status']) {
            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE submissions SET status = ? WHERE id = ?')->execute([$status, $row['id']]);
            $pdo->prepare('INSERT INTO submission_history (submission_id, old_status, new_status, note, user_id) VALUES (?,?,?,?,?)')
                ->execute([$row['id'], $row['status'], $status, 'Status changed', $user['id']]);
            $pdo->commit();
            log_activity('submissions', 'status', "{$row['sub_code']} ({$row['candidate_name']}): {$row['status']} → $status", $row['id']);
        }
        json_ok(['row' => entity_find('submissions', (int) $row['id'])], "Status set to $status.");

    case 'board': // v1.8: every submission of one requirement (or all) for the pipeline board
        if ($module !== 'submissions') {
            json_error('Not supported.', 400);
        }
        require_perm('submissions', 'view');
        $p = ['requirement_id' => (string) input_int('requirement_id', $_GET) ?: '', 'sort' => 'created', 'dir' => 'desc'];
        $data = entity_list('submissions', $p, true);
        $data['limited'] = count($data['rows']) > 600;
        $data['rows'] = array_slice($data['rows'], 0, 600);
        json_ok($data);

    case 'bulk': // v1.7: one change for many ticked rows
        $ids = $_POST['ids'] ?? [];
        $ids = is_array($ids) ? $ids : explode(',', (string) $ids);
        $op = input('op', 20);
        $ops = bulk_ops($module);
        if (!isset($ops[$op])) {
            json_error('This change is not available for this list.', 400);
        }
        require_perm($module, $ops[$op]);
        try {
            $res = entity_bulk($module, $ids, $op, input('value', 40));
        } catch (InvalidArgumentException $ie) {
            json_error($ie->getMessage(), 422);
        }
        $msg = $res['updated'] . ' ' . ($res['updated'] === 1 ? $def['singular'] : $module) . ' updated.';
        if ($res['unchanged']) {
            $msg .= ' ' . $res['unchanged'] . ' already had this value.';
        }
        if ($res['skipped']) {
            $msg .= ' ' . $res['skipped'] . ' skipped (not found or no access).';
        }
        json_ok($res, $msg);

    case 'contact': // v1.7: call / WhatsApp / email button clicked, or a contact note logged
        if ($module !== 'candidates') {
            json_error('Not supported.', 400);
        }
        if (!can('candidates', 'view') && !can('submissions', 'view')) {
            json_error('You do not have permission to do this.', 403);
        }
        try {
            $res = contact_log(input_int('id'), input('channel', 20), isset($_POST['note']) ? input('note', 500) : null);
        } catch (DomainException $de) {
            json_error($de->getMessage(), 404);
        } catch (InvalidArgumentException $ie) {
            json_error($ie->getMessage(), 422, ['channel' => $ie->getMessage()]);
        }
        json_ok($res, isset($_POST['note']) ? 'Contact logged.' : '');

    case 'export':
        require_perm($module, 'export');
        $data = entity_list($module, $_GET, true);
        $cols = export_columns($module);
        log_activity($module, 'export', 'Exported ' . $data['total'] . " $module to CSV");
        // v1.9.11: formatted fields are exported as plain text (bullets and line breaks kept)
        $richCols = array_keys(array_filter($def['fields'], fn($f) => $f['type'] === 'richtext' || !empty($f['html_legacy']))); // v1.9.29
        send_csv('Neeha_ATS_' . $module . '_' . date('Ymd_His') . '.csv', array_values($cols),
            (function () use ($data, $cols, $richCols) {
                foreach ($data['rows'] as $r) {
                    yield array_map(fn($c) => $c === 'direct_submit_authorized' ? ((int) $r[$c] ? 'Yes' : 'No') : (in_array($c, $richCols, true) ? rich_to_text($r[$c] ?? '') : ($r[$c] ?? '')), array_keys($cols));
                }
            })());

    case 'template':
        require_perm($module, 'import');
        if ($module === 'candidates' && !sees_all()) {
            json_error('Bulk import is limited to HR Director accounts.', 403);
        }
        $labels = [];
        foreach ($def['fields'] as $f) {
            if (empty($f['virtual']) && $f['type'] !== 'file' && (empty($f['perm']) || can($module, $f['perm']))) {
                $labels[] = $f['label'];
            }
        }
        send_csv('Neeha_ATS_' . $module . '_import_template.csv', $labels, []);

    case 'import':
        require_perm($module, 'import');
        if ($module === 'submissions' || $module === 'placements') {
            json_error(ucfirst($module) . ' cannot be imported.', 400);
        }
        if ($module === 'candidates' && !sees_all()) {
            json_error('Bulk import is limited to HR Director accounts.', 403);
        }
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
            json_error('Choose a CSV file to import.', 422);
        }
        if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'csv' || $f['size'] > 5 * 1024 * 1024) {
            json_error('Upload a .csv file of 5 MB or less.', 422);
        }
        try {
            $res = entity_import($module, $f['tmp_name']);
        } catch (InvalidArgumentException $ie) {
            json_error($ie->getMessage(), 422);
        }
        json_ok($res, "Imported {$res['imported']} record(s)" . ($res['failed'] ? ', ' . count($res['failed']) . ' row(s) skipped.' : '.'));

    default:
        json_error('Unknown action.', 400);
}
