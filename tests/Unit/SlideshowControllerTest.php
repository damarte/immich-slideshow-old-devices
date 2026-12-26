<?php

declare(strict_types=1);

namespace Tests\Unit;

use Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SlideshowController;
use SlideshowOptions;
use SlideshowService;
use Tests\Support\FakeImmichGateway;

final class SlideshowControllerTest extends TestCase {
    private string $configFile;

    protected function setUp(): void {
        $this->configFile = sys_get_temp_dir() . '/immich-controller-' . bin2hex(random_bytes(6)) . '.json';
    }

    protected function tearDown(): void {
        if (is_file($this->configFile)) {
            unlink($this->configFile);
        }
    }

    /**
     * @param array<string, string> $env
     * @param array<string, mixed> $config
     */
    private function configuration(array $env = [], array $config = []): Configuration {
        if ($config !== []) {
            file_put_contents($this->configFile, json_encode($config));
        }
        return new Configuration($this->configFile, static fn(string $key) => $env[$key] ?? false);
    }

    public function testMissingAlbumReturnsBadRequest(): void {
        $controller = new SlideshowController($this->configuration());

        $response = $controller->handle([]);

        $this->assertSame(400, $response->status);
        $this->assertStringContainsString("Missing required parameter 'album_id'", $response->body);
    }

    public function testServiceFailureReturnsRetryPage(): void {
        $gateway = (new FakeImmichGateway())->withAlbums(['album-1' => []]);
        $service = new SlideshowService($gateway, static function (string $message): void {});
        $controller = new SlideshowController(
            $this->configuration(),
            $service,
            static function (string $message): void {
            }
        );

        $response = $controller->handle(['album_id' => 'album-1']);

        $this->assertSame(503, $response->status);
        $this->assertSame('15', $response->headers['Retry-After']);
        $this->assertSame('no-store', $response->headers['Cache-Control']);
        $this->assertStringContainsString('No se pudo cargar el slideshow.', $response->body);
        $this->assertStringContainsString('<meta http-equiv="refresh" content="15"/>', $response->body);
        $this->assertStringNotContainsString('No photos found', $response->body);
    }

    public function testUnexpectedFailureIsLoggedAndDetailsAreNotExposed(): void {
        $logs = [];
        $service = new class(new \Tests\Support\FakeImmichGateway()) extends SlideshowService {
            public function getPhotos(SlideshowOptions $options): array {
                throw new RuntimeException('sensitive upstream detail');
            }
        };
        $controller = new SlideshowController(
            $this->configuration(),
            $service,
            static function (string $message) use (&$logs): void {
                $logs[] = $message;
            }
        );

        $response = $controller->handle(['album_id' => 'album-1', 'background' => '#ff0000']);

        $this->assertSame(503, $response->status);
        $this->assertStringContainsString('No se pudo cargar el slideshow.', $response->body);
        $this->assertStringContainsString('background-color: #ff0000;', $response->body);
        $this->assertStringNotContainsString('sensitive upstream detail', $response->body);
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('sensitive upstream detail', $logs[0]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function maliciousAssetIds(): array {
        return [
            'closing script' => ['</script><script>alert(1)</script>'],
            'event handler' => ['"><img src=x onerror=alert(1)>'],
            'quotes and amp' => ["asset'\"&"],
        ];
    }

    #[DataProvider('maliciousAssetIds')]
    public function testEmbeddedJsonEscapesHtmlDangerousCharacters(string $id): void {
        $gateway = (new FakeImmichGateway())->withAlbums([
            'album-1' => [['id' => $id, 'orientation' => 'landscape']],
        ]);
        $service = new SlideshowService($gateway, static function (string $message): void {});
        $controller = new SlideshowController($this->configuration(), $service);

        $response = $controller->handle(['album_id' => 'album-1']);

        $this->assertSame(200, $response->status);
        $this->assertStringNotContainsString('</script><script>alert(1)</script>', $response->body);
        $this->assertStringNotContainsString('"><img src=x', $response->body);
        $this->assertStringNotContainsString($id, $response->body);
        $this->assertSame(1, preg_match('/photos:\s*(\[.*?\]),\s*duration:/s', $response->body, $m));
        $this->assertSame($id, json_decode($m[1], true)[0]['id']);
    }

    public function testSuccessfulRequestRendersSlideshow(): void {
        $gateway = (new FakeImmichGateway())->withAlbums([
            'album-1' => [
                ['id' => 'asset-1', 'orientation' => 'landscape'],
                ['id' => 'asset-2', 'orientation' => 'portrait'],
            ],
        ]);
        $service = new SlideshowService($gateway, static function (string $message): void {});
        $controller = new SlideshowController(
            $this->configuration([], [
                Configuration::BACKGROUND_COLOR => 'black',
                Configuration::STATUS_BAR_STYLE => 'black-translucent',
            ]),
            $service
        );

        $response = $controller->handle([
            'album_id' => 'album-1',
            'duration' => '12',
            'transition' => '2.5',
            'info' => 'true',
            'hours' => '18:00-02:00',
        ]);

        $this->assertSame(200, $response->status);
        $html = $response->body;
        $this->assertStringStartsWith('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('<html lang="es">', $html);
        $this->assertStringContainsString('assets/main.css?v=', $html);
        $this->assertStringContainsString('assets/main.js?v=', $html);
        $this->assertStringContainsString('duration: 12', $html);
        $this->assertStringContainsString('transition: 2.5', $html);
        $this->assertStringContainsString('showInfo: true', $html);
        $this->assertStringContainsString('showClock: false', $html);
        $this->assertStringNotContainsString('id="sleep-clock"', $html);
        $this->assertStringContainsString('activeStart: 1080', $html);
        $this->assertStringContainsString('activeEnd: 120', $html);
        $this->assertMatchesRegularExpression('/photos:\s*\[\{"id":"asset-1","orientation":"landscape"\},\{"id":"asset-2","orientation":"portrait"\}\]/', $html);
    }

    public function testSuccessfulRequestRendersClockOnSleepScreenWhenEnabled(): void {
        $gateway = (new FakeImmichGateway())->withAlbums([
            'album-1' => [['id' => 'asset-1', 'orientation' => 'landscape']],
        ]);
        $service = new SlideshowService($gateway, static function (string $message): void {});
        $controller = new SlideshowController(
            $this->configuration([], [Configuration::SHOW_CLOCK => 'true']),
            $service
        );

        $html = $controller->handle(['album_id' => 'album-1'])->body;

        $this->assertStringContainsString('showClock: true', $html);
        $this->assertStringContainsString('id="sleep-clock"', $html);
        $this->assertStringContainsString('id="sleep-time"', $html);
        $this->assertStringContainsString('id="sleep-date"', $html);
    }

    public function testManifestReturnsPhotosAsJson(): void {
        $gateway = (new FakeImmichGateway())->withAlbums([
            'album-1' => [
                ['id' => 'asset-1', 'orientation' => 'landscape'],
                ['id' => 'asset-2', 'orientation' => 'portrait'],
            ],
        ]);
        $service = new SlideshowService($gateway, static function (string $message): void {});
        $controller = new SlideshowController($this->configuration(), $service);

        $response = $controller->manifest(['album_id' => 'album-1']);

        $this->assertSame(200, $response->status);
        $this->assertSame('no-store', $response->headers['Cache-Control']);
        $this->assertStringContainsString('application/json', $response->headers['Content-Type']);
        $this->assertSame([
            'photos' => [
                ['id' => 'asset-1', 'orientation' => 'landscape', 'albums' => ['album-1']],
                ['id' => 'asset-2', 'orientation' => 'portrait', 'albums' => ['album-1']],
            ],
            'albums' => [
                ['id' => 'album-1', 'name' => 'album-1'],
            ],
        ], json_decode($response->body, true));
    }

    public function testRestrictedSourceReturnsForbidden(): void {
        $gateway = (new FakeImmichGateway())->withAlbums([
            'album-1' => [['id' => 'asset-1', 'orientation' => 'landscape']],
        ]);
        $service = new SlideshowService($gateway, static function (string $message): void {});
        $controller = new SlideshowController(
            $this->configuration([], [
                Configuration::ALBUM_ID => 'album-1',
                Configuration::RESTRICT_TO_ENABLED => 'true',
            ]),
            $service
        );

        $page = $controller->handle(['album_id' => 'album-2']);
        $this->assertSame(403, $page->status);
        $this->assertSame('no-store', $page->headers['Cache-Control']);
        $this->assertSame('Error: Source is not enabled: album-2', $page->body);

        $manifest = $controller->manifest(['album_id' => 'album-2']);
        $this->assertSame(403, $manifest->status);
        $this->assertSame('no-store', $manifest->headers['Cache-Control']);
        $this->assertSame(
            ['error' => 'Source is not enabled: album-2'],
            json_decode($manifest->body, true)
        );

        $allowed = $controller->handle(['album_id' => 'album-1']);
        $this->assertSame(200, $allowed->status);
    }

    public function testManifestRejectsMissingAlbumId(): void {
        $controller = new SlideshowController($this->configuration());

        $response = $controller->manifest([]);

        $this->assertSame(400, $response->status);
        $this->assertSame('no-store', $response->headers['Cache-Control']);
        $this->assertSame(
            ['error' => "Missing required parameter 'album_id'"],
            json_decode($response->body, true)
        );
    }

    public function testManifestFailureReturnsUnavailableJsonWithoutDetails(): void {
        $logs = [];
        $gateway = (new FakeImmichGateway())->withAlbums(['album-1' => []]);
        $service = new SlideshowService($gateway, static function (string $message): void {});
        $controller = new SlideshowController(
            $this->configuration(),
            $service,
            static function (string $message) use (&$logs): void {
                $logs[] = $message;
            }
        );

        $response = $controller->manifest(['album_id' => 'album-1']);

        $this->assertSame(503, $response->status);
        $this->assertSame('15', $response->headers['Retry-After']);
        $this->assertSame('no-store', $response->headers['Cache-Control']);
        $this->assertSame(['error' => 'Unable to fetch photos'], json_decode($response->body, true));
        $this->assertStringNotContainsString('No photos found', $response->body);
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('No photos found', $logs[0]);
    }
}
