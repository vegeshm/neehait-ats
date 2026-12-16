<?php
/**
 * Candidate Database (v1.6): one shared profile per person.
 *  - candidate_profiles holds the person (Excel import + Add Candidate).
 *  - candidates (the Candidate Tracker) holds one row per person per requirement,
 *    linked by candidates.profile_id, so the history of every opening is kept.
 * Duplicates are checked on the email and on both phone numbers.
 * Salary, date of birth and gender are returned and saved for HR Director
 * accounts only (sees_all()); this is enforced here, on the server.
 */
defined('APP_ROOT') or exit;

const CDB_PAGE_SIZE = 25;
const CDB_IMPORT_CHUNK = 500; // rows per request: the browser sends any size of sheet in parts of this size

/**
 * Profile fields: name => [label, max length, type, group, import header aliases].
 * Groups: top (summary), contact, skills, professional, education, title, notes, private (HR Director only).
 */
function cdb_fields(): array
{
    return [
        'full_name'            => ['Candidate Name', 150, 'text', 'top', ['candidate name', 'name', 'full name']],
        'email'                => ['Email', 190, 'email', 'contact', ['email id', 'email', 'e-mail', 'email address']],
        'phone'                => ['Mobile Number', 40, 'phone', 'contact', ['mobile number', 'mobile', 'mobile no', 'mobile no.', 'phone', 'phone number', 'contact number']],
        'alternate_phone'      => ['Secondary Number', 40, 'phone', 'contact', ['secondary number', 'alternate number', 'alternate phone', 'alternate mobile', 'alternate mobile number', 'other number']],
        'designation'          => ['Designation', 200, 'text', 'top', ['designation', 'current designation']],
        'company'              => ['Company', 200, 'text', 'top', ['company', 'current company', 'current employer', 'employer']],
        'experience'           => ['Experience (years)', 60, 'text', 'top', ['years of exp.', 'years of exp', 'experience', 'total experience', 'years of experience', 'work experience']],
        'current_location'     => ['Current Location', 150, 'text', 'top', ['location', 'current location', 'city']],
        'preferred_locations'  => ['Preferred Locations', 500, 'text', 'professional', ['preferred location', 'preferred locations']],
        'skills'               => ['Skills (comma separated)', 10000, 'textarea', 'skills', ['skills', 'key skills', 'skill set']],
        'job_role'             => ['Role', 200, 'text', 'professional', ['role', 'job role']],
        'functional_area'      => ['Functional Area', 200, 'text', 'professional', ['functional area']],
        'industry'             => ['Industry', 200, 'text', 'professional', ['industry']],
        'previous_designation' => ['Previous Designation', 200, 'text', 'professional', ['previous designation']],
        'notice_period'        => ['Availability / Notice Period', 100, 'text', 'professional', ['notice period', 'availability']],
        'certification'        => ['Certification', 200, 'text', 'professional', ['certification', 'certifications']],
        'education'            => ['Education', 2000, 'textarea', 'education', ['education', 'qualification', 'highest qualification']],
        'profile_title'        => ['Original profile title', 1000, 'textarea', 'title', ['title', 'profile title', 'resume headline', 'headline']],
        'notes'                => ['Recruiter notes', 5000, 'textarea', 'notes', ['notes', 'remarks']],
        'salary_lakhs'         => ['Salary in lakhs', 40, 'text', 'private', ['salary in lakhs', 'salary', 'current salary', 'annual salary', 'ctc']],
        'dob'                  => ['Date of birth (DD-MM-YYYY)', 40, 'date', 'private', ['dob', 'date of birth', 'birth date']],
        'gender'               => ['Gender', 20, 'text', 'private', ['gender']],
    ];
}

/** Fields only HR Director accounts may see or change. */
function cdb_private_fields(): array
{
    return array_keys(array_filter(cdb_fields(), fn($f) => $f[3] === 'private'));
}

/** HR Director = a user who sees every recruiter's records. */
function cdb_is_director(): bool
{
    return sees_all();
}

/** Bulk Excel import: needs the Import permission AND an HR Director account. */
function cdb_can_import(): bool
{
    return can('candidate_database', 'import') && cdb_is_director();
}

/* ---------------- Duplicate keys ---------------- */

function cdb_email_key(?string $email): ?string
{
    $e = mb_strtolower(trim((string) $email));
    return $e === '' ? null : $e;
}

/** Last 10 digits (Indian mobile without +91 / 0); shorter numbers are kept whole. */
function cdb_phone_key(?string $phone): ?string
{
    $d = preg_replace('/\D+/', '', (string) $phone);
    if (strlen($d) < 6) {
        return null;
    }
    return strlen($d) > 10 ? substr($d, -10) : $d;
}

/** "6", "6.5", "6 Years 3 Months", "6y 6m" -> 6.0 / 6.5 / 6.3 / 6.5; null when there is no number. */
function cdb_experience_years(?string $text): ?float
{
    $t = mb_strtolower(trim((string) $text));
    if ($t === '' || !preg_match('/\d/', $t)) {
        return null;
    }
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:y|yr|yrs|year|years)\b.*?(\d+)\s*(?:m|mo|mos|month|months)\b/', $t, $m)) {
        return round(min(99.9, (float) $m[1] + ((int) $m[2]) / 12), 1);
    }
    if (preg_match('/^(\d+)\s*(?:m|mo|mos|month|months)\b/', $t, $m)) {
        return round(min(99.9, ((int) $m[1]) / 12), 1);
    }
    preg_match('/\d+(?:\.\d+)?/', $t, $m);
    return round(min(99.9, (float) $m[0]), 1);
}

/** Possible duplicate profiles: same email, or either number equal to either number. */
function cdb_find_duplicates(?string $email, ?string $phone, ?string $alt, int $excludeId = 0): array
{
    $or = [];
    $bind = [];
    if ($k = cdb_email_key($email)) {
        $or[] = 'email_key = ?';
        $bind[] = $k;
    }
    $phones = array_values(array_unique(array_filter([cdb_phone_key($phone), cdb_phone_key($alt)])));
    foreach ($phones as $p) {
        $or[] = 'phone_key = ?';
        $or[] = 'alt_phone_key = ?';
        array_push($bind, $p, $p);
    }
    if (!$or) {
        return [];
    }
    $bind[] = $excludeId;
    $st = db()->prepare('SELECT id, profile_code, full_name, email, phone, alternate_phone, designation, current_location
                         FROM candidate_profiles WHERE deleted_at IS NULL AND (' . implode(' OR ', $or) . ') AND id <> ? ORDER BY id LIMIT 10');
    $st->execute($bind);
    return $st->fetchAll();
}

/** Which contact matched, for messages. */
function cdb_duplicate_reason(array $hit, ?string $email, ?string $phone, ?string $alt): string
{
    $why = [];
    if (($k = cdb_email_key($email)) && $k === cdb_email_key($hit['email'])) {
        $why[] = 'email';
    }
    $mine = array_filter([cdb_phone_key($phone), cdb_phone_key($alt)]);
    $theirs = array_filter([cdb_phone_key($hit['phone']), cdb_phone_key($hit['alternate_phone'])]);
    if (array_intersect($mine, $theirs)) {
        $why[] = 'phone number';
    }
    return $why ? implode(' and ', $why) : 'contact details';
}

/* ---------------- Validation & saving ---------------- */

/**
 * Cleans profile input. Private fields are taken only from HR Director accounts;
 * for everyone else they are dropped (existing values stay untouched).
 * Returns [data, errors].
 */
/**
 * $import = true (Excel rows): text longer than a field is shortened instead of rejected, and a
 * date of birth that cannot be read is left empty, so one odd cell never skips the candidate.
 */
function cdb_validate(array $in, bool $requireContact = true, bool $import = false): array
{
    $data = [];
    $errors = [];
    $director = cdb_is_director();
    foreach (cdb_fields() as $name => [$label, $max, $type, $group]) {
        if ($group === 'private' && !$director) {
            continue;
        }
        if (!array_key_exists($name, $in)) {
            continue;
        }
        $v = is_scalar($in[$name]) ? trim(str_replace("\0", '', (string) $in[$name])) : '';
        if ($type !== 'textarea') {
            $v = preg_replace('/\s+/u', ' ', $v);
        }
        if ($type !== 'date' && mb_strlen($v) > $max) {
            if (!$import || in_array($type, ['email', 'phone'], true)) {
                $errors[$name] = "$label must be at most $max characters.";
                continue;
            }
            $v = rtrim(mb_substr($v, 0, $max));
        }
        if ($v !== '' && $type === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $errors[$name] = 'Enter a valid email address.';
            continue;
        }
        if ($v !== '' && $type === 'phone' && !preg_match('/^[0-9 +()\-.\/]{6,40}$/', $v)) {
            $errors[$name] = "Enter a valid $label (digits, spaces, + - ( ) only).";
            continue;
        }
        if ($v !== '' && $type === 'date') {
            $d = cdb_parse_date($v);
            if (!$d && !$import) {
                $errors[$name] = 'Enter the date of birth as DD-MM-YYYY.';
                continue;
            }
            $v = (string) $d;
        }
        $data[$name] = $v === '' ? null : $v;
    }
    if (array_key_exists('full_name', $data) && empty($data['full_name'])) {
        $errors['full_name'] = 'Candidate Name is required.';
    }
    if ($requireContact && empty($errors['email']) && empty($data['email']) && empty($data['phone']) && empty($data['alternate_phone'])) {
        $errors['email'] = 'Enter an email or a mobile number, so duplicates can be checked.';
    }
    return [$data, $errors];
}

/**
 * Date of birth in any common form -> YYYY-MM-DD for MySQL (shown as DD-MM-YYYY), or null.
 * Accepts DD-MM-YYYY, DD/MM/YYYY, DD.MM.YYYY (also 1-4-1990 and 2-digit years), YYYY-MM-DD,
 * 12-Apr-1990, 12 April 1990, Apr 12, 1990, any of these followed by a time
 * ("1990-04-12 00:00:00", "12/04/1990 10:30 AM"), and Excel date numbers (33000).
 * Day comes before month (Indian format); MM/DD is used only when the first number is above 12.
 */
function cdb_parse_date(string $v): ?string
{
    $v = trim($v);
    $v = preg_replace('/(?:[ T]+\d{1,2}:\d{2}(?::\d{2})?(?:\.\d+)?\s*(?:am|pm)?(?:Z|[+-]\d{2}:?\d{2})?)$/i', '', $v);
    $v = trim($v, " ,");
    $ok = function (int $y, int $m, int $d): ?string {
        if ($y < 100) {
            $y += $y > (int) date('y') ? 1900 : 2000;
        }
        if ($y < 1900 || !checkdate($m, $d, $y)) {
            return null;
        }
        $s = sprintf('%04d-%02d-%02d', $y, $m, $d);
        return $s <= date('Y-m-d') ? $s : null;
    };
    if (preg_match('/^\d{4,5}(?:\.\d+)?$/', $v) && (float) $v > 1000 && (float) $v < 80000) {   // Excel serial date
        [$y, $mo, $d] = array_map('intval', explode('-', gmdate('Y-m-d', ((int) floor((float) $v) - 25569) * 86400)));
        return $ok($y, $mo, $d);
    }
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $v, $m)) {
        return $ok((int) $m[1], (int) $m[2], (int) $m[3]);
    }
    if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2}|\d{4})$/', $v, $m)) {
        return $ok((int) $m[3], (int) $m[2], (int) $m[1]) ?? $ok((int) $m[3], (int) $m[1], (int) $m[2]);
    }
    $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
    if (preg_match('/^(\d{1,2})(?:st|nd|rd|th)?[\s\-\/.]+([a-z]{3,9})[\s\-\/.,]+(\d{2}|\d{4})$/i', $v, $m) && isset($months[strtolower(substr($m[2], 0, 3))])) {
        return $ok((int) $m[3], $months[strtolower(substr($m[2], 0, 3))], (int) $m[1]);
    }
    if (preg_match('/^([a-z]{3,9})[\s\-\/.]+(\d{1,2})(?:st|nd|rd|th)?[\s,]+(\d{4})$/i', $v, $m) && isset($months[strtolower(substr($m[1], 0, 3))])) {
        return $ok((int) $m[3], $months[strtolower(substr($m[1], 0, 3))], (int) $m[2]);
    }
    return null;
}

/** YYYY-MM-DD -> DD-MM-YYYY for display and forms. */
function cdb_dob_display(?string $ymd): ?string
{
    return $ymd && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $ymd, $m) ? "$m[3]-$m[2]-$m[1]" : $ymd;
}

/** Adds the derived duplicate keys / experience number to a data array. */
function cdb_derive(array &$data, ?array $existing = null): void
{
    $get = fn($k) => array_key_exists($k, $data) ? $data[$k] : ($existing[$k] ?? null);
    $data['email_key'] = cdb_email_key($get('email'));
    $data['phone_key'] = cdb_phone_key($get('phone'));
    $data['alt_phone_key'] = cdb_phone_key($get('alternate_phone'));
    $data['experience_years'] = cdb_experience_years($get('experience'));
}

/** Inserts a profile (data already validated). Returns the new id. */
function cdb_insert(array $data, string $source, ?string $batch = null): int
{
    cdb_derive($data);
    $data['source'] = $source;
    $data['import_batch'] = $batch;
    $data['created_by'] = (int) current_user()['id'];
    $data['profile_code'] = 'TMP-' . bin2hex(random_bytes(6));
    $cols = array_keys($data);
    db()->prepare('INSERT INTO candidate_profiles (`' . implode('`, `', $cols) . '`) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')')
        ->execute(array_values($data));
    $id = (int) db()->lastInsertId();
    db()->prepare('UPDATE candidate_profiles SET profile_code = ? WHERE id = ?')->execute([sprintf('CDB-%05d', $id), $id]);
    return $id;
}

/** Tracker columns that mirror profile columns (kept in step both ways). */
const CDB_SHARED_COLUMNS = ['full_name', 'email', 'phone', 'alternate_phone', 'current_location', 'preferred_locations', 'experience', 'skills', 'certification', 'notice_period', 'dob'];

/** v1.9.2: tracker columns stored under another name on the profile (tracker current_company = profile company). */
function cdb_tracker_extra(array $trackerData): array
{
    return array_key_exists('current_company', $trackerData) ? ['company' => $trackerData['current_company']] : [];
}

/** Updates a profile and copies the shared columns that changed to its tracker rows. */
function cdb_update(int $id, array $data, array $existing): void
{
    $changed = [];
    foreach ($data as $k => $v) {
        if ((string) ($existing[$k] ?? '') !== (string) ($v ?? '')) {
            $changed[$k] = $v;
        }
    }
    if (!$changed) {
        return;
    }
    cdb_derive($changed, $existing);
    $changed['updated_by'] = (int) current_user()['id'];
    $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($changed)));
    db()->prepare("UPDATE candidate_profiles SET $sets WHERE id = ?")->execute([...array_values($changed), $id]);

    $shared = array_intersect_key($changed, array_flip(CDB_SHARED_COLUMNS));
    if ($shared) {
        $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($shared)));
        db()->prepare("UPDATE candidates SET $sets WHERE profile_id = ? AND deleted_at IS NULL")->execute([...array_values($shared), $id]);
    }
    if (array_key_exists('company', $changed)) {
        db()->prepare('UPDATE candidates SET current_company = ? WHERE profile_id = ? AND deleted_at IS NULL')->execute([$changed['company'], $id]);
    }
}

/** Raw profile row (no permission filtering). */
function cdb_find(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM candidate_profiles WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** What the browser may see: drops keys, audit columns and (for non-directors) private fields. */
function cdb_public(array $row): array
{
    unset($row['email_key'], $row['phone_key'], $row['alt_phone_key'], $row['deleted_at'], $row['source_candidate_id'], $row['import_batch']);
    if (!cdb_is_director()) {
        foreach (cdb_private_fields() as $f) {
            unset($row[$f]);
        }
    } elseif (!empty($row['dob'])) {
        $row['dob'] = cdb_dob_display($row['dob']); // DD-MM-YYYY
    }
    return $row;
}

/* ---------------- Search ---------------- */

/**
 * Splits the keyword box into search terms (v1.6.6).
 *  - "quoted phrases" stay together; everything else is split on commas AND spaces,
 *    so "java spring hyderabad" finds people who have all three words anywhere.
 *  - A mobile number (6+ digits, spaces / + / - allowed) is matched on the phone keys.
 *  - "5" or "5+" (with or without "years") is matched on the experience.
 *  - Filler words such as "years", "exp", "and" are ignored.
 * Returns [['text'|'phone'|'exp'|'exp_min', value], ...] (at most 12 terms).
 */
function cdb_keyword_terms(string $q): array
{
    $q = trim(mb_substr($q, 0, 500));
    if ($q === '') {
        return [];
    }
    $terms = [];
    // Whole box is a phone number, e.g. "+91 98765 43210"
    if (preg_match('/^[\d\s+\-().]+$/', $q) && strlen(preg_replace('/\D+/', '', $q)) >= 6) {
        $d = preg_replace('/\D+/', '', $q);
        return [['phone', strlen($d) > 10 ? substr($d, -10) : $d]];
    }
    if (preg_match_all('/"([^"]+)"/u', $q, $m)) {
        foreach ($m[1] as $phrase) {
            if (trim($phrase) !== '') {
                $terms[] = ['text', trim($phrase)];
            }
        }
        $q = preg_replace('/"[^"]*"?/u', ' ', $q);
    }
    $stop = ['years', 'year', 'yrs', 'yr', 'exp', 'experience', 'and', 'or', 'with', 'of', 'the', 'in', '&', '+', '-', '/', '|'];
    foreach (preg_split('/[\s,;]+/u', $q) as $tok) {
        $tok = trim($tok, " \t.:");
        if ($tok === '' || in_array(mb_strtolower($tok), $stop, true)) {
            continue;
        }
        if (preg_match('/^(\d{1,2}(?:\.\d+)?)(\+?)(?:yrs?|years?)?$/i', $tok, $m) && (float) $m[1] <= 60) {
            $terms[] = [$m[2] === '+' ? 'exp_min' : 'exp', (float) $m[1]];
        } elseif (preg_match('/^\+?\d{6,}$/', $tok)) {
            $d = preg_replace('/\D+/', '', $tok);
            $terms[] = ['phone', strlen($d) > 10 ? substr($d, -10) : $d];
        } else {
            $terms[] = ['text', $tok];
        }
    }
    return array_slice($terms, 0, 12);
}

/**
 * Search the database. Filters: skills (= keyword box, see cdb_keyword_terms()),
 * match (all|any keywords), location (current or preferred), min_exp,
 * requirement (to flag linked rows), page, per_page, sort + dir.
 * v1.9.17 (DataTables): column filters f_candidate, f_designation, f_location, f_experience,
 * created_from / created_to, and total_all (all profiles) for "filtered from N".
 * Every value is bound (prepared statements); LIKE is case-insensitive through the utf8mb4_unicode_ci collation.
 */
function cdb_search(array $p): array
{
    $where = ['p.deleted_at IS NULL'];
    $bind = [];
    $like = fn($s) => '%' . addcslashes((string) $s, '%_\\') . '%';
    $cols = ['p.full_name', 'p.email', 'p.phone', 'p.alternate_phone', 'p.skills', 'p.designation', 'p.company', 'p.current_location', 'p.preferred_locations',
             'p.experience', 'p.job_role', 'p.functional_area', 'p.industry', 'p.previous_designation', 'p.education', 'p.profile_title', 'p.certification', 'p.profile_code'];
    $terms = cdb_keyword_terms((string) ($p['skills'] ?? $p['q'] ?? ''));
    $any = ($p['match'] ?? '') === 'any';
    $parts = [];
    foreach ($terms as [$type, $val]) {
        switch ($type) {
            case 'phone':
                $parts[] = '(p.phone_key LIKE ? OR p.alt_phone_key LIKE ?)';
                array_push($bind, $like($val), $like($val));
                break;
            case 'exp':
                $parts[] = '(p.experience_years >= ? AND p.experience_years < ?)';
                array_push($bind, $val, floor($val) + 1);
                break;
            case 'exp_min':
                $parts[] = 'p.experience_years >= ?';
                $bind[] = $val;
                break;
            default:
                // v1.9: also the text of resumes uploaded for this person in the Candidate tracker
                $rt = v19_ready() ? ' OR EXISTS (SELECT 1 FROM candidates cx JOIN resume_texts rt ON rt.candidate_id = cx.id WHERE cx.profile_id = p.id AND cx.deleted_at IS NULL AND rt.content LIKE ?)' : '';
                $parts[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $cols)) . $rt . ')';
                array_push($bind, ...array_fill(0, count($cols) + ($rt ? 1 : 0), $like($val)));
        }
    }
    if ($parts) {
        $where[] = '(' . implode($any ? ' OR ' : ' AND ', $parts) . ')';
    }
    $loc = trim(mb_substr((string) ($p['location'] ?? ''), 0, 150));
    if ($loc !== '') {
        $where[] = '(p.current_location LIKE ? OR p.preferred_locations LIKE ?)';
        array_push($bind, $like($loc), $like($loc));
    }
    $min = trim((string) ($p['min_exp'] ?? ''));
    if ($min !== '' && is_numeric($min)) {
        $where[] = 'p.experience_years >= ?';
        $bind[] = (float) $min;
    }

    // v1.9.17: column filters under the DataTable headers ("contains", all combined with AND)
    $colFilters = [
        'f_candidate'   => ['p.full_name', 'p.profile_code', 'p.email', 'p.phone', 'p.alternate_phone'],
        'f_designation' => ['p.designation', 'p.company', 'p.skills', 'p.job_role'],
        'f_location'    => ['p.current_location', 'p.preferred_locations'],
    ];
    foreach ($colFilters as $param => $fcols) {
        $v = trim(mb_substr((string) ($p[$param] ?? ''), 0, 150));
        if ($v === '') {
            continue;
        }
        $digits = preg_replace('/\D+/', '', $v);
        if ($param === 'f_candidate' && preg_match('/^[\d\s+\-().]+$/', $v) && strlen($digits) >= 6) {
            // a mobile number typed with spaces / +91 is matched on the normalised phone keys
            $d = strlen($digits) > 10 ? substr($digits, -10) : $digits;
            $where[] = '(p.phone_key LIKE ? OR p.alt_phone_key LIKE ?)';
            array_push($bind, $like($d), $like($d));
            continue;
        }
        $where[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $fcols)) . ')';
        array_push($bind, ...array_fill(0, count($fcols), $like($v)));
    }
    $fx = trim(mb_substr((string) ($p['f_experience'] ?? ''), 0, 40));
    if ($fx !== '') {
        if (preg_match('/^(\d{1,2}(?:\.\d+)?)\s*(\+?)\s*(?:yrs?|years?)?$/i', $fx, $m)) {
            // "5" = 5 to 5.9 years, "5+" = 5 years or more
            if ($m[2] === '+') {
                $where[] = 'p.experience_years >= ?';
                $bind[] = (float) $m[1];
            } else {
                $where[] = '(p.experience_years >= ? AND p.experience_years < ?)';
                array_push($bind, (float) $m[1], floor((float) $m[1]) + 1);
            }
        } else {
            $where[] = 'p.experience LIKE ?';
            $bind[] = $like($fx);
        }
    }
    foreach (['created_from' => '>=', 'created_to' => '<'] as $param => $op) {
        $v = (string) ($p[$param] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v)) {
            $where[] = "p.created_at $op ?";
            $bind[] = $op === '<' ? date('Y-m-d', strtotime($v . ' +1 day')) : $v; // "to" includes that whole day
        }
    }

    $reqId = (int) ($p['requirement'] ?? 0);
    $sql = 'FROM candidate_profiles p WHERE ' . implode(' AND ', $where);

    $per = (int) ($p['per_page'] ?? CDB_PAGE_SIZE);
    $per = in_array($per, [10, 25, 50, 100], true) ? $per : CDB_PAGE_SIZE;
    $st = db()->prepare("SELECT COUNT(*) $sql");
    $st->execute($bind);
    $total = (int) $st->fetchColumn();
    $totalAll = count($where) === 1 ? $total : (int) db()->query('SELECT COUNT(*) FROM candidate_profiles WHERE deleted_at IS NULL')->fetchColumn();
    $pages = max(1, (int) ceil($total / $per));
    $page = min(max(1, (int) ($p['page'] ?? 1)), $pages);

    // Sort keys = the DataTable column keys; 'recent' (old drop-down value) is the same as created, newest first
    $sort = (string) ($p['sort'] ?? '');
    $dir = strtolower((string) ($p['dir'] ?? '')) === 'asc' ? 'ASC' : 'DESC';
    if ($sort === 'recent' || $sort === '') {
        [$sort, $dir] = ['created', 'DESC'];
    }
    $sorts = ['created' => "p.id $dir", 'name' => "p.full_name $dir, p.id DESC", 'designation' => "p.designation $dir, p.id DESC",
              'location' => "p.current_location $dir, p.id DESC", 'experience' => "p.experience_years $dir, p.id DESC"];
    if (!isset($sorts[$sort]) && $sort !== 'match') {
        [$sort, $dir] = ['created', 'DESC'];
    }
    $cols = "p.id, p.profile_code, p.full_name, p.designation, p.company, p.skills, p.current_location, p.preferred_locations, p.experience,
             p.experience_years, p.profile_title, p.certification, p.job_role, p.created_at,
             (SELECT COUNT(*) FROM candidates c WHERE c.profile_id = p.id AND c.deleted_at IS NULL AND c.requirement_id IS NOT NULL) AS link_count,
             (SELECT c.cand_code FROM candidates c WHERE c.profile_id = p.id AND c.deleted_at IS NULL AND c.requirement_id = ? LIMIT 1) AS linked_code";

    // v1.8: match score against the chosen requirement; "Best match" ranks the results by it
    $terms4match = function_exists('match_terms_for') ? match_terms_for($reqId) : null;
    if ($sort === 'match' && !$terms4match) {
        [$sort, $dir] = ['created', 'DESC'];
    }
    $ranked = false;
    $limited = false;
    if ($sort === 'match') {
        $st = db()->prepare("SELECT p.id, p.skills, p.designation, p.profile_title, p.certification, p.job_role, p.experience_years, p.current_location, p.preferred_locations
                             $sql ORDER BY p.id DESC LIMIT " . MATCH_RANK_LIMIT);
        $st->execute($bind);
        $scores = [];
        foreach ($st as $c) {
            $scores[(int) $c['id']] = match_score($c, $terms4match)['score'] ?? 0;
        }
        if ($dir === 'ASC') {
            asort($scores, SORT_NUMERIC);
        } else {
            arsort($scores, SORT_NUMERIC); // equal scores keep newest first (stable sort)
        }
        $limited = $total > MATCH_RANK_LIMIT;
        if ($limited) {
            $pages = (int) ceil(MATCH_RANK_LIMIT / $per);
            $page = min($page, $pages);
        }
        $ids = array_slice(array_keys($scores), ($page - 1) * $per, $per);
        $rows = [];
        if ($ids) {
            $st = db()->prepare("SELECT $cols FROM candidate_profiles p WHERE p.id IN (" . implode(',', $ids) . ')');
            $st->execute([$reqId]);
            $byId = [];
            foreach ($st as $r) {
                $byId[(int) $r['id']] = $r;
            }
            foreach ($ids as $id) {
                if (isset($byId[$id])) {
                    $rows[] = $byId[$id];
                }
            }
        }
        $ranked = true;
    } else {
        $st = db()->prepare("SELECT $cols $sql ORDER BY {$sorts[$sort]} LIMIT $per OFFSET " . (($page - 1) * $per));
        $st->execute([$reqId, ...$bind]);
        $rows = $st->fetchAll();
    }
    foreach ($rows as &$r) {
        if ($terms4match) {
            $m = match_score($r, $terms4match);
            $r['match'] = ['score' => $m['score'], 'matched' => array_slice($m['matched'], 0, 12), 'missing' => array_slice($m['missing'], 0, 12), 'parts' => $m['parts']];
        }
        $r['skills'] = mb_strimwidth((string) $r['skills'], 0, 220, '…');
        unset($r['experience_years'], $r['profile_title'], $r['job_role']);
    }
    unset($r);
    return ['rows' => $rows, 'total' => $total, 'total_all' => $totalAll, 'page' => $page, 'pages' => $pages, 'per_page' => $per,
            'sort' => $sort, 'dir' => strtolower($dir), 'terms' => count($terms),
            'ranked' => $ranked, 'rank_limited' => $limited, 'has_match' => (bool) $terms4match];
}

/** Requirement history of a profile: every opening it was linked to (all recruiters). */
function cdb_links(int $profileId): array
{
    $st = db()->prepare("SELECT c.id, c.cand_code, c.status, c.created_at, r.id AS requirement_id, r.req_code, r.title, r.status AS requirement_status,
                                u.full_name AS recruiter_name, c.recruiter_id,
                                (SELECT s.status FROM submissions s WHERE s.candidate_id = c.id AND s.deleted_at IS NULL ORDER BY s.id DESC LIMIT 1) AS submission_status
                         FROM candidates c LEFT JOIN requirements r ON r.id = c.requirement_id LEFT JOIN users u ON u.id = c.recruiter_id
                         WHERE c.profile_id = ? AND c.deleted_at IS NULL ORDER BY c.id DESC");
    $st->execute([$profileId]);
    $mine = owner_restriction();
    return array_map(function ($l) use ($mine) {
        $l['can_open'] = !$mine || (int) $l['recruiter_id'] === $mine;
        unset($l['recruiter_id']);
        return $l;
    }, $st->fetchAll());
}

/* ---------------- Link to a requirement ---------------- */

/**
 * Adds an existing profile to a requirement = a new Candidate Tracker row.
 * Recruiters can link only to requirements assigned to them (lookup_requirements()).
 * The new row belongs to the recruiter who linked it; for HR Director accounts it
 * goes to the requirement's primary recruiter. Earlier links are never changed.
 */
function cdb_link(int $profileId, int $requirementId): array
{
    $profile = cdb_find($profileId);
    if (!$profile) {
        throw new DomainException('This candidate is no longer in the database.');
    }
    $req = null;
    foreach (lookup_requirements() as $r) {
        if ((int) $r['id'] === $requirementId) {
            $req = $r;
        }
    }
    if (!$req) {
        throw new DomainException('Choose a requirement that is assigned to you.');
    }
    $st = db()->prepare('SELECT cand_code FROM candidates WHERE profile_id = ? AND requirement_id = ? AND deleted_at IS NULL LIMIT 1');
    $st->execute([$profileId, $requirementId]);
    if ($code = $st->fetchColumn()) {
        throw new LengthException("{$profile['full_name']} is already linked to {$req['req_code']} ($code).");
    }
    $me = current_user();
    $recruiter = (int) $me['id'];
    if (cdb_is_director()) {
        $st = db()->prepare('SELECT recruiter_id FROM requirements WHERE id = ?');
        $st->execute([$requirementId]);
        $recruiter = (int) ($st->fetchColumn() ?: 0) ?: (requirement_recruiter_ids($requirementId)[0] ?? $recruiter);
    }
    $row = ['profile_id' => $profileId, 'requirement_id' => $requirementId, 'recruiter_id' => $recruiter, 'status' => 'New', 'created_by' => (int) $me['id'],
            'cand_code' => 'TMP-' . bin2hex(random_bytes(6))];
    foreach (CDB_SHARED_COLUMNS as $c) {
        $row[$c] = $profile[$c];
    }
    $row['current_company'] = $profile['company'];
    $row['sourced_on'] = date('Y-m-d');
    $cols = array_keys($row);
    $pdo = db();
    $pdo->prepare('INSERT INTO candidates (`' . implode('`, `', $cols) . '`) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')')->execute(array_values($row));
    $id = (int) $pdo->lastInsertId();
    $code = sprintf('CAN-%05d', $id);
    $pdo->prepare('UPDATE candidates SET cand_code = ? WHERE id = ?')->execute([$code, $id]);
    cdb_carry_over($id, $profileId); // v1.9.5: resume, CTC and PAN from the person's earlier tracker entry
    log_activity('candidates', 'add', "Linked {$profile['profile_code']} {$profile['full_name']} to {$req['req_code']} from the Candidate Database ($code)", $id);
    return ['candidate_id' => $id, 'cand_code' => $code, 'req_code' => $req['req_code'], 'name' => $profile['full_name']];
}

/* ---------------- Excel import (rows are read from the .xlsx in the browser) ---------------- */

/** header text -> field name */
function cdb_header_map(array $headers): array
{
    $alias = [];
    foreach (cdb_fields() as $name => $f) {
        $alias[mb_strtolower($f[0])] = $name;
        foreach ($f[4] as $a) {
            $alias[$a] = $name;
        }
    }
    $cols = [];
    foreach ($headers as $i => $h) {
        $h = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $h)));
        if (isset($alias[$h]) && !in_array($alias[$h], $cols, true)) {
            $cols[(int) $i] = $alias[$h];
        }
    }
    return $cols;
}

/**
 * Checks (and with $commit, saves) imported rows.
 * $rows: [[sheetRowNumber, [cell, cell, ...]], ...]. Rows with a missing name, no contact
 * details, a duplicate in the database or earlier in the file are skipped for review.
 */
function cdb_import(array $headers, array $rows, bool $commit, ?string $batch = null): array
{
    $cols = cdb_header_map($headers);
    if (!in_array('full_name', $cols, true)) {
        throw new InvalidArgumentException('The “Candidate Name” column was not found in the first row of the sheet.');
    }
    if (count($rows) > CDB_IMPORT_CHUNK) {
        throw new InvalidArgumentException('Send at most ' . CDB_IMPORT_CHUNK . ' rows per request. Reload the page and try again.');
    }
    $fields = cdb_fields();
    $ready = [];
    $review = [];
    $seen = [];
    foreach ($rows as $item) {
        $line = (int) ($item[0] ?? 0);
        $cells = is_array($item[1] ?? null) ? $item[1] : [];
        $in = [];
        foreach ($cols as $i => $name) {
            $in[$name] = is_scalar($cells[$i] ?? null) ? (string) $cells[$i] : '';
        }
        if (!array_filter($in, fn($v) => trim($v) !== '')) {
            continue;
        }
        [$data, $errors] = cdb_validate($in, false, true);
        if (empty($data['full_name'])) {
            $review[] = [$line, 'Missing name'];
            continue;
        }
        if ($errors) {
            $review[] = [$line, implode(' ', $errors)];
            continue;
        }
        $keys = array_filter(['e:' . cdb_email_key($data['email'] ?? null), 'p:' . cdb_phone_key($data['phone'] ?? null), 'p:' . cdb_phone_key($data['alternate_phone'] ?? null)], fn($k) => strlen($k) > 2);
        if (!$keys) {
            $review[] = [$line, 'Missing contact for duplicate check'];
            continue;
        }
        if ($hit = array_values(array_intersect_key($seen, array_flip($keys)))) {
            $review[] = [$line, 'Possible duplicate of row ' . $hit[0] . ' in this file'];
            continue;
        }
        if ($dups = cdb_find_duplicates($data['email'] ?? null, $data['phone'] ?? null, $data['alternate_phone'] ?? null)) {
            $review[] = [$line, 'Possible duplicate: ' . $dups[0]['profile_code'] . ' ' . $dups[0]['full_name'] . ' (same ' . cdb_duplicate_reason($dups[0], $data['email'] ?? null, $data['phone'] ?? null, $data['alternate_phone'] ?? null) . ')'];
            continue;
        }
        foreach ($keys as $k) {
            $seen[$k] = $line;
        }
        $ready[] = [$line, $data];
    }

    $out = [
        'columns' => array_values(array_map(fn($n) => $fields[$n][0], $cols)),
        'ignored_columns' => array_values(array_filter(array_map('strval', array_diff_key($headers, $cols)), fn($h) => trim($h) !== '')),
        'ready' => count($ready),
        'review' => $review,
        'preview' => array_map(fn($r) => array_filter(cdb_public($r[1]), fn($v) => $v !== null), array_slice($ready, 0, 3)),
        'imported' => 0,
    ];
    if (!$commit || !$ready) {
        return $out;
    }
    if (!$batch || !preg_match('/^[A-Za-z0-9-]{6,40}$/', $batch)) {
        $batch = date('YmdHis') . '-' . bin2hex(random_bytes(3));
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($ready as [, $data]) {
            cdb_insert($data, 'excel', $batch);
        }
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }
    $out['imported'] = count($ready);
    $out['batch'] = $batch;
    return $out;
}

/** One activity-log line for a whole (multi-part) Excel import. */
function cdb_import_finished(string $batch, int $skipped, string $file): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM candidate_profiles WHERE import_batch = ? AND created_by = ?');
    $st->execute([$batch, (int) current_user()['id']]);
    $n = (int) $st->fetchColumn();
    log_activity('candidate_database', 'import', "Imported $n candidate profiles from Excel" . ($file !== '' ? " ($file)" : '') . ($skipped ? " · $skipped rows skipped for review" : '') . " · batch $batch");
    return $n;
}

/** Fills experience numbers / phone keys that the SQL migration could not compute (runs on demand, cheap). */
function cdb_backfill(): void
{
    $st = db()->query("SELECT id, experience, phone, alternate_phone, email FROM candidate_profiles
                       WHERE source = 'migrated' AND experience_years IS NULL AND experience REGEXP '[0-9]' LIMIT 500");
    $up = db()->prepare('UPDATE candidate_profiles SET experience_years = ?, phone_key = ?, alt_phone_key = ?, email_key = ?, updated_at = updated_at WHERE id = ?');
    foreach ($st->fetchAll() as $r) {
        $up->execute([cdb_experience_years($r['experience']), cdb_phone_key($r['phone']), cdb_phone_key($r['alternate_phone']), cdb_email_key($r['email']), $r['id']]);
    }
}

/* ---------------- v1.9.5: carry the resume over to a new requirement ---------------- */

/**
 * A new tracker entry for a person who is already in the tracker (another requirement) takes over what
 * was entered before and is still empty here: the latest resume (copied as its own file, so replacing
 * or removing it on one entry never touches the other), its searchable text, current / expected CTC and PAN.
 * Returns the names of what was copied. A file problem never stops the save.
 */
function cdb_carry_over(int $candidateId, int $profileId): array
{
    if ($profileId <= 0) {
        return [];
    }
    $st = db()->prepare('SELECT * FROM candidates WHERE id = ?');
    $st->execute([$candidateId]);
    $row = $st->fetch();
    if (!$row) {
        return [];
    }
    $st = db()->prepare("SELECT * FROM candidates WHERE profile_id = ? AND id <> ? AND deleted_at IS NULL
                         ORDER BY (resume_file IS NOT NULL AND resume_file <> '') DESC, id DESC");
    $st->execute([$profileId, $candidateId]);
    $others = $st->fetchAll();
    if (!$others) {
        return [];
    }
    $set = [];
    $copied = [];
    foreach (['current_ctc' => 'current CTC', 'expected_ctc' => 'expected CTC', 'pan_number' => 'PAN'] as $col => $label) {
        if (($row[$col] ?? '') !== '' && $row[$col] !== null) {
            continue;
        }
        foreach ($others as $o) {
            if (($o[$col] ?? '') !== '' && $o[$col] !== null) {
                $set[$col] = $o[$col];
                $copied[] = $label;
                break;
            }
        }
    }
    $src = $others[0];
    if (empty($row['resume_file']) && !empty($src['resume_file'])) {
        $from = UPLOAD_DIR . '/' . basename($src['resume_file']);
        $ext = strtolower(pathinfo($src['resume_file'], PATHINFO_EXTENSION));
        $stored = bin2hex(random_bytes(16)) . '.' . $ext;
        if (is_file($from) && in_array($ext, ['pdf', 'doc', 'docx'], true) && @copy($from, UPLOAD_DIR . '/' . $stored)) {
            @chmod(UPLOAD_DIR . '/' . $stored, 0644);
            $set['resume_file'] = $stored;
            $set['resume_original'] = $src['resume_original'];
            $copied[] = 'resume';
        } else {
            error_log('[' . date('c') . "] resume carry-over: could not copy {$src['resume_file']} for candidate $candidateId");
        }
    }
    if (!$set) {
        return [];
    }
    $sql = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($set)));
    db()->prepare("UPDATE candidates SET $sql WHERE id = ?")->execute([...array_values($set), $candidateId]);
    if (isset($set['resume_file']) && v19_ready()) {
        try {
            db()->prepare('INSERT INTO resume_texts (candidate_id, content, chars, method, parsed_at)
                           SELECT ?, content, chars, method, NOW() FROM resume_texts WHERE candidate_id = ?
                           ON DUPLICATE KEY UPDATE content = VALUES(content), chars = VALUES(chars), method = VALUES(method), parsed_at = NOW()')
                ->execute([$candidateId, (int) $src['id']]);
        } catch (Throwable $t) {
            error_log('[' . date('c') . '] resume carry-over text: ' . $t->getMessage());
        }
    }
    return $copied;
}
