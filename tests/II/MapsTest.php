<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MapsTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(Maps::class)]
final class MapsTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(Maps::class), 'Failed to load class ' . Maps::class . '.');
    }
}