<?php

/**
 * Optional HTTP Basic authentication and CSRF helpers for the management UI.
 */
final class ManagementAuth {
    private string $user;
    private string $password;

    public function __construct(string $user, string $password) {
        $this->user = $user;
        $this->password = $password;
    }

    public function isEnabled(): bool {
        return $this->user !== '' || $this->password !== '';
    }

    /**
     * Both variables must be set together; otherwise the UI fails closed.
     */
    public function isMisconfigured(): bool {
        return ($this->user === '') !== ($this->password === '');
    }

    public function verify(?string $user, ?string $password): bool {
        if (!$this->isEnabled() || $this->isMisconfigured() || $user === null || $password === null) {
            return false;
        }

        // Evaluate both checks so a wrong username does not skip password work.
        $userMatches = hash_equals($this->user, $user);
        $passwordMatches = $this->verifyPassword($password);
        return $userMatches && $passwordMatches;
    }

    private function verifyPassword(string $provided): bool {
        // Accept password_hash() output (bcrypt/argon2) or a plain value.
        if (preg_match('/^\$(?:2[abxy]|argon2(?:id|i))\$/', $this->password) === 1) {
            return password_verify($provided, $this->password);
        }
        return hash_equals($this->password, $provided);
    }

    /**
     * Reads Basic credentials from PHP_AUTH_* or the Authorization header
     * (Nginx/PHP-FPM may only provide HTTP_AUTHORIZATION).
     *
     * @param array<string, mixed> $server
     * @return array{0: ?string, 1: ?string}
     */
    public static function credentialsFromServer(array $server): array {
        $user = isset($server['PHP_AUTH_USER']) && is_string($server['PHP_AUTH_USER'])
            ? $server['PHP_AUTH_USER']
            : null;
        $password = isset($server['PHP_AUTH_PW']) && is_string($server['PHP_AUTH_PW'])
            ? $server['PHP_AUTH_PW']
            : null;

        if ($user !== null && $password !== null) {
            return [$user, $password];
        }

        $header = $server['HTTP_AUTHORIZATION'] ?? ($server['REDIRECT_HTTP_AUTHORIZATION'] ?? null);
        if (!is_string($header) || preg_match('/^Basic\s+(.+)$/i', trim($header), $m) !== 1) {
            return [null, null];
        }

        $decoded = base64_decode($m[1], true);
        if ($decoded === false || strpos($decoded, ':') === false) {
            return [null, null];
        }

        [$headerUser, $headerPassword] = explode(':', $decoded, 2);
        return [$headerUser, $headerPassword];
    }

    public static function generateCsrfToken(): string {
        return bin2hex(random_bytes(32));
    }

    public static function verifyCsrfToken(string $expected, mixed $provided): bool {
        return $expected !== '' && is_string($provided) && hash_equals($expected, $provided);
    }
}
