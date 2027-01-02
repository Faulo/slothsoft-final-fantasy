<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MapBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(MapBuilder::class)]
final class MapBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MapBuilder::class), 'Failed to load class ' . MapBuilder::class . '.');
    }
}