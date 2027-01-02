<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * EnemySpriteBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(EnemySpriteBuilder::class)]
final class EnemySpriteBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(EnemySpriteBuilder::class), 'Failed to load class ' . EnemySpriteBuilder::class . '.');
    }
}