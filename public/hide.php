<?php

// Hides one photo from the slideshow; called by the on-screen button
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$fail = static function (int $status, string $error): never {
    http_response_code($status);
    echo json_encode(['error' => $error]);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    $fail(405, 'method not allowed');
}
if (!SettingsSchema::boolean(
    (new Configuration())->get(Configuration::SHOW_CONTROLS),
    SettingsSchema::DEFAULT_SHOW_CONTROLS
)) {
    $fail(403, 'controls are disabled');
}
// Browsers do not let other sites send this header without permission (CSRF)
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    $fail(403, 'invalid request');
}

$asset_id = isset($_POST['asset']) && is_string($_POST['asset']) ? $_POST['asset'] : '';
if (!AssetId::isValid($asset_id)) {
    $fail(400, 'invalid asset');
}

try {
    (new HiddenPhotos())->add($asset_id);
    echo json_encode(['status' => 'ok']);
} catch (\Throwable $e) {
    error_log('Unable to hide photo: ' . $e->getMessage());
    $fail(500, 'unable to save');
}
