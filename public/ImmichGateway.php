<?php

/**
 * The subset of ImmichApi used by the slideshow, so tests can provide a fake.
 */
interface ImmichGateway {
    /**
     * @return array<mixed>
     */
    public function getAlbums(): array;

    /**
     * @return array<int, array{id: string, orientation: string}>
     */
    public function getAlbumAssets(string $album_id): array;

    /**
     * @return array<int, array{id: string, orientation: string}>
     */
    public function getFavoriteAssets(): array;

    /**
     * @return array<int, array{id: string, orientation: string}>
     */
    public function getAssetsByDate(?string $after, ?string $before): array;

    /**
     * @return array<int, array{id: string, orientation: string}>
     */
    public function getAssetsByTag(string $tag): array;
}
