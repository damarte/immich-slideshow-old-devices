<?php

/**
 * Minimal fake Immich API for the test suite.
 *
 * Used as a router script for the PHP built-in web server. Requests are logged
 * as JSON lines to MOCK_LOG_FILE so tests can assert query/filter/pagination
 * parameters sent by ImmichApi.
 */

declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = (string)parse_url($uri, PHP_URL_PATH);
$query = [];
parse_str((string)parse_url($uri, PHP_URL_QUERY), $query);
$requestBody = (string)file_get_contents('php://input');
$rawHeaders = function_exists('getallheaders') ? getallheaders() : [];
$headers = [];
foreach ($rawHeaders as $name => $value) {
    $headers[strtolower((string)$name)] = $value;
}

$logFile = getenv('MOCK_LOG_FILE');

/**
 * @param array<string, mixed> $query
 * @param array<string, string> $headers
 */
function logRequest(?string $logFile, string $method, string $path, array $query, string $body, array $headers): void {
    if (!$logFile) {
        return;
    }
    $line = json_encode([
        'method' => $method,
        'path' => $path,
        'query' => $query,
        'body' => $body,
        'headers' => $headers,
    ]);
    if ($line !== false) {
        file_put_contents($logFile, $line . "\n", FILE_APPEND | LOCK_EX);
    }
}

function respondJson(int $status, mixed $data): never {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/**
 * @return array<string, array<string, mixed>>
 */
function allAssets(): array {
    $base = [
        'asset-land' => [1600, 900, false, false],
        'asset-port' => [900, 1600, false, false],
        'asset-square' => [1000, 1000, false, false],
        'asset-archived' => [1600, 900, true, false],
        'asset-trashed' => [900, 1600, false, true],
        'asset-extra' => [1200, 800, false, false],
        'asset-fav' => [1200, 800, false, false],
        'asset-fav-archived' => [1200, 800, true, false],
        'asset-fav-port' => [800, 1200, false, false],
        'asset-tag-1' => [1200, 800, false, false],
        'asset-tag-archived' => [1200, 800, true, false],
        'asset-tag-2' => [800, 1200, false, false],
        'asset-date-1' => [1200, 800, false, false],
        'asset-paged-1' => [1200, 800, false, false],
        'asset-paged-2' => [1200, 800, false, false],
        'asset-paged-3' => [1200, 800, false, false],
        'asset-webp' => [800, 600, false, false],
        'asset-video' => [1280, 720, false, false, 'VIDEO'],
    ];
    $assets = [];
    foreach ($base as $id => [$width, $height, $archived, $trashed]) {
        $type = $base[$id][4] ?? 'IMAGE';
        $assets[$id] = [
            'id' => $id,
            'type' => $type,
            'width' => $width,
            'height' => $height,
            'isArchived' => $archived,
            'isTrashed' => $trashed,
        ];
    }
    return $assets;
}

/**
 * @param array<int, string> $ids
 * @return array<int, array<string, mixed>>
 */
function assetItems(array $ids): array {
    $all = allAssets();
    $items = [];
    foreach ($ids as $id) {
        if (isset($all[$id])) {
            $items[] = $all[$id];
        }
    }
    return $items;
}

/**
 * @return array<string, array<string, string>>
 */
function infoAssets(): array {
    return [
        '11111111-1111-1111-1111-111111111111' => [
            'id' => '11111111-1111-1111-1111-111111111111',
            'localDateTime' => '2024-05-17T10:30:00.000Z',
            'fileCreatedAt' => '2024-05-17T08:30:00.000Z',
        ],
        '22222222-2222-2222-2222-222222222222' => [
            'id' => '22222222-2222-2222-2222-222222222222',
            'fileCreatedAt' => '2023-12-31T23:00:00.000Z',
        ],
        '33333333-3333-3333-3333-333333333333' => [
            'id' => '33333333-3333-3333-3333-333333333333',
            'localDateTime' => '2024-01-02T12:00:00.000Z',
        ],
    ];
}

/**
 * @return array<int, array<string, mixed>>
 */
function albums(): array {
    return [
        ['id' => 'album-1', 'albumName' => 'Family', 'albumThumbnailAssetId' => 'asset-1'],
        ['id' => 'album-2', 'albumName' => 'Trips', 'albumThumbnailAssetId' => null],
        ['id' => 'album-empty', 'albumName' => 'Empty', 'albumThumbnailAssetId' => 'asset-1'],
    ];
}

/**
 * @return array<int, array<string, string>>
 */
function albumsForAsset(string $assetId): array {
    $byAsset = [
        '11111111-1111-1111-1111-111111111111' => [
            ['id' => 'album-1', 'albumName' => 'Family'],
            ['id' => 'album-2', 'albumName' => 'Trips'],
        ],
        '22222222-2222-2222-2222-222222222222' => [],
        '33333333-3333-3333-3333-333333333333' => [
            ['id' => 'album-empty', 'albumName' => ''],
            ['id' => 'album-1', 'albumName' => 'Solo'],
        ],
        'asset-1' => [['id' => 'album-1', 'albumName' => 'Family']],
        'asset-2' => [
            ['id' => 'album-1', 'albumName' => 'Family'],
            ['id' => 'album-2', 'albumName' => 'Trips'],
        ],
    ];
    return $byAsset[$assetId] ?? [];
}

function respondImage(string $format): never {
    $image = imagecreatetruecolor(40, 30);
    $white = imagecolorallocate($image, 255, 255, 255);
    imagefilledrectangle($image, 0, 0, 39, 29, $white);
    ob_start();
    if ($format === 'webp') {
        imagewebp($image);
        $contentType = 'image/webp';
    } elseif ($format === 'png') {
        imagepng($image);
        $contentType = 'image/png';
    } else {
        imagejpeg($image, null, 100);
        $contentType = 'image/jpeg';
    }
    $data = (string)ob_get_clean();
    http_response_code(200);
    header("Content-Type: $contentType");
    echo $data;
    exit;
}

if ($path === '/__requests') {
    $lines = [];
    if ($logFile && is_file($logFile)) {
        foreach (file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $lines[] = $decoded;
            }
        }
    }
    respondJson(200, $lines);
}

logRequest($logFile, $method, $path, $query, $requestBody, $headers);

$apiKey = $headers['x-api-key'] ?? '';
if ($apiKey === 'invalid-key') {
    respondJson(401, ['message' => 'Invalid API key']);
}
if ($apiKey === 'non-json') {
    http_response_code(200);
    header('Content-Type: text/plain');
    echo 'not json';
    exit;
}

if ($method === 'GET' && $path === '/api/albums') {
    if (isset($query['assetId'])) {
        respondJson(200, albumsForAsset((string)$query['assetId']));
    }
    respondJson(200, albums());
}

if ($method === 'GET' && $path === '/api/tags') {
    respondJson(200, [
        ['id' => 'tag-uuid-1', 'name' => 'Family', 'value' => 'Family'],
        ['id' => 'tag-uuid-2', 'name' => 'Beach', 'value' => 'Trips/Beach'],
        ['id' => 'tag-uuid-3', 'name' => 'Archived', 'value' => 'Archived'],
    ]);
}

if ($method === 'POST' && $path === '/api/search/metadata') {
    $payload = json_decode($requestBody, true);
    if (!is_array($payload)) {
        respondJson(400, ['message' => 'Invalid JSON body']);
    }

    $items = [];
    $nextPage = null;

    if (!empty($payload['albumIds'])) {
        $albumId = (string)$payload['albumIds'][0];
        if ($albumId === 'album-paged') {
            $page = (int)($payload['page'] ?? 1);
            if ($page <= 1) {
                $items = assetItems(['asset-paged-1', 'asset-paged-2']);
                $nextPage = 2;
            } else {
                $items = assetItems(['asset-paged-3']);
                $nextPage = null;
            }
        } elseif ($albumId === 'album-1') {
            $items = assetItems(['asset-land', 'asset-port', 'asset-archived', 'asset-trashed', 'asset-square', 'asset-video']);
        } elseif ($albumId === 'album-2') {
            $items = assetItems(['asset-port', 'asset-extra']);
        } elseif ($albumId === 'album-gone') {
            // What current Immich answers for a deleted album, or one the API key may not read
            respondJson(400, ['message' => 'Not found or no album.read access']);
        } elseif ($albumId === 'album-empty') {
            $items = [];
        } else {
            $items = [];
        }
    } elseif (!empty($payload['isFavorite'])) {
        $items = assetItems(['asset-fav', 'asset-fav-archived', 'asset-fav-port', 'asset-video']);
    } elseif (!empty($payload['tagIds'])) {
        $tagId = (string)$payload['tagIds'][0];
        if ($tagId === 'tag-uuid-1') {
            $items = assetItems(['asset-tag-1', 'asset-tag-archived']);
        } elseif ($tagId === 'tag-uuid-2') {
            $items = assetItems(['asset-tag-2']);
        } elseif ($tagId === 'tag-uuid-3') {
            $items = assetItems(['asset-archived', 'asset-tag-1']);
        } else {
            $items = [];
        }
    } elseif (array_key_exists('takenAfter', $payload) || array_key_exists('takenBefore', $payload)) {
        $items = assetItems(['asset-date-1']);
    }

    if (($payload['type'] ?? null) === 'IMAGE') {
        $items = array_values(array_filter(
            $items,
            static fn(array $item): bool => ($item['type'] ?? 'IMAGE') === 'IMAGE'
        ));
    }

    respondJson(200, [
        'assets' => [
            'items' => $items,
            'nextPage' => $nextPage,
        ],
    ]);
}

if ($method === 'GET' && preg_match('#^/api/assets/([^/]+)/thumbnail$#', $path, $m)) {
    $assetId = rawurldecode($m[1]);
    $known = array_merge(array_keys(allAssets()), array_keys(infoAssets()), ['asset-1', 'asset-2']);
    if (!in_array($assetId, $known, true)) {
        respondJson(404, ['message' => 'Asset not found']);
    }
    $size = (string)($query['size'] ?? 'thumbnail');
    if ($size === 'fullsize' || str_contains($assetId, 'webp')) {
        respondImage('webp');
    } elseif ($size === 'preview') {
        respondImage('png');
    }
    respondImage('jpeg');
}

if ($method === 'GET' && preg_match('#^/api/assets/([^/]+)$#', $path, $m)) {
    $assetId = rawurldecode($m[1]);
    $infoAssets = infoAssets();
    if (!isset($infoAssets[$assetId])) {
        respondJson(404, ['message' => 'Asset not found']);
    }
    respondJson(200, $infoAssets[$assetId]);
}

respondJson(404, ['message' => 'Not found']);
