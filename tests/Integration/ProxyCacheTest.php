<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class ProxyCacheTest extends IntegrationTestCase {
    /** @var string[] */
    private array $paths = [];

    protected function tearDown(): void {
        parent::tearDown();
        foreach ($this->paths as $path) {
            $this->remove($path);
        }
        $this->paths = [];
    }

    private function cacheDir(): string {
        $path = sys_get_temp_dir() . '/immich-proxy-cache-test-' . bin2hex(random_bytes(6));
        $this->paths[] = $path;
        return $path;
    }

    private function remove(string $path): void {
        if (is_file($path) || is_link($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        $entries = scandir($path);
        foreach ($entries === false ? [] : $entries as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->remove($path . '/' . $entry);
            }
        }
        @rmdir($path);
    }

    public function testSecondRequestUsesDiskCacheWithoutCallingImmich(): void {
        $app = $this->startApp(['IMAGE_CACHE_DIR' => $this->cacheDir(), 'IMAGE_QUALITY' => 'preview']);
        $url = $app->url('/proxy.php?asset=asset-1&width=80&height=60');

        $first = Http::get($url);
        $first->assertStatus(200);
        $this->assertSame('image/png', $first->header('content-type'));
        $this->assertNotEmpty($first->body);
        $this->assertCount(1, $this->mock->requests());

        $second = Http::get($url);
        $second->assertStatus(200);
        $this->assertSame($first->body, $second->body);
        $this->assertSame($first->header('content-type'), $second->header('content-type'));
        $this->assertSame($first->header('etag'), $second->header('etag'));
        $this->assertCount(1, $this->mock->requests());

        $conditional = Http::get($url, ['If-None-Match: ' . $first->header('etag')]);
        $conditional->assertStatus(304);
        $this->assertCount(1, $this->mock->requests());
    }

    public function testCacheKeyIncludesSizeBackgroundCropAndQuality(): void {
        $cacheDir = $this->cacheDir();
        $app = $this->startApp(['IMAGE_CACHE_DIR' => $cacheDir, 'IMAGE_QUALITY' => 'preview']);

        Http::get($app->url('/proxy.php?asset=asset-1&width=80&height=60'))->assertStatus(200);
        $this->assertCount(1, $this->mock->requests());

        Http::get($app->url('/proxy.php?asset=asset-1&width=100&height=60'))->assertStatus(200);
        $this->assertCount(2, $this->mock->requests());

        Http::get($app->url('/proxy.php?asset=asset-1&width=80&height=60&background=blue'))->assertStatus(200);
        $this->assertCount(3, $this->mock->requests());

        $fit = $this->startApp([
            'IMAGE_CACHE_DIR' => $cacheDir,
            'IMAGE_QUALITY' => 'preview',
            'CROP_TO_SCREEN' => 'false',
        ]);
        Http::get($fit->url('/proxy.php?asset=asset-1&width=80&height=60'))->assertStatus(200);
        $this->assertCount(4, $this->mock->requests());

        $fullsize = $this->startApp(['IMAGE_CACHE_DIR' => $cacheDir, 'IMAGE_QUALITY' => 'fullsize']);
        Http::get($fullsize->url('/proxy.php?asset=asset-1&width=80&height=60'))->assertStatus(200);
        $this->assertCount(5, $this->mock->requests());
    }

    public function testErrorsAreNotCached(): void {
        $cacheDir = $this->cacheDir();
        $app = $this->startApp(['IMAGE_CACHE_DIR' => $cacheDir]);
        $url = $app->url('/proxy.php?asset=asset-missing&width=100&height=100');

        Http::get($url)->assertStatus(500);
        Http::get($url)->assertStatus(500);

        $this->assertCount(2, $this->mock->requests());
        $this->assertSame([], glob($cacheDir . '/*.img') ?: []);
    }

    public function testUnwritableCacheFallsBackToNormalRendering(): void {
        $blocker = $this->cacheDir();
        file_put_contents($blocker, 'not a directory');
        $app = $this->startApp(['IMAGE_CACHE_DIR' => $blocker]);
        $url = $app->url('/proxy.php?asset=asset-1&width=80&height=60');

        $first = Http::get($url);
        $first->assertStatus(200);
        $this->assertSame('image/png', $first->header('content-type'));
        $second = Http::get($url);
        $second->assertStatus(200);
        $this->assertSame($first->body, $second->body);

        $this->assertCount(2, $this->mock->requests());
    }
}
