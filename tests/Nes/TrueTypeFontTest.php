<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\Nes;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * TrueTypeFontTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(TrueTypeFont::class)]
final class TrueTypeFontTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(TrueTypeFont::class), 'Failed to load class ' . TrueTypeFont::class . '.');
    }
}