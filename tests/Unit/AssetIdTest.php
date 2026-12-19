<?php

declare(strict_types=1);

namespace Tests\Unit;

use AssetId;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AssetIdTest extends TestCase {
    /**
     * @return array<string, array{string}>
     */
    public static function validAssetIds(): array {
        return [
            'simple test id' => ['asset-1'],
            'uuid' => ['123e4567-e89b-12d3-a456-426614174000'],
            'uppercase uuid' => ['ABCDEF00-0000-0000-0000-000000000000'],
            'underscore and dash' => ['asset_1-A'],
            'max length' => [str_repeat('a', 128)],
        ];
    }

    #[DataProvider('validAssetIds')]
    public function testAcceptsSafeAssetIds(string $id): void {
        $this->assertTrue(AssetId::isValid($id));
        $this->assertSame(rawurlencode($id), AssetId::encode($id));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidAssetIds(): array {
        return [
            'empty' => [''],
            'space' => [' '],
            'path traversal' => ['../api/tags'],
            'slash' => ['asset/other'],
            'query' => ['asset?x=1'],
            'fragment' => ['asset#x'],
            'dot' => ['asset.1'],
            'newline' => ["asset\n"],
            'non ascii' => ['á'],
            'too long' => [str_repeat('a', 129)],
        ];
    }

    #[DataProvider('invalidAssetIds')]
    public function testRejectsUnsafeAssetIds(string $id): void {
        $this->assertFalse(AssetId::isValid($id));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid asset ID');
        AssetId::encode($id);
    }

    public function testUuidValidationRequiresCanonicalUuid(): void {
        $this->assertTrue(AssetId::isUuid('123e4567-e89b-12d3-a456-426614174000'));
        $this->assertTrue(AssetId::isUuid('123E4567-E89B-12D3-A456-426614174000'));
        $this->assertFalse(AssetId::isUuid('asset-1'));
        $this->assertFalse(AssetId::isUuid('------------------------------------'));
        $this->assertFalse(AssetId::isUuid('123e4567-e89b-12d3-a456-42661417400'));
    }
}
