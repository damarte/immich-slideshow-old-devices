<?php

declare(strict_types=1);

namespace Tests\Support;

use ImageConverter;

final class FakeImageConverter implements ImageConverter {
    /** @var array<int, array{data: string, quality: int}> */
    public array $calls = [];
    public string $result = 'converted-jpeg';

    public function webpToJpeg(string $imageData, int $quality = 85): string {
        $this->calls[] = ['data' => $imageData, 'quality' => $quality];
        return $this->result;
    }
}
