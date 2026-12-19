<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;
use RuntimeException;

abstract class IntegrationTestCase extends TestCase {
    /**
     * The fake Immich API is stateless between requests (the test log is
     * cleared in setUp), so one server can be shared by the whole run.
     */
    protected static ?MockImmichServer $sharedMock = null;

    protected MockImmichServer $mock;
    /** @var AppServer[] */
    private array $appServers = [];

    protected function setUp(): void {
        if (self::$sharedMock === null) {
            self::$sharedMock = new MockImmichServer();
            register_shutdown_function(static function (): void {
                self::$sharedMock?->stop();
            });
        }
        $this->mock = self::$sharedMock;
        $this->mock->clearRequests();
    }

    protected function tearDown(): void {
        foreach ($this->appServers as $server) {
            $server->stop();
        }
        $this->appServers = [];
    }

    /**
     * @param array<string, string> $env
     * @param array<string, mixed>|null $config
     */
    protected function startApp(array $env = [], ?array $config = null): AppServer {
        $defaults = [
            'IMMICH_URL' => $this->mock->url(),
            'IMMICH_API_KEY' => 'test-key',
        ];
        $server = new AppServer(array_merge($defaults, $env), $config);
        $this->appServers[] = $server;
        return $server;
    }

    /**
     * @return array<int, array{id: string, orientation: string}>
     */
    protected function photosFromHtml(string $html): array {
        if (!preg_match('/photos:\s*(\[.*?\]),\s*duration:/s', $html, $m)) {
            throw new RuntimeException('Could not find photos JSON in slideshow HTML');
        }
        $photos = json_decode($m[1], true);
        if (!is_array($photos)) {
            throw new RuntimeException('Invalid photos JSON in slideshow HTML: ' . $m[1]);
        }
        return $photos;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function metadataRequests(): array {
        return array_values(array_filter(
            $this->mock->requests(),
            fn(array $request): bool => $request['path'] === '/api/search/metadata'
        ));
    }
}
