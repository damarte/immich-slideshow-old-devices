<?php

declare(strict_types=1);

namespace Tests\Unit;

use Configuration;
use ImageCache;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ImageCacheTest extends TestCase {
    /** @var string[] */
    private array $paths = [];

    protected function tearDown(): void {
        foreach ($this->paths as $path) {
            $this->remove($path);
        }
        $this->paths = [];
    }

    private function tempPath(): string {
        $path = sys_get_temp_dir() . '/immich-cache-test-' . bin2hex(random_bytes(6));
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

    private function filePath(string $directory, string $key): string {
        return rtrim($directory, '/') . '/' . $key . '.img';
    }

    public function testKeyIsDeterministicHexAndChangesWithEveryParameter(): void {
        $base = ImageCache::key('asset-1', 800, 600, true, '#000000', 'preview');

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $base);
        $this->assertSame($base, ImageCache::key('asset-1', 800, 600, true, '#000000', 'preview'));
        $this->assertNotSame($base, ImageCache::key('asset-2', 800, 600, true, '#000000', 'preview'));
        $this->assertNotSame($base, ImageCache::key('asset-1', 640, 600, true, '#000000', 'preview'));
        $this->assertNotSame($base, ImageCache::key('asset-1', 800, 480, true, '#000000', 'preview'));
        $this->assertNotSame($base, ImageCache::key('asset-1', 800, 600, false, '#000000', 'preview'));
        $this->assertNotSame($base, ImageCache::key('asset-1', 800, 600, true, '#ffffff', 'preview'));
        $this->assertNotSame($base, ImageCache::key('asset-1', 800, 600, true, '#000000', 'fullsize'));
    }

    public function testPutThenGetReturnsContentTypeAndBody(): void {
        $directory = $this->tempPath();
        $cache = new ImageCache($directory);
        $key = ImageCache::key('asset-1', 80, 60, true, '#000000', 'preview');

        $this->assertNull($cache->get($key));

        $cache->put($key, 'image/png', "PNG\0data");
        $this->assertSame(['image/png', "PNG\0data"], $cache->get($key));
        $this->assertFileExists($this->filePath($directory, $key));

        $cache->put($key, 'image/jpeg', 'JPEG-data');
        $this->assertSame(['image/jpeg', 'JPEG-data'], $cache->get($key));
    }

    public function testExpiredEntryIsRemoved(): void {
        $directory = $this->tempPath();
        $cache = new ImageCache($directory, 60);
        $key = ImageCache::key('asset-1', 80, 60, true, '#000000', 'preview');
        $cache->put($key, 'image/png', 'data');

        $file = $this->filePath($directory, $key);
        touch($file, time() - 120);

        $this->assertNull($cache->get($key));
        $this->assertFileDoesNotExist($file);
    }

    public function testCorruptEntryIsRemoved(): void {
        $directory = $this->tempPath();
        mkdir($directory, 0700, true);
        $cache = new ImageCache($directory);
        $key = ImageCache::key('asset-1', 80, 60, true, '#000000', 'preview');
        $file = $this->filePath($directory, $key);
        file_put_contents($file, 'no separator');

        $this->assertNull($cache->get($key));
        $this->assertFileDoesNotExist($file);

        file_put_contents($file, "text/html\n<html></html>");
        $this->assertNull($cache->get($key));
        $this->assertFileDoesNotExist($file);
    }

    public function testPruneRemovesExpiredAndOldestEntriesOverTheLimit(): void {
        $directory = $this->tempPath();
        $cache = new ImageCache($directory, 3600, 0);
        $keys = [];
        foreach ([70, 60, 50, 40] as $index) {
            $key = ImageCache::key('asset-' . $index, 80, 60, true, '#000000', 'preview');
            $keys[$index] = $key;
            $cache->put($key, 'image/png', str_repeat('x', 100));
        }
        $oldest = $this->filePath($directory, $keys[70]);
        $middle = $this->filePath($directory, $keys[60]);
        $newest = $this->filePath($directory, $keys[50]);
        $expired = $this->filePath($directory, $keys[40]);
        touch($oldest, time() - 300);
        touch($middle, time() - 200);
        touch($newest, time() - 100);
        touch($expired, time() - 4000);
        $entrySize = (int)filesize($newest);

        $limited = new ImageCache($directory, 3600, $entrySize * 2);
        $limited->prune();

        $this->assertFileDoesNotExist($oldest);
        $this->assertFileDoesNotExist($expired);
        $this->assertFileExists($middle);
        $this->assertFileExists($newest);
    }

    public function testZeroMaxBytesMeansNoSizeLimit(): void {
        $directory = $this->tempPath();
        $cache = new ImageCache($directory, 3600, 0);
        foreach (['asset-1', 'asset-2', 'asset-3'] as $id) {
            $key = ImageCache::key($id, 80, 60, true, '#000000', 'preview');
            $cache->put($key, 'image/png', str_repeat('x', 100));
        }

        $cache->prune();

        $this->assertCount(3, glob($directory . '/*.img') ?: []);
    }

    public function testInvalidKeysAndContentTypesAreRejected(): void {
        $directory = $this->tempPath();
        $cache = new ImageCache($directory);
        $key = ImageCache::key('asset-1', 80, 60, true, '#000000', 'preview');

        $this->assertNull($cache->get('../../etc/passwd'));
        $cache->put('../../etc/passwd', 'image/png', 'data');
        $cache->put($key, 'text/html', '<html></html>');

        $this->assertNull($cache->get($key));
        $this->assertDirectoryDoesNotExist($directory);
    }

    public function testUnwritableDirectoryFailsSilently(): void {
        $blocker = $this->tempPath();
        file_put_contents($blocker, 'not a directory');
        $cache = new ImageCache($blocker);
        $key = ImageCache::key('asset-1', 80, 60, true, '#000000', 'preview');

        $this->assertNull($cache->get($key));
        $cache->put($key, 'image/png', 'data');
        $cache->prune();

        $this->assertSame('not a directory', file_get_contents($blocker));
    }

    public function testEmptyDirectoryIsRejected(): void {
        $this->expectException(InvalidArgumentException::class);
        new ImageCache('');
    }

    public function testFromConfigurationCanBeDisabledOrEnabled(): void {
        $disabled = new Configuration('/nonexistent-config', static fn(string $key): false => false);
        $this->assertNull(ImageCache::fromConfiguration($disabled));

        $values = [
            Configuration::IMAGE_CACHE_DIR => $this->tempPath(),
            Configuration::IMAGE_CACHE_TTL => '120',
            Configuration::IMAGE_CACHE_MAX_MB => '10',
        ];
        $enabled = new Configuration(
            '/nonexistent-config',
            static fn(string $key): string|false => $values[$key] ?? false
        );
        $this->assertInstanceOf(ImageCache::class, ImageCache::fromConfiguration($enabled));
    }
}
