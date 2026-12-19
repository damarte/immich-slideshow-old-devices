<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class HealthTest extends IntegrationTestCase {
    public function testHealthzReturnsOkWithoutContactingImmich(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/healthz.php'));

        $response->assertStatus(200);
        $this->assertSame('ok', $response->body);
        $this->assertStringContainsString('text/plain', (string)$response->header('content-type'));
        $this->assertSame('no-store', $response->header('cache-control'));
        $this->assertSame([], $this->mock->requests());
    }

    public function testReadyReturnsOkWhenImmichResponds(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/ready.php'));

        $response->assertStatus(200);
        $this->assertStringContainsString('application/json', (string)$response->header('content-type'));
        $this->assertSame('no-store', $response->header('cache-control'));
        $this->assertSame(['status' => 'ok'], $response->json());

        $requests = $this->mock->requests();
        $this->assertCount(1, $requests);
        $this->assertSame('/api/albums', $requests[0]['path']);
    }

    public function testReadyReturnsUnavailableWithoutLeakingDetails(): void {
        $app = $this->startApp(['IMMICH_API_KEY' => 'invalid-key']);

        $response = Http::get($app->url('/ready.php'));

        $response->assertStatus(503);
        $this->assertSame('no-store', $response->header('cache-control'));
        $this->assertSame(['status' => 'unavailable'], $response->json());
        $this->assertStringNotContainsString('Invalid API key', $response->body);
    }

    public function testReadyReturnsUnavailableWhenConfigurationIsMissing(): void {
        $app = $this->startApp(['IMMICH_URL' => '', 'IMMICH_API_KEY' => '']);

        $response = Http::get($app->url('/ready.php'));

        $response->assertStatus(503);
        $this->assertSame(['status' => 'unavailable'], $response->json());
        $this->assertSame([], $this->mock->requests());
    }
}
