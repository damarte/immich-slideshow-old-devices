<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class HttpResponse {
    /**
     * @param array<string, string> $headers Lowercased header names
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body
    ) {
    }

    public function header(string $name): ?string {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Returns the "name=value" cookie pair from the Set-Cookie header, ready
     * to be sent back as a Cookie request header.
     */
    public function cookie(): ?string {
        $setCookie = $this->header('set-cookie');
        if ($setCookie === null || $setCookie === '') {
            return null;
        }
        return trim(explode(';', $setCookie, 2)[0]);
    }

    /**
     * @return array<mixed>
     */
    public function json(): array {
        $data = json_decode($this->body, true);
        return is_array($data) ? $data : [];
    }

    public function assertStatus(int $expected): void {
        if ($this->status !== $expected) {
            throw new RuntimeException("Expected HTTP $expected, got {$this->status}. Body: " . substr($this->body, 0, 500));
        }
    }
}
