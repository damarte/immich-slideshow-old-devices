<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class Http {
    /**
     * @param array<int, string> $headers Raw "Name: value" request headers
     */
    public static function get(string $url, array $headers = []): HttpResponse {
        return self::request('GET', $url, null, $headers);
    }

    /**
     * @param array<string, mixed> $fields Form fields
     * @param array<int, string> $headers Raw "Name: value" request headers
     */
    public static function post(string $url, array $fields, array $headers = []): HttpResponse {
        $pairs = [];
        foreach ($fields as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $item) {
                    $pairs[] = rawurlencode($key . '[]') . '=' . rawurlencode((string)$item);
                }
            } else {
                $pairs[] = rawurlencode($key) . '=' . rawurlencode((string)$value);
            }
        }
        return self::request('POST', $url, implode('&', $pairs), $headers);
    }

    /**
     * @param array<int, string> $requestHeaders Raw "Name: value" request headers
     */
    public static function request(
        string $method,
        string $url,
        ?string $body = null,
        array $requestHeaders = []
    ): HttpResponse {
        $responseHeaders = [];
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Could not initialize cURL');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $trimmed = trim($line);
                if ($trimmed !== '' && strpos($trimmed, ':') !== false) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            $hasContentType = false;
            foreach ($requestHeaders as $header) {
                if (stripos($header, 'Content-Type:') === 0) {
                    $hasContentType = true;
                }
            }
            if (!$hasContentType) {
                $requestHeaders[] = 'Content-Type: application/x-www-form-urlencoded';
            }
        }
        if ($requestHeaders !== []) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $requestHeaders);
        }
        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            throw new RuntimeException("HTTP request to $url failed: $error");
        }
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return new HttpResponse($status, $responseHeaders, (string)$response);
    }
}
