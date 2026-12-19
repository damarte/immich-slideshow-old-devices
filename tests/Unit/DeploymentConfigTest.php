<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class DeploymentConfigTest extends TestCase {
    public function testDockerfileHealthcheckUsesLivenessEndpoint(): void {
        $dockerfile = (string)file_get_contents(dirname(__DIR__, 2) . '/Dockerfile');

        $this->assertStringContainsString('HEALTHCHECK', $dockerfile);
        $this->assertStringContainsString('/healthz.php', $dockerfile);
        $this->assertStringNotContainsString('/ready.php', $dockerfile);
    }

    public function testEntrypointSupervisesNginxAndPhpFpm(): void {
        $entrypoint = (string)file_get_contents(dirname(__DIR__, 2) . '/entrypoint.sh');

        $this->assertStringContainsString("nginx -g 'daemon off;' &", $entrypoint);
        $this->assertStringContainsString('php-fpm -F &', $entrypoint);
        $this->assertStringContainsString('wait -n', $entrypoint);
        $this->assertStringContainsString('trap ', $entrypoint);
        $this->assertStringContainsString('kill -TERM', $entrypoint);
    }
}
