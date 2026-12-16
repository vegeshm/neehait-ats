<?php
/**
 * v1.9.6: streams a requirement's client JD file to users who can see that requirement.
 * Files live in uploads/client-jd and are never served directly.
 *   ?id=REQUIREMENT_ID          download
 *   ?id=REQUIREMENT_ID&view=1   open in the browser (PDF; Word files always download)
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_login();
require_perm('requirements', 'view');
$row = jd_ready() ? entity_find('requirements', input_int('id', $_GET), true) : null;
if (!$row || empty($row['jd_file'])) {
    http_response_code(404);
    exit('Client JD file not found.');
}
$path = jd_dir() . '/' . basename($row['jd_file']);
if (!is_file($path)) {
    http_response_code(404);
    exit('The client JD file is missing on the server.');
}
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$types = ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
$inline = !empty($_GET['view']) && $ext === 'pdf';
log_activity('requirements', 'download', ($inline ? 'Viewed' : 'Downloaded') . ' client JD of ' . $row['req_code'] . ' ' . $row['title'], $row['id']);
$name = str_replace(['"', "\r", "\n"], '', $row['jd_original'] ?: ('client-jd.' . $ext));
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
