<?php
/**
 * Client status links (v1.9.0): a read-only page, opened without a login, where a client sees the
 * profiles submitted to them and where each one stands. Candidate phone numbers, email addresses,
 * CTC, recruiter details and internal notes are never shown.
 * Routing rule: links are only for the client profiles are submitted to (Submit To), never for an
 * end client or payroll company that did not receive the submissions itself.
 */
defined('APP_ROOT') or exit;

const CLIENT_LINK_DAYS = [30, 60, 90, 180, 0]; // 0 = no expiry

/** Why a status link cannot be made for this client (null = allowed). */
function client_link_refusal(array $client): ?string
{
    if ($client['type'] === 'Direct Client') {
        return null;
    }
    $st = db()->prepare('SELECT COUNT(*) FROM submissions WHERE submitted_to_client_id = ? AND deleted_at IS NULL');
    $st->execute([$client['id']]);
    if ((int) $st->fetchColumn() > 0) {
        return null; // an end client that received authorised direct submissions
    }
    $an = preg_match('/^[AEIOU]/i', (string) $client['type']) ? 'an' : 'a';
    return "{$client['name']} is $an {$client['type']}. Status links are only for the client profiles are submitted to.";
}

function client_links_for(int $clientId): array
{
    $st = db()->prepare("SELECT l.id, l.token, l.label, l.show_names, l.hide_rejected, l.expires_at, l.revoked_at, l.view_count, l.last_viewed_at, l.created_at,
                                r.req_code, r.title AS requirement_title, u.full_name AS created_by_name
                         FROM client_links l LEFT JOIN requirements r ON r.id = l.requirement_id LEFT JOIN users u ON u.id = l.created_by
                         WHERE l.client_id = ? ORDER BY l.revoked_at IS NULL DESC, l.id DESC LIMIT 100");
    $st->execute([$clientId]);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        $r['url'] = client_link_url($r['token']);
        $r['state'] = $r['revoked_at'] ? 'revoked' : ($r['expires_at'] && $r['expires_at'] < date('Y-m-d H:i:s') ? 'expired' : 'active');
        unset($r['token']);
    }
    unset($r);
    return $rows;
}

function client_link_url(string $token): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url('status.php?t=' . $token);
}

/** Creates a link. Returns the new row (with its URL). */
function client_link_create(int $clientId, array $in): array
{
    $st = db()->prepare('SELECT * FROM clients WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$clientId]);
    $client = $st->fetch();
    if (!$client) {
        throw new DomainException('Client not found.');
    }
    if ($why = client_link_refusal($client)) {
        throw new InvalidArgumentException($why);
    }
    $reqId = (int) ($in['requirement_id'] ?? 0) ?: null;
    if ($reqId) {
        $st = db()->prepare('SELECT 1 FROM requirements WHERE id = ? AND deleted_at IS NULL AND (client_id = ? OR EXISTS (SELECT 1 FROM submissions s WHERE s.requirement_id = requirements.id AND s.submitted_to_client_id = ?))');
        $st->execute([$reqId, $clientId, $clientId]);
        if (!$st->fetchColumn()) {
            throw new InvalidArgumentException('Choose a requirement of this client.');
        }
    }
    $days = (int) ($in['days'] ?? 90);
    if (!in_array($days, CLIENT_LINK_DAYS, true)) {
        $days = 90;
    }
    $label = mb_substr(trim(str_replace("\0", '', (string) ($in['label'] ?? ''))), 0, 150) ?: null;
    $names = ($in['show_names'] ?? '') === 'initials' ? 'initials' : 'full';
    $token = bin2hex(random_bytes(20));
    db()->prepare('INSERT INTO client_links (token, client_id, requirement_id, label, show_names, hide_rejected, expires_at, created_by) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$token, $clientId, $reqId, $label, $names, !empty($in['hide_rejected']) ? 1 : 0, $days ? date('Y-m-d H:i:s', time() + $days * 86400) : null, current_user()['id']]);
    $id = (int) db()->lastInsertId();
    log_activity('clients', 'share', "Created a status link for {$client['name']}" . ($label ? " ($label)" : '') . ($days ? ", valid $days days" : ', no expiry'), $clientId);
    return ['id' => $id, 'url' => client_link_url($token)];
}

function client_link_revoke(int $linkId): void
{
    $st = db()->prepare('SELECT l.*, c.name AS client_name FROM client_links l JOIN clients c ON c.id = l.client_id WHERE l.id = ?');
    $st->execute([$linkId]);
    $l = $st->fetch();
    if (!$l) {
        throw new DomainException('Link not found.');
    }
    if (!$l['revoked_at']) {
        db()->prepare('UPDATE client_links SET revoked_at = NOW(), revoked_by = ? WHERE id = ?')->execute([current_user()['id'], $linkId]);
        log_activity('clients', 'share', "Turned off a status link for {$l['client_name']}" . ($l['label'] ? " ({$l['label']})" : ''), (int) $l['client_id']);
    }
}

/** The link behind a token, if it may still be used. */
function client_link_open(string $token): ?array
{
    if (!preg_match('/^[0-9a-f]{40}$/', $token)) {
        return null;
    }
    $st = db()->prepare('SELECT l.*, c.name AS client_name, c.type AS client_type, c.deleted_at AS client_deleted, r.req_code, r.title AS requirement_title
                         FROM client_links l JOIN clients c ON c.id = l.client_id LEFT JOIN requirements r ON r.id = l.requirement_id WHERE l.token = ?');
    $st->execute([$token]);
    $l = $st->fetch();
    if (!$l || !hash_equals($l['token'], $token) || $l['revoked_at'] || $l['client_deleted'] || ($l['expires_at'] && $l['expires_at'] < date('Y-m-d H:i:s'))) {
        return null;
    }
    return $l;
}

/** "Priya Sharma" -> "P. S." */
function client_link_initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    return implode(' ', array_map(fn($p) => mb_strtoupper(mb_substr($p, 0, 1)) . '.', array_filter($parts)));
}

/** Rows the client may see. Only fields that are safe to share are selected. */
function client_link_rows(array $link): array
{
    $sql = "SELECT s.id, s.sub_code, s.status, s.submitted_at, s.updated_at, r.req_code, r.title AS requirement_title, r.status AS requirement_status,
                   c.full_name, c.experience, c.notice_period, c.current_location, c.certification,
                   (SELECT CONCAT(i.scheduled_at, '|', i.round, '|', i.mode) FROM interviews i WHERE i.submission_id = s.id AND i.deleted_at IS NULL
                      AND i.status = 'Scheduled' AND i.scheduled_at >= (NOW() - INTERVAL 2 HOUR) ORDER BY i.scheduled_at LIMIT 1) AS next_interview,
                   (SELECT MAX(h.created_at) FROM submission_history h WHERE h.submission_id = s.id) AS last_change
            FROM submissions s JOIN candidates c ON c.id = s.candidate_id JOIN requirements r ON r.id = s.requirement_id
            WHERE s.deleted_at IS NULL AND r.deleted_at IS NULL AND s.submitted_to_client_id = ?";
    $bind = [$link['client_id']];
    if ($link['requirement_id']) {
        $sql .= ' AND s.requirement_id = ?';
        $bind[] = $link['requirement_id'];
    }
    if ($link['hide_rejected']) {
        $sql .= " AND s.status <> 'Rejected'";
    }
    $st = db()->prepare($sql . ' ORDER BY r.id DESC, s.id DESC LIMIT 1000');
    $st->execute($bind);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        $r['candidate'] = $link['show_names'] === 'initials' ? client_link_initials($r['full_name']) : $r['full_name'];
        unset($r['full_name'], $r['id']);
    }
    unset($r);
    return $rows;
}

function client_link_viewed(int $id): void
{
    db()->prepare('UPDATE client_links SET view_count = view_count + 1, last_viewed_at = NOW() WHERE id = ?')->execute([$id]);
}
