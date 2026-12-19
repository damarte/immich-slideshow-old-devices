<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Small wrapper around `php -S` for integration tests.
 */
class ProcessServer {
    protected int $port;
    /** @var resource|null */
    protected $process = null;
    protected string $logFile;

    /**
     * @param callable(int): array<int, string> $commandBuilder
     * @param array<string, string> $env
     */
    public function __construct(callable $commandBuilder, protected string $cwd, array $env = []) {
        $this->port = self::freePort();
        $this->logFile = tempnam(sys_get_temp_dir(), 'immich-test-server-') ?: sys_get_temp_dir() . '/immich-test-server.log';

        $command = $commandBuilder($this->port);
        $childEnv = self::baseEnv($env);
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', $this->logFile, 'a'],
            2 => ['file', $this->logFile, 'a'],
        ];

        $process = proc_open($command, $descriptors, $pipes, $cwd, $childEnv);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start server: ' . implode(' ', $command));
        }
        $this->process = $process;

        self::waitForPort($this->port, $this->logFile, $process);
    }

    public function port(): int {
        return $this->port;
    }

    public function url(string $path = ''): string {
        return "http://127.0.0.1:{$this->port}{$path}";
    }

    public function logs(): string {
        return is_file($this->logFile) ? (string)file_get_contents($this->logFile) : '';
    }

    public function stop(): void {
        if ($this->process === null) {
            return;
        }
        if (proc_get_status($this->process)['running'] ?? false) {
            proc_terminate($this->process);
        }
        proc_close($this->process);
        $this->process = null;
        if (is_file($this->logFile)) {
            @unlink($this->logFile);
        }
    }

    public function __destruct() {
        $this->stop();
    }

    public static function freePort(): int {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            throw new RuntimeException("Could not allocate a free port: $errstr");
        }
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        $pos = strrpos((string)$name, ':');
        return (int)substr((string)$name, $pos + 1);
    }

    /**
     * @param array<string, string> $env
     * @return array<string, string>
     */
    protected static function baseEnv(array $env): array {
        $inherited = getenv();
        if (!is_array($inherited)) {
            $inherited = [];
        }
        $child = [];
        foreach ($inherited as $key => $value) {
            if (is_string($value)) {
                $child[(string)$key] = $value;
            }
        }
        // Do not leak application settings from the host into the test servers.
        foreach ([
            'IMMICH_URL', 'IMMICH_API_KEY', 'ALBUM_ID', 'CAROUSEL_DURATION',
            'RANDOM_ORDER', 'CROP_TO_SCREEN', 'IMAGE_QUALITY', 'IMAGES_ORIENTATION',
            'BACKGROUND_COLOR', 'CSS_BACKGROUND_COLOR', 'STATUS_BAR_STYLE',
            'TRANSITION_SECONDS', 'SHOW_INFO', 'ACTIVE_HOURS', 'MOCK_LOG_FILE',
            'MANAGEMENT_USER', 'MANAGEMENT_PASSWORD',
        ] as $key) {
            unset($child[$key]);
        }
        foreach ($env as $key => $value) {
            $child[$key] = $value;
        }
        return $child;
    }

    /**
     * @param resource $process
     */
    protected static function waitForPort(int $port, string $logFile, $process): void {
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $status = proc_get_status($process);
            if (!($status['running'] ?? false)) {
                $log = is_file($logFile) ? (string)file_get_contents($logFile) : '';
                throw new RuntimeException("Server exited before listening on port $port\n$log");
            }
            $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.05);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            // The PHP built-in server usually listens in 10-20 ms; a 50 ms
            // poll added more delay than the server itself.
            usleep(2_000);
        }
        $log = is_file($logFile) ? (string)file_get_contents($logFile) : '';
        throw new RuntimeException("Server did not start listening on port $port\n$log");
    }
}
