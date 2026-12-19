<?php

declare(strict_types=1);

namespace Tests\Unit;

use HttpCache;
use PHPUnit\Framework\TestCase;

final class HttpCacheTest extends TestCase {
    public function testEtagIsDeterministicAndDependsOnBodyAndContentType(): void {
        $first = HttpCache::etag('image/jpeg', 'body');
        $again = HttpCache::etag('image/jpeg', 'body');
        $otherBody = HttpCache::etag('image/jpeg', 'other');
        $otherType = HttpCache::etag('image/png', 'body');

        $this->assertSame($first, $again);
        $this->assertNotSame($first, $otherBody);
        $this->assertNotSame($first, $otherType);
        $this->assertMatchesRegularExpression('/^"[0-9a-f]{64}"$/', $first);
    }

    public function testMatchesHandlesExactWeakListAndWildcard(): void {
        $etag = '"abc123"';

        $this->assertTrue(HttpCache::matches('"abc123"', $etag));
        $this->assertTrue(HttpCache::matches('W/"abc123"', $etag));
        $this->assertTrue(HttpCache::matches('"other", "abc123"', $etag));
        $this->assertTrue(HttpCache::matches('*', $etag));
        $this->assertTrue(HttpCache::matches('  W/"abc123"  ', $etag));
        $this->assertFalse(HttpCache::matches(null, $etag));
        $this->assertFalse(HttpCache::matches('', $etag));
        $this->assertFalse(HttpCache::matches('"other"', $etag));
        $this->assertFalse(HttpCache::matches('abc123', $etag));
    }

    public function testReadsIfNoneMatchFromServerArray(): void {
        $this->assertSame('"abc"', HttpCache::ifNoneMatchFromServer(['HTTP_IF_NONE_MATCH' => '"abc"']));
        $this->assertNull(HttpCache::ifNoneMatchFromServer([]));
        $this->assertNull(HttpCache::ifNoneMatchFromServer(['HTTP_IF_NONE_MATCH' => ['"abc"']]));
    }
}
