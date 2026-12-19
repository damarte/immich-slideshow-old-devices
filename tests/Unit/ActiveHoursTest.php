<?php

declare(strict_types=1);

namespace Tests\Unit;

use ActiveHours;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActiveHoursTest extends TestCase {
    public function testEmptyValueMeansAlwaysOn(): void {
        $hours = ActiveHours::fromString('');

        $this->assertFalse($hours->isConfigured());
        $this->assertNull($hours->start());
        $this->assertNull($hours->end());
        $this->assertTrue($hours->isActiveAt(3 * 60));
        $this->assertTrue($hours->isActiveAt(12 * 60));
    }

    public function testAlwaysOnFactory(): void {
        $this->assertFalse(ActiveHours::alwaysOn()->isConfigured());
    }

    public function testParsesDaytimeRange(): void {
        $hours = ActiveHours::fromString('07:00-23:00');

        $this->assertTrue($hours->isConfigured());
        $this->assertSame(420, $hours->start());
        $this->assertSame(1380, $hours->end());
        $this->assertFalse($hours->isActiveAt(419));
        $this->assertTrue($hours->isActiveAt(420));
        $this->assertTrue($hours->isActiveAt(1379));
        $this->assertFalse($hours->isActiveAt(1380));
    }

    public function testParsesSingleDigitHourAndSpaces(): void {
        $hours = ActiveHours::fromString(' 7:05 - 23:59 ');

        $this->assertSame(425, $hours->start());
        $this->assertSame(1439, $hours->end());
    }

    public function testRangeCrossingMidnight(): void {
        $hours = ActiveHours::fromString('18:00-02:00');

        $this->assertTrue($hours->isActiveAt(1080));
        $this->assertTrue($hours->isActiveAt(1439));
        $this->assertTrue($hours->isActiveAt(0));
        $this->assertTrue($hours->isActiveAt(119));
        $this->assertFalse($hours->isActiveAt(120));
        $this->assertFalse($hours->isActiveAt(600));
    }

    public function testEqualStartAndEndMeansAlwaysOn(): void {
        $hours = ActiveHours::fromString('07:00-07:00');

        $this->assertFalse($hours->isConfigured());
        $this->assertTrue($hours->isActiveAt(0));
    }

    public function testInvalidValueLogsAndFallsBackToAlwaysOn(): void {
        $messages = [];
        $hours = ActiveHours::fromString('not-hours', static function (string $message) use (&$messages): void {
            $messages[] = $message;
        });

        $this->assertFalse($hours->isConfigured());
        $this->assertCount(1, $messages);
        $this->assertStringContainsString("Ignoring invalid ACTIVE_HOURS 'not-hours'", $messages[0]);
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function pairs(): array {
        return [
            'valid' => ['07:00', '23:00', true],
            'equal' => ['07:00', '07:00', false],
            'invalid shape' => ['7:00', '23:00', false],
            'out of range' => ['25:00', '23:00', false],
        ];
    }

    #[DataProvider('pairs')]
    public function testIsValidPair(string $from, string $to, bool $expected): void {
        $this->assertSame($expected, ActiveHours::isValidPair($from, $to));
    }
}
