<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * EditorParametersTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(EditorParameters::class)]
final class EditorParametersTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(EditorParameters::class), 'Failed to load class ' . EditorParameters::class . '.');
    }
}