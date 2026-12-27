<?php

/**
 * Immich API Client
 */
class ImmichApi implements ImmichGateway {
    private string $immich_url;
    private string $api_key;
    private HttpClient $http;
    private ImageConverter $converter;
    /** @var callable(string): void */
    private $logger;

    /**
     * @param string $immich_url Base URL for Immich API
     * @param string $api_key API key for authentication
     */
    public function __construct(
        string $immich_url,
        string $api_key,
        ?HttpClient $http = null,
        ?ImageConverter $converter = null,
        ?callable $logger = null
    ) {
        if (empty($immich_url) || empty($api_key)) {
            throw new InvalidArgumentException('Immich URL and API key are required');
        }
        $this->immich_url = rtrim($immich_url, '/');
        $this->api_key = $api_key;
        $this->http = $http ?? new CurlHttpClient();
        $this->converter = $converter ?? new GdImageConverter();
        $this->logger = $logger ?? static function (string $message): void {
            error_log($message);
        };
    }

    /**
     * Get albums
     *
     * @return array<mixed> List of albums
     * @throws ImmichException If there's an error in the request
     */
    public function getAlbums(): array {
        $response = $this->send('GET', "{$this->immich_url}/api/albums", $this->jsonHeaders());

        if ($response->status !== 200) {
            $error = "HTTP error {$response->status} when connecting to Immich {$response->body}";
            $this->log($error);
            throw new ImmichHttpException($error, $response->status);
        }

        $data = json_decode($response->body, true);
        if (!is_array($data)) {
            $error = "Invalid response from Immich: {$response->body}";
            $this->log($error);
            throw new ImmichResponseException($error);
        }

        return $data;
    }

    /**
     * Get album assets
     *
     * @param string $album_id Album ID
     * @return array<int, array{id: string, orientation: string}> List of album assets
     * @throws ImmichException If there's an error in the request
     */
    public function getAlbumAssets(string $album_id): array {
        if (empty($album_id)) {
            throw new InvalidArgumentException('Album ID is required');
        }

        return $this->searchAssets(['albumIds' => [$album_id]]);
    }

    /**
     * Get favorite assets
     *
     * @return array<int, array{id: string, orientation: string}> List of favorite assets
     * @throws ImmichException If there's an error in the request
     */
    public function getFavoriteAssets(): array {
        return $this->searchAssets(['isFavorite' => true]);
    }

    /**
     * Get photos taken within a date range (either end may be null)
     *
     * @param string|null $after  Start date, YYYY-MM-DD (inclusive)
     * @param string|null $before End date, YYYY-MM-DD (inclusive)
     * @return array<int, array{id: string, orientation: string}> List of assets
     * @throws ImmichException If there's an error in the request
     */
    public function getAssetsByDate(?string $after, ?string $before): array {
        // visibility=timeline leaves out archived, hidden and locked assets
        $filters = ['type' => 'IMAGE', 'visibility' => 'timeline'];
        if (!empty($after)) {
            $filters['takenAfter'] = $after . 'T00:00:00.000Z';
        }
        if (!empty($before)) {
            $filters['takenBefore'] = $before . 'T23:59:59.999Z';
        }
        return $this->searchAssets($filters);
    }

    /**
     * Get photos with a given tag
     *
     * @param string $tag Tag name, full path (Parent/Child) or tag ID
     * @return array<int, array{id: string, orientation: string}> List of assets
     * @throws ImmichException If the tag does not exist or the request fails
     */
    public function getAssetsByTag(string $tag): array {
        return $this->searchAssets([
            'tagIds' => [$this->resolveTagId($tag)],
            'type' => 'IMAGE',
            'visibility' => 'timeline',
        ]);
    }

    /**
     * Find a tag ID by name or full path (case-insensitive); IDs pass through
     */
    private function resolveTagId(string $tag): string {
        $tag = trim($tag);
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $tag)) {
            return $tag;
        }

        $response = $this->send('GET', "{$this->immich_url}/api/tags", $this->jsonHeaders());
        if ($response->status !== 200) {
            $error = "HTTP error {$response->status} when listing Immich tags (the API key needs tag.read)";
            $this->log($error);
            throw new ImmichHttpException($error, $response->status);
        }

        // mbstring is not always installed; fall back to strtolower
        $lower = function_exists('mb_strtolower') ? 'mb_strtolower' : 'strtolower';
        $wanted = $lower($tag);
        foreach (json_decode($response->body, true) ?: [] as $t) {
            if ($lower($t['value'] ?? '') === $wanted || $lower($t['name'] ?? '') === $wanted) {
                return $t['id'];
            }
        }

        $error = "Tag not found in Immich: $tag";
        $this->log($error);
        throw new TagNotFoundException($error);
    }

    /**
     * Get the ID of one favorite asset, for use as a thumbnail
     *
     * @return string|null Asset ID, or null if there are no favorites
     * @throws ImmichException If there's an error in the request
     */
    public function getFirstFavoriteAssetId(): ?string {
        $photos = $this->searchAssets(['isFavorite' => true], 1, false);
        return $photos[0]['id'] ?? null;
    }

    /**
     * Search assets with the given filters
     *
     * Immich v3 removed assets from GET /api/albums/{id}.
     * Use POST /api/search/metadata instead, paginating until done.
     *
     * @param array<string, mixed> $filters Search filters (e.g. albumIds, isFavorite)
     * @param int $size Page size
     * @param bool $paginate Whether to fetch all pages or just the first one
     * @return array<int, array{id: string, orientation: string}> List of assets
     * @throws ImmichException If there's an error in the request
     */
    private function searchAssets(array $filters, int $size = 1000, bool $paginate = true): array {
        $photos = [];
        $page = 1;

        do {
            $url = "{$this->immich_url}/api/search/metadata";
            $body = json_encode($filters + [
                'type' => 'IMAGE',
                'size' => $size,
                'page' => $page,
            ]);

            $response = $this->send(
                'POST',
                $url,
                $this->jsonHeaders(['Content-Type' => 'application/json']),
                (string)$body
            );

            if ($response->status !== 200) {
                $error = "HTTP error {$response->status} when connecting to Immich {$response->body}";
                $this->log($error);
                throw new ImmichHttpException($error, $response->status);
            }

            $data = json_decode($response->body, true);

            if (!is_array($data) || !isset($data['assets']['items'])) {
                $error = "Invalid response from Immich: {$response->body}";
                $this->log($error);
                throw new ImmichResponseException($error);
            }

            foreach ($data['assets']['items'] as $asset) {
                if (!isset($asset['id']) || !empty($asset['isArchived']) || !empty($asset['isTrashed'])) {
                    continue;
                }

                // Determine orientation based on image dimensions (v3 exposes these as top-level fields)
                $orientation = 'landscape';
                if (isset($asset['height']) && isset($asset['width'])) {
                    if ($asset['height'] > $asset['width']) {
                        $orientation = 'portrait';
                    }
                }

                $photos[] = [
                    'id' => $asset['id'],
                    'orientation' => $orientation,
                ];
            }

            $nextPage = $data['assets']['nextPage'] ?? null;
            $page = ($paginate && $nextPage !== null) ? (int)$nextPage : null;
        } while ($page !== null);

        return $photos;
    }

    /**
     * Get a specific asset
     *
     * @param string $asset_id Asset ID
     * @param string $size Thumbnail size
     * @return array{0: string, 1: string} [string $content_type, string $image_data]
     * @throws ImmichException If there's an error in the request or conversion
     * @throws InvalidArgumentException If the asset ID or size is invalid
     */
    public function getAsset(string $asset_id, string $size): array {
        if (empty($asset_id) || empty($size)) {
            throw new InvalidArgumentException('Asset ID and size are required');
        }
        if (!AssetId::isValid($asset_id)) {
            throw new InvalidArgumentException('Invalid asset ID');
        }

        $sizes = ['thumbnail', 'preview', 'fullsize'];

        if (!in_array($size, $sizes, true)) {
            throw new InvalidArgumentException('Size must be one of: ' . implode(', ', $sizes));
        }

        $url = "{$this->immich_url}/api/assets/" . AssetId::encode($asset_id)
            . '/thumbnail?size=' . rawurlencode($size);
        $response = $this->send(
            'GET',
            $url,
            ['x-api-key' => $this->api_key, 'Accept' => 'application/octet-stream'],
            null,
            true
        );

        if ($response->status !== 200) {
            throw new ImmichHttpException("Error HTTP {$response->status} when connecting to Immich", $response->status);
        }

        $image_data = $response->body;
        $content_type = ImageProcessor::normalizeContentType((string)$response->header('content-type'));

        if ($content_type === 'image/webp') {
            // If content is webp, convert to jpg for compatibility
            $image_data = $this->converter->webpToJpeg($image_data, 85);
            $content_type = 'image/jpeg';
        }

        return [$content_type, $image_data];
    }

    /**
     * Capture date and album names of one asset, for the photo info overlay
     *
     * @param string $asset_id Asset ID
     * @param array<int, string>|null $allowed_album_ids When set, only albums in this list are named
     * @return array{date: string|null, albums: array<int, string>} ['date' => string|null, 'albums' => string[]]
     * @throws ImmichException If there's an error in the request
     * @throws InvalidArgumentException If the asset ID is invalid
     */
    public function getAssetInfo(string $asset_id, ?array $allowed_album_ids = null): array {
        if (!AssetId::isValid($asset_id)) {
            throw new InvalidArgumentException('Invalid asset ID');
        }
        $encoded_id = AssetId::encode($asset_id);
        $asset = $this->getJson('/api/assets/' . $encoded_id);
        $albums = $this->getJson('/api/albums?assetId=' . rawurlencode($asset_id));
        if ($allowed_album_ids !== null) {
            $allowed_album_ids = array_map('strval', $allowed_album_ids);
        }

        $names = [];
        foreach ($albums as $album) {
            $album_id = isset($album['id']) ? (string)$album['id'] : '';
            if ($allowed_album_ids !== null && !in_array($album_id, $allowed_album_ids, true)) {
                continue;
            }
            if (!empty($album['albumName'])) {
                $names[] = $album['albumName'];
            }
        }

        return [
            // localDateTime is the capture time in the photo's own time zone
            'date' => $asset['localDateTime'] ?? ($asset['fileCreatedAt'] ?? null),
            'albums' => $names,
        ];
    }

    /**
     * GET a JSON endpoint of the Immich API
     *
     * @return array<mixed>
     */
    private function getJson(string $path): array {
        $response = $this->send('GET', $this->immich_url . $path, $this->jsonHeaders(), null, false, 15);
        if ($response->status !== 200) {
            $error = "HTTP error {$response->status} on GET $path";
            $this->log($error);
            throw new ImmichHttpException($error, $response->status);
        }
        $data = json_decode($response->body, true);
        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    private function jsonHeaders(array $extra = []): array {
        return ['x-api-key' => $this->api_key, 'Accept' => 'application/json'] + $extra;
    }

    /**
     * @param array<string, string> $headers
     * @throws ImmichHttpException On transport errors
     */
    private function send(
        string $method,
        string $url,
        array $headers,
        ?string $body = null,
        bool $followRedirects = false,
        int $timeout = 0
    ): HttpResponse {
        try {
            return $this->http->request($method, $url, $headers, $body, $followRedirects, $timeout);
        } catch (HttpTransportException $e) {
            $error = 'Error: ' . $e->getMessage();
            $this->log($error);
            throw new ImmichHttpException($error, 0, $e);
        }
    }

    private function log(string $message): void {
        ($this->logger)($message);
    }
}
