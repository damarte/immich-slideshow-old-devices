<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class IndexTest extends IntegrationTestCase {
    public function testMissingAlbumIdReturnsBadRequest(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/'));

        $response->assertStatus(400);
        $this->assertStringContainsString("Missing required parameter 'album_id'", $response->body);
    }

    public function testRendersSlideshowWithDefaults(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1']);

        $response = Http::get($app->url('/'));

        $response->assertStatus(200);
        $this->assertSame([
            ['id' => 'asset-land', 'orientation' => 'landscape'],
            ['id' => 'asset-port', 'orientation' => 'portrait'],
            ['id' => 'asset-square', 'orientation' => 'landscape'],
        ], $this->photosFromHtml($response->body));
        $this->assertStringContainsString('<html lang="es">', $response->body);
        $this->assertStringContainsString('duration: 5', $response->body);
        $this->assertStringContainsString('transition: 1,', $response->body);
        $this->assertStringContainsString('showInfo: false', $response->body);
        $this->assertStringContainsString('showClock: false', $response->body);
        $this->assertStringNotContainsString('id="sleep-clock"', $response->body);
        $this->assertStringContainsString('activeStart: null', $response->body);
        $this->assertStringContainsString('activeEnd: null', $response->body);
        $this->assertStringContainsString('<meta name="theme-color" content="#000000"/>', $response->body);
        $this->assertStringContainsString(
            '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"/>',
            $response->body
        );
    }

    public function testQueryParametersOverrideEnvironment(): void {
        $app = $this->startApp([
            'ALBUM_ID' => 'album-1',
            'BACKGROUND_COLOR' => 'blue',
            'STATUS_BAR_STYLE' => 'default',
            'TRANSITION_SECONDS' => '3',
            'SHOW_INFO' => 'false',
            'IMAGES_ORIENTATION' => 'all',
        ]);

        $response = Http::get($app->url(
            '/?album_id=favorites&duration=12&transition=2.5&info=true'
            . '&orientation=portrait&status_bar=black&background=%23ff0000&hours=18:00-02:00'
        ));

        $response->assertStatus(200);
        $this->assertSame(
            [['id' => 'asset-fav-port', 'orientation' => 'portrait']],
            $this->photosFromHtml($response->body)
        );
        $this->assertStringContainsString('duration: 12', $response->body);
        $this->assertStringContainsString('transition: 2.5,', $response->body);
        $this->assertStringContainsString('opacity 2.5s ease-in-out', $response->body);
        $this->assertStringContainsString('opacity 1.5s ease-in-out', $response->body);
        $this->assertStringContainsString('showInfo: true', $response->body);
        $this->assertStringContainsString('activeStart: 1080', $response->body);
        $this->assertStringContainsString('activeEnd: 120', $response->body);
        $this->assertStringContainsString('<meta name="theme-color" content="#ff0000"/>', $response->body);
        $this->assertStringContainsString('background-color: #ff0000;', $response->body);
        $this->assertStringContainsString(
            '<meta name="apple-mobile-web-app-status-bar-style" content="black"/>',
            $response->body
        );

        $requests = $this->metadataRequests();
        $this->assertCount(1, $requests);
        $body = json_decode($requests[0]['body'], true);
        $this->assertTrue($body['isFavorite']);
    }

    public function testClockOnSleepScreenCanBeEnabledByConfig(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1', 'SHOW_CLOCK' => 'true']);

        $response = Http::get($app->url('/'));

        $response->assertStatus(200);
        $this->assertStringContainsString('showClock: true', $response->body);
        $this->assertStringContainsString('id="sleep-clock"', $response->body);
        $this->assertStringContainsString('id="sleep-time"', $response->body);
        $this->assertStringContainsString('id="sleep-date"', $response->body);
    }

    public function testMultipleSourcesAreCombinedAndDeduplicated(): void {
        $app = $this->startApp([
            'ALBUM_ID' => 'album-1,album-2,favorites,since:2024-01-01,range:2024-01-01..2024-12-31,tag:Family',
        ]);

        $response = Http::get($app->url('/'));

        $response->assertStatus(200);
        $this->assertSame([
            ['id' => 'asset-land', 'orientation' => 'landscape'],
            ['id' => 'asset-port', 'orientation' => 'portrait'],
            ['id' => 'asset-square', 'orientation' => 'landscape'],
            ['id' => 'asset-extra', 'orientation' => 'landscape'],
            ['id' => 'asset-fav', 'orientation' => 'landscape'],
            ['id' => 'asset-fav-port', 'orientation' => 'portrait'],
            ['id' => 'asset-date-1', 'orientation' => 'landscape'],
            ['id' => 'asset-tag-1', 'orientation' => 'landscape'],
        ], $this->photosFromHtml($response->body));

        $this->assertCount(6, $this->metadataRequests());
        $tagRequests = array_values(array_filter(
            $this->mock->requests(),
            fn(array $request): bool => $request['path'] === '/api/tags'
        ));
        $this->assertCount(1, $tagRequests);
    }

    public function testNoPhotosReturnsRetryPage(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-empty']);

        $response = Http::get($app->url('/'));

        $response->assertStatus(503);
        $this->assertSame('15', $response->header('retry-after'));
        $this->assertStringContainsString('no-store', (string)$response->header('cache-control'));
        $this->assertStringContainsString('No se pudo cargar el slideshow.', $response->body);
        $this->assertStringContainsString('<meta http-equiv="refresh" content="15"/>', $response->body);
        $this->assertStringNotContainsString('No photos found', $response->body);
    }

    public function testConfigFileOverridesEnvironment(): void {
        $app = $this->startApp(
            [
                'ALBUM_ID' => 'album-1',
                'SHOW_INFO' => 'false',
                'BACKGROUND_COLOR' => 'blue',
                'TRANSITION_SECONDS' => '1',
            ],
            [
                'ALBUM_ID' => 'favorites',
                'SHOW_INFO' => 'true',
                'BACKGROUND_COLOR' => 'red',
                'TRANSITION_SECONDS' => '2.5',
            ]
        );

        $response = Http::get($app->url('/'));

        $response->assertStatus(200);
        $this->assertSame(
            ['asset-fav', 'asset-fav-port'],
            array_column($this->photosFromHtml($response->body), 'id')
        );
        $this->assertStringContainsString('showInfo: true', $response->body);
        $this->assertStringContainsString('transition: 2.5,', $response->body);
        $this->assertStringContainsString('<meta name="theme-color" content="red"/>', $response->body);
    }
}
