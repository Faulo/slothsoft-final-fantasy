<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MenuCursorBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(MenuCursorBuilder::class)]
final class MenuCursorBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MenuCursorBuilder::class), 'Failed to load class ' . MenuCursorBuilder::class . '.');
    }
}