<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class ThumbnailTest extends IntegrationTestCase {
    public function testReturnsCachedJpegThumbnail(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/thumbnail.php?asset=asset-1'));

        $response->assertStatus(200);
        $this->assertSame('image/jpeg', $response->header('content-type'));
        $this->assertStringContainsString('public, max-age=3600', (string)$response->header('cache-control'));
        $this->assertNotNull($response->header('expires'));
        $info = getimagesizefromstring($response->body);
        $this->assertIsArray($info);
        $this->assertSame('image/jpeg', $info['mime']);

        $requests = $this->mock->requests();
        $this->assertCount(1, $requests);
        $this->assertSame('/api/assets/asset-1/thumbnail', $requests[0]['path']);
        $this->assertSame(['size' => 'thumbnail'], $requests[0]['query']);
        $this->assertSame('test-key', $requests[0]['headers']['x-api-key']);

        // JPEG thumbnails are passed through byte-for-byte without GD re-encoding.
        $raw = Http::get(
            $this->mock->url('/api/assets/asset-1/thumbnail?size=thumbnail'),
            ['x-api-key: test-key']
        );
        $raw->assertStatus(200);
        $this->assertSame($raw->body, $response->body);
    }

    public function testConditionalRequestReturns304WithEtag(): void {
        $app = $this->startApp();
        $url = $app->url('/thumbnail.php?asset=asset-1');

        $first = Http::get($url);
        $first->assertStatus(200);
        $etag = $first->header('etag');
        $this->assertNotNull($etag);
        $this->assertStringStartsWith('"', $etag);

        $second = Http::get($url, ['If-None-Match: ' . $etag]);
        $second->assertStatus(304);
        $this->assertSame('', $second->body);
        $this->assertSame($etag, $second->header('etag'));
        $this->assertStringContainsString('public, max-age=3600', (string)$second->header('cache-control'));
    }

    public function testMissingAssetAndUpstreamErrorsAreNotCacheable(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/thumbnail.php'));
        $response->assertStatus(400);
        $this->assertStringContainsString("Missing required 'asset' parameter", $response->body);

        $response = Http::get($app->url('/thumbnail.php?asset=asset-missing'));
        $response->assertStatus(500);
        $this->assertSame('no-store', $response->header('cache-control'));
        $this->assertSame('Error: Unable to process image.', $response->body);

        $invalid = Http::get($app->url('/thumbnail.php?asset=../api/tags'));
        $invalid->assertStatus(400);
        $this->assertSame('no-store', $invalid->header('cache-control'));
        $this->assertStringContainsString("Invalid 'asset' parameter", $invalid->body);
        $this->assertCount(1, $this->mock->requests());
    }
}
