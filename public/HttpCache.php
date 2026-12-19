<?php

/**
 * ETag generation and conditional request helpers.
 */
final class HttpCache {
    public static function etag(string $contentType, string $body): string {
        return '"' . hash('sha256', $contentType . "\0" . $body) . '"';
    }

    /**
     * @param array<string, mixed> $server
     */
    public static function ifNoneMatchFromServer(array $server): ?string {
        $value = $server['HTTP_IF_NONE_MATCH'] ?? null;
        return is_string($value) ? $value : null;
    }

    /**
     * Weak comparison per RFC 7232 for If-None-Match on GET requests.
     */
    public static function matches(?string $ifNoneMatch, string $etag): bool {
        if ($ifNoneMatch === null || trim($ifNoneMatch) === '') {
            return false;
        }
        foreach (explode(',', $ifNoneMatch) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '*') {
                return true;
            }
            if (strpos($candidate, 'W/') === 0) {
                $candidate = substr($candidate, 2);
            }
            if ($candidate === $etag) {
                return true;
            }
        }
        return false;
    }
}
