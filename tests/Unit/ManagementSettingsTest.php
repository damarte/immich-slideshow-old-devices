<?php

declare(strict_types=1);

namespace Tests\Unit;

use Configuration;
use ManagementSettings;
use PHPUnit\Framework\TestCase;

final class ManagementSettingsTest extends TestCase {
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function validPost(array $overrides = []): array {
        return array_merge([
            'album_ids' => ['album-1', 'album-2'],
            'extra_sources' => 'tag:Family, since:2024-01-01',
            'duration' => '8',
            'random' => 'false',
            'crop' => 'true',
            'orientation' => 'landscape',
            'image_quality' => 'fullsize',
            'background_color' => '#112233',
            'status_bar_style' => 'black',
            'transition' => '2,5',
            'show_info' => 'true',
            'show_clock' => 'true',
            'show_controls' => 'true',
            'restrict_to_enabled' => 'true',
            'schedule' => 'on',
            'active_from' => '07:00',
            'active_to' => '23:00',
        ], $overrides);
    }

    public function testValidPostCanBeConvertedToConfiguration(): void {
        $settings = ManagementSettings::fromPost($this->validPost());

        $this->assertTrue($settings->isValid());
        $this->assertNull($settings->error);
        $this->assertSame(['album-1', 'album-2'], $settings->selectedAlbums);
        $this->assertSame(['tag:Family', 'since:2024-01-01'], $settings->extraSources);
        $this->assertSame([], $settings->invalidSources);
        $this->assertSame('07:00-23:00', $settings->activeHours);
        $this->assertSame(2.5, $settings->transition);
        $this->assertSame([
            Configuration::ALBUM_ID => 'album-1,album-2,tag:Family,since:2024-01-01',
            Configuration::CAROUSEL_DURATION => 8,
            Configuration::RANDOM_ORDER => 'false',
            Configuration::CROP => 'true',
            Configuration::ORIENTATION => 'landscape',
            Configuration::IMAGE_QUALITY => 'fullsize',
            Configuration::BACKGROUND_COLOR => '#112233',
            Configuration::STATUS_BAR_STYLE => 'black',
            Configuration::TRANSITION_SECONDS => '2.5',
            Configuration::SHOW_INFO => 'true',
            Configuration::SHOW_CLOCK => 'true',
            Configuration::SHOW_CONTROLS => 'true',
            Configuration::ACTIVE_HOURS => '07:00-23:00',
            Configuration::RESTRICT_TO_ENABLED => 'true',
        ], $settings->toConfiguration());
    }

    public function testInvalidExtraSourcesAreReported(): void {
        $settings = ManagementSettings::fromPost($this->validPost([
            'extra_sources' => 'bogus, since:2023-02-29, tag:, range:2024-02-30..2024-12-31',
        ]));

        $this->assertFalse($settings->isValid());
        $this->assertSame(['bogus', 'since:2023-02-29', 'tag:', 'range:2024-02-30..2024-12-31'], $settings->invalidSources);
        $this->assertStringContainsString(
            'Error: Invalid value: bogus, since:2023-02-29, tag:, range:2024-02-30..2024-12-31',
            (string)$settings->error
        );
    }

    public function testRequiresAtLeastOneSource(): void {
        $settings = ManagementSettings::fromPost($this->validPost([
            'album_ids' => [],
            'extra_sources' => '',
        ]));

        $this->assertFalse($settings->isValid());
        $this->assertSame('Error: You must select at least one album or add a source.', $settings->error);
    }

    public function testNonArrayAlbumIdsAreTreatedAsEmpty(): void {
        $settings = ManagementSettings::fromPost($this->validPost([
            'album_ids' => 'album-1',
            'extra_sources' => 'tag:Family',
        ]));

        $this->assertTrue($settings->isValid());
        $this->assertSame([], $settings->selectedAlbums);
        $this->assertSame(['tag:Family'], $settings->extraSources);
    }

    public function testInvalidActiveHoursAreReported(): void {
        $settings = ManagementSettings::fromPost($this->validPost([
            'schedule' => 'on',
            'active_from' => '07:00',
            'active_to' => '07:00',
        ]));

        $this->assertFalse($settings->isValid());
        $this->assertStringContainsString('active hours 07:00-07:00', (string)$settings->error);
        $this->assertSame('', $settings->activeHours);
    }

    public function testScheduleOffClearsActiveHours(): void {
        $settings = ManagementSettings::fromPost($this->validPost([
            'schedule' => 'off',
            'active_from' => '08:00',
            'active_to' => '09:00',
        ]));

        $this->assertTrue($settings->isValid());
        $this->assertSame('', $settings->activeHours);
    }

    public function testInvalidTransitionFallsBackToOne(): void {
        $low = ManagementSettings::fromPost($this->validPost(['transition' => '0.1']));
        $high = ManagementSettings::fromPost($this->validPost(['transition' => '20']));
        $missing = ManagementSettings::fromPost($this->validPost(['transition' => 'nope']));

        $this->assertSame(1.0, $low->transition);
        $this->assertSame(1.0, $high->transition);
        $this->assertSame(1.0, $missing->transition);
    }

    public function testShowInfoIsOnlyTrueForTheStringTrue(): void {
        $true = ManagementSettings::fromPost($this->validPost(['show_info' => 'true']));
        $something = ManagementSettings::fromPost($this->validPost(['show_info' => 'anything']));

        $this->assertSame('true', $true->toConfiguration()[Configuration::SHOW_INFO]);
        $this->assertSame('false', $something->toConfiguration()[Configuration::SHOW_INFO]);
    }

    public function testMissingFieldsUseSharedDefaults(): void {
        $settings = ManagementSettings::fromPost([
            'album_ids' => ['album-1'],
        ]);

        $this->assertTrue($settings->isValid());
        $this->assertSame([
            Configuration::ALBUM_ID => 'album-1',
            Configuration::CAROUSEL_DURATION => 5,
            Configuration::RANDOM_ORDER => 'false',
            Configuration::CROP => 'true',
            Configuration::ORIENTATION => 'all',
            Configuration::IMAGE_QUALITY => 'preview',
            Configuration::BACKGROUND_COLOR => '#000000',
            Configuration::STATUS_BAR_STYLE => 'black-translucent',
            Configuration::TRANSITION_SECONDS => '1',
            Configuration::SHOW_INFO => 'false',
            Configuration::SHOW_CLOCK => 'false',
            Configuration::SHOW_CONTROLS => 'false',
            Configuration::ACTIVE_HOURS => '',
            Configuration::RESTRICT_TO_ENABLED => 'false',
        ], $settings->toConfiguration());
    }

    public function testInvalidSettingsAreNormalizedToDefaults(): void {
        $settings = ManagementSettings::fromPost($this->validPost([
            'duration' => '0',
            'random' => 'maybe',
            'crop' => 'maybe',
            'orientation' => 'diagonal',
            'image_quality' => 'huge',
            'background_color' => 'not a color!',
            'status_bar_style' => 'pink',
            'transition' => '99',
            'show_info' => 'maybe',
            'show_clock' => 'maybe',
            'restrict_to_enabled' => 'maybe',
        ]));

        $this->assertTrue($settings->isValid());
        $configuration = $settings->toConfiguration();
        $this->assertSame(5, $configuration[Configuration::CAROUSEL_DURATION]);
        $this->assertSame('false', $configuration[Configuration::RANDOM_ORDER]);
        $this->assertSame('true', $configuration[Configuration::CROP]);
        $this->assertSame('all', $configuration[Configuration::ORIENTATION]);
        $this->assertSame('preview', $configuration[Configuration::IMAGE_QUALITY]);
        $this->assertSame('#000000', $configuration[Configuration::BACKGROUND_COLOR]);
        $this->assertSame('black-translucent', $configuration[Configuration::STATUS_BAR_STYLE]);
        $this->assertSame('1', $configuration[Configuration::TRANSITION_SECONDS]);
        $this->assertSame('false', $configuration[Configuration::SHOW_INFO]);
        $this->assertSame('false', $configuration[Configuration::SHOW_CLOCK]);
        $this->assertSame('false', $configuration[Configuration::RESTRICT_TO_ENABLED]);
    }

    public function testActiveHoursAreCanonicalized(): void {
        $settings = ManagementSettings::fromPost($this->validPost([
            'schedule' => 'on',
            'active_from' => '7:05',
            'active_to' => '23:45',
        ]));

        $this->assertTrue($settings->isValid());
        $this->assertSame('07:05-23:45', $settings->activeHours);
    }
}
