<?php

/**
 * GD based image converter.
 */
class GdImageConverter implements ImageConverter {
    public function webpToJpeg(string $imageData, int $quality = 85): string {
        $temp = tmpfile();
        if ($temp === false) {
            throw new ImageConversionException('Could not create temporary file');
        }

        try {
            fwrite($temp, $imageData);
            $meta = stream_get_meta_data($temp);
            $image = @imagecreatefromwebp($meta['uri']);
            if ($image === false) {
                throw new ImageConversionException('Error converting WebP image');
            }

            ob_start();
            imagejpeg($image, null, $quality);
            $converted = (string)ob_get_clean();
            unset($image);
            return $converted;
        } finally {
            fclose($temp);
        }
    }
}
