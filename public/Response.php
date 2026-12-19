<?php

/**
 * Minimal HTTP response used by the application controllers.
 */
class Response {
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body
    ) {
    }

    public static function text(int $status, string $body): self {
        return new self($status, [], $body);
    }

    public function send(): void {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        echo $this->body;
    }
}
