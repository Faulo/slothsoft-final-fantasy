<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MapParametersTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(MapParameters::class)]
final class MapParametersTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MapParameters::class), 'Failed to load class ' . MapParameters::class . '.');
    }
}