<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * StylesheetBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(StylesheetBuilder::class)]
final class StylesheetBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(StylesheetBuilder::class), 'Failed to load class ' . StylesheetBuilder::class . '.');
    }
}