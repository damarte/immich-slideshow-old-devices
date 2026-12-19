<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Serves a copy of public/ with `php -S` and the given environment.
 */
class AppServer {
    private ProcessServer $server;
    private string $workDir;
    private string $docRoot;

    /**
     * @param array<string, string> $env
     * @param array<string, mixed>|null $config Optional config.json content
     */
    public function __construct(array $env, ?array $config = null) {
        $this->workDir = sys_get_temp_dir() . '/immich-slideshow-app-' . bin2hex(random_bytes(6));
        $this->docRoot = $this->workDir . '/public';
        mkdir($this->docRoot, 0777, true);
        self::copyDirectory(dirname(__DIR__, 2) . '/public', $this->docRoot);

        if ($config !== null) {
            file_put_contents(
                $this->docRoot . '/config.json',
                json_encode($config, JSON_PRETTY_PRINT)
            );
        }

        $docRoot = $this->docRoot;
        $this->server = new ProcessServer(
            fn(int $port): array => [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-S', "127.0.0.1:$port", '-t', $docRoot],
            $docRoot,
            $env
        );
    }

    public function url(string $path = ''): string {
        return $this->server->url($path);
    }

    public function docRoot(): string {
        return $this->docRoot;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function readConfig(): ?array {
        $file = $this->docRoot . '/config.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    public function logs(): string {
        return $this->server->logs();
    }

    public function stop(): void {
        $this->server->stop();
        self::removeDirectory($this->workDir);
    }

    public function __destruct() {
        $this->stop();
    }

    private static function copyDirectory(string $source, string $destination): void {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $relativePath = $iterator->getSubPathname();
            // Never inherit a real config.json (e.g. from a local Docker run).
            if ($relativePath === 'config.json') {
                continue;
            }
            $target = $destination . '/' . $relativePath;
            if ($item->isDir()) {
                mkdir($target, 0777, true);
            } else {
                copy($item->getPathname(), $target);
            }
        }
    }

    private static function removeDirectory(string $directory): void {
        if (!is_dir($directory)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($directory);
    }
}
