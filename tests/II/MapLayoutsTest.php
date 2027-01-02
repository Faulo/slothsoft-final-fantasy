<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MapLayoutsTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(MapLayouts::class)]
final class MapLayoutsTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MapLayouts::class), 'Failed to load class ' . MapLayouts::class . '.');
    }
}