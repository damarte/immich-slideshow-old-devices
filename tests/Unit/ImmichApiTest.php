<?php

declare(strict_types=1);

namespace Tests\Unit;

use Exception;
use ImmichApi;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockImmichServer;
use Tests\Support\ProcessServer;

final class ImmichApiTest extends TestCase {
    private static MockImmichServer $mock;

    public static function setUpBeforeClass(): void {
        self::$mock = new MockImmichServer();
    }

    public static function tearDownAfterClass(): void {
        self::$mock->stop();
    }

    protected function setUp(): void {
        self::$mock->clearRequests();
    }

    private function api(string $apiKey = 'test-key'): ImmichApi {
        return new ImmichApi(self::$mock->url(), $apiKey);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidCredentials(): array {
        return [
            'empty url' => ['', 'key'],
            'empty api key' => ['http://localhost', ''],
            'both empty' => ['', ''],
        ];
    }

    #[DataProvider('invalidCredentials')]
    public function testConstructorRejectsEmptyCredentials(string $url, string $key): void {
        $this->expectException(InvalidArgumentException::class);
        new ImmichApi($url, $key);
    }

    public function testConstructorStripsTrailingSlash(): void {
        $api = new ImmichApi(self::$mock->url() . '/', 'test-key');
        $this->assertNotEmpty($api->getAlbums());

        $requests = self::$mock->requests();
        $this->assertSame('/api/albums', $requests[0]['path']);
    }

    public function testGetAlbumsReturnsAlbumsAndSendsApiKey(): void {
        $albums = $this->api()->getAlbums();

        $this->assertCount(3, $albums);
        $this->assertSame('album-1', $albums[0]['id']);
        $this->assertSame('Family', $albums[0]['albumName']);
        $this->assertSame('asset-1', $albums[0]['albumThumbnailAssetId']);

        $requests = self::$mock->requests();
        $this->assertCount(1, $requests);
        $this->assertSame('GET', $requests[0]['method']);
        $this->assertSame('/api/albums', $requests[0]['path']);
        $this->assertSame('test-key', $requests[0]['headers']['x-api-key']);
        $this->assertSame('application/json', $requests[0]['headers']['accept']);
    }

    public function testGetAlbumsThrowsOnHttpError(): void {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/HTTP error 401/');
        $this->api('invalid-key')->getAlbums();
    }

    public function testGetAlbumsThrowsOnInvalidJson(): void {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/Invalid response from Immich/');
        $this->api('non-json')->getAlbums();
    }

    public function testGetAlbumsThrowsWhenServerIsUnreachable(): void {
        $port = ProcessServer::freePort();
        $api = new ImmichApi("http://127.0.0.1:$port", 'test-key');

        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/^Error: /');
        $api->getAlbums();
    }

    public function testGetAlbumAssetsRequiresAlbumId(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->api()->getAlbumAssets('');
    }

    public function testGetAlbumAssetsFiltersArchivedTrashedAndDetectsOrientation(): void {
        $assets = $this->api()->getAlbumAssets('album-1');

        $this->assertSame([
            ['id' => 'asset-land', 'orientation' => 'landscape'],
            ['id' => 'asset-port', 'orientation' => 'portrait'],
            ['id' => 'asset-square', 'orientation' => 'landscape'],
        ], $assets);

        $requests = self::$mock->requests();
        $this->assertCount(1, $requests);
        $this->assertSame('/api/search/metadata', $requests[0]['path']);
        $body = json_decode($requests[0]['body'], true);
        $this->assertSame(['albumIds' => ['album-1'], 'type' => 'IMAGE', 'size' => 1000, 'page' => 1], $body);
    }

    public function testSearchAssetsPaginatesUntilNextPageIsNull(): void {
        $assets = $this->api()->getAlbumAssets('album-paged');

        $this->assertSame(
            ['asset-paged-1', 'asset-paged-2', 'asset-paged-3'],
            array_column($assets, 'id')
        );

        $requests = self::$mock->requests();
        $this->assertCount(2, $requests);
        $body1 = json_decode($requests[0]['body'], true);
        $body2 = json_decode($requests[1]['body'], true);
        $this->assertSame(1, $body1['page']);
        $this->assertSame(2, $body2['page']);
        $this->assertSame(['album-paged'], $body1['albumIds']);
        $this->assertSame(['album-paged'], $body2['albumIds']);
        $this->assertSame(1000, $body1['size']);
    }

    public function testGetFavoriteAssetsUsesFavoriteFilter(): void {
        $assets = $this->api()->getFavoriteAssets();

        $this->assertSame([
            ['id' => 'asset-fav', 'orientation' => 'landscape'],
            ['id' => 'asset-fav-port', 'orientation' => 'portrait'],
        ], $assets);

        $requests = self::$mock->requests();
        $this->assertCount(1, $requests);
        $body = json_decode($requests[0]['body'], true);
        $this->assertTrue($body['isFavorite']);
        $this->assertSame('IMAGE', $body['type']);
        $this->assertSame(1000, $body['size']);
        $this->assertSame(1, $body['page']);
    }

    public function testGetFirstFavoriteAssetIdFetchesSinglePage(): void {
        $id = $this->api()->getFirstFavoriteAssetId();

        $this->assertSame('asset-fav', $id);
        $requests = self::$mock->requests();
        $this->assertCount(1, $requests);
        $body = json_decode($requests[0]['body'], true);
        $this->assertTrue($body['isFavorite']);
        $this->assertSame('IMAGE', $body['type']);
        $this->assertSame(1, $body['size']);
        $this->assertSame(1, $body['page']);
    }

    public function testGetAssetsByDateSendsInclusiveRange(): void {
        $assets = $this->api()->getAssetsByDate('2024-01-01', '2024-12-31');

        $this->assertSame([['id' => 'asset-date-1', 'orientation' => 'landscape']], $assets);

        $requests = self::$mock->requests();
        $this->assertCount(1, $requests);
        $body = json_decode($requests[0]['body'], true);
        $this->assertSame('IMAGE', $body['type']);
        $this->assertSame('timeline', $body['visibility']);
        $this->assertSame('2024-01-01T00:00:00.000Z', $body['takenAfter']);
        $this->assertSame('2024-12-31T23:59:59.999Z', $body['takenBefore']);
    }

    public function testGetAssetsByDateAllowsOpenEndedRanges(): void {
        $this->api()->getAssetsByDate('2024-06-15', null);
        $this->api()->getAssetsByDate(null, '2024-06-15');

        $requests = self::$mock->requests();
        $this->assertCount(2, $requests);
        $afterOnly = json_decode($requests[0]['body'], true);
        $beforeOnly = json_decode($requests[1]['body'], true);
        $this->assertSame('2024-06-15T00:00:00.000Z', $afterOnly['takenAfter']);
        $this->assertArrayNotHasKey('takenBefore', $afterOnly);
        $this->assertArrayNotHasKey('takenAfter', $beforeOnly);
        $this->assertSame('2024-06-15T23:59:59.999Z', $beforeOnly['takenBefore']);
    }

    public function testGetAssetsByTagResolvesTagNameCaseInsensitively(): void {
        $assets = $this->api()->getAssetsByTag('family');

        $this->assertSame([['id' => 'asset-tag-1', 'orientation' => 'landscape']], $assets);

        $requests = self::$mock->requests();
        $this->assertCount(2, $requests);
        $this->assertSame('/api/tags', $requests[0]['path']);
        $this->assertSame('/api/search/metadata', $requests[1]['path']);
        $body = json_decode($requests[1]['body'], true);
        $this->assertSame(['tag-uuid-1'], $body['tagIds']);
        $this->assertSame('IMAGE', $body['type']);
        $this->assertSame('timeline', $body['visibility']);
    }

    public function testGetAssetsByTagResolvesNestedTagPath(): void {
        $assets = $this->api()->getAssetsByTag('trips/beach');

        $this->assertSame([['id' => 'asset-tag-2', 'orientation' => 'portrait']], $assets);
        $requests = self::$mock->requests();
        $body = json_decode($requests[1]['body'], true);
        $this->assertSame(['tag-uuid-2'], $body['tagIds']);
    }

    public function testGetAssetsByTagPassesUuidThroughWithoutListingTags(): void {
        $uuid = 'ABCDEF00-0000-0000-0000-000000000000';

        $this->api()->getAssetsByTag($uuid);

        $requests = self::$mock->requests();
        $this->assertCount(1, $requests);
        $this->assertSame('/api/search/metadata', $requests[0]['path']);
        $body = json_decode($requests[0]['body'], true);
        $this->assertSame([$uuid], $body['tagIds']);
    }

    public function testGetAssetsByTagThrowsWhenTagDoesNotExist(): void {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Tag not found in Immich: missing-tag');
        $this->api()->getAssetsByTag('missing-tag');
    }

    public function testGetAssetsByTagReportsTagListingError(): void {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/HTTP error 401.*tag\.read/');
        $this->api('invalid-key')->getAssetsByTag('family');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidAssetRequests(): array {
        return [
            'empty asset id' => ['', 'thumbnail'],
            'empty size' => ['asset-1', ''],
            'unknown size' => ['asset-1', 'bogus'],
        ];
    }

    #[DataProvider('invalidAssetRequests')]
    public function testGetAssetValidatesArguments(string $assetId, string $size): void {
        $this->expectException(InvalidArgumentException::class);
        $this->api()->getAsset($assetId, $size);
    }

    public function testGetAssetReturnsJpegThumbnail(): void {
        [$contentType, $imageData] = $this->api()->getAsset('asset-1', 'thumbnail');

        $this->assertSame('image/jpeg', $contentType);
        $info = getimagesizefromstring($imageData);
        $this->assertIsArray($info);
        $this->assertSame('image/jpeg', $info['mime']);
        $this->assertSame(40, $info[0]);
        $this->assertSame(30, $info[1]);

        $requests = self::$mock->requests();
        $this->assertCount(1, $requests);
        $this->assertSame('/api/assets/asset-1/thumbnail', $requests[0]['path']);
        $this->assertSame(['size' => 'thumbnail'], $requests[0]['query']);
        $this->assertSame('test-key', $requests[0]['headers']['x-api-key']);
    }

    public function testGetAssetReturnsPngPreview(): void {
        [$contentType, $imageData] = $this->api()->getAsset('asset-1', 'preview');

        $this->assertSame('image/png', $contentType);
        $this->assertIsArray(getimagesizefromstring($imageData));
    }

    public function testGetAssetConvertsWebpToJpeg(): void {
        [$contentType, $imageData] = $this->api()->getAsset('asset-1', 'fullsize');

        $this->assertSame('image/jpeg', $contentType);
        $info = getimagesizefromstring($imageData);
        $this->assertIsArray($info);
        $this->assertSame('image/jpeg', $info['mime']);

        $requests = self::$mock->requests();
        $this->assertSame(['size' => 'fullsize'], $requests[0]['query']);
    }

    public function testGetAssetThrowsOnHttpError(): void {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/HTTP 404/');
        $this->api()->getAsset('asset-missing', 'thumbnail');
    }

    public function testGetAssetInfoReturnsLocalDateAndAlbumNames(): void {
        $uuid = '11111111-1111-1111-1111-111111111111';

        $info = $this->api()->getAssetInfo($uuid);

        $this->assertSame('2024-05-17T10:30:00.000Z', $info['date']);
        $this->assertSame(['Family', 'Trips'], $info['albums']);

        $requests = self::$mock->requests();
        $this->assertCount(2, $requests);
        $this->assertSame('/api/assets/' . $uuid, $requests[0]['path']);
        $this->assertSame('/api/albums', $requests[1]['path']);
        $this->assertSame(['assetId' => $uuid], $requests[1]['query']);
    }

    public function testGetAssetInfoCanFilterAlbumsById(): void {
        $uuid = '11111111-1111-1111-1111-111111111111';

        $filtered = $this->api()->getAssetInfo($uuid, ['album-1']);
        $this->assertSame(['Family'], $filtered['albums']);

        $none = $this->api()->getAssetInfo($uuid, []);
        $this->assertSame([], $none['albums']);

        $numeric = $this->api()->getAssetInfo($uuid, ['123']);
        $this->assertSame([], $numeric['albums']);
    }

    public function testGetAssetInfoFallsBackToFileCreatedAtAndNoAlbums(): void {
        $info = $this->api()->getAssetInfo('22222222-2222-2222-2222-222222222222');

        $this->assertSame('2023-12-31T23:00:00.000Z', $info['date']);
        $this->assertSame([], $info['albums']);
    }

    public function testGetAssetInfoSkipsEmptyAlbumNames(): void {
        $info = $this->api()->getAssetInfo('33333333-3333-3333-3333-333333333333');

        $this->assertSame(['Solo'], $info['albums']);
    }

    public function testGetAssetInfoThrowsOnHttpError(): void {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/HTTP error 404/');
        $this->api()->getAssetInfo('99999999-9999-9999-9999-999999999999');
    }

    public function testGetAssetInfoThrowsOnInvalidApiKey(): void {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/HTTP error 401/');
        $this->api('invalid-key')->getAssetInfo('11111111-1111-1111-1111-111111111111');
    }
}
