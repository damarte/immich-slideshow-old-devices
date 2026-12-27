<?php

declare(strict_types=1);

namespace Tests\Unit;

use Configuration;
use PHPUnit\Framework\TestCase;
use SettingsSchema;

final class SettingsSchemaTest extends TestCase {
    public function testDefaultsAreSharedWithConfigurationKeys(): void {
        $defaults = SettingsSchema::defaults();

        $this->assertSame(5, $defaults[Configuration::CAROUSEL_DURATION]);
        $this->assertSame('false', $defaults[Configuration::RANDOM_ORDER]);
        $this->assertSame('true', $defaults[Configuration::CROP]);
        $this->assertSame('all', $defaults[Configuration::ORIENTATION]);
        $this->assertSame('preview', $defaults[Configuration::IMAGE_QUALITY]);
        $this->assertSame('#000000', $defaults[Configuration::BACKGROUND_COLOR]);
        $this->assertSame('black-translucent', $defaults[Configuration::STATUS_BAR_STYLE]);
        $this->assertSame('1', $defaults[Configuration::TRANSITION_SECONDS]);
        $this->assertSame('false', $defaults[Configuration::SHOW_INFO]);
        $this->assertSame('false', $defaults[Configuration::SHOW_CLOCK]);
        $this->assertSame('false', $defaults[Configuration::RESTRICT_TO_ENABLED]);
        $this->assertSame('', $defaults[Configuration::ACTIVE_HOURS]);
    }

    public function testDurationFallsBackWhenInvalid(): void {
        $this->assertSame(5, SettingsSchema::duration(null));
        $this->assertSame(5, SettingsSchema::duration('0'));
        $this->assertSame(5, SettingsSchema::duration('-3'));
        $this->assertSame(5, SettingsSchema::duration('abc'));
        $this->assertSame(5, SettingsSchema::duration(['8']));
        $this->assertSame(8, SettingsSchema::duration('8'));
        $this->assertSame(12, SettingsSchema::duration(12));
        $this->assertSame(8, SettingsSchema::duration('8.5'));
    }

    public function testTransitionAcceptsCommaAndClampsRange(): void {
        $this->assertSame(1.0, SettingsSchema::transition(null));
        $this->assertSame(2.5, SettingsSchema::transition('2,5'));
        $this->assertSame(2.5, SettingsSchema::transition('2.5'));
        $this->assertSame(0.2, SettingsSchema::transition('0.2'));
        $this->assertSame(10.0, SettingsSchema::transition('10'));
        $this->assertSame(1.0, SettingsSchema::transition('0.1'));
        $this->assertSame(1.0, SettingsSchema::transition('20'));
        $this->assertSame(1.0, SettingsSchema::transition('nope'));
        $this->assertSame(1.0, SettingsSchema::transition(['2']));
    }

    public function testBackgroundValidation(): void {
        $this->assertSame('#000000', SettingsSchema::background(null));
        $this->assertSame('#abcdef', SettingsSchema::background('#abcdef'));
        $this->assertSame('red', SettingsSchema::background('red'));
        $this->assertSame('#000000', SettingsSchema::background('not a color!'));
        $this->assertSame('#000000', SettingsSchema::background(['red']));
    }

    public function testStatusBarAndOrientationValidation(): void {
        foreach (['black-translucent', 'black', 'default'] as $style) {
            $this->assertTrue(SettingsSchema::isValidStatusBar($style));
            $this->assertSame($style, SettingsSchema::statusBar($style));
        }
        $this->assertFalse(SettingsSchema::isValidStatusBar('pink'));
        $this->assertSame('black-translucent', SettingsSchema::statusBar('pink'));

        foreach (['all', 'landscape', 'portrait'] as $orientation) {
            $this->assertTrue(SettingsSchema::isValidOrientation($orientation));
            $this->assertSame($orientation, SettingsSchema::orientation($orientation));
        }
        $this->assertFalse(SettingsSchema::isValidOrientation('diagonal'));
        $this->assertSame('all', SettingsSchema::orientation('diagonal'));

        foreach (['preview', 'fullsize'] as $quality) {
            $this->assertTrue(SettingsSchema::isValidImageQuality($quality));
            $this->assertSame($quality, SettingsSchema::imageQuality($quality));
        }
        $this->assertFalse(SettingsSchema::isValidImageQuality('huge'));
        $this->assertSame('preview', SettingsSchema::imageQuality('huge'));
        $this->assertSame('preview', SettingsSchema::imageQuality(null));
        $this->assertSame('preview', SettingsSchema::imageQuality(['fullsize']));
    }

    public function testBooleanNormalization(): void {
        $this->assertTrue(SettingsSchema::boolean('true', false));
        $this->assertTrue(SettingsSchema::boolean('1', false));
        $this->assertTrue(SettingsSchema::boolean('on', false));
        $this->assertFalse(SettingsSchema::boolean('false', true));
        $this->assertFalse(SettingsSchema::boolean('0', true));
        $this->assertTrue(SettingsSchema::boolean(null, true));
        $this->assertFalse(SettingsSchema::boolean(null, false));
        $this->assertTrue(SettingsSchema::boolean('maybe', true));
        $this->assertFalse(SettingsSchema::boolean('maybe', false));
        $this->assertSame('true', SettingsSchema::booleanString(true, false));
        $this->assertSame('false', SettingsSchema::booleanString(null, false));
    }

    public function testActiveHoursParsing(): void {
        $this->assertSame(
            ['from' => '07:00', 'to' => '23:00'],
            SettingsSchema::parseActiveHours('07:00-23:00')
        );
        $this->assertSame(
            ['from' => '07:05', 'to' => '02:30'],
            SettingsSchema::parseActiveHours('7:05 - 2:30')
        );
        $this->assertNull(SettingsSchema::parseActiveHours('07:00-07:00'));
        $this->assertNull(SettingsSchema::parseActiveHours('25:00-02:00'));
        $this->assertNull(SettingsSchema::parseActiveHours('bad'));
        $this->assertNull(SettingsSchema::parseActiveHours(null));
        $this->assertNull(SettingsSchema::parseActiveHours(['07:00-23:00']));
    }
}
