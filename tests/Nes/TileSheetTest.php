<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\Nes;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * TileSheetTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(TileSheet::class)]
final class TileSheetTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(TileSheet::class), 'Failed to load class ' . TileSheet::class . '.');
    }
}