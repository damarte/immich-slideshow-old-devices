<?php

require_once __DIR__ . '/bootstrap.php';

$configuration = new Configuration();

// Get configuration from environment variables
$immich_url = $configuration->getString(Configuration::IMMICH_URL);
$immich_api_key = $configuration->getString(Configuration::IMMICH_API_KEY);

// Get and validate request parameters
$asset_id = isset($_GET['asset']) && is_string($_GET['asset']) ? trim($_GET['asset']) : '';
$width_param = isset($_GET['width']) && is_string($_GET['width']) && is_numeric($_GET['width'])
    ? (int)$_GET['width']
    : 1920;
$height_param = isset($_GET['height']) && is_string($_GET['height']) && is_numeric($_GET['height'])
    ? (int)$_GET['height']
    : 1080;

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

[$screen_width, $screen_height] = ImageProcessor::clampDimensions($width_param, $height_param);

try {
    // Get asset from Immich API. Default to 'preview' (already resized by the
    // Immich server): decoding a full size photo can exceed PHP's memory limit.
    $image_quality = SettingsSchema::imageQuality($configuration->get(Configuration::IMAGE_QUALITY));

    // Get cropping configuration
    $crop_to_screen = $configuration->get(Configuration::CROP) !== 'false'; // Default to true

    // Get background color
    $background = isset($_GET['background']) && is_string($_GET['background'])
        && preg_match('/^[a-zA-Z0-9#]+$/', $_GET['background'])
        ? $_GET['background']
        : ($configuration->get(Configuration::BACKGROUND_COLOR) ?? '#000000');

    $cache = ImageCache::fromConfiguration($configuration);
    $cached = null;
    $cache_key = '';
    if ($cache !== null) {
        $cache_key = ImageCache::key(
            $asset_id,
            $screen_width,
            $screen_height,
            $crop_to_screen,
            (string)$background,
            $image_quality
        );
        $cached = $cache->get($cache_key);
    }

    if ($cached !== null) {
        [$content_type, $body] = $cached;
    } else {
        $api = new ImmichApi($immich_url, $immich_api_key);
        [$content_type, $image_data] = $api->getAsset($asset_id, $image_quality);

        $processor = new ImageProcessor();
        [$content_type, $body] = $processor->render(
            $image_data,
            (string)$content_type,
            $screen_width,
            $screen_height,
            $crop_to_screen,
            (string)$background,
            85
        );

        if ($cache !== null) {
            $cache->put($cache_key, $content_type, $body);
        }
    }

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
    error_log('Unable to process image in proxy.php: ' . $e->getMessage());
    if (!headers_sent()) {
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=utf-8');
        http_response_code(500);
    }
    echo 'Error: Unable to process image.';
}
