<?php

/**
 * Converts images that old browsers cannot display.
 */
interface ImageConverter {
    public function webpToJpeg(string $imageData, int $quality = 85): string;
}
