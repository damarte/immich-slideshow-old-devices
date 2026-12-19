<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Starts the fake Immich API used by unit and integration tests.
 */
class MockImmichServer {
    private ProcessServer $server;
    private string $logFile;

    public function __construct() {
        $this->logFile = tempnam(sys_get_temp_dir(), 'mock-immich-requests-') ?: sys_get_temp_dir() . '/mock-immich-requests.log';
        $router = dirname(__DIR__) . '/fixtures/mock-immich.php';
        $logFile = $this->logFile;

        $this->server = new ProcessServer(
            fn(int $port): array => [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-S', "127.0.0.1:$port", $router],
            dirname(__DIR__, 2),
            ['MOCK_LOG_FILE' => $logFile]
        );
    }

    public function url(string $path = ''): string {
        return $this->server->url($path);
    }

    public function logs(): string {
        return $this->server->logs();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function requests(): array {
        if (!is_file($this->logFile)) {
            return [];
        }
        $requests = [];
        foreach (file($this->logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $requests[] = $decoded;
            }
        }
        return $requests;
    }

    public function clearRequests(): void {
        file_put_contents($this->logFile, '');
    }

    public function stop(): void {
        $this->server->stop();
        if (is_file($this->logFile)) {
            @unlink($this->logFile);
        }
    }

    public function __destruct() {
        $this->stop();
    }
}
