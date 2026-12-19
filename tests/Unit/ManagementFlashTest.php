<?php

declare(strict_types=1);

namespace Tests\Unit;

use ManagementFlash;
use PHPUnit\Framework\TestCase;

final class ManagementFlashTest extends TestCase {
    private mixed $originalSession = null;

    protected function setUp(): void {
        $this->originalSession = $_SESSION ?? null;
        $_SESSION = [];
    }

    protected function tearDown(): void {
        if ($this->originalSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->originalSession;
        }
    }

    public function testSetAndPullReturnsMessageOnce(): void {
        ManagementFlash::set('Settings saved');

        $this->assertSame('Settings saved', ManagementFlash::pull());
        $this->assertNull(ManagementFlash::pull());
    }

    public function testEmptyMessageIsIgnored(): void {
        ManagementFlash::set('');

        $this->assertNull(ManagementFlash::pull());
    }
}
