<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * EnemyGraphicsTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(EnemyGraphics::class)]
final class EnemyGraphicsTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(EnemyGraphics::class), 'Failed to load class ' . EnemyGraphics::class . '.');
    }
}