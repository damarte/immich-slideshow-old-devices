<?php

/**
 * The subset of ImmichApi used by the slideshow, so tests can provide a fake.
 */
interface ImmichGateway {
    public function getAlbumAssets(string $album_id): array;

    public function getFavoriteAssets(): array;

    public function getAssetsByDate(?string $after, ?string $before): array;

    public function getAssetsByTag(string $tag): array;
}
