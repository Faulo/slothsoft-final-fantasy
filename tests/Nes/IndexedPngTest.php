<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\Nes;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * IndexedPngTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(IndexedPng::class)]
final class IndexedPngTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(IndexedPng::class), 'Failed to load class ' . IndexedPng::class . '.');
    }
}