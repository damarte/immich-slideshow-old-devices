<?php

/**
 * Validation and safe path encoding for Immich asset IDs.
 */
final class AssetId {
    /**
     * Accepts the IDs Immich uses in URLs (UUIDs) and simple legacy/test IDs
     * such as "asset-1", while rejecting path separators and control chars.
     */
    public static function isValid(string $assetId): bool {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,127}$/D', $assetId) === 1;
    }

    public static function isUuid(string $assetId): bool {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',
            $assetId
        ) === 1;
    }

    /**
     * @throws InvalidArgumentException If the asset ID is not safe to use in a URL
     */
    public static function encode(string $assetId): string {
        if (!self::isValid($assetId)) {
            throw new InvalidArgumentException('Invalid asset ID');
        }
        return rawurlencode($assetId);
    }
}
