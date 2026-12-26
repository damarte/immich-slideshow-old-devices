<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class InfoTest extends IntegrationTestCase {
    public function testReturnsFormattedDateAndAlbums(): void {
        $uuid = '11111111-1111-1111-1111-111111111111';
        $app = $this->startApp();

        $response = Http::get($app->url('/info.php?asset=' . $uuid));

        $response->assertStatus(200);
        $this->assertStringContainsString('application/json', (string)$response->header('content-type'));
        $this->assertStringContainsString('public, max-age=3600', (string)$response->header('cache-control'));
        $this->assertSame([
            'date' => '17/05/2024',
            'albums' => ['Family', 'Trips'],
        ], $response->json());

        $requests = $this->mock->requests();
        $this->assertCount(2, $requests);
        $this->assertSame('/api/assets/' . $uuid, $requests[0]['path']);
        $this->assertSame('/api/albums', $requests[1]['path']);
        $this->assertSame(['assetId' => $uuid], $requests[1]['query']);
    }

    public function testRestrictToEnabledOnlyReturnsEnabledAlbumNames(): void {
        $uuid = '11111111-1111-1111-1111-111111111111';
        $app = $this->startApp([
            'ALBUM_ID' => 'album-1,favorites,tag:Family',
            'RESTRICT_TO_ENABLED' => 'true',
        ]);

        $response = Http::get($app->url('/info.php?asset=' . $uuid));

        $response->assertStatus(200);
        $this->assertSame([
            'date' => '17/05/2024',
            'albums' => ['Family'],
        ], $response->json());
    }

    public function testRestrictToEnabledWithoutEnabledAlbumsReturnsNoNames(): void {
        $uuid = '11111111-1111-1111-1111-111111111111';
        $app = $this->startApp([
            'ALBUM_ID' => 'favorites',
            'RESTRICT_TO_ENABLED' => 'true',
        ]);

        $response = Http::get($app->url('/info.php?asset=' . $uuid));

        $response->assertStatus(200);
        $this->assertSame([
            'date' => '17/05/2024',
            'albums' => [],
        ], $response->json());
    }

    public function testConditionalRequestReturns304WithEtag(): void {
        $app = $this->startApp();
        $url = $app->url('/info.php?asset=11111111-1111-1111-1111-111111111111');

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

    public function testInvalidAssetAndImmichErrors(): void {
        $app = $this->startApp();

        foreach (['/info.php', '/info.php?asset=not-a-uuid', '/info.php?asset='] as $path) {
            $response = Http::get($app->url($path));
            $response->assertStatus(400);
            $this->assertStringContainsString('application/json', (string)$response->header('content-type'));
            $this->assertSame('no-store', $response->header('cache-control'));
            $this->assertSame(['error' => 'invalid asset'], $response->json());
        }

        $response = Http::get($app->url('/info.php?asset=99999999-9999-9999-9999-999999999999'));
        $response->assertStatus(502);
        $this->assertStringContainsString('application/json', (string)$response->header('content-type'));
        $this->assertSame('no-store', $response->header('cache-control'));
        $this->assertSame(['error' => 'immich'], $response->json());
    }
}
