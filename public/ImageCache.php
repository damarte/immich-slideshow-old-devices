<?php

/**
 * Small on-disk cache for images rendered by proxy.php.
 *
 * The cache is opt-in (empty directory disables it) and all failures are
 * treated as cache misses so image delivery never depends on the cache.
 */
class ImageCache {
    public const VERSION = 'v1';
    public const DEFAULT_TTL = 86400;
    public const DEFAULT_MAX_MB = 256;
    public const DEFAULT_MAX_BYTES = self::DEFAULT_MAX_MB * 1024 * 1024;
    private const PRUNE_INTERVAL = 3600;

    private string $directory;
    private int $ttl;
    private int $maxBytes;

    public function __construct(
        string $directory,
        int $ttl = self::DEFAULT_TTL,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ) {
        $directory = trim($directory);
        if ($directory === '') {
            throw new InvalidArgumentException('Image cache directory is required');
        }
        $this->directory = rtrim($directory, '/\\');
        if ($this->directory === '') {
            $this->directory = '/';
        }
        $this->ttl = $ttl > 0 ? $ttl : self::DEFAULT_TTL;
        $this->maxBytes = $maxBytes >= 0 ? $maxBytes : self::DEFAULT_MAX_BYTES;
    }

    public static function fromConfiguration(Configuration $configuration): ?self {
        $directory = trim($configuration->getString(Configuration::IMAGE_CACHE_DIR));
        if ($directory === '') {
            return null;
        }
        $ttl = $configuration->getInt(Configuration::IMAGE_CACHE_TTL, self::DEFAULT_TTL);
        $maxMb = $configuration->getInt(Configuration::IMAGE_CACHE_MAX_MB, self::DEFAULT_MAX_MB);
        if ($maxMb < 0) {
            $maxMb = self::DEFAULT_MAX_MB;
        }
        $maxBytes = $maxMb === 0 ? 0 : $maxMb * 1024 * 1024;
        return new self($directory, $ttl, $maxBytes);
    }

    public static function key(
        string $assetId,
        int $width,
        int $height,
        bool $crop,
        string $background,
        string $imageQuality
    ): string {
        return hash('sha256', implode("\0", [
            self::VERSION,
            $assetId,
            (string)$width,
            (string)$height,
            $crop ? '1' : '0',
            $background,
            $imageQuality,
        ]));
    }

    /**
     * @return array{0: string, 1: string}|null [content type, body]
     */
    public function get(string $key): ?array {
        if (!$this->isValidKey($key)) {
            return null;
        }
        $file = $this->path($key);
        if (!is_file($file)) {
            return null;
        }
        $mtime = @filemtime($file);
        if ($mtime === false) {
            return null;
        }
        if (time() - $mtime > $this->ttl) {
            @unlink($file);
            return null;
        }
        $content = @file_get_contents($file);
        if ($content === false || $content === '') {
            @unlink($file);
            return null;
        }
        $separator = strpos($content, "\n");
        if ($separator === false) {
            @unlink($file);
            return null;
        }
        $contentType = substr($content, 0, $separator);
        $body = substr($content, $separator + 1);
        if (!in_array($contentType, ['image/jpeg', 'image/png'], true) || $body === '') {
            @unlink($file);
            return null;
        }
        return [$contentType, $body];
    }

    public function put(string $key, string $contentType, string $body): void {
        if (!$this->isValidKey($key) || $body === '') {
            return;
        }
        if (!in_array($contentType, ['image/jpeg', 'image/png'], true)) {
            return;
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            return;
        }
        $tmp = @tempnam($this->directory, '.img-');
        if ($tmp === false) {
            return;
        }
        $written = @file_put_contents($tmp, $contentType . "\n" . $body);
        if ($written === false) {
            @unlink($tmp);
            return;
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $this->path($key))) {
            @unlink($tmp);
            return;
        }
        $this->pruneIfDue();
    }

    /**
     * Removes expired entries and enforces the size limit, oldest first.
     */
    public function prune(): void {
        if (!is_dir($this->directory)) {
            return;
        }
        $entries = @scandir($this->directory);
        if ($entries === false) {
            return;
        }
        $files = [];
        $total = 0;
        $now = time();
        foreach ($entries as $name) {
            if (!preg_match('/^[a-f0-9]{64}\.img$/', $name)) {
                continue;
            }
            $path = $this->directory . '/' . $name;
            $mtime = @filemtime($path);
            $size = @filesize($path);
            if ($mtime === false || $size === false) {
                continue;
            }
            if ($now - $mtime > $this->ttl) {
                @unlink($path);
                continue;
            }
            $files[] = ['path' => $path, 'mtime' => $mtime, 'size' => $size];
            $total += $size;
        }
        if ($this->maxBytes === 0 || $total <= $this->maxBytes) {
            return;
        }
        usort($files, static function (array $a, array $b): int {
            return $a['mtime'] <=> $b['mtime'] ?: strcmp($a['path'], $b['path']);
        });
        foreach ($files as $file) {
            if ($total <= $this->maxBytes) {
                break;
            }
            if (@unlink($file['path'])) {
                $total -= $file['size'];
            }
        }
    }

    private function pruneIfDue(): void {
        $marker = $this->directory . '/.last-prune';
        $last = @filemtime($marker);
        if ($last !== false && time() - $last < self::PRUNE_INTERVAL) {
            return;
        }
        @touch($marker);
        $this->prune();
    }

    private function isValidKey(string $key): bool {
        return preg_match('/^[a-f0-9]{64}$/', $key) === 1;
    }

    private function path(string $key): string {
        return rtrim($this->directory, '/') . '/' . $key . '.img';
    }
}
