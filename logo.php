<?php
/**
 * v1.9.45: serves the company logo uploaded in Settings (uploads/ is closed to the web).
 * Public on purpose: the login page shows the logo before anyone signs in.
 * No logo uploaded = redirect to the default website logo.
 */
require __DIR__ . '/includes/bootstrap.php';

$path = logo_file();
if (!$path) {
    header('Location: ' . LOGO_DEFAULT_URL, true, 302);
    exit;
}
$type = LOGO_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))];
$mtime = filemtime($path);
$etag = '"' . md5($path . $mtime . filesize($path)) . '"';
header('Content-Type: ' . $type);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=31536000, immutable'); // the URL changes (?v=) when a new logo is uploaded
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Length: ' . filesize($path));
readfile($path);
