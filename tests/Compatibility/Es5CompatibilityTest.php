<?php

declare(strict_types=1);

namespace Tests\Compatibility;

use ActiveHours;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SlideshowOptions;
use SlideshowView;

/**
 * Guardrails for the slideshow page served to old devices: it must stay ES5
 * and avoid CSS features that old iOS/Android browsers do not support.
 */
final class Es5CompatibilityTest extends TestCase {
    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenJsSyntax(): array {
        return [
            'const declaration' => ['/\bconst\s+[A-Za-z_$]/'],
            'let declaration' => ['/\blet\s+[A-Za-z_$]/'],
            'arrow function' => ['/=>/'],
            'template literal' => ['/`/'],
            'class declaration' => ['/\bclass\s+[A-Za-z_$]/'],
            'async function' => ['/\basync\s+function\b/'],
            'await expression' => ['/\bawait\s+[A-Za-z_$]/'],
            'spread syntax' => ['/\.\.\./'],
            'padStart' => ['/\.padStart\s*\(/'],
            'String.includes' => ['/\.includes\s*\(/'],
            'String.startsWith' => ['/\.startsWith\s*\(/'],
            'String.endsWith' => ['/\.endsWith\s*\(/'],
            'fetch' => ['/\bfetch\s*\(/'],
            'Promise' => ['/\bPromise\b/'],
            'Object.assign' => ['/\bObject\.assign\b/'],
            'Array.from' => ['/\bArray\.from\s*\(/'],
        ];
    }

    #[DataProvider('forbiddenJsSyntax')]
    public function testMainJsStaysEs5(string $pattern): void {
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/main.js');
        $this->assertDoesNotMatchRegularExpression($pattern, $source);
    }

    #[DataProvider('forbiddenJsSyntax')]
    public function testInlineSlideshowScriptStaysEs5(string $pattern): void {
        $html = $this->renderSlideshow();
        $this->assertNotEmpty($this->inlineScripts($html));

        foreach ($this->inlineScripts($html) as $script) {
            $this->assertDoesNotMatchRegularExpression($pattern, $script);
        }
    }

    public function testSlideshowHtmlHasNoModernScriptLoading(): void {
        $html = $this->renderSlideshow();

        $this->assertDoesNotMatchRegularExpression(
            '/<script[^>]*\b(?:type\s*=\s*["\']module["\']|defer|async)\b/i',
            $html
        );
        $this->assertStringContainsString('<script src="assets/main.js?v=', $html);
        $this->assertStringContainsString('<link rel="stylesheet" href="assets/main.css?v=', $html);
    }

    public function testEmbeddedPhotosJsonIsValidAndParseable(): void {
        $html = $this->renderSlideshow();

        $this->assertSame(1, preg_match('/photos:\s*(\[.*?\]),\s*duration:/s', $html, $m));
        $photos = json_decode($m[1], true);
        $this->assertSame([
            ['id' => 'asset-1', 'orientation' => 'landscape'],
            ['id' => 'asset-2', 'orientation' => 'portrait'],
        ], $photos);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenCss(): array {
        return [
            'display grid' => ['/display\s*:\s*grid\b/i'],
            'display flex' => ['/display\s*:\s*(?:inline-)?flex\b/i'],
            'gap' => ['/\bgap\s*:/i'],
            'aspect-ratio' => ['/\baspect-ratio\s*:/i'],
            'object-fit' => ['/\bobject-fit\s*:/i'],
            'css variables' => ['/var\s*\(/i'],
            'clamp()' => ['/\bclamp\s*\(/i'],
            ':is()' => ['/:is\s*\(/i'],
            ':where()' => ['/:where\s*\(/i'],
            'inset' => ['/\binset\s*:/i'],
            '@supports' => ['/@supports\b/i'],
        ];
    }

    #[DataProvider('forbiddenCss')]
    public function testMainCssAvoidsModernLayoutFeatures(string $pattern): void {
        $css = (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/main.css');
        // Comments mention class names etc.; ignore them.
        $css = (string)preg_replace('/\/\*.*?\*\//s', '', $css);
        $this->assertDoesNotMatchRegularExpression($pattern, $css);
    }

    public function testRetryPageStaysCompatibleWithOldBrowsers(): void {
        $html = SlideshowView::renderRetry(15, '#000000', 'black-translucent');

        $this->assertStringContainsString('<meta http-equiv="refresh" content="15"/>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertSame(1, preg_match('/<style>(.*?)<\/style>/s', $html, $m));
        $css = (string)preg_replace('/\/\*.*?\*\//s', '', $m[1]);
        foreach (self::forbiddenCss() as [$pattern]) {
            $this->assertDoesNotMatchRegularExpression($pattern, $css);
        }
    }

    public function testMainJsHandlesFailedImagesInsteadOfShowingPlaceholder(): void {
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/main.js');

        $this->assertStringContainsString('handleImageError', $source);
        $this->assertStringContainsString('skipFailedPhoto', $source);
        $this->assertStringContainsString("addEventListener('error', handleImageError)", $source);
        $this->assertStringNotContainsString("this.src = '/assets/apple-icon-180.png'", $source);
    }

    public function testMainJsUsesManifestAndClockWithoutModernSyntax(): void {
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/main.js');

        $this->assertStringContainsString('manifest.php', $source);
        $this->assertStringContainsString('refreshManifest', $source);
        $this->assertStringContainsString('XMLHttpRequest', $source);
        $this->assertStringContainsString('updateClock', $source);
        $this->assertStringContainsString('showClock', $source);
    }

    private function renderSlideshow(): string {
        $options = new SlideshowOptions(
            'album-1',
            5,
            '#000000',
            1.0,
            true,
            ActiveHours::fromString('18:00-02:00'),
            false,
            'black-translucent',
            'all'
        );
        $photos = [
            ['id' => 'asset-1', 'orientation' => 'landscape'],
            ['id' => 'asset-2', 'orientation' => 'portrait'],
        ];
        return SlideshowView::render($options, $photos);
    }

    /**
     * @return string[]
     */
    private function inlineScripts(string $html): array {
        preg_match_all('/<script>\s*(.*?)\s*<\/script>/s', $html, $matches);
        return $matches[1];
    }
}
