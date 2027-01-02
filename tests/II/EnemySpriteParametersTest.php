<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * EnemySpriteParametersTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(EnemySpriteParameters::class)]
final class EnemySpriteParametersTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(EnemySpriteParameters::class), 'Failed to load class ' . EnemySpriteParameters::class . '.');
    }
}