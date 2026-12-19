<?php

// Readiness probe: checks that Immich is reachable with the configured API key.
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $configuration = new Configuration();
    $http = new CurlHttpClient(2, 5);
    $api = new ImmichApi(
        $configuration->getString(Configuration::IMMICH_URL),
        $configuration->getString(Configuration::IMMICH_API_KEY),
        $http
    );
    $api->getAlbums();

    http_response_code(200);
    echo json_encode(['status' => 'ok']);
} catch (\Throwable $e) {
    error_log('Readiness check failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'unavailable']);
}
