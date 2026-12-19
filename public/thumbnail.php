<?php

require_once __DIR__ . '/bootstrap.php';

$configuration = new Configuration();

// Get configuration from environment variables
$immich_url = $configuration->getString(Configuration::IMMICH_URL);
$immich_api_key = $configuration->getString(Configuration::IMMICH_API_KEY);

// Get and validate request parameters
$asset_id = isset($_GET['asset']) && is_string($_GET['asset']) ? trim($_GET['asset']) : '';

// Validate asset_id parameter
if ($asset_id === '') {
    http_response_code(400);
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=utf-8');
    echo "Error: Missing required 'asset' parameter";
    exit;
}
if (!AssetId::isValid($asset_id)) {
    http_response_code(400);
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=utf-8');
    echo "Error: Invalid 'asset' parameter";
    exit;
}

try {
    // Get asset thumbnail from Immich API
    $api = new ImmichApi($immich_url, $immich_api_key);
    [$content_type, $image_data] = $api->getAsset($asset_id, 'thumbnail');

    $processor = new ImageProcessor();
    [$content_type, $body] = $processor->thumbnail($image_data, (string)$content_type, 85);

    // Send headers. Cache headers only now, once the image is ready: errors
    // must never be cacheable.
    $etag = HttpCache::etag($content_type, $body);
    header('Cache-Control: public, max-age=3600');
    header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 3600) . ' GMT');
    header('ETag: ' . $etag);
    if (HttpCache::matches(HttpCache::ifNoneMatchFromServer($_SERVER), $etag)) {
        http_response_code(304);
        exit;
    }
    header("Content-Type: {$content_type}");
    echo $body;
} catch (\Throwable $e) {
    error_log('Unable to process image in thumbnail.php: ' . $e->getMessage());
    if (!headers_sent()) {
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=utf-8');
        http_response_code(500);
    }
    echo 'Error: Unable to process image.';
}
