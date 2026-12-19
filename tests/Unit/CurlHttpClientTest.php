<?php

declare(strict_types=1);

namespace Tests\Unit;

use CurlHttpClient;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CurlHttpClientTest extends TestCase {
    /**
     * @return array<string, array{int, int}>
     */
    public static function invalidTimeouts(): array {
        return [
            'zero connect' => [0, 30],
            'zero total' => [5, 0],
            'negative connect' => [-1, 30],
            'negative total' => [5, -1],
        ];
    }

    #[DataProvider('invalidTimeouts')]
    public function testRejectsNonPositiveTimeouts(int $connectTimeout, int $defaultTimeout): void {
        $this->expectException(InvalidArgumentException::class);
        new CurlHttpClient($connectTimeout, $defaultTimeout);
    }
}
