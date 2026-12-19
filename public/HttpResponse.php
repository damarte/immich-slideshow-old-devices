<?php

/**
 * HTTP response returned by an HttpClient implementation.
 */
class HttpResponse {
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body
    ) {
    }

    public function header(string $name): ?string {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * @return array<mixed>
     */
    public function json(): array {
        $data = json_decode($this->body, true);
        return is_array($data) ? $data : [];
    }
}
