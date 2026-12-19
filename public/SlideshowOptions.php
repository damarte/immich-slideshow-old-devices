<?php

/**
 * Validated slideshow options from query parameters and configuration.
 */
final class SlideshowOptions {
    public function __construct(
        public string $albumId,
        public int $carouselDuration,
        public string $background,
        public float $transition,
        public bool $showInfo,
        public ActiveHours $activeHours,
        public bool $randomOrder,
        public string $statusBarStyle,
        public string $orientation,
        public bool $showClock = false
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @param callable(string): void|null $logger
     */
    public static function fromInput(array $query, Configuration $configuration, ?callable $logger = null): self {
        $album_id = $query['album_id'] ?? $configuration->get(Configuration::ALBUM_ID);
        if (empty($album_id)) {
            throw new InvalidArgumentException("Missing required parameter 'album_id'");
        }

        $carousel_duration = SettingsSchema::duration(
            $query['duration'] ?? $configuration->get(Configuration::CAROUSEL_DURATION)
        );

        $query_background = $query['background'] ?? null;
        $background = SettingsSchema::isValidBackground($query_background)
            ? (string)$query_background
            : SettingsSchema::background($configuration->get(Configuration::BACKGROUND_COLOR));

        $transition = SettingsSchema::transition(
            $query['transition'] ?? $configuration->get(Configuration::TRANSITION_SECONDS)
        );

        $show_info = SettingsSchema::boolean(
            $query['info'] ?? $configuration->get(Configuration::SHOW_INFO),
            SettingsSchema::DEFAULT_SHOW_INFO
        );

        $hours = $query['hours'] ?? $configuration->get(Configuration::ACTIVE_HOURS) ?? '';
        if (!is_string($hours)) {
            $hours = '';
        }
        $active_hours = ActiveHours::fromString($hours, $logger);

        $random_order = SettingsSchema::boolean(
            $query['random'] ?? $configuration->get(Configuration::RANDOM_ORDER),
            SettingsSchema::DEFAULT_RANDOM_ORDER
        );

        $query_status_bar = $query['status_bar'] ?? null;
        $status_bar_style = SettingsSchema::isValidStatusBar($query_status_bar)
            ? (string)$query_status_bar
            : SettingsSchema::statusBar($configuration->get(Configuration::STATUS_BAR_STYLE));

        $query_orientation = $query['orientation'] ?? null;
        $orientation = SettingsSchema::isValidOrientation($query_orientation)
            ? (string)$query_orientation
            : SettingsSchema::orientation($configuration->get(Configuration::ORIENTATION));

        $show_clock = SettingsSchema::boolean(
            $query['clock'] ?? $configuration->get(Configuration::SHOW_CLOCK),
            SettingsSchema::DEFAULT_SHOW_CLOCK
        );

        return new self(
            (string)$album_id,
            $carousel_duration,
            $background,
            $transition,
            $show_info,
            $active_hours,
            $random_order,
            $status_bar_style,
            $orientation,
            $show_clock
        );
    }
}
