<?php

declare(strict_types=1);

namespace Tests\Support;

use HttpClient;
use RuntimeException;

/**
 * In-memory HttpClient for unit tests. No network access.
 */
final class FakeHttpClient implements HttpClient {
    /** @var array<int, array{method: string, url: string, headers: array<string, string>, body: ?string, followRedirects: bool, timeout: int}> */
    public array $requests = [];

    /** @var array<int, \HttpResponse|\Throwable|callable> */
    private array $responses;

    /**
     * @param array<int, \HttpResponse|\Throwable|callable> $responses
     */
    public function __construct(array $responses = []) {
        $this->responses = array_values($responses);
    }

    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        bool $followRedirects = false,
        int $timeout = 0
    ): \HttpResponse {
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
            'followRedirects' => $followRedirects,
            'timeout' => $timeout,
        ];

        if ($this->responses === []) {
            throw new RuntimeException("Unexpected HTTP request: $method $url");
        }

        $response = array_shift($this->responses);
        if ($response instanceof \Throwable) {
            throw $response;
        }
        if (is_callable($response)) {
            return $response($method, $url, $headers, $body);
        }
        if ($response instanceof \HttpResponse) {
            return $response;
        }

        throw new RuntimeException('Invalid fake response');
    }
}
