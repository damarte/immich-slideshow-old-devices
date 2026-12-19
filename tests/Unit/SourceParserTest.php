<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SourceParser;

final class SourceParserTest extends TestCase {
    /**
     * @return array<string, array{string}>
     */
    public static function validExtraSources(): array {
        return [
            'since date' => ['since:2024-01-01'],
            'since leap day' => ['since:2024-02-29'],
            'range' => ['range:2024-01-01..2024-12-31'],
            'range leap day' => ['range:2024-02-29..2024-03-01'],
            'simple tag' => ['tag:Family'],
            'nested tag' => ['tag:Trips/Beach'],
            'tag with spaces' => ['tag:My Family'],
        ];
    }

    #[DataProvider('validExtraSources')]
    public function testAcceptsValidExtraSources(string $source): void {
        $this->assertTrue(SourceParser::isExtraSource($source));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidExtraSources(): array {
        return [
            'unknown prefix' => ['Family'],
            'album id' => ['1b2c3d4e-0000-0000-0000-000000000000'],
            'favorites' => ['favorites'],
            'since invalid calendar date' => ['since:2023-02-29'],
            'since wrong shape' => ['since:2024-1-1'],
            'since trailing text' => ['since:2024-01-01x'],
            'range invalid start' => ['range:2024-02-30..2024-03-01'],
            'range invalid end' => ['range:2024-01-01..2024-13-01'],
            'range missing end' => ['range:2024-01-01..'],
            'empty tag' => ['tag:'],
            'uppercase prefix' => ['TAG:Family'],
        ];
    }

    #[DataProvider('invalidExtraSources')]
    public function testRejectsInvalidExtraSources(string $source): void {
        $this->assertFalse(SourceParser::isExtraSource($source));
    }

    public function testSplitsAndTrimsSourceList(): void {
        $this->assertSame(
            ['album-1', 'favorites', 'tag:Family', 'since:2024-01-01'],
            SourceParser::splitList(' album-1 , favorites,, tag:Family ,, since:2024-01-01 ')
        );
        $this->assertSame([], SourceParser::splitList(' , , '));
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function parseCases(): array {
        return [
            'album' => ['album-1', ['type' => 'album', 'id' => 'album-1']],
            'favorites' => ['favorites', ['type' => 'favorites']],
            'since' => ['since:2024-01-31', ['type' => 'since', 'after' => '2024-01-31']],
            'range' => [
                'range:2024-01-01..2024-12-31',
                ['type' => 'range', 'after' => '2024-01-01', 'before' => '2024-12-31'],
            ],
            'tag' => ['tag:Family', ['type' => 'tag', 'tag' => 'Family']],
            'nested tag' => ['tag:Trips/Beach', ['type' => 'tag', 'tag' => 'Trips/Beach']],
            'trimmed tag' => [' tag:Family ', ['type' => 'tag', 'tag' => 'Family']],
        ];
    }

    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('parseCases')]
    public function testParsesSources(string $source, array $expected): void {
        $this->assertSame($expected, SourceParser::parse($source));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidParseSources(): array {
        return [
            'empty' => [''],
            'invalid since date' => ['since:2023-02-29'],
            'invalid range start' => ['range:2024-02-30..2024-03-01'],
            'invalid range end' => ['range:2024-01-01..2024-00-10'],
            'empty tag' => ['tag:'],
            'blank tag' => ['tag:   '],
        ];
    }

    #[DataProvider('invalidParseSources')]
    public function testRejectsInvalidSources(string $source): void {
        $this->expectException(InvalidArgumentException::class);
        SourceParser::parse($source);
    }

    public function testDeduplicatesPhotosKeepingFirstOccurrence(): void {
        $photos = [
            ['id' => 'a', 'orientation' => 'landscape'],
            ['id' => 'b', 'orientation' => 'portrait'],
            ['id' => 'a', 'orientation' => 'portrait'],
            ['id' => 'c', 'orientation' => 'landscape'],
            ['id' => 'b', 'orientation' => 'landscape'],
        ];

        $this->assertSame(
            [
                ['id' => 'a', 'orientation' => 'landscape'],
                ['id' => 'b', 'orientation' => 'portrait'],
                ['id' => 'c', 'orientation' => 'landscape'],
            ],
            SourceParser::dedupePhotos($photos)
        );
    }

    public function testDeduplicateDropsEntriesWithoutId(): void {
        $this->assertSame(
            [['id' => 'a']],
            SourceParser::dedupePhotos([['id' => 'a'], ['orientation' => 'landscape']])
        );
    }
}
