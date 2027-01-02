<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * EditorBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(EditorBuilder::class)]
final class EditorBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(EditorBuilder::class), 'Failed to load class ' . EditorBuilder::class . '.');
    }
}