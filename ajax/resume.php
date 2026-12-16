<?php
/** Streams a candidate's resume to authorised users. Files are never served directly. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_login();
require_perm('candidates', 'view');
$row = entity_find('candidates', input_int('id', $_GET), true);
if (!$row || empty($row['resume_file'])) {
    http_response_code(404);
    exit('Resume not found.');
}
$path = UPLOAD_DIR . '/' . basename($row['resume_file']);
if (!is_file($path)) {
    http_response_code(404);
    exit('Resume file is missing.');
}
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$types = ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
log_activity('candidates', 'download', 'Downloaded resume of ' . $row['cand_code'] . ' ' . $row['full_name'], $row['id']);
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $row['resume_original'] ?: ('resume.' . $ext)) . '"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
readfile($path);
