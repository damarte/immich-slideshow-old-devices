<?php

declare(strict_types=1);

namespace Tests\Unit;

use HiddenPhotos;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class HiddenPhotosTest extends TestCase {
    private string $file;

    protected function setUp(): void {
        $this->file = sys_get_temp_dir() . '/hidden-photos-' . bin2hex(random_bytes(6)) . '.json';
    }

    protected function tearDown(): void {
        @unlink($this->file);
    }

    public function testAddsOnceRemovesAndClears(): void {
        $hidden = new HiddenPhotos($this->file);
        $this->assertSame([], $hidden->all());

        $hidden->add('photo-1');
        $hidden->add('photo-2');
        $hidden->add('photo-1');
        $this->assertSame(['photo-1', 'photo-2'], (new HiddenPhotos($this->file))->all());

        $hidden->remove('photo-1');
        $this->assertSame(['photo-2'], $hidden->all());

        $hidden->clear();
        $this->assertSame([], $hidden->all());
    }

    public function testRejectsInvalidIds(): void {
        $this->expectException(InvalidArgumentException::class);
        (new HiddenPhotos($this->file))->add('../config');
    }

    public function testIgnoresACorruptFile(): void {
        file_put_contents($this->file, '{broken');
        $this->assertSame([], (new HiddenPhotos($this->file))->all());
    }
}
