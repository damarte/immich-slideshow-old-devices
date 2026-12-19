<?php

declare(strict_types=1);

namespace Tests\Unit;

use ImageProcessingException;
use ImageProcessor;
use PHPUnit\Framework\TestCase;

final class ImageProcessorTest extends TestCase {
    private function encodedImage(int $width, int $height, string $type = 'image/png'): string {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);
        $red = imagecolorallocate($image, 255, 0, 0);
        imagefill($image, 0, 0, $red);

        ob_start();
        if ($type === 'image/jpeg') {
            imagejpeg($image, null, 95);
        } else {
            imagepng($image);
        }
        $data = (string)ob_get_clean();
        return $data;
    }

    public function testCropGeometryCoversScreenAndCentersSource(): void {
        $geometry = (new ImageProcessor())->calculateGeometry(400, 200, 200, 200, true);

        $this->assertSame([
            'dst_x' => 0,
            'dst_y' => 0,
            'dst_w' => 200,
            'dst_h' => 200,
            'src_x' => 100,
            'src_y' => 0,
            'src_w' => 200,
            'src_h' => 200,
        ], $geometry);
    }

    public function testFitGeometryKeepsWholeImageCentered(): void {
        $geometry = (new ImageProcessor())->calculateGeometry(400, 200, 200, 200, false);

        $this->assertSame([
            'dst_x' => 0,
            'dst_y' => 50,
            'dst_w' => 200,
            'dst_h' => 100,
            'src_x' => 0,
            'src_y' => 0,
            'src_w' => 400,
            'src_h' => 200,
        ], $geometry);
    }

    public function testGeometryRejectsNonPositiveDimensions(): void {
        $this->expectException(ImageProcessingException::class);
        (new ImageProcessor())->calculateGeometry(0, 200, 200, 200, true);
    }

    public function testClampDimensionsLeavesNormalScreensUntouched(): void {
        $this->assertSame([1920, 1080], ImageProcessor::clampDimensions(1920, 1080));
        $this->assertSame([1, 1], ImageProcessor::clampDimensions(0, -5));
    }

    public function testClampDimensionsLimitsEachSide(): void {
        $this->assertSame([4096, 1], ImageProcessor::clampDimensions(99999, 1));
        $this->assertSame([1, 4096], ImageProcessor::clampDimensions(1, 99999));
        $this->assertSame([4096, 2000], ImageProcessor::clampDimensions(10000, 2000));
    }

    public function testClampDimensionsEnforcesPixelBudgetPreservingAspectRatio(): void {
        [$width, $height] = ImageProcessor::clampDimensions(4096, 4096);

        $this->assertSame([2896, 2896], [$width, $height]);
        $this->assertLessThanOrEqual(8388608, $width * $height);

        [$wideWidth, $wideHeight] = ImageProcessor::clampDimensions(4096, 3000);
        $this->assertLessThanOrEqual(8388608, $wideWidth * $wideHeight);
        $this->assertEqualsWithDelta($wideWidth / $wideHeight, 4096 / 3000, 0.01);
    }

    public function testRenderCropProducesJpegWithScreenDimensions(): void {
        $source = $this->encodedImage(80, 40, 'image/jpeg');

        [$contentType, $body] = (new ImageProcessor())->render($source, 'image/jpeg', 60, 60, true, '#000000');

        $this->assertSame('image/jpeg', $contentType);
        $this->assertStringStartsWith("\xFF\xD8", $body);
        $image = imagecreatefromstring($body);
        $this->assertNotFalse($image);
        $this->assertSame(60, imagesx($image));
        $this->assertSame(60, imagesy($image));
    }

    public function testRenderFitFillsLetterboxWithBackgroundColor(): void {
        $source = $this->encodedImage(80, 20, 'image/png');

        [$contentType, $body] = (new ImageProcessor())->render($source, 'image/png', 60, 60, false, '#0000ff');

        $this->assertSame('image/png', $contentType);
        $image = imagecreatefromstring($body);
        $this->assertNotFalse($image);
        $this->assertSame(60, imagesx($image));
        $this->assertSame(60, imagesy($image));

        $topColor = imagecolorsforindex($image, imagecolorat($image, 30, 2));
        $centerColor = imagecolorsforindex($image, imagecolorat($image, 30, 30));

        $this->assertSame(0, $topColor['red']);
        $this->assertSame(0, $topColor['green']);
        $this->assertSame(255, $topColor['blue']);
        $this->assertGreaterThan(200, $centerColor['red']);
        $this->assertLessThan(50, $centerColor['blue']);
    }

    public function testRenderInvalidImageThrows(): void {
        $this->expectException(ImageProcessingException::class);
        $this->expectExceptionMessage('Failed to create image from source');

        (new ImageProcessor())->render('not an image', 'image/jpeg', 60, 60, true, '#000000');
    }

    public function testReencodeKeepsDimensionsAndContentType(): void {
        $source = $this->encodedImage(32, 24, 'image/png');

        [$contentType, $body] = (new ImageProcessor())->reencode($source, 'image/png');

        $this->assertSame('image/png', $contentType);
        $image = imagecreatefromstring($body);
        $this->assertNotFalse($image);
        $this->assertSame(32, imagesx($image));
        $this->assertSame(24, imagesy($image));
    }

    public function testReencodeInvalidImageThrows(): void {
        $this->expectException(ImageProcessingException::class);
        (new ImageProcessor())->reencode('garbage', 'image/jpeg');
    }

    public function testThumbnailPassesThroughBrowserCompatibleBytes(): void {
        $processor = new ImageProcessor();

        [$jpegType, $jpegBody] = $processor->thumbnail('jpeg-bytes', 'image/jpeg');
        $this->assertSame('image/jpeg', $jpegType);
        $this->assertSame('jpeg-bytes', $jpegBody);

        [$pngType, $pngBody] = $processor->thumbnail('png-bytes', 'image/png; charset=binary');
        $this->assertSame('image/png', $pngType);
        $this->assertSame('png-bytes', $pngBody);
    }

    public function testThumbnailConvertsWebpToJpeg(): void {
        $image = imagecreatetruecolor(20, 10);
        $this->assertNotFalse($image);
        ob_start();
        imagewebp($image);
        $webp = (string)ob_get_clean();

        [$type, $body] = (new ImageProcessor())->thumbnail($webp, 'image/webp');

        $this->assertSame('image/jpeg', $type);
        $info = getimagesizefromstring($body);
        $this->assertIsArray($info);
        $this->assertSame('image/jpeg', $info['mime']);
    }

    public function testThumbnailRejectsUnsupportedType(): void {
        $this->expectException(ImageProcessingException::class);
        $this->expectExceptionMessage('Unsupported thumbnail image type');
        (new ImageProcessor())->thumbnail('gif-bytes', 'image/gif');
    }
}
