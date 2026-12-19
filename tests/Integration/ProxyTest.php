<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class ProxyTest extends IntegrationTestCase {
    public function testDimensionsAreClampedAndInvalidAssetIsRejectedWithoutCaching(): void {
        $app = $this->startApp();

        $clamped = Http::get($app->url('/proxy.php?asset=asset-1&width=100000&height=100'));
        $clamped->assertStatus(200);
        $image = imagecreatefromstring($clamped->body);
        $this->assertNotFalse($image);
        $this->assertSame(4096, imagesx($image));
        $this->assertSame(100, imagesy($image));

        $invalid = Http::get($app->url('/proxy.php?asset=../api/tags&width=10&height=10'));
        $invalid->assertStatus(400);
        $this->assertSame('no-store', $invalid->header('cache-control'));
        $this->assertStringContainsString("Invalid 'asset' parameter", $invalid->body);
        $this->assertCount(1, $this->mock->requests());
    }

    public function testConditionalRequestReturns304WithEtag(): void {
        $app = $this->startApp(['IMAGE_QUALITY' => 'preview']);
        $url = $app->url('/proxy.php?asset=asset-1&width=80&height=60');

        $first = Http::get($url);
        $first->assertStatus(200);
        $etag = $first->header('etag');
        $this->assertNotNull($etag);
        $this->assertStringStartsWith('"', $etag);
        $this->assertStringContainsString('public, max-age=3600', (string)$first->header('cache-control'));

        $second = Http::get($url, ['If-None-Match: ' . $etag]);
        $second->assertStatus(304);
        $this->assertSame('', $second->body);
        $this->assertSame($etag, $second->header('etag'));
        $this->assertStringContainsString('public, max-age=3600', (string)$second->header('cache-control'));

        $invalid = Http::get(
            $app->url('/proxy.php?asset=../api/tags&width=10&height=10'),
            ['If-None-Match: ' . $etag]
        );
        $invalid->assertStatus(400);
        $this->assertSame('no-store', $invalid->header('cache-control'));
    }

    public function testPreviewDefaultsToPngAndSetsCacheHeaders(): void {
        $app = $this->startApp(['IMAGE_QUALITY' => 'preview']);

        $response = Http::get($app->url('/proxy.php?asset=asset-1&width=200&height=100'));

        $response->assertStatus(200);
        $this->assertSame('image/png', $response->header('content-type'));
        $this->assertStringContainsString('public, max-age=3600', (string)$response->header('cache-control'));
        $this->assertNotNull($response->header('expires'));
        $image = imagecreatefromstring($response->body);
        $this->assertNotFalse($image);
        $this->assertSame(200, imagesx($image));
        $this->assertSame(100, imagesy($image));

        $requests = $this->mock->requests();
        $this->assertCount(1, $requests);
        $this->assertSame('/api/assets/asset-1/thumbnail', $requests[0]['path']);
        $this->assertSame(['size' => 'preview'], $requests[0]['query']);
    }

    public function testFitModeUsesBackgroundColorAndFallsBackToPreview(): void {
        $app = $this->startApp([
            'CROP_TO_SCREEN' => 'false',
            'BACKGROUND_COLOR' => 'red',
            'IMAGE_QUALITY' => 'bogus',
        ]);

        $response = Http::get($app->url('/proxy.php?asset=asset-1&width=200&height=100'));

        $response->assertStatus(200);
        $image = imagecreatefromstring($response->body);
        $this->assertNotFalse($image);
        $this->assertSame(200, imagesx($image));
        $this->assertSame(100, imagesy($image));
        $corner = imagecolorsforindex($image, imagecolorat($image, 0, 0));
        $center = imagecolorsforindex($image, imagecolorat($image, 100, 50));
        $this->assertSame([255, 0, 0], [$corner['red'], $corner['green'], $corner['blue']]);
        $this->assertSame([255, 255, 255], [$center['red'], $center['green'], $center['blue']]);

        // Invalid IMAGE_QUALITY falls back to preview.
        $requests = $this->mock->requests();
        $this->assertSame(['size' => 'preview'], $requests[0]['query']);

        // The background query parameter overrides the configured color.
        $override = Http::get($app->url('/proxy.php?asset=asset-1&width=200&height=100&background=blue'));
        $override->assertStatus(200);
        $image2 = imagecreatefromstring($override->body);
        $this->assertNotFalse($image2);
        $corner2 = imagecolorsforindex($image2, imagecolorat($image2, 0, 0));
        $this->assertSame([0, 0, 255], [$corner2['red'], $corner2['green'], $corner2['blue']]);
    }

    public function testFullsizeWebpIsConvertedToJpeg(): void {
        $app = $this->startApp(['IMAGE_QUALITY' => 'fullsize']);

        $response = Http::get($app->url('/proxy.php?asset=asset-1&width=80&height=60'));

        $response->assertStatus(200);
        $this->assertSame('image/jpeg', $response->header('content-type'));
        $image = imagecreatefromstring($response->body);
        $this->assertNotFalse($image);
        $this->assertSame(80, imagesx($image));
        $this->assertSame(60, imagesy($image));

        $requests = $this->mock->requests();
        $this->assertSame(['size' => 'fullsize'], $requests[0]['query']);
    }

    public function testMissingAssetAndUpstreamErrorsAreNotCacheable(): void {
        $app = $this->startApp();

        foreach (['/proxy.php', '/proxy.php?asset='] as $path) {
            $response = Http::get($app->url($path));
            $response->assertStatus(400);
            $this->assertStringContainsString("Missing required 'asset' parameter", $response->body);
        }

        $response = Http::get($app->url('/proxy.php?asset=asset-missing&width=100&height=100'));
        $response->assertStatus(500);
        $this->assertSame('no-store', $response->header('cache-control'));
        $this->assertSame('Error: Unable to process image.', $response->body);
    }
}
