<?php

declare(strict_types=1);

namespace Tests\Support;

use ImmichGateway;

final class FakeImmichGateway implements ImmichGateway {
    /** @var array<int|string, array<int, array{id: string, orientation: string}>> */
    private array $albums = [];
    /** @var array<int, array{id: string, orientation: string}> */
    private array $favorites = [];
    /** @var array<string, array<int, array{id: string, orientation: string}>> */
    private array $dates = [];
    /** @var array<string, array<int, array{id: string, orientation: string}>> */
    private array $tags = [];
    /** @var array<int|string, string> */
    private array $names = [];
    /** @var array<string, \Throwable> */
    private array $failures = [];
    /** @var array<int, array{method: string, argument: mixed}> */
    public array $calls = [];

    /**
     * @param array<int|string, array<int, array{id: string, orientation: string}>> $albums
     * @return $this
     */
    public function withAlbums(array $albums): self {
        $this->albums = $albums;
        return $this;
    }

    /**
     * @param array<int|string, string> $names Album names by ID
     * @return $this
     */
    public function withAlbumNames(array $names): self {
        $this->names = $names;
        return $this;
    }

    /**
     * @param array<int, array{id: string, orientation: string}> $favorites
     * @return $this
     */
    public function withFavorites(array $favorites): self {
        $this->favorites = $favorites;
        return $this;
    }

    /**
     * @param array<int, array{id: string, orientation: string}> $photos
     * @return $this
     */
    public function withDate(string $after, ?string $before, array $photos): self {
        $this->dates[$after . '|' . ($before ?? '')] = $photos;
        return $this;
    }

    /**
     * @param array<int, array{id: string, orientation: string}> $photos
     * @return $this
     */
    public function withTag(string $tag, array $photos): self {
        $this->tags[$tag] = $photos;
        return $this;
    }

    /**
     * @return $this
     */
    public function failOn(string $method, \Throwable $exception): self {
        $this->failures[$method] = $exception;
        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function getAlbums(): array {
        $this->calls[] = ['method' => 'albums', 'argument' => null];
        $this->throwIfFailing('albums');
        $albums = [];
        foreach ($this->names as $id => $name) {
            $albums[] = ['id' => (string)$id, 'albumName' => $name];
        }
        return $albums;
    }

    /**
     * @return array<int, array{id: string, orientation: string}>
     */
    public function getAlbumAssets(string $album_id): array {
        $this->calls[] = ['method' => 'album', 'argument' => $album_id];
        $this->throwIfFailing('album');
        $this->throwIfFailing('album:' . $album_id);
        return $this->albums[$album_id] ?? [];
    }

    /**
     * @return array<int, array{id: string, orientation: string}>
     */
    public function getFavoriteAssets(): array {
        $this->calls[] = ['method' => 'favorites', 'argument' => null];
        $this->throwIfFailing('favorites');
        return $this->favorites;
    }

    /**
     * @return array<int, array{id: string, orientation: string}>
     */
    public function getAssetsByDate(?string $after, ?string $before): array {
        $this->calls[] = ['method' => 'date', 'argument' => [$after, $before]];
        $this->throwIfFailing('date');
        return $this->dates[($after ?? '') . '|' . ($before ?? '')] ?? [];
    }

    /**
     * @return array<int, array{id: string, orientation: string}>
     */
    public function getAssetsByTag(string $tag): array {
        $this->calls[] = ['method' => 'tag', 'argument' => $tag];
        $this->throwIfFailing('tag');
        return $this->tags[$tag] ?? [];
    }

    private function throwIfFailing(string $method): void {
        if (isset($this->failures[$method])) {
            throw $this->failures[$method];
        }
    }
}
