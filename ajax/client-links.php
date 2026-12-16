<?php
/**
 * Client status links (v1.9.0). Needs Clients "edit".
 *   GET  action=list&client_id=N        -> links of the client, plus its requirements for the form
 *   POST action=create (client_id, requirement_id, label, days, show_names, hide_rejected)
 *   POST action=revoke (id)
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$action = (string) ($_REQUEST['action'] ?? 'list');
$user = $action === 'list' ? require_login() : require_ajax_post();
require_perm('clients', 'edit');
if (!v19_ready()) {
    json_error('Import the v1.9.0 database update (LIVE-neehaits_ats-update-v1.9.0.sql) first.', 503);
}

switch ($action) {
    case 'list':
        $id = input_int('client_id', $_GET);
        $st = db()->prepare('SELECT id, name, type FROM clients WHERE id = ? AND deleted_at IS NULL');
        $st->execute([$id]);
        $client = $st->fetch();
        if (!$client) {
            json_error('Client not found.', 404);
        }
        $st = db()->prepare("SELECT DISTINCT r.id, r.req_code, r.title, r.status FROM requirements r
                             WHERE r.deleted_at IS NULL AND (r.client_id = ? OR EXISTS (SELECT 1 FROM submissions s WHERE s.requirement_id = r.id AND s.submitted_to_client_id = ? AND s.deleted_at IS NULL))
                             ORDER BY r.id DESC");
        $st->execute([$id, $id]);
        json_ok(['client' => $client, 'refusal' => client_link_refusal($client + ['id' => $id]), 'links' => client_links_for($id),
                 'requirements' => $st->fetchAll(), 'days' => CLIENT_LINK_DAYS]);

    case 'create':
        try {
            $row = client_link_create(input_int('client_id'), $_POST);
        } catch (DomainException $de) {
            json_error($de->getMessage(), 404);
        } catch (InvalidArgumentException $ie) {
            json_error($ie->getMessage(), 422);
        }
        json_ok($row, 'Status link created. Copy it and send it to the client.');

    case 'revoke':
        try {
            client_link_revoke(input_int('id'));
        } catch (DomainException $de) {
            json_error($de->getMessage(), 404);
        }
        json_ok([], 'Link turned off. It no longer opens.');

    default:
        json_error('Unknown action.', 400);
}
