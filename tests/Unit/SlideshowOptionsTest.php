<?php

declare(strict_types=1);

namespace Tests\Unit;

use Configuration;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SlideshowOptions;
use SourceNotAllowedException;

final class SlideshowOptionsTest extends TestCase {
    private string $configFile;

    protected function setUp(): void {
        $this->configFile = sys_get_temp_dir() . '/immich-options-' . bin2hex(random_bytes(6)) . '.json';
    }

    protected function tearDown(): void {
        if (is_file($this->configFile)) {
            unlink($this->configFile);
        }
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $env
     */
    private function configuration(array $config = [], array $env = []): Configuration {
        if ($config !== []) {
            file_put_contents($this->configFile, json_encode($config));
        }
        return new Configuration($this->configFile, static fn(string $key) => $env[$key] ?? false);
    }

    public function testMissingAlbumThrows(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Missing required parameter 'album_id'");

        SlideshowOptions::fromInput([], $this->configuration());
    }

    public function testRestrictToEnabledAllowsOnlyEnabledSources(): void {
        $configuration = $this->configuration([
            Configuration::ALBUM_ID => 'album-1,album-2,favorites,tag:Family',
            Configuration::RESTRICT_TO_ENABLED => 'true',
        ]);

        $subset = SlideshowOptions::fromInput(['album_id' => ' album-2 , favorites '], $configuration);
        $this->assertSame('album-2,favorites', $subset->albumId);

        $default = SlideshowOptions::fromInput([], $configuration);
        $this->assertSame('album-1,album-2,favorites,tag:Family', $default->albumId);
    }

    public function testRestrictToEnabledRejectsSourcesThatAreNotEnabled(): void {
        $configuration = $this->configuration([
            Configuration::ALBUM_ID => 'album-1,tag:Family',
            Configuration::RESTRICT_TO_ENABLED => 'true',
        ]);

        $disallowed = [
            'album-2',
            'favorites',
            'tag:Other',
            'since:2024-01-01',
            'range:2024-01-01..2024-12-31',
            'album-1,album-2',
        ];
        foreach ($disallowed as $albumId) {
            try {
                SlideshowOptions::fromInput(['album_id' => $albumId], $configuration);
                $this->fail("Expected SourceNotAllowedException for $albumId");
            } catch (SourceNotAllowedException $e) {
                $this->assertStringContainsString('Source is not enabled', $e->getMessage());
            }
        }
    }

    public function testRestrictToEnabledUsesEffectiveConfiguration(): void {
        $configuration = $this->configuration(
            [
                Configuration::ALBUM_ID => 'album-1',
                Configuration::RESTRICT_TO_ENABLED => 'false',
            ],
            [
                Configuration::ALBUM_ID => 'album-9',
                Configuration::RESTRICT_TO_ENABLED => 'true',
            ]
        );

        $options = SlideshowOptions::fromInput(['album_id' => 'favorites'], $configuration);

        $this->assertSame('favorites', $options->albumId);
    }

    public function testNonStringAlbumIdIsRejected(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid 'album_id' parameter");

        SlideshowOptions::fromInput(['album_id' => ['album-1']], $this->configuration());
    }

    public function testDefaultsWhenNothingIsConfigured(): void {
        $options = SlideshowOptions::fromInput(['album_id' => 'album-1'], $this->configuration());

        $this->assertSame('album-1', $options->albumId);
        $this->assertSame(5, $options->carouselDuration);
        $this->assertSame('#000000', $options->background);
        $this->assertSame(1.0, $options->transition);
        $this->assertFalse($options->showInfo);
        $this->assertFalse($options->activeHours->isConfigured());
        $this->assertFalse($options->randomOrder);
        $this->assertSame('black-translucent', $options->statusBarStyle);
        $this->assertSame('all', $options->orientation);
        $this->assertFalse($options->showClock);
    }

    public function testQueryOverridesConfiguration(): void {
        $configuration = $this->configuration([
            Configuration::ALBUM_ID => 'from-config',
            Configuration::CAROUSEL_DURATION => 9,
            Configuration::BACKGROUND_COLOR => 'navy',
            Configuration::TRANSITION_SECONDS => '2',
            Configuration::SHOW_INFO => 'false',
            Configuration::SHOW_CLOCK => 'false',
            Configuration::RANDOM_ORDER => 'false',
            Configuration::STATUS_BAR_STYLE => 'default',
            Configuration::ORIENTATION => 'portrait',
            Configuration::ACTIVE_HOURS => '07:00-23:00',
        ]);

        $options = SlideshowOptions::fromInput([
            'album_id' => 'favorites',
            'duration' => '12',
            'background' => '#112233',
            'transition' => '0.5',
            'info' => 'true',
            'clock' => 'true',
            'random' => 'true',
            'status_bar' => 'black',
            'orientation' => 'landscape',
            'hours' => '18:00-02:00',
        ], $configuration);

        $this->assertSame('favorites', $options->albumId);
        $this->assertSame(12, $options->carouselDuration);
        $this->assertSame('#112233', $options->background);
        $this->assertSame(0.5, $options->transition);
        $this->assertTrue($options->showInfo);
        $this->assertTrue($options->showClock);
        $this->assertTrue($options->randomOrder);
        $this->assertSame('black', $options->statusBarStyle);
        $this->assertSame('landscape', $options->orientation);
        $this->assertSame(1080, $options->activeHours->start());
        $this->assertSame(120, $options->activeHours->end());
    }

    public function testInvalidValuesFallBackToConfiguration(): void {
        $configuration = $this->configuration([
            Configuration::BACKGROUND_COLOR => '#abcdef',
            Configuration::STATUS_BAR_STYLE => 'black',
            Configuration::ORIENTATION => 'portrait',
        ]);

        $options = SlideshowOptions::fromInput([
            'album_id' => 'album-1',
            'duration' => '0',
            'background' => 'not-a-colour!',
            'transition' => '99',
            'status_bar' => 'nope',
            'orientation' => 'diagonal',
        ], $configuration);

        $this->assertSame(5, $options->carouselDuration);
        $this->assertSame('#abcdef', $options->background);
        $this->assertSame(1.0, $options->transition);
        $this->assertSame('black', $options->statusBarStyle);
        $this->assertSame('portrait', $options->orientation);
    }

    public function testNonStringQueryBackgroundIsIgnored(): void {
        $options = SlideshowOptions::fromInput(
            ['album_id' => 'album-1', 'background' => ['bad']],
            $this->configuration()
        );

        $this->assertSame('#000000', $options->background);
    }

    public function testInvalidHoursLogs(): void {
        $messages = [];
        $options = SlideshowOptions::fromInput(
            ['album_id' => 'album-1', 'hours' => 'bad'],
            $this->configuration(),
            static function (string $message) use (&$messages): void {
                $messages[] = $message;
            }
        );

        $this->assertFalse($options->activeHours->isConfigured());
        $this->assertCount(1, $messages);
    }

    public function testInvalidBooleansAreFalse(): void {
        $options = SlideshowOptions::fromInput(
            ['album_id' => 'album-1', 'random' => 'maybe', 'info' => 'maybe'],
            $this->configuration()
        );

        $this->assertFalse($options->randomOrder);
        $this->assertFalse($options->showInfo);
    }

    public function testInvalidConfiguredValuesFallBackToSharedDefaults(): void {
        $configuration = $this->configuration([
            Configuration::CAROUSEL_DURATION => '0',
            Configuration::BACKGROUND_COLOR => 'not a color!',
            Configuration::TRANSITION_SECONDS => '99',
            Configuration::SHOW_INFO => 'maybe',
            Configuration::SHOW_CLOCK => 'maybe',
            Configuration::RANDOM_ORDER => 'maybe',
            Configuration::STATUS_BAR_STYLE => 'pink',
            Configuration::ORIENTATION => 'diagonal',
        ]);

        $options = SlideshowOptions::fromInput(['album_id' => 'album-1'], $configuration);

        $this->assertSame(5, $options->carouselDuration);
        $this->assertSame('#000000', $options->background);
        $this->assertSame(1.0, $options->transition);
        $this->assertFalse($options->showInfo);
        $this->assertFalse($options->showClock);
        $this->assertFalse($options->randomOrder);
        $this->assertSame('black-translucent', $options->statusBarStyle);
        $this->assertSame('all', $options->orientation);
    }

    public function testShowClockCanBeConfigured(): void {
        $options = SlideshowOptions::fromInput(
            ['album_id' => 'album-1'],
            $this->configuration([Configuration::SHOW_CLOCK => 'true'])
        );

        $this->assertTrue($options->showClock);
    }
}
