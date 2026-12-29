<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\Http;
use Tests\Support\IntegrationTestCase;

final class HideTest extends IntegrationTestCase {
    private const XHR = ['X-Requested-With: XMLHttpRequest'];

    public function testHiddenPhotoLeavesTheSlideshowUntilItIsRestored(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1', 'SHOW_CONTROLS' => 'true']);
        $this->assertStringContainsString('id="btn-hide"', Http::get($app->url('/'))->body);

        Http::post($app->url('/hide.php'), ['asset' => 'asset-port'], self::XHR)->assertStatus(200);

        $expected = ['asset-land', 'asset-square'];
        $this->assertSame($expected, array_column($this->photosFromHtml(Http::get($app->url('/'))->body), 'id'));
        $manifest = json_decode(Http::get($app->url('/manifest.php'))->body, true);
        $this->assertSame($expected, array_column($manifest['photos'], 'id'));

        $page = Http::get($app->url('/management.php'));
        $this->assertStringContainsString('Hidden photos (1)', $page->body);
        $this->assertSame(1, preg_match('/name="csrf_token" value="([^"]+)"/', $page->body, $m));
        $cookie = explode(';', (string)$page->header('set-cookie'))[0];

        Http::post($app->url('/management.php'), ['action' => 'unhide', 'asset' => 'asset-port'], ['Cookie: ' . $cookie])
            ->assertStatus(403);
        Http::post(
            $app->url('/management.php'),
            ['action' => 'unhide', 'asset' => 'asset-port', 'csrf_token' => $m[1]],
            ['Cookie: ' . $cookie]
        )->assertStatus(303);
        $this->assertCount(3, $this->photosFromHtml(Http::get($app->url('/'))->body));
    }

    public function testRejectsInvalidRequests(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1', 'SHOW_CONTROLS' => 'true']);

        Http::get($app->url('/hide.php?asset=asset-port'))->assertStatus(405);
        Http::post($app->url('/hide.php'), ['asset' => 'asset-port'])->assertStatus(403);
        Http::post($app->url('/hide.php'), ['asset' => '../config'], self::XHR)->assertStatus(400);
        $this->assertCount(3, $this->photosFromHtml(Http::get($app->url('/'))->body));
    }

    public function testButtonsAndEndpointAreOffByDefault(): void {
        $app = $this->startApp(['ALBUM_ID' => 'album-1']);

        $this->assertStringNotContainsString('id="btn-hide"', Http::get($app->url('/'))->body);
        Http::post($app->url('/hide.php'), ['asset' => 'asset-port'], self::XHR)->assertStatus(403);
    }
}
