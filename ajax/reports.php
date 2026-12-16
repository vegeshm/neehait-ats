<?php
/**
 * Reports (v1.8.0).
 *   GET action=data&from=YYYY-MM-DD&to=YYYY-MM-DD           -> JSON for the Reports page
 *   GET action=export&section=recruiters|clients|months|ageing -> CSV (needs Reports export)
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_login();
require_perm('reports', 'view');
if (!v17_ready()) {
    json_error('The database update for v1.7.0 is missing. Import database/migrations/008_interviews_followups.sql in phpMyAdmin.', 500);
}
$action = (string) ($_GET['action'] ?? 'data');
switch ($action) {
    case 'data':
        json_ok(report_data($_GET));

    case 'export':
        require_perm('reports', 'export');
        $data = report_data($_GET);
        [$label, $headers, $rows] = report_csv($data, (string) ($_GET['section'] ?? 'recruiters'));
        log_activity('reports', 'export', "Exported report $label ({$data['from']} to {$data['to']})");
        send_csv('Neeha_ATS_report_' . $label . '_' . $data['from'] . '_' . $data['to'] . '.csv', $headers, $rows);

    default:
        json_error('Unknown action.', 400);
}
