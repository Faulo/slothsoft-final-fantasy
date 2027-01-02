<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SpritePathResolverTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(SpritePathResolver::class)]
final class SpritePathResolverTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(SpritePathResolver::class), 'Failed to load class ' . SpritePathResolver::class . '.');
    }
}