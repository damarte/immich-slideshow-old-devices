<?php

require_once __DIR__ . '/Configuration.php';

/**
 * Parsing and validation of slideshow photo sources.
 *
 * ALBUM_ID (and extra sources in the management UI) accepts a comma separated
 * list of: album ID, favorites, since:YYYY-MM-DD,
 * range:YYYY-MM-DD..YYYY-MM-DD or tag:Name.
 */
class SourceParser {
    /**
     * Splits a comma separated source list, trimming items and dropping empties.
     *
     * @return string[]
     */
    public static function splitList(string $list): array {
        $sources = [];
        foreach (explode(',', $list) as $source) {
            $source = trim($source);
            if ($source !== '') {
                $sources[] = $source;
            }
        }
        return $sources;
    }

    /**
     * Removes duplicate photos by asset ID, keeping the first occurrence.
     *
     * @param array<int, array<string, mixed>> $photos
     * @return array<int, array<string, mixed>>
     */
    public static function dedupePhotos(array $photos): array {
        $seen = [];
        return array_values(array_filter($photos, function ($photo) use (&$seen) {
            $id = $photo['id'] ?? null;
            if ($id === null || isset($seen[$id])) {
                return false;
            }
            $seen[$id] = true;
            return true;
        }));
    }

    /**
     * True for the extra sources accepted by the management UI:
     * since:YYYY-MM-DD, range:YYYY-MM-DD..YYYY-MM-DD or tag:Name.
     * Dates must be real calendar dates, not just the right shape.
     */
    public static function isExtraSource(string $source): bool {
        if (preg_match('/^since:(\d{4})-(\d{2})-(\d{2})$/', $source, $m)) {
            return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
        }
        if (preg_match('/^range:(\d{4})-(\d{2})-(\d{2})\.\.(\d{4})-(\d{2})-(\d{2})$/', $source, $m)) {
            return checkdate((int)$m[2], (int)$m[3], (int)$m[1])
                && checkdate((int)$m[5], (int)$m[6], (int)$m[4]);
        }
        return (bool)preg_match('/^tag:.+$/', $source);
    }

    /**
     * Parses one source into a descriptor.
     *
     * @return array{type: string, ...}
     * @throws InvalidArgumentException If a since/range/tag source is invalid
     */
    public static function parse(string $source): array {
        $source = trim($source);
        if ($source === '') {
            throw new InvalidArgumentException('Empty photo source');
        }
        if ($source === Configuration::FAVORITES_ID) {
            return ['type' => 'favorites'];
        }
        if (preg_match('/^since:(\d{4})-(\d{2})-(\d{2})$/', $source, $m)) {
            if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                throw new InvalidArgumentException("Invalid since date in source: $source");
            }
            return ['type' => 'since', 'after' => "$m[1]-$m[2]-$m[3]"];
        }
        if (preg_match('/^range:(\d{4})-(\d{2})-(\d{2})\.\.(\d{4})-(\d{2})-(\d{2})$/', $source, $m)) {
            if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])
                || !checkdate((int)$m[5], (int)$m[6], (int)$m[4])) {
                throw new InvalidArgumentException("Invalid range dates in source: $source");
            }
            return [
                'type' => 'range',
                'after' => "$m[1]-$m[2]-$m[3]",
                'before' => "$m[4]-$m[5]-$m[6]",
            ];
        }
        if (strpos($source, 'tag:') === 0) {
            $tag = trim(substr($source, 4));
            if ($tag === '') {
                throw new InvalidArgumentException("Empty tag name in source: $source");
            }
            return ['type' => 'tag', 'tag' => $tag];
        }
        return ['type' => 'album', 'id' => $source];
    }
}
