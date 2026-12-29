<?php

/**
 * Photos hidden from the slideshow with the on-screen button.
 *
 * Only their IDs are kept, in a file next to config.json: nothing is changed
 * or deleted in Immich. The file is a dotfile so that Nginx never serves it.
 */
final class HiddenPhotos {
    private const FILE = __DIR__ . '/.hidden-photos.json';
    /** Keeps the file small even if the endpoint is abused */
    public const MAX_PHOTOS = 5000;

    private string $file;

    public function __construct(?string $file = null) {
        $this->file = $file ?? self::FILE;
    }

    /**
     * @return string[] Asset IDs, oldest first
     */
    public function all(): array {
        if (!is_file($this->file)) {
            return [];
        }
        $handle = @fopen($this->file, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read the hidden photos');
        }
        flock($handle, LOCK_SH);
        $ids = self::decode((string)stream_get_contents($handle));
        fclose($handle);
        return $ids;
    }

    public function add(string $assetId): void {
        if (!AssetId::isValid($assetId)) {
            throw new InvalidArgumentException('Invalid asset ID');
        }
        $this->update(static function (array $ids) use ($assetId): array {
            if (in_array($assetId, $ids, true)) {
                return $ids;
            }
            if (count($ids) >= self::MAX_PHOTOS) {
                throw new RuntimeException('Too many hidden photos');
            }
            $ids[] = $assetId;
            return $ids;
        });
    }

    public function remove(string $assetId): void {
        $this->update(static fn(array $ids): array => array_values(array_diff($ids, [$assetId])));
    }

    public function clear(): void {
        $this->update(static fn(array $ids): array => []);
    }

    /**
     * Read-modify-write under an exclusive lock, so two devices hiding photos
     * at the same time do not lose one of them.
     *
     * @param callable(string[]): string[] $change
     */
    private function update(callable $change): void {
        $handle = @fopen($this->file, 'c+b');
        if ($handle === false) {
            throw new RuntimeException('Unable to write the hidden photos');
        }
        try {
            flock($handle, LOCK_EX);
            $json = (string)json_encode($change(self::decode((string)stream_get_contents($handle))));
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
                throw new RuntimeException('Unable to write the hidden photos');
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return string[]
     */
    private static function decode(string $json): array {
        $ids = json_decode($json, true);
        return is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }
}
