<?php

declare(strict_types=1);

namespace Tests\Unit;

use ActiveHours;
use RuntimeException;
use SlideshowException;
use SlideshowOptions;
use SlideshowService;
use Tests\Support\FakeImmichGateway;
use PHPUnit\Framework\TestCase;

final class SlideshowServiceTest extends TestCase {
    private function options(
        string $albumId = 'album-1',
        string $orientation = 'all',
        bool $random = false
    ): SlideshowOptions {
        return new SlideshowOptions(
            $albumId,
            5,
            '#000000',
            1.0,
            false,
            ActiveHours::alwaysOn(),
            $random,
            'black-translucent',
            $orientation
        );
    }

    /**
     * @return array{id: string, orientation: string}
     */
    private function photo(string $id, string $orientation = 'landscape'): array {
        return ['id' => $id, 'orientation' => $orientation];
    }

    public function testDispatchesEverySourceTypeAndMergesResults(): void {
        $gateway = (new FakeImmichGateway())
            ->withAlbums(['album-1' => [$this->photo('a1')]])
            ->withFavorites([$this->photo('fav', 'portrait')])
            ->withDate('2024-01-01', null, [$this->photo('since')])
            ->withDate('2024-01-01', '2024-12-31', [$this->photo('range')])
            ->withTag('Family', [$this->photo('tag')]);

        $service = new SlideshowService($gateway, static function (string $message): void {});
        $photos = $service->getPhotos(
            $this->options('album-1,favorites,since:2024-01-01,range:2024-01-01..2024-12-31,tag:Family')
        );

        $this->assertSame(['a1', 'fav', 'since', 'range', 'tag'], array_column($photos, 'id'));
        $this->assertSame(
            [
                ['method' => 'album', 'argument' => 'album-1'],
                ['method' => 'favorites', 'argument' => null],
                ['method' => 'date', 'argument' => ['2024-01-01', null]],
                ['method' => 'date', 'argument' => ['2024-01-01', '2024-12-31']],
                ['method' => 'tag', 'argument' => 'Family'],
            ],
            $gateway->calls
        );
    }

    public function testDeduplicatesPhotosKeepingFirstOccurrence(): void {
        $gateway = (new FakeImmichGateway())
            ->withAlbums([
                'album-1' => [$this->photo('dup', 'portrait'), $this->photo('a1')],
                'album-2' => [$this->photo('dup'), $this->photo('a2')],
            ]);

        $service = new SlideshowService($gateway, static function (string $message): void {});
        $photos = $service->getPhotos($this->options('album-1,album-2'));

        $this->assertSame(['dup', 'a1', 'a2'], array_column($photos, 'id'));
        $this->assertSame('portrait', $photos[0]['orientation']);
    }

    public function testFiltersByOrientation(): void {
        $gateway = (new FakeImmichGateway())->withAlbums([
            'album-1' => [
                $this->photo('land', 'landscape'),
                $this->photo('port', 'portrait'),
                $this->photo('land2', 'landscape'),
            ],
        ]);

        $service = new SlideshowService($gateway, static function (string $message): void {});
        $photos = $service->getPhotos($this->options('album-1', 'portrait'));

        $this->assertSame([$this->photo('port', 'portrait')], array_values($photos));
    }

    public function testEmptyAfterOrientationFilterThrows(): void {
        $gateway = (new FakeImmichGateway())->withAlbums([
            'album-1' => [$this->photo('land', 'landscape')],
        ]);

        $service = new SlideshowService($gateway, static function (string $message): void {});

        $this->expectException(SlideshowException::class);
        $this->expectExceptionMessage('No photos found with the specified orientation');
        $service->getPhotos($this->options('album-1', 'portrait'));
    }

    public function testNoPhotosAtAllThrows(): void {
        $gateway = (new FakeImmichGateway())->withAlbums(['album-1' => []]);

        $service = new SlideshowService($gateway, static function (string $message): void {});

        $this->expectException(SlideshowException::class);
        $this->expectExceptionMessage('No photos found in the specified album(s)');
        $service->getPhotos($this->options('album-1'));
    }

    public function testFailingSourceIsLoggedAndOthersStillWork(): void {
        $messages = [];
        $gateway = (new FakeImmichGateway())
            ->withAlbums(['album-1' => [$this->photo('a1')]])
            ->failOn('tag', new RuntimeException('tag exploded'));

        $service = new SlideshowService($gateway, static function (string $message) use (&$messages): void {
            $messages[] = $message;
        });
        $photos = $service->getPhotos($this->options('tag:Missing,album-1'));

        $this->assertSame(['a1'], array_column($photos, 'id'));
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('tag:Missing', $messages[0]);
        $this->assertStringContainsString('tag exploded', $messages[0]);
    }

    public function testInvalidSourceIsLoggedAndOthersStillWork(): void {
        $messages = [];
        $gateway = (new FakeImmichGateway())->withAlbums(['album-1' => [$this->photo('a1')]]);

        $service = new SlideshowService($gateway, static function (string $message) use (&$messages): void {
            $messages[] = $message;
        });
        $photos = $service->getPhotos($this->options('since:2023-02-29,album-1'));

        $this->assertSame(['a1'], array_column($photos, 'id'));
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Invalid since date', $messages[0]);
    }

    public function testRandomOrderReturnsSamePhotos(): void {
        $gateway = (new FakeImmichGateway())->withAlbums([
            'album-1' => [$this->photo('a'), $this->photo('b'), $this->photo('c'), $this->photo('d')],
        ]);

        $service = new SlideshowService($gateway, static function (string $message): void {});
        $photos = $service->getPhotos($this->options('album-1', 'all', true));

        $ids = array_column($photos, 'id');
        sort($ids);
        $this->assertSame(['a', 'b', 'c', 'd'], $ids);
    }
}
