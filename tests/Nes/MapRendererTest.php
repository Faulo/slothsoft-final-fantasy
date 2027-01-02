<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\Nes;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MapRendererTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(MapRenderer::class)]
final class MapRendererTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MapRenderer::class), 'Failed to load class ' . MapRenderer::class . '.');
    }
}