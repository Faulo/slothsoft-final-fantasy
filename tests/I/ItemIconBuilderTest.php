<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ItemIconBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(ItemIconBuilder::class)]
final class ItemIconBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(ItemIconBuilder::class), 'Failed to load class ' . ItemIconBuilder::class . '.');
    }
}