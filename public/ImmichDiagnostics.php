<?php

/**
 * Checks that Immich is reachable and the API key has the needed permissions.
 */
final class ImmichDiagnostics {
    private Configuration $configuration;
    private HttpClient $http;
    /** @var callable(string): void */
    private $logger;

    public function __construct(
        Configuration $configuration,
        ?HttpClient $http = null,
        ?callable $logger = null
    ) {
        $this->configuration = $configuration;
        $this->http = $http ?? new CurlHttpClient(2, 5);
        $this->logger = $logger ?? static function (string $message): void {
            error_log($message);
        };
    }

    /**
     * @return array<int, array{id: string, label: string, ok: bool}>
     */
    public function run(): array {
        $url = trim($this->configuration->getString(Configuration::IMMICH_URL));
        $apiKey = trim($this->configuration->getString(Configuration::IMMICH_API_KEY));
        $configOk = $url !== '' && $apiKey !== '';

        $checks = [[
            'id' => 'config',
            'label' => 'Configuration (IMMICH_URL and IMMICH_API_KEY)',
            'ok' => $configOk,
        ]];
        if (!$configOk) {
            return $checks;
        }

        $base = rtrim($url, '/');
        $headers = ['x-api-key' => $apiKey, 'Accept' => 'application/json'];

        $checks[] = [
            'id' => 'albums',
            'label' => 'Immich reachable and album.read permission',
            'ok' => $this->checkJson('GET', $base . '/api/albums', $headers, null, 'album.read'),
        ];
        $checks[] = [
            'id' => 'assets',
            'label' => 'Search assets (asset.read permission)',
            'ok' => $this->checkJson(
                'POST',
                $base . '/api/search/metadata',
                $headers + ['Content-Type' => 'application/json'],
                (string)json_encode(['size' => 1, 'page' => 1]),
                'asset.read',
                'assets'
            ),
        ];
        $checks[] = [
            'id' => 'tags',
            'label' => 'List tags (tag.read permission)',
            'ok' => $this->checkJson('GET', $base . '/api/tags', $headers, null, 'tag.read'),
        ];

        return $checks;
    }

    /**
     * @param array<string, string> $headers
     */
    private function checkJson(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        string $permission,
        ?string $requiredKey = null
    ): bool {
        try {
            $response = $this->http->request($method, $url, $headers, $body, false, 5);
        } catch (\Throwable $e) {
            ($this->logger)("Immich diagnostics: $permission connection failed: " . $e->getMessage());
            return false;
        }

        if ($response->status === 401 || $response->status === 403) {
            ($this->logger)("Immich diagnostics: $permission not permitted (HTTP {$response->status})");
            return false;
        }
        if ($response->status !== 200) {
            ($this->logger)("Immich diagnostics: $permission failed (HTTP {$response->status})");
            return false;
        }

        $data = json_decode($response->body, true);
        if (!is_array($data)) {
            ($this->logger)("Immich diagnostics: $permission returned invalid JSON");
            return false;
        }
        if ($requiredKey !== null && !isset($data[$requiredKey])) {
            ($this->logger)("Immich diagnostics: $permission response is missing '$requiredKey'");
            return false;
        }

        return true;
    }
}
