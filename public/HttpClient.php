<?php

/**
 * Minimal HTTP abstraction so ImmichApi can be tested without network access.
 */
interface HttpClient {
    /**
     * @param array<string, string> $headers
     */
    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        bool $followRedirects = false,
        int $timeout = 0
    ): HttpResponse;
}
