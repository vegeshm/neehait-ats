<?php
/**
 * v1.9.7 Activity Report.
 *   GET action=data&period=daily|weekly|monthly&date=YYYY-MM-DD[&role=slug][&user=id]  -> JSON
 *   GET action=export (same parameters)                                                 -> CSV (needs Reports export)
 * Users without "All recruiters' records" always get only their own row.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_login();
require_perm('reports', 'view');
$action = (string) ($_GET['action'] ?? 'data');
switch ($action) {
    case 'data':
        json_ok(activity_report($_GET));

    case 'export':
        require_perm('reports', 'export');
        $d = activity_report($_GET);
        [$headers, $rows] = activity_csv($d);
        log_activity('reports', 'export', "Exported the {$d['period']} activity report ({$d['from']} to {$d['to']})");
        send_csv('Neeha_ATS_activity_' . $d['period'] . '_' . $d['from'] . ($d['to'] !== $d['from'] ? '_' . $d['to'] : '') . '.csv', $headers, $rows);

    default:
        json_error('Unknown action.', 400);
}
