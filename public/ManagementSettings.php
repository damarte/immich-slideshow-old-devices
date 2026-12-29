<?php

/**
 * Validates and normalizes the management form submission.
 */
final class ManagementSettings {
    /** @var string[] */
    public array $selectedAlbums;
    /** @var string[] */
    public array $extraSources;
    /** @var string[] */
    public array $invalidSources;
    public string $activeHours;
    public float $transition;
    public ?string $error;
    /** @var array<string, mixed> */
    private array $post;

    /**
     * @param array<string, mixed> $post
     * @param string[] $selectedAlbums
     * @param string[] $extraSources
     * @param string[] $invalidSources
     */
    private function __construct(
        array $post,
        array $selectedAlbums,
        array $extraSources,
        array $invalidSources,
        string $activeHours,
        float $transition,
        ?string $error
    ) {
        $this->post = $post;
        $this->selectedAlbums = $selectedAlbums;
        $this->extraSources = $extraSources;
        $this->invalidSources = $invalidSources;
        $this->activeHours = $activeHours;
        $this->transition = $transition;
        $this->error = $error;
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function fromPost(array $post): self {
        $selected_albums = $post['album_ids'] ?? [];
        if (!is_array($selected_albums)) {
            $selected_albums = [];
        }
        $selected_albums = array_values(array_map('strval', $selected_albums));

        // Date/tag sources typed by hand, kept next to the selected albums
        $extra_sources = [];
        $invalid_sources = [];
        foreach (explode(',', (string)($post['extra_sources'] ?? '')) as $source) {
            $source = trim($source);
            if ($source === '') {
                continue;
            }
            if (SourceParser::isExtraSource($source)) {
                $extra_sources[] = $source;
            } else {
                $invalid_sources[] = $source;
            }
        }

        // Active hours: empty means always on
        $active_hours = '';
        if (($post['schedule'] ?? 'off') === 'on') {
            $from = isset($post['active_from']) && is_scalar($post['active_from']) ? (string)$post['active_from'] : '';
            $to = isset($post['active_to']) && is_scalar($post['active_to']) ? (string)$post['active_to'] : '';
            $parsed_hours = SettingsSchema::parseActiveHours($from . '-' . $to);
            if ($parsed_hours !== null) {
                $active_hours = $parsed_hours['from'] . '-' . $parsed_hours['to'];
            } else {
                $invalid_sources[] = "active hours $from-$to";
            }
        }

        $transition = SettingsSchema::transition($post['transition'] ?? null);

        $error = null;
        if (!empty($invalid_sources)) {
            $error = 'Error: Invalid value: ' . implode(', ', $invalid_sources)
                . '. Expected since:YYYY-MM-DD, range:YYYY-MM-DD..YYYY-MM-DD or tag:Name.';
        } elseif (empty($selected_albums) && empty($extra_sources)) {
            $error = 'Error: You must select at least one album or add a source.';
        }

        return new self(
            $post,
            $selected_albums,
            $extra_sources,
            $invalid_sources,
            $active_hours,
            $transition,
            $error
        );
    }

    public function isValid(): bool {
        return $this->error === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toConfiguration(): array {
        return [
            Configuration::ALBUM_ID => implode(',', array_merge($this->selectedAlbums, $this->extraSources)),
            Configuration::CAROUSEL_DURATION => SettingsSchema::duration($this->post['duration'] ?? null),
            Configuration::RANDOM_ORDER => SettingsSchema::booleanString(
                $this->post['random'] ?? null,
                SettingsSchema::DEFAULT_RANDOM_ORDER
            ),
            Configuration::CROP => SettingsSchema::booleanString(
                $this->post['crop'] ?? null,
                SettingsSchema::DEFAULT_CROP
            ),
            Configuration::ORIENTATION => SettingsSchema::orientation($this->post['orientation'] ?? null),
            Configuration::IMAGE_QUALITY => SettingsSchema::imageQuality($this->post['image_quality'] ?? null),
            Configuration::BACKGROUND_COLOR => SettingsSchema::background($this->post['background_color'] ?? null),
            Configuration::STATUS_BAR_STYLE => SettingsSchema::statusBar($this->post['status_bar_style'] ?? null),
            Configuration::TRANSITION_SECONDS => (string)$this->transition,
            Configuration::SHOW_INFO => SettingsSchema::booleanString(
                $this->post['show_info'] ?? null,
                SettingsSchema::DEFAULT_SHOW_INFO
            ),
            Configuration::SHOW_CLOCK => SettingsSchema::booleanString(
                $this->post['show_clock'] ?? null,
                SettingsSchema::DEFAULT_SHOW_CLOCK
            ),
            Configuration::SHOW_CONTROLS => SettingsSchema::booleanString(
                $this->post['show_controls'] ?? null,
                SettingsSchema::DEFAULT_SHOW_CONTROLS
            ),
            Configuration::ACTIVE_HOURS => $this->activeHours,
            Configuration::RESTRICT_TO_ENABLED => SettingsSchema::booleanString(
                $this->post['restrict_to_enabled'] ?? null,
                SettingsSchema::DEFAULT_RESTRICT_TO_ENABLED
            ),
        ];
    }
}
