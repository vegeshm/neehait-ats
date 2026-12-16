<?php
/**
 * v1.9.4 - several phone numbers and email addresses per client (table client_contacts).
 * clients.email / clients.phone always hold the primary values, so everything that already reads them
 * (client emails, routing checks, exports, older screens) keeps working unchanged.
 */

const CLIENT_CONTACT_MAX = 10; // per kind, per client

function client_contacts_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT 1 FROM client_contacts LIMIT 1');
            $ok = true;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/** Duplicate-check key: lower-case email; phone = its digits (+91 / leading 0 of an Indian mobile ignored). */
function client_contact_key(string $kind, string $value): string
{
    if ($kind === 'email') {
        return mb_strtolower(trim($value));
    }
    $d = preg_replace('/\D+/', '', $value);
    if (strlen($d) === 12 && str_starts_with($d, '91')) {
        $d = substr($d, 2);
    } elseif (strlen($d) === 11 && $d[0] === '0') {
        $d = substr($d, 1);
    }
    return $d;
}

/** Returns an error text, or null when the phone number is acceptable. */
function client_phone_problem(string $v): ?string
{
    if (!preg_match('/^\+?[0-9][0-9 ()\/.\-]*$/', $v)) {
        return 'may contain only digits, spaces, + ( ) - . and /';
    }
    $n = strlen(preg_replace('/\D+/', '', $v));
    if ($n < 7 || $n > 15) {
        return 'must have 7 to 15 digits';
    }
    return null;
}

/**
 * Reads the list for one kind from the form (phone_list[] + phone_primary) or, for CSV import / older
 * callers, from the single field ("a@x.com; b@y.com"). Returns [list|null, errors].
 * list = [['value', 'key', 'primary' => bool], ...]; null = nothing sent, keep what is saved.
 */
function client_contacts_from_input(string $name, string $kind, string $label, array $in, ?array $existing): array
{
    $errors = [];
    $noun = $kind === 'email' ? 'email address' : 'phone number';
    if (isset($in[$name . '_list']) && is_array($in[$name . '_list'])) {
        $raw = array_values($in[$name . '_list']);
        $primary = isset($in[$name . '_primary']) && is_string($in[$name . '_primary']) && ctype_digit($in[$name . '_primary']) ? (int) $in[$name . '_primary'] : 0;
    } elseif (array_key_exists($name, $in)) {
        $raw = preg_split('/\s*[;,\n]\s*/', is_string($in[$name]) ? $in[$name] : '');
        $primary = 0;
    } else {
        return [null, []];
    }
    $list = [];
    $seen = [];
    $primaryIdx = null;
    foreach ($raw as $i => $v) {
        $v = is_string($v) ? trim(str_replace(["\0", "\r", "\n"], '', $v)) : '';
        if ($v === '') {
            continue;
        }
        $n = $i + 1;
        $field = $name . '_list.' . $i;
        if (mb_strlen($v) > ($kind === 'email' ? 190 : 40)) {
            $errors[$field] = "$label $n is too long.";
            continue;
        }
        if ($kind === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $errors[$field] = "$label $n must be a valid email address.";
            continue;
        }
        if ($kind === 'phone' && ($p = client_phone_problem($v))) {
            $errors[$field] = "$label $n $p.";
            continue;
        }
        $key = client_contact_key($kind, $v);
        if (isset($seen[$key])) {
            $errors[$field] = "$label $n is the same as $label {$seen[$key]} ($v). Each $noun can be added only once.";
            continue;
        }
        $seen[$key] = $n;
        if ($i === $primary) {
            $primaryIdx = count($list);
        }
        $list[] = ['value' => $v, 'key' => $key, 'primary' => false];
    }
    if (count($list) > CLIENT_CONTACT_MAX) {
        $errors[$name] = 'Up to ' . CLIENT_CONTACT_MAX . ($kind === 'email' ? ' email addresses' : ' phone numbers') . ' per client.';
    }
    if ($list) {
        $list[$primaryIdx ?? 0]['primary'] = true;
        // primary first, the rest in the order typed
        usort($list, fn($a, $b) => $b['primary'] <=> $a['primary']);
    }
    if ($errors && !isset($errors[$name])) {
        $errors[$name] = $kind === 'email' ? 'Please check the email addresses below.' : 'Please check the phone numbers below.';
    }
    return [$list, $errors];
}

/** Replaces the saved phones or emails of a client (inside the caller's transaction). */
function client_contacts_store(PDO $pdo, int $clientId, string $kind, array $list): void
{
    $pdo->prepare('DELETE FROM client_contacts WHERE client_id = ? AND kind = ?')->execute([$clientId, $kind]);
    $ins = $pdo->prepare('INSERT INTO client_contacts (client_id, kind, value, value_key, is_primary, sort_order, created_by) VALUES (?,?,?,?,?,?,?)');
    foreach (array_values($list) as $i => $c) {
        $ins->execute([$clientId, $kind, $c['value'], $c['key'], $c['primary'] ? 1 : 0, $i, current_user()['id'] ?? null]);
    }
}

/** "a, b, c" from the list select -> ['a', 'b', 'c'] with the primary first; falls back to the single column. */
function client_contacts_split(?string $all, ?string $single): array
{
    $vals = $all !== null && $all !== '' ? explode('|~|', $all) : [];
    if (!$vals && $single !== null && trim($single) !== '') {
        $vals = [trim($single)];
    }
    return $vals;
}

/** All emails of the given clients (for routing checks): [client_id => [email, ...]]. */
function client_all_emails(array $clientIds = []): array
{
    $out = [];
    if (!client_contacts_ready()) {
        return $out;
    }
    $sql = "SELECT client_id, value FROM client_contacts WHERE kind = 'email'";
    $bind = [];
    if ($clientIds) {
        $sql .= ' AND client_id IN (' . implode(',', array_fill(0, count($clientIds), '?')) . ')';
        $bind = array_map('intval', $clientIds);
    }
    $st = db()->prepare($sql . ' ORDER BY is_primary DESC, sort_order');
    $st->execute($bind);
    foreach ($st as $r) {
        $out[(int) $r['client_id']][] = $r['value'];
    }
    return $out;
}
