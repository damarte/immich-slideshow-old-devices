<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SecurityConfigTest extends TestCase {
    /**
     * @return array<string, array{string}>
     */
    public static function nginxConfigs(): array {
        return [
            'docker image' => ['nginx.conf'],
            'host deploy' => ['deploy/nginx.conf'],
        ];
    }

    #[DataProvider('nginxConfigs')]
    public function testNginxDeniesConfigAndDotfiles(string $relativePath): void {
        $config = (string)file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath);

        $this->assertMatchesRegularExpression('/location\s*=\s*\/config\.json\s*\{[^}]*deny all;/s', $config);
        $this->assertStringContainsString('location ~ /\\.', $config);
        $this->assertMatchesRegularExpression('/location\s*~\s*\/\\\\\.[^}]*deny all;/s', $config);
    }

    #[DataProvider('nginxConfigs')]
    public function testNginxSetsSecurityHeaders(string $relativePath): void {
        $config = (string)file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath);

        $this->assertStringContainsString('add_header X-Content-Type-Options "nosniff" always;', $config);
        $this->assertStringContainsString('add_header X-Frame-Options "SAMEORIGIN" always;', $config);
        $this->assertStringContainsString('add_header Referrer-Policy "strict-origin-when-cross-origin" always;', $config);
    }

    #[DataProvider('nginxConfigs')]
    public function testNginxPassesAuthorizationHeaderToPhp(string $relativePath): void {
        $config = (string)file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath);

        $this->assertStringContainsString('fastcgi_param HTTP_AUTHORIZATION $http_authorization;', $config);
    }
}
