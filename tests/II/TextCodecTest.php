<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * TextCodecTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(TextCodec::class)]
final class TextCodecTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(TextCodec::class), 'Failed to load class ' . TextCodec::class . '.');
    }
}