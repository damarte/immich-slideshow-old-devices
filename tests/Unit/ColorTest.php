<?php

declare(strict_types=1);

namespace Tests\Unit;

use Color;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ColorTest extends TestCase {
    /**
     * @return array<string, array{string, array{int, int, int}}>
     */
    public static function validColors(): array {
        return [
            'hex six digits' => ['#ff0000', [255, 0, 0]],
            'hex upper case' => ['#00FF00', [0, 255, 0]],
            'hex three digits' => ['#00f', [0, 0, 255]],
            'hex without hash' => ['336699', [51, 102, 153]],
            'hex with whitespace' => ['  #abc  ', [170, 187, 204]],
            'black name' => ['black', [0, 0, 0]],
            'white name with case' => ['White', [255, 255, 255]],
            'red name' => ['red', [255, 0, 0]],
            'orange name' => ['orange', [255, 165, 0]],
            'midnightblue name' => ['midnightblue', [25, 25, 112]],
            'darkslategrey name' => ['darkslategrey', [47, 79, 79]],
        ];
    }

    /**
     * @param array{int, int, int} $expected
     */
    #[DataProvider('validColors')]
    public function testParsesValidColors(string $value, array $expected): void {
        $this->assertSame($expected, Color::parse($value));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidColors(): array {
        return [
            'unknown name' => ['notacolor'],
            'invalid hex length' => ['#12345'],
            'invalid hex characters' => ['#gggggg'],
            'empty string' => [''],
        ];
    }

    #[DataProvider('invalidColors')]
    public function testUnknownColorsFallBackToBlack(string $value): void {
        $this->assertSame([0, 0, 0], Color::parse($value));
    }
}
