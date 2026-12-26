<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

/**
 * Contract relied upon by the companion native app (Photo Frame,
 * https://github.com/dhruvb14/immich-slideshow-old-devices-native-app):
 * manifest.php lists photo IDs as JSON with the albums they are in, proxy.php
 * serves those photos as JPEG or PNG, and failures always return an error status
 * instead of 200. If only some albums fail, the 200 response marks those.
 */
final class NativeAppContractTest extends IntegrationTestCase {
    public function testManifestAndSlideshowPageAgreeOnPhotoIdsForSameQuery(): void {
        $app = $this->startApp();

        $query = 'album_id=album-1&orientation=portrait';
        $manifest = Http::get($app->url('/manifest.php?' . $query));
        $manifest->assertStatus(200);
        $this->assertStringContainsString('application/json', (string)$manifest->header('content-type'));

        $data = $manifest->json();
        $photos = isset($data['photos']) && is_array($data['photos']) ? $data['photos'] : [];
        $this->assertNotEmpty($photos);
        foreach ($photos as $photo) {
            $this->assertIsArray($photo);
            $this->assertIsString($photo['id'] ?? null);
            $this->assertNotSame('', $photo['id']);
        }

        // Older servers have no manifest.php: the app reads `photos: [...]`
        // from the slideshow page instead.
        $page = Http::get($app->url('/?' . $query));
        $page->assertStatus(200);
        $this->assertSame(
            array_column($photos, 'id'),
            array_column($this->photosFromHtml($page->body), 'id')
        );
        $this->assertSame(['asset-port'], array_column($photos, 'id'));
    }

    public function testManifestPhotosAreServedByProxyAsJpegOrPng(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1']);
        $manifest = Http::get($app->url('/manifest.php'));
        $manifest->assertStatus(200);

        $data = $manifest->json();
        $photos = isset($data['photos']) && is_array($data['photos']) ? $data['photos'] : [];
        $ids = array_map('strval', array_column($photos, 'id'));
        $this->assertSame(['asset-land', 'asset-port', 'asset-square'], $ids);

        foreach ($ids as $id) {
            $response = Http::get($app->url(sprintf('/proxy.php?asset=%s&width=800&height=600', $id)));
            $response->assertStatus(200);
            $this->assertContains(
                $response->header('content-type'),
                ['image/jpeg', 'image/png']
            );
            $image = imagecreatefromstring($response->body);
            $this->assertNotFalse($image);
            $this->assertSame(800, imagesx($image));
            $this->assertSame(600, imagesy($image));
        }
    }

    /**
     * One server for several frames: each shows the albums picked on it.
     */
    public function testManifestTellsWhichAlbumsEachPhotoIsIn(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1,album-2']);

        $manifest = Http::get($app->url('/manifest.php'));
        $manifest->assertStatus(200);
        $data = $manifest->json();

        $this->assertSame([
            ['id' => 'album-1', 'name' => 'Family'],
            ['id' => 'album-2', 'name' => 'Trips'],
        ], $data['albums'] ?? null);
        $photos = isset($data['photos']) && is_array($data['photos']) ? $data['photos'] : [];
        $this->assertSame([
            'asset-land' => ['album-1'],
            'asset-port' => ['album-1', 'album-2'],
            'asset-square' => ['album-1'],
            'asset-extra' => ['album-2'],
        ], array_column($photos, 'albums', 'id'));
        // "Empty" exists in Immich, but is not enabled here
        $this->assertStringNotContainsString('album-empty', $manifest->body);
    }

    /**
     * The app keeps photos offline and deletes the ones no longer listed. It must not
     * do that for an album that Immich merely could not deliver.
     */
    public function testAlbumThatCouldNotBeLoadedIsMarkedInsteadOfLookingEmpty(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-gone,album-2']);

        $manifest = Http::get($app->url('/manifest.php'));
        $manifest->assertStatus(200);
        $data = $manifest->json();

        $this->assertSame([
            ['id' => 'album-gone', 'name' => 'album-gone', 'error' => true],
            ['id' => 'album-2', 'name' => 'Trips'],
        ], $data['albums'] ?? null);
        $photos = isset($data['photos']) && is_array($data['photos']) ? $data['photos'] : [];
        $this->assertSame(['asset-port', 'asset-extra'], array_column($photos, 'id'));

        // The slideshow page goes on with the other album, as before
        $page = Http::get($app->url('/'));
        $page->assertStatus(200);
        $this->assertSame([
            ['id' => 'asset-port', 'orientation' => 'portrait'],
            ['id' => 'asset-extra', 'orientation' => 'landscape'],
        ], $this->photosFromHtml($page->body));
    }

    public function testProxyWithoutAssetReturnsBadRequestAsServerUpCheck(): void {
        $app = $this->startApp();

        foreach (['/proxy.php', '/proxy.php?asset='] as $path) {
            $response = Http::get($app->url($path));
            $response->assertStatus(400);
            $this->assertSame('no-store', $response->header('cache-control'));
        }
    }

    public function testFailuresReturnErrorStatusesNeverOk(): void {
        $missingAlbum = $this->startApp();
        $manifestBadRequest = Http::get($missingAlbum->url('/manifest.php'));
        $manifestBadRequest->assertStatus(400);

        $failingImmich = $this->startApp(['ALBUM_ID' => 'album-empty']);
        $manifestUnavailable = Http::get($failingImmich->url('/manifest.php'));
        $manifestUnavailable->assertStatus(503);

        $invalidAsset = Http::get($failingImmich->url('/proxy.php?asset=../api/tags&width=100&height=100'));
        $invalidAsset->assertStatus(400);

        $missingAsset = Http::get($failingImmich->url('/proxy.php?asset=asset-missing&width=100&height=100'));
        $missingAsset->assertStatus(500);
        $this->assertSame('no-store', $missingAsset->header('cache-control'));
    }
}
