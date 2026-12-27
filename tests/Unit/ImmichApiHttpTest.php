<?php

declare(strict_types=1);

namespace Tests\Unit;

use HttpResponse;
use HttpTransportException;
use ImmichApi;
use ImmichHttpException;
use ImmichResponseException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TagNotFoundException;
use Tests\Support\FakeHttpClient;
use Tests\Support\FakeImageConverter;

final class ImmichApiHttpTest extends TestCase {
    /** @var string[] */
    private array $logs = [];

    private function logger(): callable {
        return function (string $message): void {
            $this->logs[] = $message;
        };
    }

    public function testGetAlbumsUsesInjectedHttpClient(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, ['content-type' => 'application/json'], '[{"id":"album-1"}]'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $albums = $api->getAlbums();

        $this->assertSame([['id' => 'album-1']], $albums);
        $this->assertCount(1, $http->requests);
        $this->assertSame('GET', $http->requests[0]['method']);
        $this->assertSame('http://immich.test/api/albums', $http->requests[0]['url']);
        $this->assertSame('secret', $http->requests[0]['headers']['x-api-key']);
        $this->assertSame('application/json', $http->requests[0]['headers']['Accept']);
        $this->assertSame([], $this->logs);
    }

    public function testHttpErrorThrowsTypedExceptionWithStatus(): void {
        $http = new FakeHttpClient([
            new HttpResponse(401, [], 'unauthorized'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        try {
            $api->getAlbums();
            $this->fail('Expected ImmichHttpException');
        } catch (ImmichHttpException $e) {
            $this->assertSame(401, $e->statusCode());
            $this->assertStringContainsString('HTTP error 401', $e->getMessage());
        }
        $this->assertCount(1, $this->logs);
    }

    public function testInvalidJsonThrowsResponseException(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], 'not-json'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $this->expectException(ImmichResponseException::class);
        $api->getAlbums();
    }

    public function testTransportErrorIsWrapped(): void {
        $transport = new HttpTransportException('connection refused');
        $http = new FakeHttpClient([$transport]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        try {
            $api->getAlbums();
            $this->fail('Expected ImmichHttpException');
        } catch (ImmichHttpException $e) {
            $this->assertSame(0, $e->statusCode());
            $this->assertStringContainsString('connection refused', $e->getMessage());
            $this->assertSame($transport, $e->getPrevious());
        }
    }

    public function testSearchPaginatesAndSkipsArchivedOrTrashedAssets(): void {
        $page1 = [
            'assets' => [
                'items' => [
                    ['id' => 'wide', 'width' => 100, 'height' => 50],
                    ['id' => 'tall', 'width' => 50, 'height' => 100],
                    ['id' => 'archived', 'isArchived' => true],
                    ['id' => 'trashed', 'isTrashed' => true],
                    ['no-id'],
                ],
                'nextPage' => 2,
            ],
        ];
        $page2 = [
            'assets' => [
                'items' => [
                    ['id' => 'square', 'width' => 50, 'height' => 50],
                ],
                'nextPage' => null,
            ],
        ];
        $http = new FakeHttpClient([
            new HttpResponse(200, [], (string)json_encode($page1)),
            new HttpResponse(200, [], (string)json_encode($page2)),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $photos = $api->getAlbumAssets('album-1');

        $this->assertSame([
            ['id' => 'wide', 'orientation' => 'landscape'],
            ['id' => 'tall', 'orientation' => 'portrait'],
            ['id' => 'square', 'orientation' => 'landscape'],
        ], $photos);
        $this->assertCount(2, $http->requests);
        $this->assertSame('http://immich.test/api/search/metadata', $http->requests[0]['url']);
        $firstBody = json_decode((string)$http->requests[0]['body'], true);
        $secondBody = json_decode((string)$http->requests[1]['body'], true);
        $this->assertSame(['albumIds' => ['album-1'], 'type' => 'IMAGE', 'size' => 1000, 'page' => 1], $firstBody);
        $this->assertSame(['albumIds' => ['album-1'], 'type' => 'IMAGE', 'size' => 1000, 'page' => 2], $secondBody);
    }

    public function testGetAssetsByDateBuildsInclusiveRangeFilters(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], '{"assets":{"items":[],"nextPage":null}}'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $this->assertSame([], $api->getAssetsByDate('2024-01-01', '2024-12-31'));
        $body = json_decode((string)$http->requests[0]['body'], true);
        $this->assertSame('2024-01-01T00:00:00.000Z', $body['takenAfter']);
        $this->assertSame('2024-12-31T23:59:59.999Z', $body['takenBefore']);
        $this->assertSame('IMAGE', $body['type']);
        $this->assertSame('timeline', $body['visibility']);
    }

    public function testGetAssetsByTagResolvesNameAndSendsSearch(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], '[{"id":"tag-1","name":"family","value":"Family"}]'),
            new HttpResponse(200, [], '{"assets":{"items":[{"id":"a1","width":10,"height":10}],"nextPage":null}}'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $photos = $api->getAssetsByTag('family');

        $this->assertSame([['id' => 'a1', 'orientation' => 'landscape']], $photos);
        $this->assertSame('http://immich.test/api/tags', $http->requests[0]['url']);
        $body = json_decode((string)$http->requests[1]['body'], true);
        $this->assertSame(['tag-1'], $body['tagIds']);
        $this->assertSame('IMAGE', $body['type']);
        $this->assertSame('timeline', $body['visibility']);
    }

    public function testTagUuidSkipsTagLookup(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], '{"assets":{"items":[],"nextPage":null}}'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $api->getAssetsByTag('123e4567-e89b-12d3-a456-426614174000');

        $this->assertCount(1, $http->requests);
        $this->assertSame('http://immich.test/api/search/metadata', $http->requests[0]['url']);
    }

    public function testUnknownTagThrowsTypedException(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], '[{"id":"tag-1","name":"other","value":"Other"}]'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $this->expectException(TagNotFoundException::class);
        $this->expectExceptionMessage('Tag not found in Immich: Missing');
        $api->getAssetsByTag('Missing');
    }

    public function testGetAssetConvertsWebpToJpeg(): void {
        $response = new HttpResponse(200, ['content-type' => 'image/webp'], 'webp-data');
        $http = new FakeHttpClient([$response]);
        $converter = new FakeImageConverter();
        $api = new ImmichApi('http://immich.test', 'secret', $http, $converter, $this->logger());

        [$contentType, $data] = $api->getAsset('asset-1', 'preview');

        $this->assertSame('image/jpeg', $contentType);
        $this->assertSame('converted-jpeg', $data);
        $this->assertSame([['data' => 'webp-data', 'quality' => 85]], $converter->calls);
        $this->assertSame(
            'http://immich.test/api/assets/asset-1/thumbnail?size=preview',
            $http->requests[0]['url']
        );
        $this->assertTrue($http->requests[0]['followRedirects']);
    }

    public function testGetAssetKeepsNonWebpResponse(): void {
        $response = new HttpResponse(200, ['content-type' => 'image/jpeg'], 'jpeg-data');
        $http = new FakeHttpClient([$response]);
        $converter = new FakeImageConverter();
        $api = new ImmichApi('http://immich.test', 'secret', $http, $converter, $this->logger());

        [$contentType, $data] = $api->getAsset('asset-1', 'thumbnail');

        $this->assertSame('image/jpeg', $contentType);
        $this->assertSame('jpeg-data', $data);
        $this->assertSame([], $converter->calls);
    }

    public function testGetAssetNormalizesContentTypeHeader(): void {
        $response = new HttpResponse(200, ['content-type' => 'Image/JPEG; charset=binary'], 'jpeg-data');
        $http = new FakeHttpClient([$response]);
        $converter = new FakeImageConverter();
        $api = new ImmichApi('http://immich.test', 'secret', $http, $converter, $this->logger());

        [$contentType, $data] = $api->getAsset('asset-1', 'thumbnail');

        $this->assertSame('image/jpeg', $contentType);
        $this->assertSame('jpeg-data', $data);
        $this->assertSame([], $converter->calls);
    }

    public function testGetAssetRejectsInvalidSize(): void {
        $api = new ImmichApi('http://immich.test', 'secret', new FakeHttpClient(), null, $this->logger());

        $this->expectException(InvalidArgumentException::class);
        $api->getAsset('asset-1', 'huge');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidAssetIds(): array {
        return [
            'path traversal' => ['../api/tags'],
            'slash' => ['asset/other'],
            'query injection' => ['asset?x=1'],
            'fragment' => ['asset#x'],
            'control char' => ["asset\n"],
            'too long' => [str_repeat('a', 129)],
        ];
    }

    #[DataProvider('invalidAssetIds')]
    public function testGetAssetRejectsInvalidIdBeforeHttpRequest(string $id): void {
        $http = new FakeHttpClient();
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        try {
            $api->getAsset($id, 'thumbnail');
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invalid asset ID', $e->getMessage());
        }

        $this->assertSame([], $http->requests);
    }

    public function testGetAssetInfoRejectsInvalidIdBeforeHttpRequest(): void {
        $http = new FakeHttpClient();
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        try {
            $api->getAssetInfo('../albums');
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invalid asset ID', $e->getMessage());
        }

        $this->assertSame([], $http->requests);
    }

    public function testGetAssetInfoReturnsDateAndAlbumNames(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], '{"localDateTime":"2024-03-05T10:00:00"}'),
            new HttpResponse(200, [], '[{"albumName":"Trips"},{"albumName":"Family"},{"albumName":""}]'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $info = $api->getAssetInfo('asset-1');

        $this->assertSame('2024-03-05T10:00:00', $info['date']);
        $this->assertSame(['Trips', 'Family'], $info['albums']);
        $this->assertSame('http://immich.test/api/assets/asset-1', $http->requests[0]['url']);
        $this->assertSame('http://immich.test/api/albums?assetId=asset-1', $http->requests[1]['url']);
    }

    public function testGetAssetInfoFallsBackToFileCreatedAtAndHandlesEmptyAlbums(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], '{"fileCreatedAt":"2023-12-31T20:00:00"}'),
            new HttpResponse(200, [], '[]'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $info = $api->getAssetInfo('asset-1');

        $this->assertSame('2023-12-31T20:00:00', $info['date']);
        $this->assertSame([], $info['albums']);
    }

    public function testGetFirstFavoriteAssetIdReturnsNullWhenEmpty(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], '{"assets":{"items":[],"nextPage":null}}'),
        ]);
        $api = new ImmichApi('http://immich.test', 'secret', $http, null, $this->logger());

        $this->assertNull($api->getFirstFavoriteAssetId());
    }
}
