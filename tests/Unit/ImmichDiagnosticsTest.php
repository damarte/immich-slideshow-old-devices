<?php

declare(strict_types=1);

namespace Tests\Unit;

use Configuration;
use HttpResponse;
use HttpTransportException;
use ImmichDiagnostics;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttpClient;

final class ImmichDiagnosticsTest extends TestCase {
    private string $configFile;

    protected function setUp(): void {
        $this->configFile = sys_get_temp_dir() . '/immich-diagnostics-' . bin2hex(random_bytes(6)) . '.json';
    }

    protected function tearDown(): void {
        if (is_file($this->configFile)) {
            unlink($this->configFile);
        }
    }

    /**
     * @param array<string, string> $env
     */
    private function configuration(array $env): Configuration {
        return new Configuration($this->configFile, static fn(string $key) => $env[$key] ?? false);
    }

    public function testAllChecksPassWithExpectedRequests(): void {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], '[{"id":"album-1"}]'),
            new HttpResponse(200, [], '{"assets":{"items":[],"nextPage":null}}'),
            new HttpResponse(200, [], '[{"id":"tag-1"}]'),
        ]);
        $logs = [];
        $diagnostics = new ImmichDiagnostics(
            $this->configuration([
                Configuration::IMMICH_URL => 'http://immich.test/',
                Configuration::IMMICH_API_KEY => 'secret',
            ]),
            $http,
            static function (string $message) use (&$logs): void {
                $logs[] = $message;
            }
        );

        $checks = $diagnostics->run();

        $this->assertSame(['config', 'albums', 'assets', 'tags'], array_column($checks, 'id'));
        $this->assertSame([true, true, true, true], array_column($checks, 'ok'));
        $this->assertSame([], $logs);
        $this->assertCount(3, $http->requests);

        $this->assertSame('GET', $http->requests[0]['method']);
        $this->assertSame('http://immich.test/api/albums', $http->requests[0]['url']);
        $this->assertSame('secret', $http->requests[0]['headers']['x-api-key']);

        $this->assertSame('POST', $http->requests[1]['method']);
        $this->assertSame('http://immich.test/api/search/metadata', $http->requests[1]['url']);
        $this->assertSame(['size' => 1, 'page' => 1], json_decode((string)$http->requests[1]['body'], true));

        $this->assertSame('GET', $http->requests[2]['method']);
        $this->assertSame('http://immich.test/api/tags', $http->requests[2]['url']);
    }

    public function testMissingConfigurationSkipsHttpChecks(): void {
        $http = new FakeHttpClient();
        $diagnostics = new ImmichDiagnostics($this->configuration([]), $http);

        $checks = $diagnostics->run();

        $this->assertCount(1, $checks);
        $this->assertSame('config', $checks[0]['id']);
        $this->assertFalse($checks[0]['ok']);
        $this->assertSame([], $http->requests);
    }

    public function testFailuresAreReportedAndLogged(): void {
        $http = new FakeHttpClient([
            new HttpTransportException('connection refused'),
            new HttpResponse(403, [], '{}'),
            new HttpResponse(200, [], 'not-json'),
        ]);
        $logs = [];
        $diagnostics = new ImmichDiagnostics(
            $this->configuration([
                Configuration::IMMICH_URL => 'http://immich.test',
                Configuration::IMMICH_API_KEY => 'secret',
            ]),
            $http,
            static function (string $message) use (&$logs): void {
                $logs[] = $message;
            }
        );

        $checks = $diagnostics->run();

        $this->assertSame([true, false, false, false], array_column($checks, 'ok'));
        $this->assertCount(3, $logs);
        $this->assertStringContainsString('album.read connection failed', $logs[0]);
        $this->assertStringContainsString('asset.read not permitted (HTTP 403)', $logs[1]);
        $this->assertStringContainsString('tag.read returned invalid JSON', $logs[2]);
    }

    public function testHttpErrorsAndUnexpectedPayloadAreReported(): void {
        $http = new FakeHttpClient([
            new HttpResponse(500, [], '{}'),
            new HttpResponse(200, [], '{}'),
            new HttpResponse(401, [], '{}'),
        ]);
        $logs = [];
        $diagnostics = new ImmichDiagnostics(
            $this->configuration([
                Configuration::IMMICH_URL => 'http://immich.test',
                Configuration::IMMICH_API_KEY => 'secret',
            ]),
            $http,
            static function (string $message) use (&$logs): void {
                $logs[] = $message;
            }
        );

        $checks = $diagnostics->run();

        $this->assertSame([true, false, false, false], array_column($checks, 'ok'));
        $this->assertCount(3, $logs);
        $this->assertStringContainsString('album.read failed (HTTP 500)', $logs[0]);
        $this->assertStringContainsString("asset.read response is missing 'assets'", $logs[1]);
        $this->assertStringContainsString('tag.read not permitted (HTTP 401)', $logs[2]);
    }
}
