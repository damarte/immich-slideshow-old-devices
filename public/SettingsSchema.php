<?php

require_once __DIR__ . '/Configuration.php';
require_once __DIR__ . '/ActiveHours.php';

/**
 * Single source of truth for slideshow/management defaults and validation.
 */
final class SettingsSchema {
    public const DEFAULT_DURATION = 5;
    public const DEFAULT_RANDOM_ORDER = false;
    public const DEFAULT_CROP = true;
    public const DEFAULT_ORIENTATION = 'all';
    public const DEFAULT_IMAGE_QUALITY = 'preview';
    public const DEFAULT_BACKGROUND = '#000000';
    public const DEFAULT_STATUS_BAR = 'black-translucent';
    public const DEFAULT_TRANSITION = 1.0;
    public const DEFAULT_SHOW_INFO = false;
    public const DEFAULT_SHOW_CLOCK = false;
    public const DEFAULT_SHOW_CONTROLS = false;
    public const DEFAULT_RESTRICT_TO_ENABLED = false;
    public const DEFAULT_ACTIVE_FROM = '07:00';
    public const DEFAULT_ACTIVE_TO = '23:00';

    /** @var string[] */
    private const STATUS_BAR_STYLES = ['black-translucent', 'black', 'default'];
    /** @var string[] */
    private const ORIENTATIONS = ['all', 'landscape', 'portrait'];
    /** @var string[] */
    private const IMAGE_QUALITIES = ['preview', 'fullsize'];

    /**
     * Default values keyed by Configuration constant, as stored in config.json.
     *
     * @return array<string, int|string>
     */
    public static function defaults(): array {
        return [
            Configuration::CAROUSEL_DURATION => self::DEFAULT_DURATION,
            Configuration::RANDOM_ORDER => self::booleanString(self::DEFAULT_RANDOM_ORDER, false),
            Configuration::CROP => self::booleanString(self::DEFAULT_CROP, false),
            Configuration::ORIENTATION => self::DEFAULT_ORIENTATION,
            Configuration::IMAGE_QUALITY => self::DEFAULT_IMAGE_QUALITY,
            Configuration::BACKGROUND_COLOR => self::DEFAULT_BACKGROUND,
            Configuration::STATUS_BAR_STYLE => self::DEFAULT_STATUS_BAR,
            Configuration::TRANSITION_SECONDS => (string)self::DEFAULT_TRANSITION,
            Configuration::SHOW_INFO => self::booleanString(self::DEFAULT_SHOW_INFO, false),
            Configuration::SHOW_CLOCK => self::booleanString(self::DEFAULT_SHOW_CLOCK, false),
            Configuration::SHOW_CONTROLS => self::booleanString(self::DEFAULT_SHOW_CONTROLS, false),
            Configuration::RESTRICT_TO_ENABLED => self::booleanString(self::DEFAULT_RESTRICT_TO_ENABLED, false),
            Configuration::ACTIVE_HOURS => '',
        ];
    }

    public static function duration(mixed $value): int {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            return self::DEFAULT_DURATION;
        }
        if (is_string($value) && !is_numeric(trim($value))) {
            return self::DEFAULT_DURATION;
        }
        $duration = (int)$value;
        return $duration < 1 ? self::DEFAULT_DURATION : $duration;
    }

    public static function transition(mixed $value): float {
        if ($value === null) {
            return self::DEFAULT_TRANSITION;
        }
        if (is_int($value) || is_float($value)) {
            $transition = (float)$value;
        } elseif (is_string($value)) {
            $normalized = str_replace(',', '.', trim($value));
            if ($normalized === '' || !is_numeric($normalized)) {
                return self::DEFAULT_TRANSITION;
            }
            $transition = (float)$normalized;
        } else {
            return self::DEFAULT_TRANSITION;
        }

        if ($transition < 0.2 || $transition > 10) {
            return self::DEFAULT_TRANSITION;
        }
        return $transition;
    }

    public static function isValidBackground(mixed $value): bool {
        return is_string($value) && preg_match('/^[a-zA-Z0-9#]+$/D', $value) === 1;
    }

    public static function background(mixed $value): string {
        return self::isValidBackground($value) ? (string)$value : self::DEFAULT_BACKGROUND;
    }

    public static function isValidStatusBar(mixed $value): bool {
        return is_string($value) && in_array($value, self::STATUS_BAR_STYLES, true);
    }

    public static function statusBar(mixed $value): string {
        return self::isValidStatusBar($value) ? (string)$value : self::DEFAULT_STATUS_BAR;
    }

    public static function isValidOrientation(mixed $value): bool {
        return is_string($value) && in_array($value, self::ORIENTATIONS, true);
    }

    public static function orientation(mixed $value): string {
        return self::isValidOrientation($value) ? (string)$value : self::DEFAULT_ORIENTATION;
    }

    public static function isValidImageQuality(mixed $value): bool {
        return is_string($value) && in_array($value, self::IMAGE_QUALITIES, true);
    }

    public static function imageQuality(mixed $value): string {
        return self::isValidImageQuality($value) ? (string)$value : self::DEFAULT_IMAGE_QUALITY;
    }

    public static function boolean(mixed $value, bool $default): bool {
        if ($value === null) {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (!is_scalar($value)) {
            return $default;
        }
        $filtered = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $filtered === null ? $default : $filtered;
    }

    public static function booleanString(mixed $value, bool $default): string {
        return self::boolean($value, $default) ? 'true' : 'false';
    }

    /**
     * Parses an HH:MM-HH:MM setting, returning canonical zero-padded times.
     *
     * @return array{from: string, to: string}|null
     */
    public static function parseActiveHours(mixed $value): ?array {
        if (!is_string($value)) {
            return null;
        }
        if (preg_match('/^\s*(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})\s*$/', $value, $m) !== 1) {
            return null;
        }
        $from = sprintf('%02d:%s', (int)$m[1], $m[2]);
        $to = sprintf('%02d:%s', (int)$m[3], $m[4]);
        if (!ActiveHours::isValidPair($from, $to)) {
            return null;
        }
        return ['from' => $from, 'to' => $to];
    }
}
