<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class ManifestTest extends IntegrationTestCase {
    public function testReturnsPhotosAsJson(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1']);

        $response = Http::get($app->url('/manifest.php'));

        $response->assertStatus(200);
        $this->assertStringContainsString('application/json', (string)$response->header('content-type'));
        $this->assertSame('no-store', $response->header('cache-control'));
        $this->assertSame([
            'photos' => [
                ['id' => 'asset-land', 'orientation' => 'landscape', 'albums' => ['album-1']],
                ['id' => 'asset-port', 'orientation' => 'portrait', 'albums' => ['album-1']],
                ['id' => 'asset-square', 'orientation' => 'landscape', 'albums' => ['album-1']],
            ],
            'albums' => [
                ['id' => 'album-1', 'name' => 'Family'],
            ],
        ], $response->json());
    }

    public function testQueryParametersSelectSourcesForManifest(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/manifest.php?album_id=favorites'));

        $response->assertStatus(200);
        $this->assertSame([
            ['id' => 'asset-fav', 'orientation' => 'landscape', 'albums' => ['favorites']],
            ['id' => 'asset-fav-port', 'orientation' => 'portrait', 'albums' => ['favorites']],
        ], $response->json()['photos'] ?? null);
    }

    public function testInvalidQueryAndUpstreamFailureReturnSafeJson(): void {
        $app = $this->startApp();

        $invalid = Http::get($app->url('/manifest.php'));
        $invalid->assertStatus(400);
        $this->assertSame('no-store', $invalid->header('cache-control'));
        $this->assertStringContainsString('application/json', (string)$invalid->header('content-type'));
        $this->assertSame(['error' => "Missing required parameter 'album_id'"], $invalid->json());

        $failure = Http::get($app->url('/manifest.php?album_id=album-empty'));
        $failure->assertStatus(503);
        $this->assertSame('15', $failure->header('retry-after'));
        $this->assertSame('no-store', $failure->header('cache-control'));
        $this->assertSame(['error' => 'Unable to fetch photos'], $failure->json());
        $this->assertStringNotContainsString('No photos found', $failure->body);
    }
}
