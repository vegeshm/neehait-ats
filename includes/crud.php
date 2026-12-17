<?php
/**
 * Generic engine for the ATS modules defined in includes/modules.php:
 * scoped listing (search / filter / sort / paginate), lookups, validation,
 * create / update / soft delete with dependency checks, CSV export & import.
 * All column names come from the definitions (whitelists); all values are bound.
 */
defined('APP_ROOT') or exit;

/** Recruiter whose records the user is limited to (0 = no limit). Used for access checks. */
function owner_restriction(): int
{
    $u = current_user();
    return sees_all() ? 0 : (int) $u['id'];
}

/** WHERE parts + params for an entity, applying soft-delete and recruiter scope. */
function entity_where(array $def, array $params, bool $forList = true): array
{
    $a = $def['alias'];
    $where = ["$a.deleted_at IS NULL"];
    $bind = [];

    if ($def['owner_col']) {
        $scope = $forList ? scope_recruiter_id() : owner_restriction();
        if ($scope > 0) {
            if (!empty($def['owner_sql'])) {
                $where[] = $def['owner_sql'];
                array_push($bind, ...array_fill(0, substr_count($def['owner_sql'], '?'), $scope));
            } else {
                $where[] = "$a.{$def['owner_col']} = ?";
                $bind[] = $scope;
            }
        }
    }
    if (!$forList) {
        return [$where, $bind];
    }

    // v1.7: "Export selected" sends the ticked row ids
    if (isset($params['ids']) && is_string($params['ids']) && $params['ids'] !== '') {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $params['ids']))))), 0, 1000);
        $where[] = $ids ? "$a.id IN (" . implode(',', $ids) . ')' : '1 = 0';
    }

    $q = trim((string) ($params['q'] ?? ''));
    if ($q !== '') {
        $likes = [];
        foreach ($def['search'] as $col) {
            $likes[] = "$col LIKE ?";
            $bind[] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $where[] = '(' . implode(' OR ', $likes) . ')';
    }
    foreach ($def['filters'] as $key => $col) {
        $v = $params[$key] ?? '';
        if ($v === '' || $v === null || is_array($v)) {
            continue;
        }
        // v1.9.31: the Requirement ID from a link must look like an ID (letters, digits, - _ . /, at most 50); anything else matches nothing
        if ($key === 'requirement') {
            $v = trim((string) $v);
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,49}$/', $v)) {
                $where[] = '1 = 0';
                continue;
            }
            $where[] = "$col = ?";
            $bind[] = $v;
            continue;
        }
        if (isset($def['filter_sql'][$key])) {
            if ($v === 'none') {
                $where[] = $def['filter_sql']["$key:none"] ?? "$col IS NULL";
            } else {
                $where[] = $def['filter_sql'][$key];
                array_push($bind, ...array_fill(0, substr_count($def['filter_sql'][$key], '?'), $v));
            }
        } elseif ($v === 'none') {
            $where[] = "$col IS NULL";
        } else {
            $where[] = "$col = ?";
            $bind[] = $v;
        }
    }
    // v1.9.9: per-column search from the DataTables filter row
    foreach ($def['col_search'] ?? [] as $key => $cols) {
        $v = $params[$key] ?? '';
        if (!is_string($v) || ($v = trim($v)) === '') {
            continue;
        }
        $like = '%' . addcslashes(mb_substr($v, 0, 100), '%_\\') . '%';
        if (is_string($cols)) {
            $where[] = $cols;
            array_push($bind, ...array_fill(0, substr_count($cols, '?'), $like));
        } else {
            $where[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $cols)) . ')';
            array_push($bind, ...array_fill(0, count($cols), $like));
        }
    }
    foreach ($def['date_filters'] ?? [] as $key => $col) {
        foreach (['from' => '>=', 'to' => '<'] as $end => $op) {
            $v = $params[$key . '_' . $end] ?? '';
            if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !strtotime($v)) {
                continue;
            }
            $where[] = "$col $op ?";
            $bind[] = $end === 'from' ? $v . ' 00:00:00' : date('Y-m-d', strtotime($v . ' +1 day')) . ' 00:00:00';
        }
    }
    return [$where, $bind];
}

/** Returns ['rows'=>..., 'total'=>..., 'page'=>..., 'per_page'=>..., 'pages'=>...] */
function entity_list(string $key, array $params, bool $all = false): array
{
    $def = entity($key);
    [$where, $bind] = entity_where($def, $params, true);
    $sql = "FROM {$def['from']} WHERE " . implode(' AND ', $where);

    $total = db()->prepare("SELECT COUNT(*) $sql");
    $total->execute($bind);
    $total = (int) $total->fetchColumn();

    [$defSort, $defDir] = $def['default_sort'];
    // v1.9.28: the list sends sort= and dir= empty on first load; an empty or unknown value now means
    // "the module's default order" (before, an empty dir silently turned the default newest-first into oldest-first)
    $reqSort = (string) ($params['sort'] ?? '');
    $reqDir = strtolower((string) ($params['dir'] ?? ''));
    $sort = isset($def['sort'][$reqSort]) ? $reqSort : $defSort;
    if ($sort !== $reqSort) {
        $reqDir = strtolower($defDir);
    } elseif (!in_array($reqDir, ['asc', 'desc'], true)) {
        $reqDir = 'asc';
    }
    $dir = $reqDir === 'desc' ? 'DESC' : 'ASC';
    $order = $def['sort'][$sort] . " $dir, {$def['alias']}.id $dir";

    $perPage = (int) ($params['per_page'] ?? 0);
    if (!in_array($perPage, [5, 10, 25, 50, 100], true)) {
        $perPage = setting_int('rows_per_page', 10);
    }
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, (int) ($params['page'] ?? 1)), $pages);

    $limit = $all ? '' : ' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage);
    $st = db()->prepare("SELECT {$def['select']} $sql ORDER BY $order$limit");
    $st->execute($bind);
    $rows = array_map(fn($r) => entity_public_row($key, $r), $st->fetchAll());

    $out = ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages, 'sort' => $sort, 'dir' => strtolower($dir)];
    if (!empty($params['dt'])) {
        // v1.9.9 DataTables: records the user can see before any search or filter ("filtered from N")
        [$w0, $b0] = entity_where($def, [], true);
        $st = db()->prepare("SELECT COUNT(*) FROM {$def['from']} WHERE " . implode(' AND ', $w0));
        $st->execute($b0);
        $out['total_all'] = (int) $st->fetchColumn();
    }
    return $out;
}

/** Hide storage details from the browser. */
function entity_public_row(string $key, array $row): array
{
    if ($key === 'candidates') {
        $row['has_resume'] = !empty($row['resume_file']);
        unset($row['resume_file']);
        // v1.9.2: DOB and PAN only for HR Director accounts (others see that a value is saved, and the last 4 PAN characters)
        if (array_key_exists('pan_number', $row) && !sees_all()) {
            $row['has_dob'] = !empty($row['dob']);
            $row['has_pan_number'] = !empty($row['pan_number']);
            $row['pan_masked'] = $row['pan_number'] ? '••••••' . substr($row['pan_number'], -4) : null;
            unset($row['dob'], $row['pan_number']);
        }
    }
    if ($key === 'clients') {
        // v1.9.4: every phone / email, primary first (older rows without client_contacts fall back to the single column)
        $row['emails'] = client_contacts_split($row['all_emails'] ?? null, $row['email'] ?? null);
        $row['phones'] = client_contacts_split($row['all_phones'] ?? null, $row['phone'] ?? null);
        $row['all_emails'] = implode(', ', $row['emails']);
        $row['all_phones'] = implode(', ', $row['phones']);
    }
    if ($key === 'requirements' && array_key_exists('jd_file', $row)) {
        // v1.9.6: the stored file name stays on the server; the browser only learns that a JD file exists
        $row['has_jd_file'] = !empty($row['jd_file']);
        unset($row['jd_file']);
    }
    if ($key === 'requirements' && array_key_exists('recruiters_raw', $row)) {
        $row['recruiters'] = parse_recruiters_raw($row['recruiters_raw']);
        $row['recruiter_ids'] = array_column($row['recruiters'], 'id');
        if ($row['recruiters']) {
            $row['recruiter_name'] = implode(', ', array_column($row['recruiters'], 'name'));
            $row['recruiter_email'] = implode(', ', array_column($row['recruiters'], 'email'));
        }
        unset($row['recruiters_raw']);
    }
    unset($row['deleted_at']);
    return $row;
}

/** "id|status|email|name;;..." (from the requirements select) -> [[id, status, email, name], ...] */
function parse_recruiters_raw(?string $raw): array
{
    $out = [];
    foreach (array_filter(explode(';;', (string) $raw)) as $part) {
        $p = explode('|', $part, 4);
        if (count($p) === 4) {
            $out[] = ['id' => (int) $p[0], 'status' => $p[1], 'email' => $p[2], 'name' => $p[3]];
        }
    }
    return $out;
}

/** Current Assigned Recruiter ids of a requirement. */
function requirement_recruiter_ids(int $reqId): array
{
    $st = db()->prepare('SELECT user_id FROM requirement_recruiters WHERE requirement_id = ? ORDER BY created_at, user_id');
    $st->execute([$reqId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** One record the current user may access, or null. */
function entity_find(string $key, int $id, bool $raw = false): ?array
{
    $def = entity($key);
    [$where, $bind] = entity_where($def, [], false);
    $where[] = "{$def['alias']}.id = ?";
    $bind[] = $id;
    $st = db()->prepare("SELECT {$def['select']} FROM {$def['from']} WHERE " . implode(' AND ', $where));
    $st->execute($bind);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    return $raw ? $row : entity_public_row($key, $row);
}

/* ---------------- Lookup lists for form selects ---------------- */

function lookup_clients(): array
{
    return db()->query("SELECT id, name, type, status FROM clients WHERE deleted_at IS NULL ORDER BY name")->fetchAll();
}

function lookup_users(): array
{
    if (!sees_all()) {
        $u = current_user();
        return [['id' => (int) $u['id'], 'full_name' => $u['full_name']]];
    }
    return db()->query("SELECT id, full_name FROM users WHERE status = 'active' ORDER BY full_name")->fetchAll();
}

/**
 * Users a requirement may be assigned to: active accounts whose role (plus overrides)
 * allows viewing Client Requirements. Inactive or unauthorised users are never offered.
 */
function eligible_recruiters(): array
{
    static $list = null;
    if ($list === null) {
        $list = [];
        $rows = db()->query("SELECT u.*, r.slug AS role_slug, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id
                             WHERE u.status = 'active' ORDER BY u.full_name")->fetchAll();
        foreach ($rows as $u) {
            if (can('requirements', 'view', $u)) {
                $list[] = ['id' => (int) $u['id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'role_name' => $u['role_name']];
            }
        }
    }
    return $list;
}

function is_eligible_recruiter(int $userId): bool
{
    foreach (eligible_recruiters() as $u) {
        if ($u['id'] === $userId) {
            return true;
        }
    }
    return false;
}

function lookup_requirements(): array
{
    // v1.9.5: also the client type, payroll company, location and work mode (read-only client panel on the tracker form)
    $sql = "SELECT r.id, r.req_code, r.title, r.status, r.direct_submit_authorized, r.end_client_id, c.name AS client_name, c.type AS client_type,
                   COALESCE(NULLIF(r.end_client, ''), ec.name) AS end_client_name, COALESCE(NULLIF(r.payroll_company, ''), pc.name) AS payroll_name,
                   r.location, r.work_mode
            FROM requirements r JOIN clients c ON c.id = r.client_id LEFT JOIN clients ec ON ec.id = r.end_client_id
            LEFT JOIN clients pc ON pc.id = r.payroll_client_id
            WHERE r.deleted_at IS NULL";
    $bind = [];
    if ($o = owner_restriction()) {
        $sql .= ' AND (r.recruiter_id = ? OR EXISTS (SELECT 1 FROM requirement_recruiters rr WHERE rr.requirement_id = r.id AND rr.user_id = ?))';
        array_push($bind, $o, $o);
    }
    $st = db()->prepare($sql . ' ORDER BY r.id');
    $st->execute($bind);
    return $st->fetchAll();
}

function lookup_candidates(): array
{
    // v1.9.5: requirement_id lets the submission form offer only the candidates on the chosen requirement
    $sql = "SELECT id, cand_code, full_name, requirement_id, profile_id FROM candidates WHERE deleted_at IS NULL";
    $bind = [];
    if ($o = owner_restriction()) {
        $sql .= ' AND recruiter_id = ?';
        $bind[] = $o;
    }
    $st = db()->prepare($sql . ' ORDER BY full_name');
    $st->execute($bind);
    return $st->fetchAll();
}

function lookups_for(string $key): array
{
    $out = ['users' => lookup_users()];
    if (in_array($key, ['requirements'], true)) {
        if (sees_all()) {
            $out['users'] = array_map(fn($u) => ['id' => $u['id'], 'full_name' => $u['full_name']], eligible_recruiters());
        }
        $out['clients'] = lookup_clients();
        // Default "Submit To" client for new requirements = the most used one
        $out['defaults'] = db()->query('SELECT client_id FROM requirements WHERE deleted_at IS NULL
                                        GROUP BY client_id ORDER BY COUNT(*) DESC, MAX(id) DESC LIMIT 1')->fetch() ?: null;
    }
    if (in_array($key, ['candidates', 'submissions'], true)) {
        $out['requirements'] = lookup_requirements();
    }
    if ($key === 'submissions') {
        $out['candidates'] = lookup_candidates();
    }
    if ($key === 'placements') {
        $out['submissions'] = lookup_placeable_submissions();
    }
    return $out;
}

/* ---------------- Validation ---------------- */

function valid_id_in(string $sql, array $bind): bool
{
    $st = db()->prepare($sql);
    $st->execute($bind);
    return (bool) $st->fetchColumn();
}

/**
 * Validates input for an entity. Returns [data, errors].
 * $existing is the current row when editing (null when adding).
 */
function entity_validate(string $key, array $in, ?array $existing): array
{
    $def = entity($key);
    $data = [];
    $errors = [];
    $me = current_user();
    if ($key === 'submissions' && $existing) {
        // v1.9.5: once a profile has been submitted, its candidate and requirement cannot be changed
        $in['candidate_id'] = (string) $existing['candidate_id'];
        $in['requirement_id'] = (string) $existing['requirement_id'];
    }

    foreach ($def['fields'] as $name => $f) {
        if (!empty($f['virtual']) || $f['type'] === 'file' || $f['type'] === 'jdfile') {
            continue;
        }
        if ($f['type'] === 'contacts') {
            // v1.9.4: several phone numbers / email addresses, one primary. The primary goes into the column itself.
            [$list, $cErr] = client_contacts_from_input($name, $f['kind'], $f['kind'] === 'email' ? 'Email' : 'Phone', $in, $existing);
            if ($list === null) {
                continue; // nothing sent for this field: keep what is saved
            }
            $errors += $cErr;
            $data[$name] = $list ? $list[0]['value'] : null;
            $data['__contacts'][$f['kind']] = $list;
            continue;
        }
        if ($f['type'] === 'users') {
            // Several Assigned Recruiters: array from the form (recruiter_ids[]) or "Name, Name" from CSV import
            $ids = $in[$name] ?? [];
            if (is_string($ids)) {
                $ids = trim($ids) === '' ? [] : preg_split('/\s*,\s*/', trim($ids));
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', is_array($ids) ? $ids : []))));
            $old = $existing ? requirement_recruiter_ids((int) $existing['id']) : [];
            if (!sees_all()) {
                // Recruiters cannot change who is assigned: new records are theirs, existing ones keep their list
                $ids = $existing ? $old : [(int) $me['id']];
            } else {
                foreach ($ids as $uid) {
                    if (!in_array($uid, $old, true) && !is_eligible_recruiter($uid)) {
                        $errors[$name] = 'Choose only active users who can work on client requirements.';
                        break;
                    }
                }
                if (count($ids) > 25) {
                    $errors[$name] = 'Choose at most 25 recruiters.';
                }
            }
            $data['__recruiters'] = $ids;
            // Primary recruiter (kept for sorting and older reports): keep the current one if still assigned
            $primary = $existing && in_array((int) $existing['recruiter_id'], $ids, true) ? (int) $existing['recruiter_id'] : ($ids[0] ?? null);
            $data['recruiter_id'] = $primary;
            continue;
        }
        // Fields that need an extra permission keep their old value without it
        if (!empty($f['perm']) && !can($key, $f['perm'])) {
            if (!$existing) {
                $data[$name] = $f['type'] === 'checkbox' ? 0 : null;
            }
            continue;
        }
        $raw = $in[$name] ?? '';
        $raw = is_string($raw) ? trim(str_replace("\0", '', $raw)) : '';
        $label = $f['label'];
        // v1.9.2: personal data (DOB, PAN) is not shown to non-HR-Director accounts, so an empty box keeps the saved value
        if (!empty($f['sensitive']) && !sees_all() && $existing && $raw === '' && empty($in['clear_' . $name])) {
            continue;
        }

        switch ($f['type']) {
            case 'checkbox':
                $data[$name] = in_array($raw, ['1', 'on', 'yes', 'true', 'Yes'], true) ? 1 : 0;
                continue 2;
            case 'richtext': // v1.9.11: editor HTML through the allowlist sanitizer; an empty editor saves NULL
                $raw = rich_clean($raw);
                break;
            case 'email':
                if ($raw !== '' && !filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                    $errors[$name] = "$label must be a valid email address.";
                }
                break;
            case 'date':
                if ($raw === '' && !$existing && $name === 'sourced_on') {
                    $raw = date('Y-m-d'); // v1.9.2: "Date" defaults to today
                }
                if ($raw !== '') {
                    $d = DateTime::createFromFormat('!Y-m-d', $raw);
                    if (!$d || $d->format('Y-m-d') !== $raw) {
                        $errors[$name] = "$label must be a valid date.";
                    } elseif ($name === 'dob' && ($raw > date('Y-m-d', strtotime('-15 years')) || $raw < date('Y-m-d', strtotime('-80 years')))) {
                        $errors[$name] = "$label looks wrong (age must be between 15 and 80).";
                    } elseif ($name === 'sourced_on' && $raw > date('Y-m-d', strtotime('+1 day'))) {
                        $errors[$name] = "$label cannot be in the future.";
                    }
                }
                break;
            case 'select':
                if ($raw === '' && isset($f['default'])) {
                    $raw = $f['default'];
                }
                // v1.9.22: CSV import of an optional list (e.g. Shift) accepts any letter case: "night shift" -> "Night Shift"
                if ($raw !== '' && !in_array($raw, $f['options'], true)) {
                    foreach ($f['options'] as $opt) {
                        if (strcasecmp($opt, $raw) === 0) {
                            $raw = $opt;
                            break;
                        }
                    }
                }
                if ($raw !== '' && !in_array($raw, $f['options'], true)) {
                    $errors[$name] = "Choose a valid $label.";
                }
                break;
            case 'client':
                if ($raw !== '' && !valid_id_in('SELECT 1 FROM clients WHERE id = ? AND deleted_at IS NULL', [(int) $raw])) {
                    $errors[$name] = "Choose a valid $label.";
                }
                break;
            case 'user':
                if (!sees_all()) {
                    // Recruiters can only own their own records
                    $raw = (string) $me['id'];
                } elseif ($raw !== '' && !ctype_digit($raw)) {
                    $errors[$name] = "Choose a valid $label.";
                } elseif ($raw !== '' && !empty($f['recruiter'])) {
                    // Only active users allowed to work on requirements; an unchanged legacy value is kept
                    $unchanged = $existing && (int) ($existing[$name] ?? 0) === (int) $raw;
                    if (!$unchanged && !is_eligible_recruiter((int) $raw)) {
                        $errors[$name] = "$label must be an active user who can work on client requirements.";
                    }
                } elseif ($raw !== '' && !valid_id_in('SELECT 1 FROM users WHERE id = ?', [(int) $raw])) {
                    $errors[$name] = "Choose a valid $label.";
                }
                break;
            case 'requirement':
                if ($raw !== '') {
                    $ok = array_filter(lookup_requirements(), fn($r) => (int) $r['id'] === (int) $raw);
                    if (!$ok && !($existing && (int) ($existing[$name] ?? 0) === (int) $raw)) {
                        $errors[$name] = "Choose a valid $label.";
                    }
                }
                break;
            case 'submission': // v1.9 placements
                if ($raw !== '' && !ctype_digit($raw)) {
                    $errors[$name] = "Choose a valid $label.";
                }
                break;
            case 'jdsource': // v1.9.6: 'text' (enter / paste) or 'file' (upload the client JD)
                if ($raw === '') {
                    $raw = 'text';
                }
                if (!in_array($raw, JD_SOURCES, true)) {
                    $errors[$name] = "Choose how to add the $label.";
                }
                break;
            case 'pan': // v1.9.2: Indian PAN, e.g. ABCDE1234F
                $raw = strtoupper(preg_replace('/\s+/', '', $raw));
                if ($raw !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $raw)) {
                    $errors[$name] = "$label must look like ABCDE1234F (5 letters, 4 digits, 1 letter).";
                }
                break;
            case 'money': // v1.9: "1,50,000" / "150000.50" -> 150000.50
                $raw = str_replace([',', ' ', '₹', '$'], '', $raw);
                if ($raw !== '' && (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 999999999999)) {
                    $errors[$name] = "$label must be a number (0 or more).";
                }
                break;
            case 'candidate':
                if ($raw !== '') {
                    $ok = array_filter(lookup_candidates(), fn($r) => (int) $r['id'] === (int) $raw);
                    if (!$ok) {
                        $errors[$name] = "Choose a valid $label.";
                    }
                }
                break;
        }
        if (!empty($f['required']) && $raw === '') {
            $errors[$name] = "$label is required.";
        }
        if (isset($f['max']) && mb_strlen($raw) > $f['max']) {
            $errors[$name] = $f['type'] === 'richtext'
                ? "$label is too long (" . number_format(mb_strlen($raw)) . ' characters with formatting, the limit is ' . number_format($f['max']) . '). Shorten it or use "Paste as text".'
                : "$label must be at most {$f['max']} characters.";
        }
        if (in_array($f['type'], ['client', 'user', 'requirement', 'candidate', 'submission'], true)) {
            $data[$name] = $raw === '' ? null : (int) $raw;
        } else {
            $data[$name] = $raw === '' ? null : $raw;
        }
    }

    // Module specific rules
    if ($key === 'candidates' && !$errors) {
        // v1.6: duplicates are checked against the Candidate Database (email + both phone numbers)
        candidate_profile_rules($data, $in, $existing, $errors);
    }
    if ($key === 'clients' && empty($errors['name'])) {
        $st = db()->prepare('SELECT 1 FROM clients WHERE name = ? AND id <> ?');
        $st->execute([$data['name'], $existing['id'] ?? 0]);
        if ($st->fetchColumn()) {
            $errors['name'] = 'A client with this name already exists.';
        }
    }
    if ($key === 'submissions' && !$errors) {
        submission_rules($data, $in, $existing, $errors);
    }
    if ($key === 'requirements' && !$errors) {
        requirement_link_clients($data);
    }
    if ($key === 'placements' && !$errors) {
        placement_rules($data, $existing, $errors);
    }
    return [$data, $errors];
}

/** Thrown when a new tracker candidate matches one database profile and the user has not confirmed it yet. */
class ProfileMatch extends RuntimeException
{
    public array $profile = [];
}

/**
 * Candidate Tracker rows belong to a Candidate Database profile (one person, many requirements).
 *  - New row: one matching profile -> link to it (after the user confirms, or automatically in CSV import);
 *    no match -> a new profile is created; several matches -> the user must choose in the Candidate Database.
 *  - The same profile cannot be on the same requirement twice.
 *  - Edit: the new email / numbers must not belong to a different profile.
 */
function candidate_profile_rules(array &$data, array $in, ?array $existing, array &$errors): void
{
    $email = $data['email'] ?? null;
    $phone = $data['phone'] ?? null;
    $alt = $data['alternate_phone'] ?? null;
    $ownProfile = (int) ($existing['profile_id'] ?? 0);
    $profileId = $ownProfile;
    $hits = cdb_find_duplicates($email, $phone, $alt, $ownProfile);
    $field = $email && $hits && cdb_email_key($email) === cdb_email_key($hits[0]['email']) ? 'email' : 'phone';
    if ($ownProfile) {
        if ($hits) {
            $errors[$field] = "This " . cdb_duplicate_reason($hits[0], $email, $phone, $alt) . " belongs to another Candidate Database profile ({$hits[0]['profile_code']} {$hits[0]['full_name']}).";
            return;
        }
    } elseif (count($hits) > 1) {
        $errors[$field] = 'Several Candidate Database profiles share these contact details (' . implode(', ', array_column($hits, 'profile_code')) . '). Open the Candidate Database and add the right profile to the requirement from there.';
        return;
    } elseif ($hits) {
        $use = (string) ($in['use_profile'] ?? '');
        if ($use !== 'auto' && (int) $use !== (int) $hits[0]['id']) {
            $ex = new ProfileMatch("Possible duplicate: {$hits[0]['profile_code']} {$hits[0]['full_name']} has the same " . cdb_duplicate_reason($hits[0], $email, $phone, $alt) . '.');
            $ex->profile = ['id' => (int) $hits[0]['id'], 'profile_code' => $hits[0]['profile_code'], 'full_name' => $hits[0]['full_name']];
            throw $ex;
        }
        $profileId = (int) $hits[0]['id'];
    }
    if ($profileId) {
        $st = db()->prepare('SELECT cand_code FROM candidates WHERE profile_id = ? AND requirement_id <=> ? AND deleted_at IS NULL AND id <> ? LIMIT 1');
        $st->execute([$profileId, $data['requirement_id'] ?? null, $existing['id'] ?? 0]);
        if ($code = $st->fetchColumn()) {
            $errors['requirement_id'] = ($data['requirement_id'] ?? null)
                ? "This candidate is already linked to this requirement ($code). Choose another requirement."
                : "This candidate is already in the tracker without a requirement ($code).";
            return;
        }
    }
    $data['__profile_id'] = $profileId; // 0 = create a new profile on save
}

/**
 * End Client and Payroll Company are free text. When the typed name matches a
 * Client Directory entry, the old end_client_id / payroll_client_id links are set too,
 * so client counts, delete checks and "submit directly to the end client" keep working.
 */
function requirement_link_clients(array &$data): void
{
    $find = function (?string $name): ?int {
        if ($name === null || $name === '') {
            return null;
        }
        $st = db()->prepare('SELECT id FROM clients WHERE deleted_at IS NULL AND LOWER(name) = LOWER(?) LIMIT 1');
        $st->execute([$name]);
        $id = $st->fetchColumn();
        return $id ? (int) $id : null;
    };
    if (array_key_exists('end_client', $data)) {
        $data['end_client_id'] = $find($data['end_client']);
    }
    if (array_key_exists('payroll_company', $data)) {
        $data['payroll_client_id'] = $find($data['payroll_company']);
    }
}

/**
 * The client submission rule from the dashboard notice:
 * profiles always go to the requirement's direct client (e.g. Unity Minds),
 * never to the end client (e.g. Symbiosis) unless the requirement has
 * "direct submission authorised" set by someone with Approve permission.
 */
function submission_rules(array &$data, array $in, ?array $existing, array &$errors): void
{
    $st = db()->prepare('SELECT r.*, c.type AS client_type FROM requirements r JOIN clients c ON c.id = r.client_id WHERE r.id = ? AND r.deleted_at IS NULL');
    $st->execute([$data['requirement_id']]);
    $req = $st->fetch();
    if (!$req) {
        $errors['requirement_id'] = 'Choose a valid requirement.';
        return;
    }
    $direct = in_array((string) ($in['submit_direct'] ?? ''), ['1', 'on', 'yes', 'true'], true);
    if ($direct) {
        if (!(int) $req['direct_submit_authorized']) {
            $errors['submit_direct'] = 'Direct submission to the end client is not authorised for this requirement. Submit to the direct client only.';
            return;
        }
        if (!$req['end_client_id']) {
            $errors['submit_direct'] = 'The end client "' . ($req['end_client'] ?: '—') . '" is not in the Client Directory. Add it under Clients (same name) and save the requirement again before submitting directly.';
            return;
        }
        $data['submitted_to_client_id'] = (int) $req['end_client_id'];
    } else {
        if ($req['client_type'] === 'End Client' && !(int) $req['direct_submit_authorized']) {
            $errors['requirement_id'] = 'This requirement lists an end client as its direct client. Fix the requirement first: submit to the direct client only.';
            return;
        }
        $data['submitted_to_client_id'] = (int) $req['client_id'];
    }
    $data['end_client_id'] = $req['end_client_id'] ? (int) $req['end_client_id'] : null;

    $dup = db()->prepare('SELECT sub_code FROM submissions WHERE candidate_id = ? AND requirement_id = ? AND deleted_at IS NULL AND id <> ?');
    $dup->execute([$data['candidate_id'], $data['requirement_id'], $existing['id'] ?? 0]);
    if ($code = $dup->fetchColumn()) {
        $errors['candidate_id'] = "This candidate is already submitted for this requirement ($code).";
        return;
    }
    if ($existing) {
        return; // v1.9.5: the checks below are for new submissions only (older records can still be edited)
    }
    submission_new_rules($data, $in, $req, $errors);
}

/**
 * v1.9.14: "Add Candidate" from a Client Requirements row.
 * Saves the Candidate Tracker entry (and its Candidate Database profile, through the normal candidate rules)
 * and creates the Client Submission for the same requirement, in ONE transaction: when the submission is
 * refused (duplicate, routing rule, same client recently) nothing is saved and the user sees why.
 * The usual checks all apply: CDB duplicate profile (ProfileMatch), same person on the requirement twice,
 * submission_rules() / submission_new_rules() (ClientDuplicate with a manager's reason).
 * Returns ['candidate' => row, 'submission' => row, 'email' => new-candidate email result].
 */
function candidate_add_and_submit(int $requirementId, array $in, array $files): array
{
    $req = entity_find('requirements', $requirementId, true); // recruiter scope: only requirements this user can see
    if (!$req) {
        throw new DomainException('Requirement not found, or you do not have access to it.');
    }
    $in['requirement_id'] = (string) $requirementId; // fixed: the row the button was clicked on
    $status = (string) ($in['submission_status'] ?? '');
    if (!in_array($status, SUBMISSION_STATUSES, true)) {
        $status = entity('submissions')['fields']['status']['default'] ?? 'Submitted';
    }

    $pdo = db();
    $pdo->beginTransaction();
    $candId = 0;
    try {
        $cand = entity_save('candidates', 0, $in, $files, false); // email only after the commit below
        $candId = (int) $cand['id'];
        $subIn = [
            'candidate_id'    => (string) $candId,
            'requirement_id'  => (string) $requirementId,
            'status'          => $status,
            'recruiter_id'    => (string) ($cand['recruiter_id'] ?? ''),
            'followup_date'   => (string) ($in['submission_followup'] ?? ''),
            'notes'           => '',
            'override_reason' => (string) ($in['override_reason'] ?? ''),
        ];
        try {
            $sub = entity_save('submissions', 0, $subIn, [], false);
        } catch (ValidationError $ve) {
            // Submission errors point at fields that are not on the candidate form: show them on the requirement
            $msg = implode(' ', array_unique(array_values($ve->errors))) ?: $ve->getMessage();
            $ex = new ValidationError('The client submission could not be created: ' . $msg . ' Nothing was saved.');
            $ex->errors = ['requirement_id' => $msg];
            throw $ex;
        }
        $pdo->commit();
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) {
            if ($candId) {
                // the resume file of the rolled-back tracker entry is not needed any more
                $st = $pdo->prepare('SELECT resume_file FROM candidates WHERE id = ?');
                $st->execute([$candId]);
                $file = $st->fetchColumn();
            }
            $pdo->rollBack();
            if (!empty($file)) {
                @unlink(UPLOAD_DIR . '/' . basename($file));
            }
        }
        throw $t;
    }
    $cand = entity_find('candidates', $candId) ?? $cand;
    log_activity('submissions', 'add', "Added from requirement {$req['req_code']}: {$cand['cand_code']} {$cand['full_name']} submitted as {$sub['sub_code']}", (int) $sub['id']);
    $email = null;
    try {
        $email = notify_new_candidate($candId); // same "new candidate" email as Add Candidate
    } catch (Throwable $t) {
        error_log('[' . date('c') . '] new candidate email: ' . $t->getMessage());
    }
    return ['candidate' => $cand, 'submission' => $sub, 'email' => $email];
}

/** v1.9.5: how many days back a submission of the same person to the same client counts as a duplicate. */
const DUPLICATE_CLIENT_DAYS_DEFAULT = 90;

/** v1.9.5: thrown when the same person went to the same client recently; a manager may submit again with a reason. */
class ClientDuplicate extends RuntimeException
{
    public bool $canOverride = false;
}

/**
 * v1.9.5 rules for a NEW submission:
 *  1. The tracker entry must belong to the chosen requirement (no mixing of candidate and requirement).
 *  2. The same person (Candidate Database profile) cannot be submitted twice to one requirement, through any tracker entry.
 *  3. The same person sent to the same client or end client in the last N days (other requirements): recruiters are
 *     stopped; managers (all-records view) may submit again with a reason, which is kept in the status history.
 * The submission's recruiter defaults to the recruiter of the tracker entry.
 */
function submission_new_rules(array &$data, array $in, array $req, array &$errors): void
{
    $st = db()->prepare('SELECT id, cand_code, full_name, requirement_id, profile_id, recruiter_id FROM candidates WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$data['candidate_id']]);
    $cand = $st->fetch();
    if (!$cand) {
        $errors['candidate_id'] = 'Choose a valid candidate.';
        return;
    }
    if ((int) $cand['requirement_id'] !== (int) $data['requirement_id']) {
        $errors['candidate_id'] = $cand['requirement_id']
            ? "{$cand['cand_code']} {$cand['full_name']} is in the tracker for another requirement. Choose the tracker entry for {$req['req_code']}, or add this person to {$req['req_code']} from the Candidate Database first."
            : "{$cand['cand_code']} {$cand['full_name']} is not linked to a requirement. Edit the candidate and choose {$req['req_code']} first, then submit.";
        return;
    }
    $profileId = (int) $cand['profile_id'];
    if ($profileId) {
        $st = db()->prepare('SELECT s.sub_code, c.cand_code FROM submissions s JOIN candidates c ON c.id = s.candidate_id
                             WHERE c.profile_id = ? AND s.requirement_id = ? AND s.deleted_at IS NULL LIMIT 1');
        $st->execute([$profileId, $data['requirement_id']]);
        if ($hit = $st->fetch()) {
            $errors['candidate_id'] = "This person is already submitted for {$req['req_code']} ({$hit['sub_code']}, tracker entry {$hit['cand_code']}).";
            return;
        }
        // Same person, same client (as Submit To or as End Client), other requirement, recent
        $rawDays = setting('duplicate_client_days'); // 0 = check switched off (setting_int() would treat 0 as "not set")
        $days = $rawDays === null ? DUPLICATE_CLIENT_DAYS_DEFAULT : max(0, (int) $rawDays);
        $clients = array_values(array_unique(array_filter([(int) $data['submitted_to_client_id'], (int) ($data['end_client_id'] ?? 0)])));
        if ($days > 0 && $clients) {
            $inList = implode(',', array_fill(0, count($clients), '?'));
            $st = db()->prepare("SELECT s.sub_code, s.submitted_at, s.status, r.req_code, sc.name AS client_name, ec.name AS end_client_name
                                 FROM submissions s JOIN candidates c ON c.id = s.candidate_id JOIN requirements r ON r.id = s.requirement_id
                                 JOIN clients sc ON sc.id = s.submitted_to_client_id LEFT JOIN clients ec ON ec.id = s.end_client_id
                                 WHERE c.profile_id = ? AND s.deleted_at IS NULL AND s.submitted_at >= (NOW() - INTERVAL ? DAY)
                                   AND (s.submitted_to_client_id IN ($inList) OR s.end_client_id IN ($inList))
                                 ORDER BY s.submitted_at DESC LIMIT 1");
            $st->execute(array_merge([$profileId, $days], $clients, $clients));
            if ($hit = $st->fetch()) {
                $to = $hit['client_name'] . ($hit['end_client_name'] ? " (end client {$hit['end_client_name']})" : '');
                $msg = "{$cand['full_name']} was already submitted to $to on " . fmt_date($hit['submitted_at']) . " for {$hit['req_code']} ({$hit['sub_code']}, {$hit['status']}), within the last $days days.";
                $reason = trim((string) ($in['override_reason'] ?? ''));
                if (!sees_all()) {
                    $errors['candidate_id'] = $msg . ' Ask your manager to submit this profile again if the client has asked for it.';
                    return;
                }
                if ($reason === '') {
                    $ex = new ClientDuplicate($msg . ' To submit again, give a reason.');
                    $ex->canOverride = true;
                    throw $ex;
                }
                $data['__history_note'] = mb_substr("Submitted again within $days days of {$hit['sub_code']}: $reason", 0, 500);
            }
        }
    }
    if (empty($data['recruiter_id']) && $cand['recruiter_id']) {
        $data['recruiter_id'] = (int) $cand['recruiter_id'];
    }
}

/* ---------------- Resume upload ---------------- */

/** "8M" / "1G" / "512K" (php.ini) -> bytes */
function ini_bytes(string $v): int
{
    $v = trim($v);
    $n = (float) $v;
    return (int) match (strtoupper(substr($v, -1))) { 'G' => $n * 1073741824, 'M' => $n * 1048576, 'K' => $n * 1024, default => $n };
}

/** Largest resume (MB) that will actually work: the Settings value, capped by the server's PHP upload limits. */
function resume_limit_mb(): int
{
    $server = min(array_filter([ini_bytes((string) ini_get('upload_max_filesize')), ini_bytes((string) ini_get('post_max_size'))]) ?: [PHP_INT_MAX]);
    $serverMb = max(1, (int) floor($server / 1048576));
    return max(1, min(setting_int('resume_max_mb', 5), $serverMb));
}

/** Upload folder status for the Settings page. */
function resume_dir_status(): array
{
    $exists = is_dir(UPLOAD_DIR);
    return ['exists' => $exists, 'writable' => $exists && is_writable(UPLOAD_DIR), 'limit_mb' => resume_limit_mb(),
            'server' => ini_get('upload_max_filesize') . ' / ' . ini_get('post_max_size'), 'setting_mb' => setting_int('resume_max_mb', 5)];
}

/**
 * Checks the first bytes of the file, so the check works even on hosts without
 * the fileinfo extension and with browsers that send odd MIME types.
 */
function resume_content_ok(string $path, string $ext): bool
{
    $head = (string) @file_get_contents($path, false, null, 0, 1024);
    return match ($ext) {
        'pdf'  => str_contains($head, '%PDF-'),
        'doc'  => str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"),
        'docx' => str_starts_with($head, "PK\x03\x04"),
        default => false,
    };
}

/**
 * Validates and stores an uploaded resume. Returns [storedName, originalName] or throws InvalidArgumentException.
 * v1.9.6: $dir / $noun let the same checks store a client JD file (folder uploads/client-jd).
 */
function store_resume(array $file, ?string $dir = null, string $noun = 'resume'): array
{
    $dir ??= UPLOAD_DIR;
    $folder = 'uploads/' . basename($dir);
    $say = fn(string $m): string => $noun === 'resume' ? $m : strtr($m, [
        'The resume' => 'The ' . $noun, 'Resume must' => ucfirst($noun) . ' must', 'the resume' => 'the ' . $noun,
        'for resumes (uploads/resumes)' => "for $noun files ($folder)", 'save resumes' => "save $noun files", 'uploads/resumes' => $folder]);
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $msg = match ($file['error'] ?? 0) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The resume is larger than the server allows (' . resume_limit_mb() . ' MB).',
            UPLOAD_ERR_PARTIAL => 'The resume upload did not finish. Try again.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'The server could not store the upload (temporary folder problem). Ask your hosting provider to check PHP uploads.',
            UPLOAD_ERR_EXTENSION => 'A server extension blocked the upload.',
            default => 'The resume could not be uploaded.',
        };
        throw new InvalidArgumentException($say($msg));
    }
    $maxMb = resume_limit_mb();
    if ($file['size'] > $maxMb * 1024 * 1024) {
        throw new InvalidArgumentException($say("The resume must be $maxMb MB or smaller."));
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
    ];
    if (!isset($allowed[$ext])) {
        throw new InvalidArgumentException($say('Resume must be a PDF, DOC or DOCX file.'));
    }
    if (!is_uploaded_file($file['tmp_name']) || !resume_content_ok($file['tmp_name'], $ext)) {
        throw new InvalidArgumentException($say('The file content does not look like a ' . strtoupper($ext) . ' document. Save it again as PDF or DOCX and retry.'));
    }
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        error_log('[' . date('c') . '] resume upload: folder missing and could not be created: ' . $dir);
        throw new InvalidArgumentException($say('The server folder for resumes (uploads/resumes) is missing. Ask the administrator to create it.'));
    }
    if (!is_writable($dir)) {
        error_log('[' . date('c') . '] resume upload: folder not writable: ' . $dir);
        throw new InvalidArgumentException($say('The server cannot save resumes: the uploads/resumes folder is not writable. Ask the administrator to set its permissions to 755.'));
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        error_log('[' . date('c') . '] resume upload: move_uploaded_file failed into ' . $dir);
        throw new InvalidArgumentException($say('The server could not save the resume. Please try again or ask the administrator to check the uploads/resumes folder.'));
    }
    @chmod($dir . '/' . $stored, 0644);
    $original = preg_replace('/[^\w.\- ()]+/u', '_', basename($file['name']));
    return [$stored, mb_substr($original, 0, 200)];
}

/**
 * v1.9.58: a multiple file input (name="x[]") as a list of single-file arrays, like $_FILES['resume'].
 * Empty slots (no file chosen) are left out; a single (non-array) file input also works.
 */
function upload_list($field): array
{
    if (!is_array($field) || !isset($field['name'])) {
        return [];
    }
    if (!is_array($field['name'])) {
        return ($field['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$field];
    }
    $list = [];
    foreach (array_keys($field['name']) as $i) {
        $one = ['name' => $field['name'][$i] ?? '', 'type' => $field['type'][$i] ?? '', 'tmp_name' => $field['tmp_name'][$i] ?? '',
                'error' => $field['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => (int) ($field['size'][$i] ?? 0)];
        if ($one['error'] !== UPLOAD_ERR_NO_FILE) {
            $list[] = $one;
        }
    }
    return $list;
}

/**
 * v1.9.58: sample resumes of a requirement, oldest first. $only = just these ids (still limited to this requirement).
 * Rows hold stored_file, which must never be sent to the browser: use requirement_samples_public() for that.
 */
function requirement_samples(int $requirementId, ?array $only = null): array
{
    if (!samples_ready() || $requirementId <= 0 || ($only !== null && !$only)) {
        return [];
    }
    $sql = 'SELECT s.id, s.stored_file, s.original_name, s.file_size, s.created_at, u.full_name AS uploaded_by_name
            FROM requirement_sample_resumes s LEFT JOIN users u ON u.id = s.uploaded_by WHERE s.requirement_id = ?';
    $bind = [$requirementId];
    if ($only !== null) {
        $only = array_values(array_map('intval', $only));
        $sql .= ' AND s.id IN (' . implode(',', array_fill(0, count($only), '?')) . ')';
        $bind = array_merge($bind, $only);
    }
    $st = db()->prepare($sql . ' ORDER BY s.id');
    $st->execute($bind);
    return $st->fetchAll();
}

/** v1.9.58: the sample resume list for the browser (no stored file names). */
function requirement_samples_public(int $requirementId): array
{
    return array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['original_name'], 'size' => (int) $r['file_size'],
                                'created_at' => $r['created_at'], 'by' => $r['uploaded_by_name']], requirement_samples($requirementId));
}

/* ---------------- Create / update ---------------- */

/** Saves a record. Returns the saved (public) row. Throws InvalidArgumentException with ->errors on validation failure. */
function entity_save(string $key, int $id, array $in, array $files = [], bool $notify = true): array
{
    $def = entity($key);
    $existing = $id ? entity_find($key, $id, true) : null;
    if ($id && !$existing) {
        throw new DomainException('Record not found, or you do not have access to it.');
    }
    [$data, $errors] = entity_validate($key, $in, $existing);

    // Resume
    $newResume = null;
    if ($key === 'candidates' && !empty($files['resume']) && ($files['resume']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && !$errors) {
        try {
            $newResume = store_resume($files['resume']);
        } catch (InvalidArgumentException $ex) {
            $errors['resume'] = $ex->getMessage();
        }
    }
    // v1.9.6: client JD file on a requirement (stored like resumes, in uploads/client-jd)
    $newJd = null;
    $jdNote = null;
    if ($key === 'requirements' && array_key_exists('jd_source', $data) && !$errors) {
        $jdUpload = !empty($files['jd_file']) && ($files['jd_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $removeJd = $existing && !$jdUpload && !empty($in['remove_jd_file']) && !empty($existing['jd_file']);
        if ($jdUpload) {
            try {
                $newJd = store_resume($files['jd_file'], jd_dir(), 'JD file');
            } catch (InvalidArgumentException $ex) {
                $errors['jd_file'] = $ex->getMessage();
            }
        }
        // v1.9.8: text and file are both optional; jd_source just records whether a file is attached
        $hasFile = $newJd || ($existing && !empty($existing['jd_file']) && !$removeJd);
        $data['jd_source'] = $hasFile && !$errors ? 'file' : 'text';
        if ($errors && $existing && !$newJd) {
            $data['jd_source'] = $existing['jd_source'] ?? 'text';
        }
        if ($errors && $newJd) {
            @unlink(jd_dir() . '/' . $newJd[0]);
            $newJd = null;
        }
        if (!$errors && $newJd) {
            [$data['jd_file'], $data['jd_original']] = $newJd;
            if (trim((string) ($data['job_description'] ?? '')) === '') {
                // v1.9.8: typed text wins; the file's text fills the JD only when the text box is empty,
                // so search, matching and the job post preview keep working
                $read = resume_extract_text(jd_dir() . '/' . $newJd[0], pathinfo($newJd[0], PATHINFO_EXTENSION));
                $text = trim(preg_replace("/[ \t]+\n/", "\n", (string) ($read['text'] ?? '')));
                if ($text !== '') {
                    $data['job_description'] = mb_substr($text, 0, 100000);
                    $jdNote = 'The JD text was filled in from ' . $newJd[1] . '.';
                } else {
                    $jdNote = 'The JD file was saved, but no text could be read from it (it may be a scanned image). Paste the JD text too if you want it searchable.';
                }
            } else {
                $jdNote = 'The JD file was saved. Your typed job description was kept.';
            }
        } elseif (!$errors && $removeJd) {
            $data['jd_file'] = null;
            $data['jd_original'] = null;
        }
    }
    // v1.9.58: sample resumes (any number, PDF / DOC / DOCX) at the bottom of the requirement form
    $newSamples = [];    // [stored, original, size] of files saved in this request
    $removeSamples = []; // rows the user took off with the x on their chip
    if ($key === 'requirements' && isset($def['fields']['sample_resumes']) && !$errors) {
        $uploads = upload_list($files['sample_resumes'] ?? null);
        $removeIds = array_values(array_unique(array_filter(array_map('intval', (array) ($in['remove_sample_ids'] ?? [])))));
        if ($existing && $removeIds) {
            $removeSamples = requirement_samples($id, $removeIds); // only rows of this requirement
        }
        $kept = $existing ? count(requirement_samples($id)) - count($removeSamples) : 0;
        if ($uploads && $kept + count($uploads) > SAMPLE_RESUMES_MAX) {
            $errors['sample_resumes'] = 'A requirement can hold up to ' . SAMPLE_RESUMES_MAX . ' sample resumes'
                . ($kept ? " ($kept already saved)" : '') . '. Remove some files and save again.';
        } else {
            foreach ($uploads as $f) {
                try {
                    $stored = store_resume($f, samples_dir(), 'sample resume');
                    $newSamples[] = [$stored[0], $stored[1], (int) ($f['size'] ?? 0)];
                } catch (InvalidArgumentException $ex) {
                    $errors['sample_resumes'] = basename((string) $f['name']) . ': ' . $ex->getMessage();
                    break;
                }
            }
        }
    }
    $recruiterSet = $data['__recruiters'] ?? null;
    $profileId = $data['__profile_id'] ?? null;
    $contactSets = $data['__contacts'] ?? [];
    $historyNote = $data['__history_note'] ?? null;
    unset($data['__recruiters'], $data['__profile_id'], $data['__contacts'], $data['__history_note']);
    $oldRecruiters = $existing && $key === 'requirements' ? requirement_recruiter_ids($id) : [];
    if ($errors) {
        // v1.9.58: nothing is saved, so no uploaded file of this request may stay behind
        foreach ($newSamples as $ns) {
            @unlink(samples_dir() . '/' . $ns[0]);
        }
        if ($newJd) {
            @unlink(jd_dir() . '/' . $newJd[0]);
        }
        $ex = new ValidationError('Please fix the highlighted fields.');
        $ex->errors = $errors;
        throw $ex;
    }
    if ($newResume) {
        [$data['resume_file'], $data['resume_original']] = $newResume;
    } elseif ($key === 'candidates' && $existing && !empty($in['remove_resume'])) {
        $data['resume_file'] = null;
        $data['resume_original'] = null;
    }

    $pdo = db();
    $ownTx = !$pdo->inTransaction(); // v1.9.14: inside candidate_add_and_submit() the caller owns the transaction
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        if ($key === 'candidates' && $profileId !== null) {
            if ($profileId === 0) {
                // New person: create the shared Candidate Database profile first
                $profileData = array_intersect_key($data, array_flip(CDB_SHARED_COLUMNS)) + cdb_tracker_extra($data);
                $profileId = cdb_insert($profileData, 'tracker');
            } elseif ($existing && (int) $existing['profile_id'] === $profileId) {
                // Edit: keep the profile (and the person's other requirement rows) in step
                $profile = cdb_find($profileId);
                if ($profile) {
                    cdb_update($profileId, array_intersect_key($data, array_flip(CDB_SHARED_COLUMNS)) + cdb_tracker_extra($data), $profile);
                }
            }
            $data['profile_id'] = $profileId;
        }
        if ($existing) {
            $sets = [];
            $bind = [];
            foreach ($data as $col => $val) {
                $sets[] = "`$col` = ?";
                $bind[] = $val;
            }
            if ($key === 'requirements') {
                $sets[] = '`updated_at` = NOW()'; // v1.9.30: every saved edit moves the requirement to the top (created_at is never changed)
            }
            $bind[] = $id;
            $pdo->prepare("UPDATE {$def['table']} SET " . implode(', ', $sets) . ' WHERE id = ?')->execute($bind);
        } else {
            $data['created_by'] = (int) current_user()['id'];
            if ($def['code_col']) {
                $data[$def['code_col']] = 'TMP-' . bin2hex(random_bytes(6));
            }
            $cols = array_keys($data);
            $pdo->prepare("INSERT INTO {$def['table']} (`" . implode('`, `', $cols) . '`) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')')
                ->execute(array_values($data));
            $id = (int) $pdo->lastInsertId();
            if ($def['code_col']) {
                $pdo->prepare("UPDATE {$def['table']} SET {$def['code_col']} = ? WHERE id = ?")->execute([sprintf($def['code_format'], $id), $id]);
            }
        }

        if ($key === 'requirements' && ($newSamples || $removeSamples)) {
            // v1.9.58: sample resume rows go in the same transaction as the requirement
            if ($removeSamples) {
                $ids = array_column($removeSamples, 'id');
                $pdo->prepare('DELETE FROM requirement_sample_resumes WHERE requirement_id = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')
                    ->execute(array_merge([$id], $ids));
            }
            $ins = $pdo->prepare('INSERT INTO requirement_sample_resumes (requirement_id, stored_file, original_name, file_size, uploaded_by) VALUES (?,?,?,?,?)');
            foreach ($newSamples as [$stored, $original, $size]) {
                $ins->execute([$id, $stored, $original, $size, (int) current_user()['id']]);
            }
        }

        if ($key === 'clients' && $contactSets && client_contacts_ready()) {
            foreach ($contactSets as $kind => $list) {
                client_contacts_store($pdo, $id, $kind, $list);
            }
        }

        if ($key === 'requirements' && $recruiterSet !== null) {
            // Sync the Assigned Recruiters list (removes only people taken off this requirement)
            if ($recruiterSet) {
                $in = implode(',', array_fill(0, count($recruiterSet), '?'));
                $pdo->prepare("DELETE FROM requirement_recruiters WHERE requirement_id = ? AND user_id NOT IN ($in)")->execute(array_merge([$id], $recruiterSet));
            } else {
                $pdo->prepare('DELETE FROM requirement_recruiters WHERE requirement_id = ?')->execute([$id]);
            }
            $ins = $pdo->prepare('INSERT IGNORE INTO requirement_recruiters (requirement_id, user_id, assigned_by) VALUES (?,?,?)');
            foreach ($recruiterSet as $uid) {
                $ins->execute([$id, $uid, current_user()['id']]);
            }
        }

        if ($key === 'submissions') {
            $old = $existing['status'] ?? null;
            if ($old !== $data['status']) {
                $pdo->prepare('INSERT INTO submission_history (submission_id, old_status, new_status, note, user_id) VALUES (?,?,?,?,?)')
                    ->execute([$id, $old, $data['status'], $existing ? 'Status changed' : ($historyNote ?? 'Submitted'), current_user()['id']]);
            }
            if (!$existing) {
                // Move the candidate forward in the pipeline
                $pdo->prepare("UPDATE candidates SET status = 'Submitted' WHERE id = ? AND status IN ('New','Screening','Shortlisted')")->execute([$data['candidate_id']]);
            }
        }
        if ($key === 'placements') {
            placement_in_transaction($pdo, $id, $data, $existing); // v1.9: submission -> Joined, candidate -> Placed
        }
        if ($ownTx) {
            $pdo->commit();
        }
    } catch (Throwable $t) {
        if ($ownTx) {
            $pdo->rollBack();
        }
        if ($newResume) {
            @unlink(UPLOAD_DIR . '/' . $newResume[0]);
        }
        if ($newJd) {
            @unlink(jd_dir() . '/' . $newJd[0]);
        }
        foreach ($newSamples as $ns) {
            @unlink(samples_dir() . '/' . $ns[0]);
        }
        throw $t;
    }

    // v1.9.58: removed sample resume files go only after the database change succeeded
    foreach ($removeSamples as $rs) {
        @unlink(samples_dir() . '/' . basename($rs['stored_file']));
    }

    // v1.9.6: the old JD file goes only after the database change succeeded
    if ($key === 'requirements' && $existing && !empty($existing['jd_file']) && array_key_exists('jd_file', $data)) {
        @unlink(jd_dir() . '/' . basename($existing['jd_file']));
    }
    // Old resume file is removed only after the database change succeeded
    if ($key === 'candidates' && $existing && !empty($existing['resume_file']) && array_key_exists('resume_file', $data)) {
        @unlink(UPLOAD_DIR . '/' . basename($existing['resume_file']));
    }
    // v1.9.5: a person already in the tracker for another requirement keeps their resume, CTC and PAN on the new entry
    if ($key === 'candidates' && !$existing && $profileId && !$newResume) {
        try {
            cdb_carry_over($id, (int) $profileId);
        } catch (Throwable $t) {
            error_log('[' . date('c') . '] resume carry-over: ' . $t->getMessage());
        }
    }
    // v1.9: keep the resume text (for search) in step with the file. A reading problem never undoes the save.
    if ($key === 'candidates' && array_key_exists('resume_file', $data)) {
        try {
            resume_text_store($id, $data['resume_file']);
        } catch (Throwable $t) {
            error_log('[' . date('c') . '] resume text: ' . $t->getMessage());
        }
    }

    $saved = entity_find($key, $id) ?? ['id' => $id];
    if ($newSamples || $removeSamples) {
        // v1.9.58: e.g. "3 sample resumes saved. 1 sample resume removed."
        $plural = fn(int $n): string => $n . ' sample resume' . ($n === 1 ? '' : 's');
        $jdNote = trim(($jdNote ?? '') . ($newSamples ? ' ' . $plural(count($newSamples)) . ' saved.' : '') . ($removeSamples ? ' ' . $plural(count($removeSamples)) . ' removed.' : ''));
        log_activity('requirements', 'upload', 'Sample resumes on ' . ($saved['req_code'] ?? ('#' . $id)) . ': '
            . ($newSamples ? 'added ' . implode(', ', array_column($newSamples, 1)) : '')
            . ($newSamples && $removeSamples ? '; ' : '') . ($removeSamples ? 'removed ' . implode(', ', array_column($removeSamples, 'original_name')) : ''), $id);
    }
    if ($jdNote) {
        $saved['_notice'] = $jdNote;
    }
    $label = entity_label($key, $saved);
    log_activity($key, $existing ? 'edit' : 'add', ($existing ? 'Updated ' : 'Added ') . $def['singular'] . ' ' . $label, $id);

    // v1.9.3: one "new candidate" email, only for a new record added through Add Candidate (not edit, not import).
    if ($key === 'candidates' && !$existing && $notify) {
        try {
            $saved['_email'] = notify_new_candidate($id);
        } catch (Throwable $t) {
            error_log('[' . date('c') . '] new candidate email: ' . $t->getMessage());
        }
    }

    // Recruiter email: only now, after the requirement is committed. A mail failure never undoes the save.
    if ($key === 'requirements' && $notify && $recruiterSet !== null) {
        // New requirement: everyone assigned gets "assigned". Edit: newly added recruiters get "assigned",
        // recruiters who were already on it get "updated" (only when a detail changed). Removed ones get nothing.
        $plan = [];
        $changed = $existing ? requirement_changed_fields($existing, $data) : [];
        foreach ($recruiterSet as $uid) {
            if (!$existing) {
                $plan[$uid] = 'new';
            } elseif (!in_array($uid, $oldRecruiters, true)) {
                $plan[$uid] = 'reassigned';
            } elseif ($changed) {
                $plan[$uid] = 'updated';
            }
        }
        if ($plan) {
            $saved['_email'] = notify_requirement_recruiters($id, $plan, $changed);
        }
    }
    return $saved;
}

function entity_label(string $key, array $row): string
{
    return match ($key) {
        'requirements' => ($row['req_code'] ?? '') . ' ' . ($row['title'] ?? ''),
        'candidates'   => ($row['cand_code'] ?? '') . ' ' . ($row['full_name'] ?? ''),
        'submissions'  => ($row['sub_code'] ?? '') . ' (' . ($row['candidate_name'] ?? '') . ' → ' . ($row['requirement_code'] ?? '') . ')',
        'clients'      => $row['name'] ?? '',
        default        => '#' . ($row['id'] ?? ''),
    };
}

/* ---------------- Delete (soft) ---------------- */

/** Reasons the record cannot be deleted (empty array = OK). */
function entity_dependencies(string $key, int $id): array
{
    $count = function (string $sql) use ($id): int {
        $st = db()->prepare($sql);
        $st->execute(array_fill(0, substr_count($sql, '?'), $id));
        return (int) $st->fetchColumn();
    };
    $deps = [];
    if ($key === 'clients') {
        if ($n = $count('SELECT COUNT(*) FROM requirements WHERE deleted_at IS NULL AND (client_id = ? OR end_client_id = ? OR payroll_client_id = ?)')) {
            $deps[] = "$n requirement(s) use this client";
        }
        if ($n = $count('SELECT COUNT(*) FROM submissions WHERE deleted_at IS NULL AND (submitted_to_client_id = ? OR end_client_id = ?)')) {
            $deps[] = "$n submission(s) were sent to this client";
        }
    }
    if ($key === 'requirements' && ($n = $count('SELECT COUNT(*) FROM submissions WHERE deleted_at IS NULL AND requirement_id = ?'))) {
        $deps[] = "$n submission(s) are recorded against this requirement";
    }
    if ($key === 'candidates' && ($n = $count('SELECT COUNT(*) FROM submissions WHERE deleted_at IS NULL AND candidate_id = ?'))) {
        $deps[] = "$n submission(s) are recorded for this candidate";
    }
    return $deps;
}

function entity_delete(string $key, int $id): array
{
    $def = entity($key);
    $row = entity_find($key, $id, true);
    if (!$row) {
        throw new DomainException('Record not found, or you do not have access to it.');
    }
    if ($deps = entity_dependencies($key, $id)) {
        throw new DomainException('This ' . $def['singular'] . ' cannot be deleted because ' . implode(' and ', $deps) . '. Delete or move those first.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($key === 'clients') {
            // Free the unique name so a new client can reuse it
            $pdo->prepare("UPDATE clients SET deleted_at = NOW(), status = 'Inactive', name = LEFT(CONCAT(name, ' [deleted #', id, ']'), 150) WHERE id = ?")->execute([$id]);
        } else {
            $pdo->prepare("UPDATE {$def['table']} SET deleted_at = NOW() WHERE id = ?")->execute([$id]);
        }
        if ($key === 'requirements') {
            $pdo->prepare('UPDATE candidates SET requirement_id = NULL WHERE requirement_id = ?')->execute([$id]);
        }
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }
    log_activity($key, 'delete', 'Deleted ' . $def['singular'] . ' ' . entity_label($key, $row), $id);
    return $row;
}

class ValidationError extends InvalidArgumentException
{
    public array $errors = [];
}

/* ---------------- CSV ---------------- */

/** Column => header for exports. */
function export_columns(string $key): array
{
    $cols = match ($key) {
        'requirements' => ['req_code' => 'Requirement ID', 'client_req_id' => 'Client Requirement ID', 'title' => 'Job Title', 'client_name' => 'Submit To', 'end_client_name' => 'End Client',
            'payroll_name' => 'Payroll Company', 'employment_type' => 'Employment Type', 'industry' => 'Industry', 'experience' => 'Experience', 'location' => 'Location', 'work_mode' => 'Work Mode',
            'shift' => 'Shift', 'budget' => 'Budget / Commercial Terms', 'joining' => 'Joining Timeline', 'interview_process' => 'Interview Process',
            'certification' => 'Mandatory Certification', 'skills' => 'Mandatory Skills', 'preferred_skills' => 'Preferred Skills', 'job_description' => 'Full Job Description',
            'responsibilities' => 'Roles and Responsibilities', 'candidate_requirements' => 'Candidate Requirements', 'client_instructions' => 'Additional Client Instructions', 'openings' => 'Openings', 'status' => 'Status',
            'recruiter_name' => 'Assigned Recruiters', 'recruiter_email' => 'Recruiter Emails', 'direct_submit_authorized' => 'Direct Submission Authorised', 'notes' => 'Internal Recruiter Instructions', 'created_at' => 'Created'],
        'candidates' => ['cand_code' => 'Candidate ID', 'full_name' => 'Candidate Name', 'email' => 'Email', 'phone' => 'Phone', 'alternate_phone' => 'Secondary Number',
            'requirement_code' => 'Requirement', 'requirement_title' => 'Requirement Title', 'sourced_on' => 'Date', 'current_company' => 'Current Company',
            'experience' => 'Experience', 'relevant_experience' => 'Relevant Experience', 'certification' => 'Certification / Verification',
            'notice_period' => 'Notice Period', 'preferred_locations' => 'Preferred Location', 'current_location' => 'Current Location', 'current_ctc' => 'Current CTC', 'expected_ctc' => 'Expected CTC',
            'status' => 'Candidate Status', 'recruiter_name' => 'Assigned Recruiter', 'skills' => 'Skills', 'profile_summary' => 'Candidate Profile Summary', 'notes' => 'Notes', 'last_contacted_at' => 'Last Contacted',
            'last_contacted_by_name' => 'Last Contacted By', 'created_at' => 'Created'],
        'submissions' => ['sub_code' => 'Submission ID', 'candidate_name' => 'Candidate', 'requirement_code' => 'Requirement', 'requirement_title' => 'Requirement Title',
            'client_name' => 'Submitted To', 'end_client_name' => 'End Client', 'status' => 'Status', 'followup_date' => 'Next Follow-up',
            'recruiter_name' => 'Recruiter', 'notes' => 'Client Feedback / Notes', 'submitted_at' => 'Submitted At'],
        'placements' => ['plc_code' => 'Placement ID', 'candidate_name' => 'Candidate', 'candidate_code' => 'Candidate ID', 'sub_code' => 'Submission ID',
            'requirement_code' => 'Requirement', 'requirement_title' => 'Requirement Title', 'client_name' => 'Client', 'end_client_name' => 'End Client',
            'start_date' => 'Start Date', 'end_date' => 'End Date', 'status' => 'Status', 'rate_type' => 'Rate Type', 'currency' => 'Currency',
            'bill_rate' => 'Bill Rate', 'pay_rate' => 'Pay Rate', 'margin' => 'Margin', 'margin_pct' => 'Margin %', 'recruiter_name' => 'Recruiter', 'notes' => 'Notes',
            'created_at' => 'Created'],
        'clients' => ['name' => 'Client Name', 'type' => 'Relationship', 'contact_person' => 'Contact Person', 'email' => 'Primary Email', 'phone' => 'Primary Phone',
            'all_emails' => 'All Emails', 'all_phones' => 'All Phone Numbers',
            'location' => 'Location', 'status' => 'Status', 'notes' => 'Notes', 'created_at' => 'Created'],
    };
    // v1.9.13: column of migration 017 only once it is imported
    if (!reqid_ready()) {
        unset($cols['client_req_id']);
    }
    // v1.9.22: column of migration 018 only once it is imported
    if (!shift_ready()) {
        unset($cols['shift']);
    }
    // v1.9.11: columns of migration 016 only once it is imported
    if (!rich_ready()) {
        unset($cols['responsibilities'], $cols['candidate_requirements'], $cols['client_instructions'], $cols['profile_summary']);
    }
    // v1.9.2: personal data only for HR Director accounts
    if ($key === 'candidates' && sees_all()) {
        $cols += ['dob' => 'Date of Birth', 'pan_number' => 'PAN Card'];
    }
    return $cols;
}

function csv_cell($v): string
{
    $v = (string) ($v ?? '');
    // Prevent spreadsheet formula injection
    if ($v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        $v = "'" . $v;
    }
    return '"' . str_replace('"', '""', $v) . '"';
}

function send_csv(string $filename, array $headers, iterable $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM so Excel opens it correctly
    echo implode(',', array_map('csv_cell', $headers)) . "\r\n";
    foreach ($rows as $r) {
        echo implode(',', array_map('csv_cell', $r)) . "\r\n";
    }
    exit;
}

/** Columns accepted by import for each module: header (lower-case) => field. */
function import_map(string $key): array
{
    $def = entity($key);
    $map = [];
    foreach ($def['fields'] as $name => $f) {
        if (!empty($f['virtual']) || $f['type'] === 'file' || in_array($f['type'], ['jdfile', 'jdsource'], true)) {
            continue;
        }
        $map[mb_strtolower($f['label'])] = $name;
        $map[$name] = $name;
    }
    // Friendly aliases matching the export headers
    $aliases = [
        'requirements' => ['submit to' => 'client_id', 'client' => 'client_id', 'client requirement id' => 'client_req_id', 'client req id' => 'client_req_id', // v1.9.13
                           'assigned recruiter' => 'recruiter_ids', 'recruiter' => 'recruiter_ids', 'recruiters' => 'recruiter_ids', 'direct submission authorised' => 'direct_submit_authorized',
                           'skills' => 'skills', 'skills (comma separated)' => 'skills', 'full job description' => 'job_description', 'job description' => 'job_description', 'client jd' => 'job_description',
                           // v1.9.11: old export header of the recruiter instructions
                           'instructions / notes' => 'notes', 'notes' => 'notes', 'instructions' => 'notes', 'roles and responsibilities' => 'responsibilities', 'responsibilities' => 'responsibilities'],
        'candidates'   => ['requirement' => 'requirement_id', 'assigned recruiter' => 'recruiter_id', 'recruiter' => 'recruiter_id', 'name' => 'full_name',
                           'candidate name' => 'full_name', 'mobile number' => 'phone', 'mobile' => 'phone', 'secondary number' => 'alternate_phone', 'alternate number' => 'alternate_phone',
                           'preferred locations' => 'preferred_locations', 'preferred location(s)' => 'preferred_locations',
                           // v1.9.2: headers of the team's candidate sheet
                           'contact number' => 'phone', 'contact no' => 'phone', 'email id' => 'email', 'email address' => 'email', 'skill' => 'skills',
                           'years of experience' => 'experience', 'total experience' => 'experience', 'relevant exp' => 'relevant_experience',
                           'notice period in days' => 'notice_period', 'dob' => 'dob', 'date of birth' => 'dob', 'pan' => 'pan_number', 'pan number' => 'pan_number',
                           'pan no' => 'pan_number', 'company' => 'current_company'],
        'clients'      => ['relationship' => 'type', 'name' => 'name', 'email' => 'email', 'emails' => 'email', 'primary email' => 'email', 'all emails' => 'email',
                           'email id' => 'email', 'phone' => 'phone', 'phones' => 'phone', 'primary phone' => 'phone', 'all phone numbers' => 'phone',
                           'contact number' => 'phone', 'mobile' => 'phone'], // v1.9.4: several values in one cell, separated by ; or ,
    ];
    return $map + ($aliases[$key] ?? []);
}

/** Turns names/codes in a CSV row into the ids the validator expects. */
function import_resolve(string $key, array $row): array
{
    $def = entity($key);
    foreach ($def['fields'] as $name => $f) {
        $v = trim((string) ($row[$name] ?? ''));
        if ($v === '' || ctype_digit($v)) {
            continue;
        }
        if ($f['type'] === 'client') {
            $st = db()->prepare('SELECT id FROM clients WHERE name = ? AND deleted_at IS NULL');
            $st->execute([$v]);
            $row[$name] = (string) ($st->fetchColumn() ?: 'invalid');
        } elseif ($f['type'] === 'users') {
            $ids = [];
            foreach (preg_split('/\s*[,;]\s*/', $v) as $nm) {
                if ($nm === '' || strcasecmp($nm, 'Unassigned') === 0) {
                    continue;
                }
                $st = db()->prepare('SELECT id FROM users WHERE full_name = ? OR username = ? OR email = ? LIMIT 1');
                $st->execute([$nm, $nm, $nm]);
                $ids[] = (string) ($st->fetchColumn() ?: '-1');
            }
            $row[$name] = implode(',', $ids);
        } elseif ($f['type'] === 'user') {
            if (strcasecmp($v, 'Unassigned') === 0) {
                $row[$name] = '';
                continue;
            }
            $st = db()->prepare('SELECT id FROM users WHERE full_name = ? OR username = ? OR email = ? LIMIT 1');
            $st->execute([$v, $v, $v]);
            $row[$name] = (string) ($st->fetchColumn() ?: 'invalid');
        } elseif ($f['type'] === 'requirement') {
            $st = db()->prepare('SELECT id FROM requirements WHERE (req_code = ? OR title = ?) AND deleted_at IS NULL LIMIT 1');
            $st->execute([$v, $v]);
            $row[$name] = (string) ($st->fetchColumn() ?: 'invalid');
        }
    }
    return $row;
}

/** Imports a CSV upload. Returns ['imported'=>n, 'failed'=>[[line, message]...]]. */
function entity_import(string $key, string $path): array
{
    $fh = fopen($path, 'r');
    if (!$fh) {
        throw new RuntimeException('Could not read the uploaded file.');
    }
    $header = fgetcsv($fh, 0, ',', '"', '');
    if (!$header) {
        throw new InvalidArgumentException('The CSV file is empty.');
    }
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
    $map = import_map($key);
    $cols = [];
    foreach ($header as $i => $h) {
        $h = mb_strtolower(trim((string) $h));
        if (isset($map[$h])) {
            $cols[$i] = $map[$h];
        }
    }
    if (!$cols) {
        throw new InvalidArgumentException('No recognised columns. Download the template to see the expected headers.');
    }
    $imported = 0;
    $failed = [];
    $line = 1;
    while (($csv = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $line++;
        if ($line > 5001) {
            $failed[] = [$line, 'Stopped: at most 5000 rows per import.'];
            break;
        }
        if (count(array_filter($csv, fn($c) => trim((string) $c) !== '')) === 0) {
            continue;
        }
        $row = [];
        foreach ($cols as $i => $field) {
            $row[$field] = ltrim((string) ($csv[$i] ?? ''), "'");
        }
        if ($key === 'candidates') {
            $row['use_profile'] = 'auto'; // one matching Candidate Database profile is linked automatically
        }
        try {
            entity_save($key, 0, import_resolve($key, $row), [], false); // bulk import: no per-row emails
            $imported++;
        } catch (ValidationError $ve) {
            $failed[] = [$line, implode(' ', $ve->errors)];
        } catch (DomainException $de) {
            $failed[] = [$line, $de->getMessage()];
        }
    }
    fclose($fh);
    log_activity($key, 'import', "Imported $imported $key from CSV" . ($failed ? ' (' . count($failed) . ' rows failed)' : ''));
    return ['imported' => $imported, 'failed' => $failed];
}

/* ---------------- Page config for the front-end ---------------- */

/** Field definitions + filter options the JS needs to build toolbars and forms. */
function module_page_config(string $key): array
{
    $def = entity($key);
    $fields = [];
    foreach ($def['fields'] as $name => $f) {
        if (!empty($f['perm']) && !can($key, $f['perm'])) {
            continue;
        }
        if (!empty($f['suggest_from']) && $key === 'requirements') {
            // Suggestions only (Client Directory names of that type + names typed before); any text is accepted
            $col = $name === 'end_client' ? 'end_client' : 'payroll_company';
            $st = db()->prepare("SELECT name FROM clients WHERE deleted_at IS NULL AND type = ?
                                 UNION SELECT DISTINCT $col FROM requirements WHERE deleted_at IS NULL AND $col IS NOT NULL AND $col <> '' ORDER BY 1 LIMIT 200");
            $st->execute([$f['suggest_from']]);
            $f['suggest'] = $st->fetchAll(PDO::FETCH_COLUMN);
        }
        $fields[] = ['name' => $name] + array_intersect_key($f, array_flip(['label', 'type', 'required', 'options', 'wide', 'suggest', 'client_type', 'default', 'max', 'placeholder', 'recruiter', 'col', 'rows', 'section', 'sensitive', 'kind', 'height', 'blank']));
    }
    $filters = [];
    $statusField = $def['fields']['status'] ?? null;
    if ($statusField) {
        $filters[] = ['name' => 'status', 'label' => 'All statuses', 'options' => array_map(fn($o) => ['value' => $o, 'label' => $o], $statusField['options'])];
    }
    if ($key === 'clients') {
        $filters[] = ['name' => 'type', 'label' => 'All relationships', 'options' => array_map(fn($o) => ['value' => $o, 'label' => $o], CLIENT_TYPES)];
    }
    if (in_array($key, ['requirements', 'submissions', 'placements'], true)) {
        $filters[] = ['name' => 'client_id', 'label' => $key === 'requirements' ? 'All direct clients' : 'All submitted-to clients',
            'options' => array_map(fn($c) => ['value' => (string) $c['id'], 'label' => $c['name']], array_values(array_filter(lookup_clients(), fn($c) => $c['type'] === 'Direct Client' || $key !== 'requirements')))];
    }
    if (in_array($key, ['candidates', 'submissions'], true)) {
        $filters[] = ['name' => 'requirement_id', 'label' => 'All requirements',
            'options' => array_map(fn($r) => ['value' => (string) $r['id'], 'label' => $r['req_code'] . ' — ' . $r['title']], lookup_requirements())];
    }
    if ($key === 'candidates') {
        $stale = setting_int('followup_stale_days', 5);
        $days = array_values(array_unique(array_merge([3, 5, 7, 14, 30], [$stale])));
        sort($days);
        $filters[] = ['name' => 'contact', 'label' => 'Any last contact',
            'options' => array_merge([['value' => 'none', 'label' => 'Never contacted']],
                array_map(fn($d) => ['value' => (string) $d, 'label' => "Not contacted in $d+ days"], $days))];
    }
    if ($def['owner_col'] && sees_all()) {
        $filters[] = ['name' => 'recruiter_id', 'label' => 'All recruiters',
            'options' => array_merge([['value' => 'none', 'label' => 'Unassigned']], array_map(fn($u) => ['value' => (string) $u['id'], 'label' => $u['full_name']], lookup_users()))];
    }
    return [
        'module'   => $key,
        'singular' => $def['singular'],
        'fields'   => $fields,
        'filters'  => $filters,
        'rowsPerPage' => setting_int('rows_per_page', 10), // v1.9.9 DataTables page length
        'defaultSort' => ['key' => $def['default_sort'][0], 'dir' => $def['default_sort'][1]], // v1.9.12: shown as the sorted column on first load
        'statuses' => $statusField['options'] ?? [], // v1.9.12: inline status drop-down in the list
        'reqLink'  => $key === 'candidates' && can('requirements', 'view'), // v1.9.31: Requirement IDs in the tracker open the Requirements page in a new tab
        'can'      => array_fill_keys(array_filter(PERMISSION_ACTIONS, fn($a) => can($key, $a)), true) ?: (object) [],
        'canAssign'=> false, // recruiters are assigned in the Add / Edit form
        'importable' => !in_array($key, ['submissions', 'placements'], true) && ($key !== 'candidates' || sees_all()), // candidate bulk import: HR Director accounts only
        'resumeMaxMb' => resume_limit_mb(),
        'postMaxMb'   => max(1, (int) floor((ini_bytes((string) ini_get('post_max_size')) ?: 8388608) / 1048576)), // v1.9.58: all files of one save together
        'samplesMax'  => SAMPLE_RESUMES_MAX,
        'company'  => (string) setting('company_name', 'Neeha IT Services'), // signature line of the job post preview
        // v1.7 bulk actions: ops this user may run on this list, and the users a manager may assign
        'bulk'     => array_keys(array_filter(bulk_ops($key), fn($act, $op) => can($key, $act) && ($op !== 'recruiter' || sees_all()), ARRAY_FILTER_USE_BOTH)),
        'assignees'=> $def['owner_col'] && sees_all() ? array_map(fn($u) => ['id' => (int) $u['id'], 'name' => $u['full_name']], lookup_users()) : [],
    ];
}
