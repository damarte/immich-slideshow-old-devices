<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class RestrictToEnabledTest extends IntegrationTestCase {
    public function testRestrictedManifestAndPageOnlyAllowEnabledSources(): void {
        $app = $this->startApp([
            'ALBUM_ID' => 'album-1',
            'RESTRICT_TO_ENABLED' => 'true',
        ]);

        $manifest = Http::get($app->url('/manifest.php?album_id=album-1'));
        $manifest->assertStatus(200);
        $this->assertSame(['album-1'], array_column($manifest->json()['albums'] ?? [], 'id'));

        foreach (['album-2', 'favorites', 'tag:Family', 'since:2024-01-01', 'range:2024-01-01..2024-12-31'] as $source) {
            $forbiddenManifest = Http::get($app->url('/manifest.php?album_id=' . rawurlencode($source)));
            $forbiddenManifest->assertStatus(403);
            $this->assertSame('no-store', $forbiddenManifest->header('cache-control'));
            $this->assertStringContainsString('application/json', (string)$forbiddenManifest->header('content-type'));
            $this->assertSame(
                ['error' => 'Source is not enabled: ' . $source],
                $forbiddenManifest->json()
            );

            $forbiddenPage = Http::get($app->url('/?album_id=' . rawurlencode($source)));
            $forbiddenPage->assertStatus(403);
            $this->assertSame('no-store', $forbiddenPage->header('cache-control'));
            $this->assertStringContainsString('Source is not enabled: ' . $source, $forbiddenPage->body);
        }

        $page = Http::get($app->url('/?album_id=album-1'));
        $page->assertStatus(200);
        $this->assertSame(
            ['asset-land', 'asset-port', 'asset-square'],
            array_column($this->photosFromHtml($page->body), 'id')
        );

        $default = Http::get($app->url('/'));
        $default->assertStatus(200);
    }

    public function testRestrictedAllowsSubsetAndReorderingOfEnabledSources(): void {
        $app = $this->startApp([
            'ALBUM_ID' => 'album-1,album-2',
            'RESTRICT_TO_ENABLED' => 'true',
        ]);

        $response = Http::get($app->url('/manifest.php?album_id=album-2,%20album-1'));

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertSame(['album-2', 'album-1'], array_column($data['albums'] ?? [], 'id'));
        $this->assertSame(
            ['asset-port', 'asset-extra', 'asset-land', 'asset-square'],
            array_column($data['photos'] ?? [], 'id')
        );
    }

    public function testRestrictionIsOffByDefault(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1']);

        $response = Http::get($app->url('/manifest.php?album_id=favorites'));

        $response->assertStatus(200);
        $this->assertSame(
            ['asset-fav', 'asset-fav-port'],
            array_column($response->json()['photos'] ?? [], 'id')
        );
    }
}
