<?php

/**
 * cURL implementation of HttpClient.
 */
class CurlHttpClient implements HttpClient {
    private int $connectTimeout;
    private int $defaultTimeout;

    /**
     * @param int $connectTimeout Connection timeout in seconds
     * @param int $defaultTimeout Total request timeout when caller passes 0
     */
    public function __construct(int $connectTimeout = 5, int $defaultTimeout = 30) {
        if ($connectTimeout < 1 || $defaultTimeout < 1) {
            throw new InvalidArgumentException('HTTP timeouts must be positive');
        }
        $this->connectTimeout = $connectTimeout;
        $this->defaultTimeout = $defaultTimeout;
    }

    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        bool $followRedirects = false,
        int $timeout = 0
    ): HttpResponse {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new HttpTransportException('Could not initialize cURL');
        }

        $responseHeaders = [];
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "$name: $value";
        }

        $totalTimeout = $timeout > 0 ? $timeout : $this->defaultTimeout;
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => $followRedirects,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_CONNECTTIMEOUT => min($this->connectTimeout, $totalTimeout),
            CURLOPT_TIMEOUT => $totalTimeout,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $trimmed = trim($line);
                if ($trimmed !== '' && strpos($trimmed, ':') !== false) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $options);

        $responseBody = curl_exec($ch);
        if ($responseBody === false) {
            throw new HttpTransportException(curl_error($ch));
        }

        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return new HttpResponse($status, $responseHeaders, (string)$responseBody);
    }
}
