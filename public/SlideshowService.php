<?php

/**
 * Loads and filters the photos for one slideshow request.
 */
class SlideshowService {
    private ImmichGateway $api;
    private ?HiddenPhotos $hidden;
    /** @var callable(string): void */
    private $logger;

    public function __construct(ImmichGateway $api, ?callable $logger = null, ?HiddenPhotos $hidden = null) {
        $this->api = $api;
        $this->hidden = $hidden;
        $this->logger = $logger ?? static function (string $message): void {
            error_log($message);
        };
    }

    /**
     * @return array<int, array{id: string, orientation: string}>
     * @throws SlideshowException If no photos are available
     */
    public function getPhotos(SlideshowOptions $options): array {
        return $this->load($options)['photos'];
    }

    /**
     * The photos with the albums each one is in, and the names of those albums.
     * An "album" is any enabled source, so also favorites, a tag or a date range.
     *
     * An album that could not be loaded has "error" => true. Without it, its photos
     * would just be missing from a successful response, and a client that keeps
     * photos offline would take them for removed and delete its copies.
     *
     * @return array{
     *     photos: array<int, array{id: string, orientation: string, albums: string[]}>,
     *     albums: array<int, array{id: string, name: string, error?: true}>
     * }
     * @throws SlideshowException If no photos are available
     */
    public function getManifest(SlideshowOptions $options): array {
        ['photos' => $photos, 'sources' => $sources] = $this->load($options);

        $names = $this->albumNames(array_keys($sources));
        $albums = [];
        $membership = [];
        foreach ($sources as $id => $photo_ids) {
            $id = (string)$id;
            $album = ['id' => $id, 'name' => $names[$id] ?? $id];
            if ($photo_ids === null) {
                $album['error'] = true;
            }
            $albums[] = $album;
            foreach (array_unique($photo_ids ?? []) as $photo_id) {
                $membership[$photo_id][] = $id;
            }
        }

        foreach ($photos as $i => $photo) {
            $photos[$i]['albums'] = $membership[$photo['id']];
        }

        return ['photos' => $photos, 'albums' => $albums];
    }

    /**
     * @return array{
     *     photos: array<int, array{id: string, orientation: string}>,
     *     sources: array<string, string[]|null>
     * } The photos to show, and the photo IDs of each source (null if it failed)
     * @throws SlideshowException If no photos are available
     */
    private function load(SlideshowOptions $options): array {
        $photos = [];
        $sources = [];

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
                $sources[$id] = array_column($album_photos, 'id');
            } catch (Exception $e) {
                $sources[$id] = null;
                // Log error but continue with other albums
                ($this->logger)("Warning: Failed to fetch photos from album $id: " . $e->getMessage());
            }
        }

        // Sources can overlap (e.g. an album and a date range): keep each photo once
        $photos = SourceParser::dedupePhotos($photos);

        $hidden_ids = $this->hidden === null ? [] : array_flip($this->hidden->all());
        if ($hidden_ids !== []) {
            $photos = array_values(array_filter(
                $photos,
                static fn(array $photo): bool => !isset($hidden_ids[$photo['id']])
            ));
        }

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

        return ['photos' => $photos, 'sources' => $sources];
    }

    /**
     * Display names by source. Sources without a known name are left out.
     *
     * @param array<int, int|string> $ids
     * @return array<string, string>
     */
    private function albumNames(array $ids): array {
        // PHP turns array keys such as "123" into integers
        $ids = array_map('strval', $ids);
        $names = [];
        $has_albums = false;
        foreach ($ids as $id) {
            try {
                $source = SourceParser::parse($id);
            } catch (InvalidArgumentException $e) {
                continue;
            }
            if ($source['type'] === 'album') {
                $has_albums = true;
            } elseif ($source['type'] === 'favorites') {
                $names[$id] = 'Favorites';
            } elseif ($source['type'] === 'tag') {
                $names[$id] = $source['tag'];
            } elseif ($source['type'] === 'since') {
                $names[$id] = 'Since ' . $source['after'];
            } else {
                $names[$id] = $source['after'] . ' to ' . $source['before'];
            }
        }

        if ($has_albums) {
            try {
                foreach ($this->api->getAlbums() as $album) {
                    // Only the requested albums: the others are none of the client's business
                    if (in_array($album['id'] ?? null, $ids, true) && !empty($album['albumName'])) {
                        $names[$album['id']] = (string)$album['albumName'];
                    }
                }
            } catch (Exception $e) {
                // The photos are there: a missing name is no reason to fail
                ($this->logger)('Warning: Failed to fetch album names: ' . $e->getMessage());
            }
        }

        return $names;
    }
}
