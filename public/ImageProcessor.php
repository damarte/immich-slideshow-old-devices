<?php

/**
 * Image scaling and encoding helpers.
 *
 * Kept free of HTTP calls so the crop/fit geometry and the GD work can be
 * tested with small in-memory fixtures.
 */
class ImageProcessor {
    public static function normalizeContentType(string $contentType): string {
        return strtolower(trim(explode(';', $contentType, 2)[0]));
    }

    /**
     * Limits requested render dimensions so an attacker cannot make GD
     * allocate an arbitrarily large image. Aspect ratio is preserved when the
     * total pixel budget is exceeded.
     *
     * @return array{0: int, 1: int}
     */
    public static function clampDimensions(int $width, int $height): array {
        $maxSide = 4096;
        $maxPixels = 8388608; // 8 MP

        $width = min(max(1, $width), $maxSide);
        $height = min(max(1, $height), $maxSide);

        $pixels = $width * $height;
        if ($pixels > $maxPixels) {
            $scale = sqrt($maxPixels / $pixels);
            $width = max(1, (int)floor($width * $scale));
            $height = max(1, (int)floor($height * $scale));
        }

        return [$width, $height];
    }

    /**
     * Calculates the source and destination rectangles for a resize.
     *
     * @return array{dst_x: int, dst_y: int, dst_w: int, dst_h: int, src_x: int, src_y: int, src_w: int, src_h: int}
     */
    public function calculateGeometry(
        int $sourceWidth,
        int $sourceHeight,
        int $screenWidth,
        int $screenHeight,
        bool $crop
    ): array {
        if ($sourceWidth < 1 || $sourceHeight < 1 || $screenWidth < 1 || $screenHeight < 1) {
            throw new ImageProcessingException('Image dimensions must be positive');
        }

        $scaleW = $screenWidth / $sourceWidth;
        $scaleH = $screenHeight / $sourceHeight;

        if ($crop) {
            // CROP: cover the screen, cropping the overflow
            $scale = max($scaleW, $scaleH);

            $srcW = $screenWidth / $scale;
            $srcH = $screenHeight / $scale;

            return [
                'dst_x' => 0,
                'dst_y' => 0,
                'dst_w' => $screenWidth,
                'dst_h' => $screenHeight,
                'src_x' => (int)(($sourceWidth - $srcW) / 2),
                'src_y' => (int)(($sourceHeight - $srcH) / 2),
                'src_w' => (int)$srcW,
                'src_h' => (int)$srcH,
            ];
        }

        // FIT: keep the whole image, centering it on the screen
        $scale = min($scaleW, $scaleH);
        $dstW = $sourceWidth * $scale;
        $dstH = $sourceHeight * $scale;

        return [
            'dst_x' => (int)(($screenWidth - $dstW) / 2),
            'dst_y' => (int)(($screenHeight - $dstH) / 2),
            'dst_w' => (int)$dstW,
            'dst_h' => (int)$dstH,
            'src_x' => 0,
            'src_y' => 0,
            'src_w' => $sourceWidth,
            'src_h' => $sourceHeight,
        ];
    }

    /**
     * Resizes an encoded image to the given screen size.
     *
     * @return array{0: string, 1: string} [content type, encoded image]
     * @throws ImageProcessingException If the image cannot be decoded
     */
    public function render(
        string $imageData,
        string $contentType,
        int $screenWidth,
        int $screenHeight,
        bool $crop,
        string $background,
        int $quality = 85
    ): array {
        $source = @imagecreatefromstring($imageData);
        if ($source === false) {
            throw new ImageProcessingException('Failed to create image from source');
        }

        $geometry = $this->calculateGeometry(
            imagesx($source),
            imagesy($source),
            $screenWidth,
            $screenHeight,
            $crop
        );

        $resized = imagecreatetruecolor($screenWidth, $screenHeight);
        if ($resized === false) {
            throw new ImageProcessingException('Failed to create destination image');
        }

        [$r, $g, $b] = Color::parse($background);
        $fill = imagecolorallocate($resized, $r, $g, $b);
        imagefill($resized, 0, 0, $fill);

        imagecopyresampled(
            $resized,
            $source,
            $geometry['dst_x'],
            $geometry['dst_y'],
            $geometry['src_x'],
            $geometry['src_y'],
            $geometry['dst_w'],
            $geometry['dst_h'],
            $geometry['src_w'],
            $geometry['src_h']
        );

        return [$contentType, $this->encode($resized, $contentType, $quality)];
    }

    /**
     * Keeps thumbnails already usable by old browsers untouched and only
     * re-encodes formats that need conversion.
     *
     * @return array{0: string, 1: string} [content type, encoded image]
     * @throws ImageProcessingException If the image cannot be decoded or type is unsupported
     */
    public function thumbnail(string $imageData, string $contentType, int $quality = 85): array {
        $mime = self::normalizeContentType($contentType);
        if ($mime === 'image/jpeg' || $mime === 'image/png') {
            return [$mime, $imageData];
        }
        if ($mime === 'image/webp') {
            return $this->reencode($imageData, 'image/jpeg', $quality);
        }
        throw new ImageProcessingException('Unsupported thumbnail image type: ' . $contentType);
    }

    /**
     * Re-encodes an image without resizing it.
     *
     * @return array{0: string, 1: string} [content type, encoded image]
     * @throws ImageProcessingException If the image cannot be decoded
     */
    public function reencode(string $imageData, string $contentType, int $quality = 85): array {
        $image = @imagecreatefromstring($imageData);
        if ($image === false) {
            throw new ImageProcessingException('Failed to create image from source');
        }

        return [$contentType, $this->encode($image, $contentType, $quality)];
    }

    /**
     * @param \GdImage $image
     */
    private function encode($image, string $contentType, int $quality): string {
        ob_start();
        if ($contentType === 'image/jpeg') {
            imagejpeg($image, null, $quality);
        } elseif ($contentType === 'image/png') {
            imagepng($image);
        }
        return (string)ob_get_clean();
    }
}
