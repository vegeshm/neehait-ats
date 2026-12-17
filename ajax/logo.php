<?php
/**
 * v1.9.45: company logo - upload a new one, change its background, or go back to the default. Administrators only.
 * Stored in uploads/branding (closed to the web) and shown through logo.php. Only PNG, JPG or WebP up to 2 MB
 * (no SVG: it can carry scripts). The file name changes on every upload, so browsers never show an old copy.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_ajax_post();
if (!is_admin()) {
    log_activity('settings', 'denied', 'Access denied: change logo', null);
    json_error('Only an administrator can change the logo.', 403);
}
$save = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
$old = logo_file();
$action = input('action', 20);

if ($action === 'background') {
    $bg = input('logo_bg', 10) === 'light' ? 'light' : 'navy';
    $save->execute(['logo_bg', $bg]);
    log_activity('settings', 'edit', 'Changed the logo background to ' . $bg);
    json_ok(['logo_bg' => $bg], 'Logo background saved.');
}

// v1.9.52: left-menu brand: the logo, or text the administrator types
if ($action === 'brand') {
    $mode = input('brand_mode', 10);
    $mode = in_array($mode, ['text', 'both'], true) ? $mode : 'logo'; // v1.9.54: 'both' = logo + text
    $text = trim(input('brand_text', 40));
    if ($mode !== 'logo' && $text === '') {
        json_error('Type the text to show, for example "Neeha ATS".', 422, ['brand_text' => 'Required.']);
    }
    $save->execute(['brand_mode', $mode]);
    $save->execute(['brand_text', $text]);
    log_activity('settings', 'edit', 'Left menu brand set to ' . ['logo' => 'the logo', 'text' => 'text "' . $text . '"', 'both' => 'logo + text "' . $text . '"'][$mode]);
    json_ok(['brand_mode' => $mode, 'brand_text' => $text, 'initial' => initial_of($text)], ['logo' => 'The menu now shows the logo.', 'text' => 'The menu now shows your text.', 'both' => 'The menu now shows the logo and your text.'][$mode]);
}

if ($action === 'reset') {
    $save->execute(['logo_file', '']);
    $save->execute(['logo_bg', 'navy']);
    if ($old) {
        @unlink($old);
    }
    log_activity('settings', 'edit', 'Logo reset to the default');
    json_ok(['url' => LOGO_DEFAULT_URL, 'logo_bg' => 'navy'], 'The default logo is back.');
}

if ($action !== 'upload') {
    json_error('Unknown action.');
}
$f = $_FILES['logo'] ?? null;
if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    json_error('Choose an image file.', 422, ['logo' => 'Choose an image file.']);
}
if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 2 * 1024 * 1024) {
    json_error('The logo must be 2 MB or smaller.', 422, ['logo' => 'The logo must be 2 MB or smaller.']);
}
if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
    json_error('The upload did not finish. Please try again.', 422);
}
$info = @getimagesize($f['tmp_name']);
$ext = $info ? array_search($info['mime'], LOGO_TYPES, true) : false;
if (!$ext) {
    json_error('Use a PNG, JPG or WebP image.', 422, ['logo' => 'Use a PNG, JPG or WebP image.']);
}
if ($info[0] < 40 || $info[1] < 16 || $info[0] > 4000 || $info[1] > 4000) {
    json_error('The image should be between 40×16 and 4000×4000 pixels.', 422, ['logo' => 'Image size out of range.']);
}
$dir = logo_dir();
if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    json_error('The folder uploads/branding could not be created. Check the uploads folder permissions (755).', 500);
}
$name = 'logo-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
    json_error('The logo could not be saved. Check that uploads/branding is writable (755).', 500);
}
@chmod($dir . '/' . $name, 0644);
$save->execute(['logo_file', $name]);
if ($old && basename($old) !== $name) {
    @unlink($old);
}
log_activity('settings', 'edit', 'Uploaded a new company logo');
json_ok(['url' => url('logo.php') . '?v=' . filemtime($dir . '/' . $name)], 'Logo updated.');
