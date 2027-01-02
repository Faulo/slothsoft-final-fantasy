<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MapNamesTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(MapNames::class)]
final class MapNamesTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MapNames::class), 'Failed to load class ' . MapNames::class . '.');
    }
}