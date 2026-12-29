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
        $this->assertMatchesRegularExpression('/<select name="image_quality" id="image_quality">.*?<option value="preview"[^>]*selected/s', $response->body);
        $this->assertMatchesRegularExpression('/<select name="status_bar_style" id="status_bar_style">.*?<option value="black-translucent"[^>]*selected/s', $response->body);
        $this->assertMatchesRegularExpression('/<select name="show_clock" id="show_clock">.*?<option value="false"[^>]*selected/s', $response->body);
        $this->assertMatchesRegularExpression('/<select name="restrict_to_enabled" id="restrict_to_enabled">.*?<option value="false"[^>]*selected/s', $response->body);
        $this->assertStringContainsString('colorNameToHex("#000000")', $response->body);
    }

    public function testPageShowsWarningBannerWhenAuthIsDisabled(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/management.php'));

        $response->assertStatus(200);
        $this->assertStringContainsString('id="auth-warning"', $response->body);
        $this->assertStringContainsString('alert-warning', $response->body);
        $this->assertStringContainsString('Management authentication is disabled', $response->body);
        $this->assertStringContainsString('MANAGEMENT_USER and MANAGEMENT_PASSWORD', $response->body);
    }

    public function testColorHelperHasSafeFallback(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/management.php'));

        $response->assertStatus(200);
        $this->assertStringContainsString('if (!match || match.length < 3)', $response->body);
        $this->assertStringContainsString("return '#000000';", $response->body);
        $this->assertStringNotContainsString('style.match(/\\d+/g).map(Number)', $response->body);
    }

    public function testPageHasAlbumToolsDiagnosticsAndSlideshowLink(): void {
        $app = $this->startApp();

        $response = Http::get($app->url('/management.php'));

        $response->assertStatus(200);
        $this->assertStringContainsString('id="album-filter"', $response->body);
        $this->assertStringContainsString('id="select-visible"', $response->body);
        $this->assertStringContainsString('id="clear-visible"', $response->body);
        $this->assertStringContainsString('id="selection-count"', $response->body);
        $this->assertStringContainsString('id="selection-error"', $response->body);
        $this->assertStringContainsString('class="album-option"', $response->body);
        $this->assertStringContainsString('href="./"', $response->body);
        $this->assertStringContainsString('value="reset"', $response->body);
        $this->assertStringContainsString('value="diagnostics"', $response->body);
        $this->assertStringNotContainsString('alert("Please select', $response->body);
    }

    public function testPageShowsErrorWhenImmichFails(): void {
        $app = $this->startApp(['IMMICH_API_KEY' => 'invalid-key']);

        $response = Http::get($app->url('/management.php'));

        $response->assertStatus(200);
        $this->assertStringContainsString('Error: Unable to fetch albums', $response->body);
        $this->assertStringNotContainsString('Invalid API key', $response->body);
    }

    public function testPostUpdateRedirectsAndSavesNormalizedConfiguration(): void {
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
            'image_quality' => 'fullsize',
            'background_color' => '#112233',
            'status_bar_style' => 'black',
            'transition' => '2,5',
            'show_info' => 'true',
            'show_clock' => 'true',
            'show_controls' => 'true',
            'restrict_to_enabled' => 'true',
            'schedule' => 'on',
            'active_from' => '07:00',
            'active_to' => '23:00',
        ], ['Cookie: ' . $cookie]);

        $response->assertStatus(303);
        $this->assertStringContainsString('management.php', (string)$response->header('location'));
        $this->assertStringContainsString('no-store', (string)$response->header('cache-control'));

        $page = Http::get($app->url('/management.php'), ['Cookie: ' . $cookie]);
        $page->assertStatus(200);
        $this->assertStringContainsString('Settings saved', $page->body);
        $this->assertStringContainsString('alert-success', $page->body);

        $this->assertSame([
            'ALBUM_ID' => 'album-1,favorites,tag:Family,since:2024-01-01',
            'CAROUSEL_DURATION' => 8,
            'RANDOM_ORDER' => 'false',
            'CROP_TO_SCREEN' => 'false',
            'IMAGES_ORIENTATION' => 'portrait',
            'IMAGE_QUALITY' => 'fullsize',
            'BACKGROUND_COLOR' => '#112233',
            'STATUS_BAR_STYLE' => 'black',
            'TRANSITION_SECONDS' => '2.5',
            'SHOW_INFO' => 'true',
            'SHOW_CLOCK' => 'true',
            'SHOW_CONTROLS' => 'true',
            'ACTIVE_HOURS' => '07:00-23:00',
            'RESTRICT_TO_ENABLED' => 'true',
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

    public function testResetRemovesSavedConfigurationAndUsesEnvironment(): void {
        $app = $this->startApp(
            ['ALBUM_ID' => 'album-1'],
            ['ALBUM_ID' => 'favorites', 'CAROUSEL_DURATION' => 9]
        );
        [$token, $cookie] = $this->csrfFromPage($app);
        $this->assertSame('favorites', $app->readConfig()['ALBUM_ID'] ?? null);

        $response = Http::post(
            $app->url('/management.php'),
            ['csrf_token' => $token, 'action' => 'reset'],
            ['Cookie: ' . $cookie]
        );

        $response->assertStatus(303);
        $this->assertStringContainsString('management.php', (string)$response->header('location'));

        $page = Http::get($app->url('/management.php'), ['Cookie: ' . $cookie]);
        $page->assertStatus(200);
        $this->assertStringContainsString('Saved settings removed; using environment configuration', $page->body);
        $this->assertNull($app->readConfig());
        $this->assertMatchesRegularExpression('/id="album-1"[^>]*checked/', $page->body);
        $this->assertStringContainsString('name="duration" id="duration" value="5"', $page->body);
    }

    public function testResetRequiresValidCsrfToken(): void {
        $app = $this->startApp([], ['ALBUM_ID' => 'album-1']);
        [$token, $cookie] = $this->csrfFromPage($app);

        $response = Http::post(
            $app->url('/management.php'),
            ['action' => 'reset'],
            ['Cookie: ' . $cookie]
        );

        $response->assertStatus(403);
        $this->assertStringContainsString('Invalid or missing CSRF token', $response->body);
        $this->assertSame('album-1', $app->readConfig()['ALBUM_ID'] ?? null);
    }

    public function testDiagnosticsReportsAllChecksOk(): void {
        $app = $this->startApp();
        [$token, $cookie] = $this->csrfFromPage($app);

        $response = Http::post(
            $app->url('/management.php'),
            ['csrf_token' => $token, 'action' => 'diagnostics'],
            ['Cookie: ' . $cookie]
        );

        $response->assertStatus(200);
        $this->assertStringContainsString('id="diagnostics"', $response->body);
        $this->assertStringContainsString('Immich reachable and album.read permission', $response->body);
        $this->assertStringContainsString('Search assets (asset.read permission)', $response->body);
        $this->assertStringContainsString('List tags (tag.read permission)', $response->body);
        $this->assertStringContainsString('diag-ok', $response->body);
        $this->assertStringNotContainsString('diag-error', $response->body);

        $paths = array_column($this->mock->requests(), 'path');
        $this->assertContains('/api/albums', $paths);
        $this->assertContains('/api/search/metadata', $paths);
        $this->assertContains('/api/tags', $paths);
    }

    public function testDiagnosticsRequiresValidCsrfToken(): void {
        $app = $this->startApp();
        [, $cookie] = $this->csrfFromPage($app);

        $response = Http::post(
            $app->url('/management.php'),
            ['action' => 'diagnostics'],
            ['Cookie: ' . $cookie]
        );

        $response->assertStatus(403);
        $this->assertStringContainsString('Invalid or missing CSRF token', $response->body);
        $this->assertStringNotContainsString('id="diagnostics"', $response->body);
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
        $this->assertStringNotContainsString('id="auth-warning"', $authorized->body);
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

    public function testPostInvalidSelectionReturnsValidationMessage(): void {
        $app = $this->startApp();
        [$token, $cookie] = $this->csrfFromPage($app);

        $response = Http::post($app->url('/management.php'), [
            'csrf_token' => $token,
            'action' => 'update',
            'album_ids' => [],
            'extra_sources' => '',
        ], ['Cookie: ' . $cookie]);

        $response->assertStatus(200);
        $this->assertStringContainsString('You must select at least one album or add a source', $response->body);
        $this->assertNull($app->readConfig());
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
