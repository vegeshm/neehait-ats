<?php
/**
 * v1.9.58: streams one sample resume of a requirement to users who can see that requirement.
 * Files live in uploads/sample-resumes and are never served directly.
 *   ?id=SAMPLE_ID          download
 *   ?id=SAMPLE_ID&view=1   open in the browser (PDF; Word files always download)
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_login();
require_perm('requirements', 'view');
$sample = null;
$req = null;
if (samples_ready()) {
    $st = db()->prepare('SELECT id, requirement_id, stored_file, original_name FROM requirement_sample_resumes WHERE id = ?');
    $st->execute([input_int('id', $_GET)]);
    $sample = $st->fetch() ?: null;
    // the requirement must be visible to this user (recruiters: only their own requirements)
    $req = $sample ? entity_find('requirements', (int) $sample['requirement_id'], true) : null;
}
if (!$sample || !$req) {
    http_response_code(404);
    exit('Sample resume not found.');
}
$path = samples_dir() . '/' . basename($sample['stored_file']);
if (!is_file($path)) {
    http_response_code(404);
    exit('The sample resume file is missing on the server.');
}
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$types = ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
$inline = !empty($_GET['view']) && $ext === 'pdf';
log_activity('requirements', 'download', ($inline ? 'Viewed' : 'Downloaded') . ' sample resume ' . $sample['original_name'] . ' of ' . $req['req_code'] . ' ' . $req['title'], $req['id']);
$name = str_replace(['"', "\r", "\n"], '', $sample['original_name'] ?: ('sample-resume.' . $ext));
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
