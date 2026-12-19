<?php

/**
 * Loads and filters the photos for one slideshow request.
 */
class SlideshowService {
    private ImmichGateway $api;
    /** @var callable(string): void */
    private $logger;

    public function __construct(ImmichGateway $api, ?callable $logger = null) {
        $this->api = $api;
        $this->logger = $logger ?? static function (string $message): void {
            error_log($message);
        };
    }

    /**
     * @return array<int, array{id: string, orientation: string}>
     * @throws SlideshowException If no photos are available
     */
    public function getPhotos(SlideshowOptions $options): array {
        $photos = [];

        foreach (SourceParser::splitList($options->albumId) as $id) {
            try {
                $source = SourceParser::parse($id);
                if ($source['type'] === 'favorites') {
                    $album_photos = $this->api->getFavoriteAssets();
                } elseif ($source['type'] === 'since') {
                    $album_photos = $this->api->getAssetsByDate($source['after'], null);
                } elseif ($source['type'] === 'range') {
                    $album_photos = $this->api->getAssetsByDate($source['after'], $source['before']);
                } elseif ($source['type'] === 'tag') {
                    $album_photos = $this->api->getAssetsByTag($source['tag']);
                } else {
                    $album_photos = $this->api->getAlbumAssets($source['id']);
                }
                $photos = array_merge($photos, $album_photos);
            } catch (Exception $e) {
                // Log error but continue with other albums
                ($this->logger)("Warning: Failed to fetch photos from album $id: " . $e->getMessage());
            }
        }

        // Sources can overlap (e.g. an album and a date range): keep each photo once
        $photos = SourceParser::dedupePhotos($photos);

        if (empty($photos)) {
            throw new SlideshowException('No photos found in the specified album(s)');
        }

        if ($options->orientation !== 'all') {
            $photos = array_values(array_filter($photos, static function (array $photo) use ($options): bool {
                return $photo['orientation'] === $options->orientation;
            }));

            if (empty($photos)) {
                throw new SlideshowException('No photos found with the specified orientation');
            }
        }

        if ($options->randomOrder) {
            shuffle($photos);
        }

        return $photos;
    }
}
