<?php

// Returns the date and album names of one photo, for the slideshow overlay
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$asset_id = isset($_GET['asset']) && is_string($_GET['asset']) ? trim($_GET['asset']) : '';
if (!AssetId::isUuid($asset_id)) {
    http_response_code(400);
    header('Cache-Control: no-store');
    echo json_encode(['error' => 'invalid asset']);
    exit;
}

try {
    $configuration = new Configuration();
    $api = new ImmichApi(
        $configuration->getString(Configuration::IMMICH_URL),
        $configuration->getString(Configuration::IMMICH_API_KEY)
    );
    $info = $api->getAssetInfo($asset_id);

    // localDateTime is the capture time in the photo's own time zone
    $date = '';
    if (!empty($info['date']) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $info['date'], $m)) {
        $date = "$m[3]/$m[2]/$m[1]";
    }

    $body = (string)json_encode(['date' => $date, 'albums' => $info['albums']]);
    $etag = HttpCache::etag('application/json; charset=utf-8', $body);
    header('Cache-Control: public, max-age=3600');
    header('ETag: ' . $etag);
    if (HttpCache::matches(HttpCache::ifNoneMatchFromServer($_SERVER), $etag)) {
        http_response_code(304);
        exit;
    }
    echo $body;
} catch (\Throwable $e) {
    error_log('Unable to fetch asset info in info.php: ' . $e->getMessage());
    header('Cache-Control: no-store');
    http_response_code(502);
    echo json_encode(['error' => 'immich']);
}
