<?php
/**
 * Candidate Database endpoint.
 *   GET  action=list    skills (keywords), match (all|any), location, min_exp, requirement, page, sort
 *   GET  action=get     id                      (profile + requirement history)
 *   GET  action=prefill requirement             (search filters taken from a requirement)
 *   POST action=save    id (0 = new) + fields   (CSRF)
 *   POST action=link    id, requirement_id      (CSRF)  -> Add to Requirement
 *   POST action=import  payload (JSON), commit  (CSRF, HR Director accounts only)
 * Permissions, recruiter scope and private-field visibility are all checked here.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_error('This workbook is too large for the server. Split it into smaller files and import them one by one.', 413);
}

$action = (string) ($_REQUEST['action'] ?? 'list');
$user = in_array($action, ['list', 'get', 'prefill'], true) ? require_login() : require_ajax_post();
require_perm('candidate_database', 'view');

switch ($action) {
    case 'list':
        cdb_backfill();
        json_ok(cdb_search($_GET));

    case 'get':
        $row = cdb_find(input_int('id', $_GET));
        if (!$row) {
            json_error('Candidate not found.', 404);
        }
        json_ok(['row' => cdb_public($row), 'links' => cdb_links((int) $row['id']), 'director' => cdb_is_director()]);

    case 'prefill':
        // "Search Candidate Database" from a requirement: first skill, location and the first number of the experience
        $req = entity_find('requirements', input_int('requirement', $_GET));
        if (!$req) {
            json_error('Requirement not found, or it is not assigned to you.', 404);
        }
        $skill = trim(preg_split('/[,;\n•]+/u', rich_to_text($req['skills']))[0] ?? '');
        preg_match('/\d+(?:\.\d+)?/', (string) $req['experience'], $m);
        // v1.6.6: only the first place of "Pune / Hyderabad" or "Bengaluru, Chennai", and the skill without "(...)" notes,
        // so the prefilled search is not narrowed to zero by text that no profile contains
        $place = trim(preg_split('/\s*(?:[\/,|;]|\band\b|\bor\b)\s*/i', (string) $req['location'])[0] ?? '');
        $skill = trim(preg_replace('/\s*\([^)]*\)/', '', $skill));
        json_ok(['requirement' => (int) $req['id'], 'skills' => mb_substr($skill, 0, 100), 'location' => mb_substr($place, 0, 150), 'min_exp' => $m[0] ?? '']);

    case 'save':
        $id = input_int('id');
        require_perm('candidate_database', $id ? 'edit' : 'add');
        $existing = $id ? cdb_find($id) : null;
        if ($id && !$existing) {
            json_error('Candidate not found.', 404);
        }
        $in = $_POST;
        [$data, $errors] = cdb_validate($in, !$existing);
        $merged = $data + ($existing ?? []);
        if ($existing && !$errors && empty($merged['email']) && empty($merged['phone']) && empty($merged['alternate_phone'])) {
            $errors['email'] = 'Keep an email or a mobile number, so duplicates can be checked.';
        }
        if (!$errors) {
            $dups = cdb_find_duplicates($merged['email'] ?? null, $merged['phone'] ?? null, $merged['alternate_phone'] ?? null, $id);
            if ($dups) {
                $d = $dups[0];
                $why = cdb_duplicate_reason($d, $merged['email'] ?? null, $merged['phone'] ?? null, $merged['alternate_phone'] ?? null);
                json_out(['ok' => false, 'message' => "Possible duplicate: {$d['profile_code']} {$d['full_name']} has the same $why. Open that profile instead of adding a new one.",
                          'duplicates' => array_map(fn($x) => ['id' => (int) $x['id'], 'profile_code' => $x['profile_code'], 'full_name' => $x['full_name'],
                                                                'designation' => $x['designation'], 'current_location' => $x['current_location']], $dups),
                          'errors' => (object) []], 409);
            }
        }
        if ($errors) {
            json_error('Please fix the highlighted fields.', 422, $errors);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($existing) {
                cdb_update($id, $data, $existing);
            } else {
                $id = cdb_insert($data, 'manual');
            }
            $link = null;
            $reqId = input_int('requirement_id');
            if ($reqId && !$existing) {
                $link = cdb_link($id, $reqId);
            }
            $pdo->commit();
        } catch (DomainException | LengthException $ex) {
            $pdo->rollBack();
            json_error($ex->getMessage(), 422, ['requirement_id' => $ex->getMessage()]);
        } catch (Throwable $t) {
            $pdo->rollBack();
            throw $t;
        }
        $row = cdb_find($id);
        log_activity('candidate_database', $existing ? 'edit' : 'add', ($existing ? 'Updated ' : 'Added ') . "candidate profile {$row['profile_code']} {$row['full_name']}", $id);
        json_ok(['row' => cdb_public($row), 'link' => $link], ($existing ? 'Candidate updated.' : 'Candidate added to the database.') . ($link ? " Linked to {$link['req_code']} ({$link['cand_code']})." : ''));

    case 'link':
        require_perm('candidates', 'add');
        try {
            $res = cdb_link(input_int('id'), input_int('requirement_id'));
        } catch (LengthException $le) {
            json_error($le->getMessage(), 409);
        } catch (DomainException $de) {
            json_error($de->getMessage(), 422);
        }
        json_ok($res, "{$res['name']} added to {$res['req_code']} ({$res['cand_code']}).");

    case 'import':
        require_perm('candidate_database', 'import');
        if (!cdb_is_director()) {
            log_activity('candidate_database', 'denied', 'Bulk import refused: not an HR Director account');
            json_error('Bulk import is limited to HR Director accounts.', 403);
        }
        @set_time_limit(300);
        if (!empty($_POST['finished'])) {
            // Last request of a multi-part import: write one activity-log line
            $n = cdb_import_finished(input('batch', 40), max(0, input_int('skipped')), input('file', 150));
            json_ok(['imported_total' => $n]);
        }
        $payload = json_decode((string) ($_POST['payload'] ?? ''), true);
        if (!is_array($payload) || !is_array($payload['headers'] ?? null) || !is_array($payload['rows'] ?? null)) {
            json_error('The workbook could not be read. Choose the file again.', 422);
        }
        try {
            $res = cdb_import($payload['headers'], $payload['rows'], !empty($_POST['commit']), input('batch', 40) ?: null);
        } catch (InvalidArgumentException $ie) {
            json_error($ie->getMessage(), 422);
        }
        json_ok($res);

    default:
        json_error('Unknown action.', 400);
}
