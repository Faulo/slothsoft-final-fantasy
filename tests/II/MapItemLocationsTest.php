<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MapItemLocationsTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(MapItemLocations::class)]
final class MapItemLocationsTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MapItemLocations::class), 'Failed to load class ' . MapItemLocations::class . '.');
    }
}