<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\AppServer;
use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class ManagementTest extends IntegrationTestCase {
    public function testPageListsAlbumsFavoritesAndCurrentSelection(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1,since:2024-01-01']);

        $response = Http::get($app->url('/management.php'));

        $response->assertStatus(200);
        $this->assertStringContainsString('no-store', (string)$response->header('cache-control'));
        $this->assertStringContainsString('Family', $response->body);
        $this->assertStringContainsString('Trips', $response->body);
        $this->assertStringContainsString('⭐ Favorites', $response->body);
        $this->assertMatchesRegularExpression('/id="album-1"[^>]*checked/', $response->body);
        $this->assertDoesNotMatchRegularExpression('/id="album-2"[^>]*checked/', $response->body);
        $this->assertStringContainsString('value="since:2024-01-01"', $response->body);
        $this->assertStringContainsString('thumbnail.php?asset=asset-fav', $response->body);

        $favoriteThumbRequests = array_values(array_filter(
            $this->metadataRequests(),
            fn(array $request): bool => (json_decode($request['body'], true)['isFavorite'] ?? false) === true
        ));
        $this->assertCount(1, $favoriteThumbRequests);
    }

    public function testPageDisplaysUnifiedDefaults(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/management.php'));

        $response->assertStatus(200);
        $this->assertStringContainsString('name="duration" id="duration" value="5"', $response->body);
        $this->assertMatchesRegularExpression('/<select name="random" id="random">.*?<option value="false"[^>]*selected/s', $response->body);
        $this->assertMatchesRegularExpression('/<select name="crop" id="crop">.*?<option value="true"[^>]*selected/s', $response->body);
        $this->assertMatchesRegularExpression('/<select name="orientation" id="orientation">.*?<option value="all"[^>]*selected/s', $response->body);
        $this->assertMatchesRegularExpression('/<select name="status_bar_style" id="status_bar_style">.*?<option value="black-translucent"[^>]*selected/s', $response->body);
        $this->assertStringContainsString('colorNameToHex("#000000")', $response->body);
    }

    public function testPageShowsErrorWhenImmichFails(): void {
        $app = $this->startApp(['IMMICH_API_KEY' => 'invalid-key']);

        $response = Http::get($app->url('/management.php'));

        $response->assertStatus(200);
        $this->assertStringContainsString('Error: Unable to fetch albums', $response->body);
        $this->assertStringNotContainsString('Invalid API key', $response->body);
    }

    public function testPostUpdateSavesNormalizedConfiguration(): void {
        $app = $this->startApp();
        [$token, $cookie] = $this->csrfFromPage($app);

        $response = Http::post($app->url('/management.php'), [
            'csrf_token' => $token,
            'action' => 'update',
            'album_ids' => ['album-1', 'favorites'],
            'extra_sources' => 'tag:Family, since:2024-01-01',
            'duration' => '8',
            'random' => 'false',
            'crop' => 'false',
            'orientation' => 'portrait',
            'background_color' => '#112233',
            'status_bar_style' => 'black',
            'transition' => '2,5',
            'show_info' => 'true',
            'schedule' => 'on',
            'active_from' => '07:00',
            'active_to' => '23:00',
        ], ['Cookie: ' . $cookie]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Settings saved', $response->body);
        $this->assertStringContainsString('no-store', (string)$response->header('cache-control'));
        $this->assertSame([
            'ALBUM_ID' => 'album-1,favorites,tag:Family,since:2024-01-01',
            'CAROUSEL_DURATION' => 8,
            'RANDOM_ORDER' => 'false',
            'CROP_TO_SCREEN' => 'false',
            'IMAGES_ORIENTATION' => 'portrait',
            'BACKGROUND_COLOR' => '#112233',
            'STATUS_BAR_STYLE' => 'black',
            'TRANSITION_SECONDS' => '2.5',
            'SHOW_INFO' => 'true',
            'ACTIVE_HOURS' => '07:00-23:00',
        ], $app->readConfig());
    }

    public function testPostUpdateRequiresValidCsrfToken(): void {
        $app = $this->startApp();
        [$token, $cookie] = $this->csrfFromPage($app);
        $fields = [
            'action' => 'update',
            'album_ids' => ['album-1'],
            'duration' => '8',
        ];

        $missing = Http::post($app->url('/management.php'), $fields, ['Cookie: ' . $cookie]);
        $missing->assertStatus(403);
        $this->assertStringContainsString('Invalid or missing CSRF token', $missing->body);
        $this->assertNull($app->readConfig());

        $wrong = Http::post(
            $app->url('/management.php'),
            $fields + ['csrf_token' => str_repeat('0', strlen($token))],
            ['Cookie: ' . $cookie]
        );
        $wrong->assertStatus(403);
        $this->assertNull($app->readConfig());
    }

    public function testManagementPageIsProtectedByOptionalBasicAuth(): void {
        $app = $this->startApp([
            'MANAGEMENT_USER' => 'admin',
            'MANAGEMENT_PASSWORD' => 'secret',
        ]);

        $unauthorized = Http::get($app->url('/management.php'));
        $unauthorized->assertStatus(401);
        $this->assertStringContainsString('Basic realm=', (string)$unauthorized->header('www-authenticate'));
        $this->assertSame('no-store', $unauthorized->header('cache-control'));
        $this->assertStringNotContainsString('Select albums', $unauthorized->body);

        $wrong = Http::get($app->url('/management.php'), ['Authorization: Basic ' . base64_encode('admin:wrong')]);
        $wrong->assertStatus(401);

        $authorized = Http::get($app->url('/management.php'), ['Authorization: Basic ' . base64_encode('admin:secret')]);
        $authorized->assertStatus(200);
        $this->assertStringContainsString('Select albums', $authorized->body);
    }

    public function testMisconfiguredManagementAuthFailsClosed(): void {
        $app = $this->startApp([
            'MANAGEMENT_USER' => 'admin',
            'MANAGEMENT_PASSWORD' => '',
        ]);

        $response = Http::get($app->url('/management.php'));

        $response->assertStatus(503);
        $this->assertStringContainsString('authentication is misconfigured', $response->body);
        $this->assertStringNotContainsString('Select albums', $response->body);
    }

    /**
     * @return array{0: string, 1: string} CSRF token and session cookie
     */
    private function csrfFromPage(AppServer $app): array {
        $response = Http::get($app->url('/management.php'));
        $response->assertStatus(200);
        $this->assertSame(1, preg_match('/name="csrf_token" value="([0-9a-f]{64})"/', $response->body, $m));
        $cookie = $response->cookie();
        $this->assertNotNull($cookie);
        $this->assertStringStartsWith('immich_slideshow_management=', $cookie);

        return [$m[1], $cookie];
    }
}
