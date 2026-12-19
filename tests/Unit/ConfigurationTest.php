<?php

declare(strict_types=1);

namespace Tests\Unit;

use Configuration;
use PHPUnit\Framework\TestCase;

final class ConfigurationTest extends TestCase {
    private string $configFile;
    /** @var array<string, string|false> */
    private array $originalEnv = [];

    protected function setUp(): void {
        $this->configFile = sys_get_temp_dir() . '/immich-config-' . bin2hex(random_bytes(6)) . '.json';
        $this->setEnv(Configuration::IMMICH_URL, null);
        $this->setEnv(Configuration::IMMICH_API_KEY, null);
        $this->setEnv(Configuration::BACKGROUND_COLOR, null);
        $this->setEnv('CSS_BACKGROUND_COLOR', null);
    }

    protected function tearDown(): void {
        if (is_file($this->configFile)) {
            unlink($this->configFile);
        }
        foreach ($this->originalEnv as $key => $value) {
            if ($value === false) {
                putenv($key);
            } else {
                putenv("$key=$value");
            }
        }
    }

    private function setEnv(string $key, ?string $value): void {
        if (!array_key_exists($key, $this->originalEnv)) {
            $this->originalEnv[$key] = getenv($key);
        }
        putenv($value === null ? $key : "$key=$value");
    }

    public function testFileValueTakesPrecedenceOverEnvironment(): void {
        file_put_contents($this->configFile, json_encode([
            Configuration::IMMICH_URL => 'http://from-file',
        ]));
        $this->setEnv(Configuration::IMMICH_URL, 'http://from-env');

        $config = new Configuration($this->configFile);
        $this->assertSame('http://from-file', $config->get(Configuration::IMMICH_URL));
    }

    public function testFallsBackToEnvironmentWhenNotInFile(): void {
        file_put_contents($this->configFile, json_encode([
            Configuration::IMMICH_URL => 'http://from-file',
        ]));
        $this->setEnv(Configuration::IMMICH_API_KEY, 'secret-key');

        $config = new Configuration($this->configFile);
        $this->assertSame('secret-key', $config->get(Configuration::IMMICH_API_KEY));
    }

    public function testMissingValuesReturnNull(): void {
        $config = new Configuration($this->configFile);
        $this->assertNull($config->get(Configuration::IMMICH_URL));
        $this->assertNull($config->get('UNKNOWN_KEY'));
    }

    public function testMissingConfigFileIsIgnored(): void {
        $config = new Configuration($this->configFile . '.missing');
        $this->setEnv(Configuration::IMMICH_URL, 'http://env');
        $this->assertSame('http://env', $config->get(Configuration::IMMICH_URL));
    }

    public function testInvalidJsonConfigFileFallsBackToEnvironment(): void {
        file_put_contents($this->configFile, '{invalid json');
        $this->setEnv(Configuration::IMMICH_URL, 'http://env');

        $config = new Configuration($this->configFile);
        $this->assertSame('http://env', $config->get(Configuration::IMMICH_URL));
    }

    public function testCssBackgroundColorAliasIsUsedWhenMainVariableIsUnset(): void {
        $this->setEnv('CSS_BACKGROUND_COLOR', 'navy');

        $config = new Configuration($this->configFile);
        $this->assertSame('navy', $config->get(Configuration::BACKGROUND_COLOR));
    }

    public function testMainBackgroundColorTakesPrecedenceOverAlias(): void {
        $this->setEnv(Configuration::BACKGROUND_COLOR, 'red');
        $this->setEnv('CSS_BACKGROUND_COLOR', 'navy');

        $config = new Configuration($this->configFile);
        $this->assertSame('red', $config->get(Configuration::BACKGROUND_COLOR));
    }

    public function testFileBackgroundColorTakesPrecedenceOverAlias(): void {
        file_put_contents($this->configFile, json_encode([
            Configuration::BACKGROUND_COLOR => 'black',
        ]));
        $this->setEnv(Configuration::BACKGROUND_COLOR, 'red');
        $this->setEnv('CSS_BACKGROUND_COLOR', 'navy');

        $config = new Configuration($this->configFile);
        $this->assertSame('black', $config->get(Configuration::BACKGROUND_COLOR));
    }

    public function testSaveWritesJsonToGivenPath(): void {
        $values = [
            Configuration::ALBUM_ID => 'album-1,album-2',
            Configuration::CAROUSEL_DURATION => 8,
            Configuration::SHOW_INFO => 'true',
        ];

        Configuration::save($values, $this->configFile);

        $this->assertFileExists($this->configFile);
        $decoded = json_decode((string)file_get_contents($this->configFile), true);
        $this->assertSame($values, $decoded);
        $this->assertSame('album-1,album-2', (new Configuration($this->configFile))->get(Configuration::ALBUM_ID));
        $this->assertSame(8, (new Configuration($this->configFile))->get(Configuration::CAROUSEL_DURATION));
    }

    public function testSaveWritesOwnerOnlyPermissionsAndLeavesNoTempFiles(): void {
        $directory = sys_get_temp_dir() . '/immich-config-dir-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $file = $directory . '/config.json';

        try {
            Configuration::save([Configuration::ALBUM_ID => 'album-1'], $file);

            $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4));
            $this->assertSame(['config.json'], array_values(array_diff(scandir($directory) ?: [], ['.', '..'])));
        } finally {
            @unlink($file);
            @rmdir($directory);
        }
    }

    public function testSaveFailsWhenDirectoryDoesNotExist(): void {
        $file = sys_get_temp_dir() . '/immich-config-missing-' . bin2hex(random_bytes(6)) . '/config.json';

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Unable to write configuration file');
        Configuration::save([Configuration::ALBUM_ID => 'album-1'], $file);
    }

    public function testDeleteRemovesConfigFileAndIsIdempotent(): void {
        file_put_contents($this->configFile, '{}');

        Configuration::delete($this->configFile);
        $this->assertFileDoesNotExist($this->configFile);

        Configuration::delete($this->configFile);
        $this->assertFileDoesNotExist($this->configFile);
    }

    public function testDeleteFailsForADirectory(): void {
        mkdir($this->configFile);

        try {
            $this->expectException(\Exception::class);
            $this->expectExceptionMessage('Unable to remove configuration file');
            Configuration::delete($this->configFile);
        } finally {
            rmdir($this->configFile);
        }
    }

    public function testEnvironmentProviderCanBeInjected(): void {
        $env = [
            Configuration::IMMICH_URL => 'http://injected',
            'CSS_BACKGROUND_COLOR' => 'navy',
        ];
        $config = new Configuration($this->configFile, static fn(string $key) => $env[$key] ?? false);

        $this->assertSame('http://injected', $config->get(Configuration::IMMICH_URL));
        $this->assertSame('navy', $config->get(Configuration::BACKGROUND_COLOR));
        $this->assertNull($config->get(Configuration::IMMICH_API_KEY));
    }

    public function testFileValuesTakePrecedenceOverInjectedEnvironment(): void {
        file_put_contents($this->configFile, json_encode([
            Configuration::IMMICH_URL => 'http://file',
        ]));
        $config = new Configuration(
            $this->configFile,
            static fn(string $key) => $key === Configuration::IMMICH_URL ? 'http://env' : false
        );

        $this->assertSame('http://file', $config->get(Configuration::IMMICH_URL));
    }

    public function testTypedGettersApplyDefaultsAndCasting(): void {
        $env = [
            'STRING' => 'hello',
            'INT' => '42',
            'FLOAT_TEXT' => 'not-a-number',
            'BOOL_TRUE' => 'true',
            'BOOL_ONE' => '1',
            'BOOL_FALSE' => 'false',
        ];
        $config = new Configuration($this->configFile, static fn(string $key) => $env[$key] ?? false);

        $this->assertSame('hello', $config->getString('STRING'));
        $this->assertSame('fallback', $config->getString('MISSING', 'fallback'));
        $this->assertSame(42, $config->getInt('INT', 7));
        $this->assertSame(7, $config->getInt('FLOAT_TEXT', 7));
        $this->assertSame(7, $config->getInt('MISSING', 7));
        $this->assertTrue($config->getBool('BOOL_TRUE'));
        $this->assertTrue($config->getBool('BOOL_ONE'));
        $this->assertFalse($config->getBool('BOOL_FALSE', true));
        $this->assertSame(true, $config->getBool('MISSING', true));
    }
}
