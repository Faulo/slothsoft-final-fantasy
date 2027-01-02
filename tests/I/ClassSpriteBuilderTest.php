<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ClassSpriteBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(ClassSpriteBuilder::class)]
final class ClassSpriteBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(ClassSpriteBuilder::class), 'Failed to load class ' . ClassSpriteBuilder::class . '.');
    }
}