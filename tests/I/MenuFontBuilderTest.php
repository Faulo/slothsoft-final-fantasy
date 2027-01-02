<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MenuFontBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(MenuFontBuilder::class)]
final class MenuFontBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MenuFontBuilder::class), 'Failed to load class ' . MenuFontBuilder::class . '.');
    }
}