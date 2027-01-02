<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MenuGlyphParametersTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(MenuGlyphParameters::class)]
final class MenuGlyphParametersTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MenuGlyphParameters::class), 'Failed to load class ' . MenuGlyphParameters::class . '.');
    }
}