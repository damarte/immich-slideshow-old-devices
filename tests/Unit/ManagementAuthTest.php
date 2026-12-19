<?php

declare(strict_types=1);

namespace Tests\Unit;

use ManagementAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ManagementAuthTest extends TestCase {
    public function testDisabledWhenNeitherVariableIsSet(): void {
        $auth = new ManagementAuth('', '');

        $this->assertFalse($auth->isEnabled());
        $this->assertFalse($auth->isMisconfigured());
        $this->assertFalse($auth->verify('admin', 'secret'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function misconfiguredCredentials(): array {
        return [
            'only user' => ['admin', ''],
            'only password' => ['', 'secret'],
        ];
    }

    #[DataProvider('misconfiguredCredentials')]
    public function testMisconfiguredWhenOnlyOneVariableIsSet(string $user, string $password): void {
        $auth = new ManagementAuth($user, $password);

        $this->assertTrue($auth->isEnabled());
        $this->assertTrue($auth->isMisconfigured());
        $this->assertFalse($auth->verify($user, $password));
    }

    public function testVerifiesPlainPassword(): void {
        $auth = new ManagementAuth('admin', 's3cret');

        $this->assertTrue($auth->verify('admin', 's3cret'));
        $this->assertFalse($auth->verify('other', 's3cret'));
        $this->assertFalse($auth->verify('admin', 'wrong'));
        $this->assertFalse($auth->verify(null, 's3cret'));
    }

    public function testVerifiesPasswordHash(): void {
        $hash = password_hash('s3cret', PASSWORD_BCRYPT, ['cost' => 4]);
        $this->assertIsString($hash);
        $auth = new ManagementAuth('admin', $hash);

        $this->assertTrue($auth->verify('admin', 's3cret'));
        $this->assertFalse($auth->verify('admin', 'wrong'));
        $this->assertFalse($auth->verify('other', 's3cret'));
    }

    public function testCredentialsFromPhpAuthVariables(): void {
        $this->assertSame(
            ['admin', 'secret'],
            ManagementAuth::credentialsFromServer(['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'secret'])
        );
    }

    public function testCredentialsFromAuthorizationHeader(): void {
        $header = 'Basic ' . base64_encode('admin:sec:ret');

        $this->assertSame(
            ['admin', 'sec:ret'],
            ManagementAuth::credentialsFromServer(['HTTP_AUTHORIZATION' => $header])
        );
        $this->assertSame(
            ['admin', 'secret'],
            ManagementAuth::credentialsFromServer(['REDIRECT_HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('admin:secret')])
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidAuthHeaders(): array {
        return [
            'missing' => [[]],
            'bearer' => [['HTTP_AUTHORIZATION' => 'Bearer token']],
            'invalid base64' => [['HTTP_AUTHORIZATION' => 'Basic !!!']],
            'missing colon' => [['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('admin')]],
        ];
    }

    /**
     * @param array<string, mixed> $server
     */
    #[DataProvider('invalidAuthHeaders')]
    public function testInvalidAuthorizationHeadersYieldNoCredentials(array $server): void {
        $this->assertSame([null, null], ManagementAuth::credentialsFromServer($server));
    }

    public function testCsrfTokenGenerationAndVerification(): void {
        $token = ManagementAuth::generateCsrfToken();
        $other = ManagementAuth::generateCsrfToken();

        $this->assertSame(64, strlen($token));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertNotSame($token, $other);
        $this->assertTrue(ManagementAuth::verifyCsrfToken($token, $token));
        $this->assertFalse(ManagementAuth::verifyCsrfToken($token, $other));
        $this->assertFalse(ManagementAuth::verifyCsrfToken($token, null));
        $this->assertFalse(ManagementAuth::verifyCsrfToken($token, [$token]));
        $this->assertFalse(ManagementAuth::verifyCsrfToken('', ''));
    }
}
